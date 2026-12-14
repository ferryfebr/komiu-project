<?php

namespace App\Http\Controllers;

use App\Models\Reservation;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReservationController extends Controller
{
    public function index(Request $request): View
    {
        $date = $request->date('date')?->format('Y-m-d') ?? now()->format('Y-m-d');

        $reservations = Reservation::with('creator')
            ->whereDate('reserved_at', $date)
            ->orderBy('reserved_at')
            ->get();

        $upcoming = Reservation::with('creator')
            ->where('reserved_at', '>', now()->endOfDay())
            ->whereIn('status', ['pending', 'confirmed'])
            ->orderBy('reserved_at')
            ->limit(10)
            ->get();

        return view('reservations.index', compact('reservations', 'upcoming', 'date'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'customer_name' => ['required', 'string', 'max:60'],
            'phone' => ['nullable', 'string', 'max:25'],
            'party_size' => ['required', 'integer', 'min:1', 'max:100'],
            'reserved_at' => ['required', 'date'],
            'table_label' => ['nullable', 'string', 'max:20'],
            'note' => ['nullable', 'string', 'max:120'],
        ]);

        $reservation = Reservation::create($data + [
            'status' => 'pending',
            'created_by' => $request->user()->id,
        ]);

        ActivityLogger::log('reservation_created', 'Reservasi '.$reservation->customer_name.' ('.$reservation->party_size.' orang)', $reservation);

        return back()->with('success', 'Reservasi ditambahkan.');
    }

    public function updateStatus(Request $request, Reservation $reservation): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:pending,confirmed,seated,completed,cancelled'],
        ]);

        $reservation->update($data);

        ActivityLogger::log('reservation_updated', 'Reservasi '.$reservation->customer_name.' menjadi '.$reservation->statusLabel(), $reservation, ['status' => $data['status']]);

        return back()->with('success', 'Status reservasi diperbarui.');
    }

    public function destroy(Reservation $reservation): RedirectResponse
    {
        $name = $reservation->customer_name;
        $reservation->delete();

        ActivityLogger::log('reservation_deleted', 'Reservasi '.$name.' dihapus', $reservation);

        return back()->with('success', 'Reservasi dihapus.');
    }
}
