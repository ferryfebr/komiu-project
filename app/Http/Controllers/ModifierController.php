<?php

namespace App\Http\Controllers;

use App\Jobs\RecalculateMenuHpp;
use App\Models\Ingredient;
use App\Models\ModifierGroup;
use App\Models\ModifierOption;
use App\Models\ModifierOptionEffect;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ModifierController extends Controller
{
    public function index(): View
    {
        $groups = ModifierGroup::query()
            ->with(['options.effects.targetIngredient', 'options.effects.replacementIngredient'])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $ingredients = Ingredient::query()->orderBy('name')->get();

        return view('modifiers.index', compact('groups', 'ingredients'));
    }

    public function storeGroup(Request $request): RedirectResponse
    {
        $data = $this->validateGroup($request);
        $group = ModifierGroup::create($this->groupAttributes($request, $data));

        ActivityLogger::log('modifier_group_created', 'Kelompok pilihan '.$group->name.' dibuat', $group);

        return back()->with('success', 'Kelompok pilihan dibuat.');
    }

    public function updateGroup(Request $request, ModifierGroup $group): RedirectResponse
    {
        $data = $this->validateGroup($request);
        $old = $group->only(['name', 'selection', 'is_required', 'max_select', 'sort_order', 'is_active']);
        $group->update($this->groupAttributes($request, $data));

        ActivityLogger::log('modifier_group_updated', 'Kelompok pilihan '.$group->name.' diperbarui', $group, [
            'old' => $old,
            'new' => $group->only(['name', 'selection', 'is_required', 'max_select', 'sort_order', 'is_active']),
        ]);

        return back()->with('success', 'Kelompok pilihan diperbarui.');
    }

    public function destroyGroup(ModifierGroup $group): RedirectResponse
    {
        $name = $group->name;
        $group->delete();

        ActivityLogger::log('modifier_group_deleted', 'Kelompok pilihan '.$name.' dihapus', $group);

        return back()->with('success', 'Kelompok pilihan dihapus.');
    }

    public function storeOption(Request $request, ModifierGroup $group): RedirectResponse
    {
        $data = $this->validateOption($request);

        $option = $group->options()->create([
            'name' => $data['name'],
            'short_label' => $data['short_label'],
            'price_delta' => $data['price_delta'] ?? 0,
            'is_default' => $request->boolean('is_default'),
            'sort_order' => $data['sort_order'] ?? 0,
            'is_active' => $request->boolean('is_active', true),
        ]);

        if ($option->is_default && $group->selection === 'single') {
            $group->options()->whereKeyNot($option->id)->update(['is_default' => false]);
        }

        ActivityLogger::log('modifier_option_created', 'Pilihan tambahan '.$option->name.' dibuat', $option);

        return back()->with('success', 'Pilihan tambahan dibuat.');
    }

    public function updateOption(Request $request, ModifierOption $option): RedirectResponse
    {
        $data = $this->validateOption($request);
        $old = $option->only(['name', 'short_label', 'price_delta', 'is_default', 'sort_order', 'is_active']);

        $option->update([
            'name' => $data['name'],
            'short_label' => $data['short_label'],
            'price_delta' => $data['price_delta'] ?? 0,
            'is_default' => $request->boolean('is_default'),
            'sort_order' => $data['sort_order'] ?? 0,
            'is_active' => $request->boolean('is_active'),
        ]);

        if ($option->is_default && $option->group->selection === 'single') {
            $option->group->options()->whereKeyNot($option->id)->update(['is_default' => false]);
        }

        ActivityLogger::log('modifier_option_updated', 'Pilihan tambahan '.$option->name.' diperbarui', $option, [
            'old' => $old,
            'new' => $option->only(['name', 'short_label', 'price_delta', 'is_default', 'sort_order', 'is_active']),
        ]);

        return back()->with('success', 'Pilihan tambahan diperbarui.');
    }

    public function destroyOption(ModifierOption $option): RedirectResponse
    {
        $name = $option->name;
        $option->delete();

        ActivityLogger::log('modifier_option_deleted', 'Pilihan tambahan '.$name.' dihapus', $option);

        return back()->with('success', 'Pilihan tambahan dihapus.');
    }

    public function storeEffect(Request $request, ModifierOption $option): RedirectResponse
    {
        $data = $this->validateEffect($request);

        $effect = $option->effects()->create([
            'mode' => $data['mode'],
            'target_tag' => $data['target_tag'] ?? null,
            'target_ingredient_id' => $data['target_ingredient_id'] ?? null,
            'value' => $data['mode'] === 'replace' ? (int) $data['replacement_ingredient_id'] : (int) $data['value'],
        ]);

        ActivityLogger::log('modifier_effect_created', 'Aturan bahan untuk '.$option->name.' dibuat', $effect);
        RecalculateMenuHpp::dispatch();

        return back()->with('success', 'Aturan bahan dibuat.');
    }

    public function destroyEffect(ModifierOptionEffect $effect): RedirectResponse
    {
        $effect->delete();

        ActivityLogger::log('modifier_effect_deleted', 'Aturan bahan dihapus', $effect);
        RecalculateMenuHpp::dispatch();

        return back()->with('success', 'Aturan bahan dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateGroup(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'selection' => ['required', Rule::in(['single', 'multi'])],
            'is_required' => ['sometimes', 'boolean'],
            'max_select' => ['nullable', 'integer', 'min:1', 'max:50'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function groupAttributes(Request $request, array $data): array
    {
        return [
            'name' => $data['name'],
            'selection' => $data['selection'],
            'is_required' => $request->boolean('is_required'),
            'max_select' => $data['selection'] === 'single' ? null : ($data['max_select'] ?? null),
            'sort_order' => $data['sort_order'] ?? 0,
            'is_active' => $request->boolean('is_active', true),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validateOption(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'short_label' => ['required', 'string', 'max:30'],
            'price_delta' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'is_default' => ['sometimes', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateEffect(Request $request): array
    {
        $data = $request->validate([
            'mode' => ['required', Rule::in(['multiply', 'add', 'replace'])],
            'target_tag' => ['nullable', 'string', 'max:30'],
            'target_ingredient_id' => ['nullable', 'integer', 'exists:ingredients,id'],
            'value' => ['nullable', 'integer'],
            'replacement_ingredient_id' => ['nullable', 'integer', 'exists:ingredients,id'],
        ]);

        if ($data['mode'] === 'add' && empty($data['target_ingredient_id'])) {
            throw ValidationException::withMessages(['target_ingredient_id' => 'Pilih bahan yang ingin ditambah.']);
        }

        if ($data['mode'] !== 'add' && empty($data['target_tag']) && empty($data['target_ingredient_id'])) {
            throw ValidationException::withMessages(['target_tag' => 'Pilih penanda atau bahan yang terpengaruh.']);
        }

        if (! empty($data['target_tag']) && ! empty($data['target_ingredient_id'])) {
            throw ValidationException::withMessages(['target_tag' => 'Pilih salah satu: penanda atau bahan.']);
        }

        if ($data['mode'] === 'replace' && empty($data['replacement_ingredient_id'])) {
            throw ValidationException::withMessages(['replacement_ingredient_id' => 'Pilih bahan pengganti.']);
        }

        if ($data['mode'] !== 'replace' && ! isset($data['value'])) {
            throw ValidationException::withMessages(['value' => 'Isi nilai aturan.']);
        }

        if ($data['mode'] === 'multiply' && (int) $data['value'] < 0) {
            throw ValidationException::withMessages(['value' => 'Persentase tidak boleh negatif.']);
        }

        return $data;
    }
}
