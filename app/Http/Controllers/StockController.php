<?php

namespace App\Http\Controllers;

use App\Models\Ingredient;
use App\Models\IngredientMovement;
use App\Models\StockOpname;
use App\Services\ActivityLogger;
use App\Services\RecipeConsumptionService;
use App\Services\StockOpnameService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class StockController extends Controller
{
    public function __construct(
        private readonly RecipeConsumptionService $consumption,
        private readonly StockOpnameService $opnames,
    ) {}

    public function index(): View
    {
        $ingredients = Ingredient::query()->orderBy('name')->get();
        $movements = IngredientMovement::query()
            ->with(['ingredient', 'user'])
            ->latest('id')
            ->limit(50)
            ->get();
        $opnames = StockOpname::query()
            ->with('user')
            ->latest('id')
            ->limit(10)
            ->get();

        return view('stock.index', compact('ingredients', 'movements', 'opnames'));
    }

    public function waste(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ingredient_id' => ['required', 'integer', 'exists:ingredients,id'],
            'qty' => ['required', 'integer', 'min:1', 'max:100000000'],
            'reason' => ['required', 'string', 'max:120'],
        ]);

        DB::transaction(function () use ($request, $data) {
            $ingredient = Ingredient::findOrFail($data['ingredient_id']);
            $this->consumption->waste($ingredient, (int) $data['qty'], $request->user(), $data['reason']);

            ActivityLogger::log('stock_waste', 'Waste '.$ingredient->name.' '.$data['qty'], $ingredient, [
                'qty' => (int) $data['qty'],
                'reason' => $data['reason'],
            ]);
        });

        return back()->with('success', 'Waste dicatat.');
    }

    public function opname(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'counts' => ['required', 'array', 'min:1'],
            'counts.*' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'note' => ['nullable', 'string', 'max:120'],
        ]);

        $counts = collect($data['counts'])
            ->filter(fn ($qty, $ingredientId) => $qty !== null && $qty !== '' && (int) $ingredientId > 0)
            ->map(fn ($qty) => (int) $qty)
            ->all();

        if ($counts === []) {
            return back()->withErrors(['counts' => 'Isi minimal satu jumlah stok fisik.']);
        }

        DB::transaction(function () use ($request, $counts, $data) {
            $opname = $this->opnames->finalize($request->user(), $counts, $data['note'] ?? null);

            ActivityLogger::log('stock_opname', 'Hitung stok #'.$opname->id.' disimpan', $opname, [
                'lines' => $opname->lines()->count(),
            ]);
        });

        return back()->with('success', 'Hasil hitung stok disimpan.');
    }
}
