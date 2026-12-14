@extends('layouts.app')

@section('title', 'Test PrintBridge')

@section('content')
    <div class="mx-auto w-full max-w-2xl space-y-4">
        <div>
            <h1 class="text-xl font-semibold text-espresso">Test PrintBridge</h1>
            <p class="text-[13px] text-ink-soft">Diagnostik koneksi browser ke local server PrintBridge di tablet ini.</p>
        </div>

        <div class="card space-y-2 p-4 text-[13px]">
            <p><span class="text-ink-soft">URL:</span> <code>{{ $bridge['url'] }}</code></p>
            <p><span class="text-ink-soft">Route:</span> <code>{{ $bridge['route'] }}</code></p>
            <p><span class="text-ink-soft">Content-Type:</span> <code>{{ $bridge['raw_content_type'] }}</code></p>
            <p><span class="text-ink-soft">Format kasir:</span> <code>{{ $bridge['cashier_format'] }}</code> · <span class="text-ink-soft">dapur:</span> <code>{{ $bridge['kitchen_format'] }}</code></p>
            <p><span class="text-ink-soft">Kasir (RawBT):</span> <code>{{ $bridge['cashier_package'] }}</code> · printer <code>{{ $bridge['cashier_printer'] }}</code></p>
            <p><span class="text-ink-soft">Dapur (PrintBridge):</span> <code>{{ $bridge['kitchen_package'] }}</code> · printer <code>{{ $bridge['kitchen_printer'] }}</code></p>
            <p>
                <span class="text-ink-soft">Origin halaman:</span>
                <code id="origin"></code>
                <button type="button" id="copy-origin" class="btn btn-ghost btn-sm">Salin</button>
            </p>
            <p class="text-ink-soft">Tambahkan origin di atas ke <strong>Approved web pages</strong> PrintBridge (tanpa path).</p>
        </div>

        <div class="flex flex-wrap gap-2">
            <button type="button" class="btn btn-primary btn-sm" data-test="cashier" @disabled(! $cashierPayload)>
                Test kasir ({{ $bridge['cashier_format'] }}mm)
            </button>
            <button type="button" class="btn btn-secondary btn-sm" data-test="kitchen" @disabled(! $kitchenPayload)>
                Test dapur ({{ $bridge['kitchen_format'] }}mm)
            </button>
            <a href="{{ $bridge['url'] }}" target="_blank" rel="noopener" class="btn btn-ghost btn-sm">Buka local server</a>
            <button type="button" id="check-server" class="btn btn-ghost btn-sm">Cek server (no-cors)</button>
        </div>

        <div class="card space-y-2 p-4">
            <p class="text-[13px] font-medium text-espresso">Tes tanpa HTTP/CORS (custom scheme)</p>
            <p class="text-[12px] text-ink-soft">Pastikan printer aktif di app masing-masing: RawBT = printer kasir, PrintBridge = printer dapur.</p>
            <div class="flex flex-wrap gap-2">
                <button type="button" class="btn btn-primary btn-sm" data-scheme="cashier" @disabled(! $cashierPayload)>
                    Test kasir via RawBT
                </button>
                <button type="button" class="btn btn-secondary btn-sm" data-scheme="kitchen-printbridge" @disabled(! $kitchenPayload)>
                    Test dapur via PrintBridge
                </button>
                <button type="button" class="btn btn-ghost btn-sm" data-scheme="kitchen-chooser" @disabled(! $kitchenPayload)>
                    Test dapur via chooser
                </button>
                <button type="button" class="btn btn-ghost btn-sm" data-scheme="dual" @disabled(! $cashierPayload || ! $kitchenPayload)>
                    Test dual (kasir + dapur)
                </button>
            </div>
        </div>

        <pre id="test-result" class="min-h-24 overflow-x-auto rounded-lg border border-line bg-white p-4 text-[12px] whitespace-pre-wrap text-espresso">Belum ada tes.</pre>
    </div>
@endsection

