<?php

namespace App\Http\Controllers;

use App\Models\MenuItem;
use App\Models\Setting;
use App\Services\HppCalculator;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

class HppController extends Controller
{
    public function index(HppCalculator $calculator): View
    {
        $target = (int) Setting::get('hpp_margin_target_pct', 50);
        $menus = MenuItem::query()
            ->with(['variants', 'recipes.items.ingredient', 'recipes.costs'])
            ->orderBy('name')
            ->get();

        $rows = [];

        foreach ($menus as $menu) {
            $baseHpp = $calculator->forMenuItem($menu);
            $baseBreakdown = $calculator->breakdown($menu);
            $hpp = $baseHpp ?? (int) $menu->hpp;

            $rows[] = $this->row(
                $menu,
                $menu->name,
                (int) $menu->price,
                $hpp,
                $baseHpp !== null,
                $baseBreakdown,
                false
            );

            foreach ($menu->variants as $variant) {
                $variantHpp = $calculator->forMenuItem($menu, $variant->id);
                $variantBreakdown = $calculator->breakdown($menu, $variant->id);

                $rows[] = $this->row(
                    $menu,
                    $menu->name.' - '.$variant->name,
                    (int) $variant->price,
                    $variantHpp ?? (int) ($variant->hpp ?? $menu->hpp),
                    $variantHpp !== null,
                    $variantBreakdown,
                    true
                );
            }
        }

        usort($rows, fn (array $a, array $b) => $a['margin_pct'] <=> $b['margin_pct']);

        $perPage = 25;
        $page = LengthAwarePaginator::resolveCurrentPage();
        $rows = new LengthAwarePaginator(
            array_slice($rows, ($page - 1) * $perPage, $perPage),
            count($rows),
            $perPage,
            $page,
            ['path' => LengthAwarePaginator::resolveCurrentPath()]
        );

        return view('hpp.index', compact('rows', 'target'));
    }

    /**
     * @param  array<string, mixed>  $breakdown
     * @return array<string, mixed>
     */
    private function row(MenuItem $menu, string $name, int $price, int $hpp, bool $hasRecipe, array $breakdown, bool $isVariant): array
    {
        $margin = $price - $hpp;
        $marginPct = $price > 0 ? round($margin / $price * 100, 1) : 0.0;

        return [
            'menu' => $menu,
            'name' => $name,
            'price' => $price,
            'hpp' => $hpp,
            'margin' => $margin,
            'margin_pct' => $marginPct,
            'has_recipe' => $hasRecipe,
            'breakdown' => $breakdown,
            'is_variant' => $isVariant,
        ];
    }
}
