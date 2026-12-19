<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\MenuDiscount;
use App\Models\MenuItem;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class DiscountController extends Controller
{
    public function index(Request $request): View
    {
        $categories = Category::query()
            ->where('is_active', true)
            ->with(['menuItems' => fn ($q) => $q->with('discount')->orderBy('sort_order')->orderBy('name')])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $selectedCategory = $request->integer('category') ?: null;

        return view('discounts.index', compact('categories', 'selectedCategory'));
    }

    public function update(Request $request, MenuItem $item): RedirectResponse
    {
        $data = $request->validate([
            'discount_type' => ['nullable', Rule::in(['percent', 'nominal'])],
            'discount_value' => ['nullable', 'integer', 'min:0', 'max:100000000'],
        ]);

        $type = $data['discount_type'] ?? null;
        $value = (int) ($data['discount_value'] ?? 0);

        if (! $type || $value <= 0) {
            $item->discount()->delete();
            ActivityLogger::log('menu_discount_removed', 'Diskon menu '.$item->name.' dihapus', $item);

            return back()->with('success', 'Diskon menu dihapus.');
        }

        if ($type === 'percent' && $value > 100) {
            throw ValidationException::withMessages(['discount_value' => 'Diskon persen maksimal 100%.']);
        }

        if ($type === 'nominal' && $value > (int) $item->price) {
            throw ValidationException::withMessages(['discount_value' => 'Diskon nominal tidak boleh melebihi harga menu.']);
        }

        MenuDiscount::updateOrCreate(
            ['menu_item_id' => $item->id],
            ['type' => $type, 'value' => $value, 'is_active' => true]
        );

        ActivityLogger::log('menu_discount_updated', 'Diskon menu '.$item->name.' diperbarui', $item, [
            'type' => $type,
            'value' => $value,
        ]);

        return back()->with('success', 'Diskon menu disimpan.');
    }
}
