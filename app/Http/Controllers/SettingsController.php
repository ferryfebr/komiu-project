<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function index(): View
    {
        $qrisImage = Setting::qrisImageUrl();

        return view('settings.index', compact('qrisImage'));
    }

    public function uploadQris(Request $request): RedirectResponse
    {
        $request->validate([
            'qris_image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $path = $request->file('qris_image')->store('qris', 'public');
        $old = Setting::get('qris_image');

        Setting::put('qris_image', $path);

        if ($old && $old !== $path) {
            Storage::disk('public')->delete($old);
        }

        ActivityLogger::log('settings_updated', 'Gambar QRIS diperbarui');

        return back()->with('success', 'Gambar QRIS berhasil disimpan.');
    }

    public function deleteQris(): RedirectResponse
    {
        $path = Setting::get('qris_image');

        if ($path) {
            Storage::disk('public')->delete($path);
        }

        Setting::put('qris_image', null);

        ActivityLogger::log('settings_updated', 'Gambar QRIS dihapus');

        return back()->with('success', 'Gambar QRIS dihapus.');
    }
}
