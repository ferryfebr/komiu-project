<?php

namespace App\Jobs;

use App\Models\MenuItem;
use App\Services\HppCalculator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RecalculateMenuHpp implements ShouldQueue
{
    use Queueable;

    public function handle(HppCalculator $calculator): void
    {
        MenuItem::query()
            ->with('variants')
            ->orderBy('id')
            ->chunkById(100, function ($items) use ($calculator) {
                foreach ($items as $menu) {
                    $baseHpp = $calculator->forMenuItem($menu);
                    $hasRecipe = $baseHpp !== null;

                    foreach ($menu->variants as $variant) {
                        $variantHpp = $calculator->forMenuItem($menu, $variant->id);

                        if ($variantHpp !== null) {
                            $hasRecipe = true;
                            $variant->update(['hpp' => $variantHpp]);
                        }
                    }

                    $attributes = ['hpp_source' => $hasRecipe ? 'recipe' : 'manual'];

                    if ($baseHpp !== null) {
                        $attributes['hpp'] = $baseHpp;
                    }

                    $menu->update($attributes);
                }
            });
    }
}
