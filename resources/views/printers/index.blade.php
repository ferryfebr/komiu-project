@extends('layouts.app')

@section('title', 'Printer - Komiu Project')

@section('content')
    <div>
        <h1 class="font-display text-[28px] font-semibold text-espresso">Printer</h1>
        <p class="mt-1 text-sm text-ink-soft">Dua printer Bluetooth 58mm: printer kasir (struk kasir + tiket bar via RawBT) dan printer kitchen (tiket dapur via PrintBridge).</p>
    </div>

    <div class="mt-4 flex items-center justify-between gap-3">
        <p class="text-[13px] text-ink-soft">Worker cetak mengirim job ke printer LAN di port 9100. Printer kasir Bluetooth dicetak dari tablet via RawBT.</p>
        <div class="flex items-center gap-2">
            @if (config('printing.bridge.enabled'))
                <a href="{{ route('printbridge.test') }}" class="btn btn-secondary btn-sm">Test PrintBridge</a>
            @endif
            <form method="POST" action="{{ route('printers.refresh') }}">
                @csrf
                <button type="submit" class="btn btn-secondary btn-sm"><x-icon name="check" :size="15" /> Cek status printer</button>
            </form>
        </div>
    </div>

    <div class="mt-5 grid gap-3 sm:grid-cols-2">
        @foreach (['cashier' => ['Kasir', 'Cetak struk pelanggan + tiket bar'], 'kitchen' => ['Kitchen', 'Cetak tiket makanan']] as $station => $meta)
            @php $printer = $stations[$station]; @endphp
            <div class="card p-4">
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <p class="text-sm font-semibold text-espresso">{{ $meta[0] }}</p>
                        <p class="text-[12px] text-ink-soft">{{ $meta[1] }}</p>
                    </div>
                    @if (! $printer)
                        <span class="badge badge-danger">Belum diatur</span>
                    @elseif ($printer->last_status === 'online')
                        <span class="badge badge-success"><x-icon name="check" :size="13" /> Online</span>
                    @elseif ($printer->last_status === 'offline')
                        <span class="badge badge-danger"><x-icon name="alert" :size="13" /> Offline</span>
                    @else
                        <span class="badge badge-neutral"><x-icon name="clock" :size="13" /> Belum dicek</span>
                    @endif
                </div>

                @if ($printer)
                    <div class="mt-3 flex items-center gap-2 text-[12px]">
                        @if ($printer->is_cashier_bluetooth)
                            <span class="badge badge-neutral">Bluetooth / RawBT</span>
                        @else
                            <span class="badge badge-neutral">LAN 9100</span>
                        @endif
                    </div>
                    <div class="mt-3 rounded-lg bg-ivory px-3 py-2 text-[13px]">
                        <p class="font-medium text-espresso">{{ $printer->name }}</p>
                        <p class="tnum text-espresso">{{ $printer->is_cashier_bluetooth ? 'Bluetooth' : $printer->ip.':'.$printer->port }}</p>
                        <p class="text-ink-soft">{{ $printer->paper_width_mm }} mm - {{ $printer->chars_per_line }} karakter/baris</p>
                        @if ($printer->is_cashier_bluetooth)
                            <p class="mt-1 text-ink-soft">RawBT: <span class="font-medium text-espresso">{{ config('printing.bridge.cashier_package') }}</span></p>
                        @endif
                    </div>
                    <div class="mt-3 flex justify-end">
                        @if ($station === 'cashier' && $printer->is_cashier_bluetooth && $cashierPayload)
                            <button
                                type="button"
                                class="btn btn-secondary btn-sm"
                                data-rawbt-test
                                data-payload="{{ $cashierPayload }}"
                                data-package="{{ config('printing.bridge.cashier_package') }}"
                            ><x-icon name="printer" :size="15" /> Test koneksi RawBT</button>
                        @else
                            <form method="POST" action="{{ route('printers.test', $printer) }}">
                                @csrf
                                <button type="submit" class="btn btn-secondary btn-sm"><x-icon name="printer" :size="15" /> Test koneksi</button>
                            </form>
                        @endif
                    </div>
                @else
                    <p class="mt-3 rounded-lg bg-ivory px-3 py-2 text-[13px] text-ink-soft">
                        Printer {{ $meta[0] }} belum disiapkan. Jalankan seeder atau tambahkan printer dengan stasiun {{ $station }}.
                    </p>
                @endif
            </div>
        @endforeach
    </div>

    <div class="card mt-4 overflow-hidden">
        <div class="px-4 pt-4">
            <h2 class="text-base font-semibold text-espresso">Antrean job terbaru</h2>
            <p class="text-[13px] text-ink-soft">Job ditangani worker cetak. Job gagal bisa dikirim ulang.</p>
        </div>
        <div class="mt-2 max-h-[420px] overflow-auto">
            <table class="table">
                <thead>
                    <tr>
                        <th>Job</th>
                        <th>Printer</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($jobs as $job)
                        <tr>
                            <td>
                                <p class="font-medium">{{ $job->typeLabel() }}</p>
                                <p class="text-[12px] text-ink-soft">{{ $job->order?->order_no ?? 'Test print' }} - {{ $job->created_at->format('H:i') }}</p>
                            </td>
                            <td class="text-ink-soft">{{ $job->printer?->name }}</td>
                            <td>
                                @if ($job->status === 'printed')
                                    <span class="badge badge-success">Tercetak</span>
                                @elseif ($job->status === 'failed')
                                    <span class="badge badge-danger">Gagal</span>
                                @elseif ($job->status === 'claimed')
                                    <span class="badge badge-warning">Dicetak</span>
                                @else
                                    <span class="badge badge-warning">Menunggu</span>
                                @endif
                            </td>
                            <td>
                                @if ($job->status === 'failed')
                                    <form method="POST" action="{{ route('printers.jobs.requeue', $job) }}">
                                        @csrf
                                        <button type="submit" class="btn btn-secondary btn-sm">Cetak ulang</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-8 text-center text-ink-soft">Belum ada job cetak.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <p id="rawbt-test-note" class="mt-3 rounded-lg bg-ivory px-3 py-2 text-[13px] text-ink-soft" hidden></p>
@endsection

@push('scripts')
    <script>
        document.querySelectorAll('[data-rawbt-test]').forEach((button) => {
            button.addEventListener('click', () => {
                const note = document.getElementById('rawbt-test-note');
                const isAndroid = /Android/i.test(navigator.userAgent);

                if (!note) return;

                note.hidden = false;

                if (!isAndroid) {
                    note.textContent = 'Test koneksi RawBT hanya bisa dijalankan dari tablet Android yang terpasang aplikasi RawBT.';
                    return;
                }

                const payload = button.dataset.payload || '';
                const pkg = button.dataset.package || 'ru.a402d.rawbtprinter';

                if (!payload) {
                    note.textContent = 'Payload test print tidak tersedia.';
                    return;
                }

                note.textContent = 'Membuka RawBT (' + pkg + ') untuk test print...';
                window.location.href = 'intent:base64,' + payload + '#Intent;scheme=rawbt;package=' + pkg + ';end;';
            });
        });
    </script>
@endpush