@push('scripts')
    <script>
        const bridgeConfig = @json($bridge);
        const testPayloads = {
            cashier: @json($cashierPayload),
            kitchen: @json($kitchenPayload),
        };

        const originEl = document.getElementById('origin');
        const resultEl = document.getElementById('test-result');

        originEl.textContent = window.location.origin;

        document.getElementById('copy-origin')?.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(window.location.origin);
                resultEl.textContent = 'Origin disalin: ' + window.location.origin;
            } catch (e) {
                resultEl.textContent = 'Gagal menyalin origin.';
            }
        });

        function base64ToBlob(base64) {
            const binary = atob(base64);
            const bytes = new Uint8Array(binary.length);
            for (let i = 0; i < binary.length; i += 1) {
                bytes[i] = binary.charCodeAt(i);
            }
            return new Blob([bytes], { type: bridgeConfig.raw_content_type || 'application/octet-stream' });
        }

        document.getElementById('check-server')?.addEventListener('click', async () => {
            const url = String(bridgeConfig.url).replace(/\/$/, '') + '/';
            resultEl.textContent = `Cek ${url} ...`;

            try {
                await fetch(url, { mode: 'no-cors', cache: 'no-store' });
                resultEl.textContent = [
                    `URL: ${url}`,
                    'SERVER TERJANGKAU (opaque response).',
                    'Berarti masalahnya CORS/preflight atau origin belum cocok, bukan jaringan.',
                    `ORIGIN: ${window.location.origin}`,
                    `UA: ${navigator.userAgent}`,
                ].join('\n');
            } catch (error) {
                resultEl.textContent = [
                    `URL: ${url}`,
                    `SERVER TIDAK TERJANGKAU: ${error?.name || 'Error'}`,
                    `PESAN: ${error?.message || String(error)}`,
                    'Cek: server PrintBridge menyala? port sama? izin Local Network Chrome?',
                    `ORIGIN: ${window.location.origin}`,
                    `UA: ${navigator.userAgent}`,
                ].join('\n');
            }
        });

        document.querySelectorAll('[data-scheme]').forEach((button) => {
            button.addEventListener('click', () => {
                const kind = button.dataset.scheme;
                const payload = kind === 'cashier' ? testPayloads.cashier : testPayloads.kitchen;

                if (!payload) {
                    resultEl.textContent = 'Payload printer tidak tersedia.';
                    return;
                }

                if (kind === 'kitchen-chooser') {
                    resultEl.textContent = 'Membuka rawbt: link, pilih PrintBridge dari daftar app...';
                    window.location.href = 'rawbt:base64,' + payload;
                    return;
                }

                if (kind === 'dual') {
                    const cashierIntent = 'intent:base64,' + testPayloads.cashier
                        + '#Intent;scheme=rawbt;package=' + bridgeConfig.cashier_package + ';end;';
                    const kitchenIntent = 'intent:base64,' + testPayloads.kitchen
                        + '#Intent;scheme=rawbt;package=' + bridgeConfig.kitchen_package + ';end;';

                    const first = window.open(cashierIntent, '_blank');
                    const second = window.open(kitchenIntent, '_blank');

                    resultEl.textContent = [
                        `Tab kasir: ${first ? 'dibuka' : 'diblokir'}`,
                        `Tab dapur: ${second ? 'dibuka' : 'diblokir'}`,
                        'Cek kedua printer.',
                    ].join('\n');
                    return;
                }

                const pkg = kind === 'cashier' ? bridgeConfig.cashier_package : bridgeConfig.kitchen_package;
                const intent = 'intent:base64,' + payload
                    + '#Intent;scheme=rawbt;package=' + pkg + ';end;';

                resultEl.textContent = 'Membuka intent ' + pkg + ' ...';
                window.location.href = intent;
            });
        });

        document.querySelectorAll('[data-test]').forEach((button) => {
            button.addEventListener('click', async () => {
                const kind = button.dataset.test;
                const format = kind === 'cashier' ? bridgeConfig.cashier_format : bridgeConfig.kitchen_format;
                const payload = testPayloads[kind];

                if (!payload) {
                    resultEl.textContent = 'Payload printer tidak tersedia.';
                    return;
                }

                const url = `${String(bridgeConfig.url).replace(/\/$/, '')}/print?format=${encodeURIComponent(format)}`;

                resultEl.textContent = `Mengirim ke ${url} ...`;
                button.disabled = true;

                try {
                    const res = await fetch(url, {
                        method: 'POST',
                        headers: { 'Content-Type': bridgeConfig.raw_content_type || 'application/octet-stream' },
                        body: base64ToBlob(payload),
                    });

                    let body = '';
                    try {
                        body = await res.text();
                    } catch (e) {
                        body = '(respons tidak bisa dibaca)';
                    }

                    resultEl.textContent = [
                        `URL: ${url}`,
                        `Status: HTTP ${res.status} ${res.ok ? 'OK' : 'GAGAL'}`,
                        `Body: ${body.slice(0, 1000) || '(kosong)'}`,
                    ].join('\n');
                } catch (error) {
                    resultEl.textContent = [
                        `URL: ${url}`,
                        `ERROR: ${error?.name || 'Error'}`,
                        `PESAN: ${error?.message || String(error)}`,
                        `ORIGIN: ${window.location.origin}`,
                    ].join('\n');
                } finally {
                    button.disabled = false;
                }
            });
        });
    </script>
@endpush