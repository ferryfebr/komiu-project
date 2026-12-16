<?php

namespace App\Services;

use App\Models\MenuItem;
use App\Models\MenuItemModifierGroup;
use App\Models\ModifierOption;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class ModifierResolver
{
    /**
     * @param  array<int, int|string>  $optionIds
     * @return array{options: Collection<int, ModifierOption>, price_delta: int, option_ids: array<int, int>}
     */
    public function resolve(MenuItem $menu, ?int $variantId, array $optionIds): array
    {
        $links = MenuItemModifierGroup::query()
            ->where('menu_item_id', $menu->id)
            ->with([
                'group' => fn ($query) => $query->where('is_active', true),
                'group.options' => fn ($query) => $query->where('is_active', true),
                'group.options.effects',
            ])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->filter(fn (MenuItemModifierGroup $link) => $link->group !== null)
            ->filter(fn (MenuItemModifierGroup $link) => $this->appliesToVariant($link, $variantId))
            ->values();

        $groups = $links->pluck('group');
        $allowed = $groups->flatMap(fn ($group) => $group->options)->keyBy('id');

        $submitted = collect($optionIds)
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values();

        foreach ($submitted as $optionId) {
            if (! $allowed->has($optionId)) {
                throw ValidationException::withMessages([
                    'items' => 'Pilihan tambahan tidak valid untuk menu ini.',
                ]);
            }
        }

        $selectedIds = collect();

        foreach ($groups as $group) {
            $ids = $submitted
                ->filter(fn (int $id) => (int) $allowed->get($id)->group_id === (int) $group->id)
                ->values();

            if ($ids->isEmpty()) {
                $defaults = $group->options->where('is_default', true)->values();

                if ($group->selection === 'single') {
                    $defaults = $defaults->take(1);
                }

                $ids = $defaults->pluck('id')->map(fn ($id) => (int) $id)->values();
            }

            if ($group->is_required && $ids->isEmpty()) {
                throw ValidationException::withMessages([
                    'items' => "Pilihan {$group->name} wajib dipilih.",
                ]);
            }

            if ($group->selection === 'single' && $ids->count() > 1) {
                throw ValidationException::withMessages([
                    'items' => "{$group->name} hanya boleh satu pilihan.",
                ]);
            }

            if ($group->max_select !== null && $ids->count() > $group->max_select) {
                throw ValidationException::withMessages([
                    'items' => "{$group->name} maksimal {$group->max_select} pilihan.",
                ]);
            }

            $selectedIds = $selectedIds->merge($ids);
        }

        $options = $allowed
            ->only($selectedIds->unique()->all())
            ->values()
            ->map(function (ModifierOption $option) use ($groups) {
                $option->setRelation('group', $groups->firstWhere('id', $option->group_id));

                return $option;
            })
            ->sortBy([
                fn (ModifierOption $option) => $option->group?->sort_order ?? 0,
                fn (ModifierOption $option) => $option->sort_order,
                fn (ModifierOption $option) => $option->id,
            ])
            ->values();

        return [
            'options' => $options,
            'price_delta' => (int) $options->sum(fn (ModifierOption $option) => (int) $option->price_delta),
            'option_ids' => $options->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all(),
        ];
    }

    private function appliesToVariant(MenuItemModifierGroup $link, ?int $variantId): bool
    {
        $variantIds = $link->variant_ids;

        if ($variantIds === null || $variantIds === []) {
            return true;
        }

        if ($variantId === null) {
            return false;
        }

        return in_array($variantId, array_map('intval', $variantIds), true);
    }
}
