<?php

namespace App\Http\Controllers;

use App\Models\Ingredient;
use App\Models\IngredientMovement;
use App\Models\PurchaseRequest;
use App\Services\ActivityLogger;
use App\Services\InventoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class InventoryController extends Controller
{
    public function __construct(private readonly InventoryService $inventory) {}

    private function station(Request $request): string
    {
        return $request->user()->isBar() ? 'bar' : 'kitchen';
    }

    public function index(Request $request): View
    {
        $station = $this->station($request);
        $ingredients = Ingredient::query()
            ->forStation($station)
            ->withCount('recipeItems')
            ->orderBy('name')
            ->get();

        $ids = $ingredients->pluck('id')->all();

        $usedToday = IngredientMovement::query()
            ->whereIn('ingredient_id', $ids)
            ->whereDate('created_at', now()->toDateString())
            ->whereIn('type', ['use', 'waste'])
            ->selectRaw('ingredient_id, SUM(qty_delta) as total')
            ->groupBy('ingredient_id')
            ->pluck('total', 'ingredient_id')
            ->map(fn ($value) => abs((int) $value))
            ->all();

        $usageMovements = IngredientMovement::query()
            ->whereIn('ingredient_id', $ids)
            ->whereIn('type', ['use', 'use_reversal'])
            ->with(['ingredient', 'user'])
            ->latest('id')
            ->limit(15)
            ->get();

        $reversedIds = IngredientMovement::query()
            ->whereIn('reversal_of_id', $usageMovements->where('type', 'use')->pluck('id'))
            ->pluck('reversal_of_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $purchases = PurchaseRequest::query()
            ->where('station', $station)
            ->with(['items.ingredient', 'requester', 'approver', 'receiver', 'rejector'])
            ->latest('id')
            ->limit(20)
            ->get();

        return view('inventory.index', compact('station', 'ingredients', 'usedToday', 'usageMovements', 'reversedIds', 'purchases'));
    }

    public function storeIngredient(Request $request): RedirectResponse
    {
        $station = $this->station($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', 'unique:ingredients,name'],
            'base_unit' => ['required', Rule::in(['g', 'ml'])],
            'pack_label' => ['nullable', 'string', 'max:40'],
            'pack_size' => ['required', 'integer', 'min:1', 'max:100000000'],
            'min_stock' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'modifier_tag' => ['nullable', 'string', 'max:30'],
        ]);

        $ingredient = Ingredient::create([
            'name' => $data['name'],
            'station' => $station,
            'base_unit' => $data['base_unit'],
            'pack_label' => $data['pack_label'] ?? null,
            'pack_size' => $data['pack_size'],
            'min_stock' => $data['min_stock'] ?? 0,
            'modifier_tag' => $data['modifier_tag'] ?? null,
            'is_active' => true,
            'stock_qty' => 0,
            'avg_cost_k' => 0,
        ]);

        ActivityLogger::log('ingredient_created', 'Bahan '.$ingredient->name.' ('.$ingredient->stationLabel().') ditambahkan', $ingredient);

        return back()->with('success', 'Bahan ditambahkan.');
    }

    public function updateIngredient(Request $request, Ingredient $ingredient): RedirectResponse
    {
        $station = $this->station($request);
        abort_unless($ingredient->station === $station, 403, 'Bahan ini milik station lain.');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('ingredients', 'name')->ignore($ingredient->id)],
            'base_unit' => ['required', Rule::in(['g', 'ml'])],
            'pack_label' => ['nullable', 'string', 'max:40'],
            'pack_size' => ['required', 'integer', 'min:1', 'max:100000000'],
            'min_stock' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'modifier_tag' => ['nullable', 'string', 'max:30'],
        ]);

        $ingredient->update([
            'name' => $data['name'],
            'base_unit' => $data['base_unit'],
            'pack_label' => $data['pack_label'] ?? null,
            'pack_size' => $data['pack_size'],
            'min_stock' => $data['min_stock'] ?? 0,
            'modifier_tag' => $data['modifier_tag'] ?? null,
            'is_active' => $request->boolean('is_active', true),
        ]);

        ActivityLogger::log('ingredient_updated', 'Bahan '.$ingredient->name.' diperbarui', $ingredient);

        return back()->with('success', 'Bahan diperbarui.');
    }

    public function usage(Request $request): RedirectResponse
    {
        $station = $this->station($request);

        $data = $request->validate([
            'ingredient_id' => ['required', 'integer', 'exists:ingredients,id'],
            'qty' => ['required', 'integer', 'min:1', 'max:100000000'],
            'usage_category' => ['required', Rule::in(array_keys(IngredientMovement::USAGE_REASONS))],
            'note' => ['nullable', 'string', 'max:120'],
        ]);

        $ingredient = Ingredient::findOrFail($data['ingredient_id']);
        abort_unless(in_array($ingredient->station, [$station, 'shared'], true), 403, 'Bahan ini milik station lain.');

        $movement = $this->inventory->recordUsage(
            $ingredient,
            (int) $data['qty'],
            $request->user(),
            $data['usage_category'],
            $data['note'] ?? null,
        );

        ActivityLogger::log('ingredient_used', 'Pemakaian '.$ingredient->name.' '.$data['qty'].' '.$ingredient->base_unit, $ingredient, [
            'movement_id' => $movement->id,
            'category' => $data['usage_category'],
        ]);

        return back()->with('success', 'Pemakaian bahan dicatat.');
    }

    public function reverseUsage(Request $request, IngredientMovement $movement): RedirectResponse
    {
        $station = $this->station($request);
        $ingredient = $movement->ingredient;

        abort_unless($ingredient && in_array($ingredient->station, [$station, 'shared'], true), 403, 'Bahan ini milik station lain.');

        $this->inventory->reverseUsage($movement, $request->user(), $request->input('note'));

        ActivityLogger::log('ingredient_usage_reversed', 'Koreksi pemakaian '.$ingredient->name.' #'.$movement->id, $ingredient);

        return back()->with('success', 'Pemakaian dikoreksi. Stok dikembalikan.');
    }
}
