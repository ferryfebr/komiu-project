<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="icon" href="{{ asset('komiu-logo.png') }}">
    <title>@yield('title', 'Komiu Project')</title>
    @auth
        @if (! config('printing.bridge.enabled'))
            <script>
                window.__naraRawbt = {
                    pull: @json(route('print.rawbt.pull')),
                    ackBase: @json(url('/print/rawbt')),
                };
            </script>
        @endif
    @endauth
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-full bg-paper">
    @php
        $user = auth()->user();
        $navGroupsRaw = [
            'Utama' => [
                ['route' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'dashboard', 'permissions' => ['reports.view']],
                ['route' => 'inventory.index', 'label' => 'Inventaris '.(auth()->user()->isBar() ? 'Bar' : (auth()->user()->isKitchen() ? 'Kitchen' : 'Station')), 'icon' => 'ingredient', 'permissions' => ['inventory.use']],
                ['route' => 'pos.index', 'label' => 'Kasir', 'icon' => 'pos', 'permissions' => ['pos.use']],
                ['route' => 'orders.index', 'label' => 'Open Bill', 'icon' => 'orders', 'permissions' => ['pos.use']],
                ['route' => 'orders.completed', 'label' => 'Pesanan Selesai', 'icon' => 'check', 'permissions' => ['pos.use']],
                ['route' => 'shift.index', 'label' => 'Shift', 'icon' => 'shift', 'permissions' => ['shift.manage_own']],
            ],
            'Menu & Stok' => [
                ['route' => 'menu.index', 'label' => 'Menu', 'icon' => 'menu', 'permissions' => ['menu.manage']],
                ['route' => 'modifiers.index', 'label' => 'Opsi Menu', 'icon' => 'modifier', 'permissions' => ['modifier.manage']],
                ['route' => 'discount.index', 'label' => 'Diskon Menu', 'icon' => 'wallet', 'permissions' => ['discount.apply']],
                ['route' => 'ingredients.index', 'label' => 'Bahan', 'icon' => 'ingredient', 'permissions' => ['ingredient.manage']],
                ['route' => 'stock.index', 'label' => 'Hitung Stok', 'icon' => 'stock', 'permissions' => ['stock.opname', 'stock.waste']],
                ['route' => 'purchase.index', 'label' => 'Belanja Bahan', 'icon' => 'wallet', 'permissions' => ['purchase.view']],
                ['route' => 'hpp.index', 'label' => 'HPP & Margin', 'icon' => 'hpp', 'permissions' => ['hpp.view']],
            ],
            'Keuangan' => [
                ['route' => 'cash.index', 'label' => 'Kas Harian', 'icon' => 'wallet', 'permissions' => ['cash.view']],
            ],
            'Owner' => [
                ['route' => 'activity.index', 'label' => 'Log Aktivitas', 'icon' => 'activity', 'permissions' => ['activity.view']],
                ['route' => 'cashiers.index', 'label' => 'Manajemen Akun', 'icon' => 'user', 'permissions' => ['users.manage_staff', 'users.manage_owner']],
                ['route' => 'printers.index', 'label' => 'Printer', 'icon' => 'printer', 'permissions' => ['printers.manage']],
                ['route' => 'settings.index', 'label' => 'Pengaturan', 'icon' => 'settings', 'permissions' => ['settings.manage']],
            ],
            'Sistem' => [
                ['route' => 'storage.index', 'label' => 'Storage & Kuota', 'icon' => 'activity', 'permissions' => ['system.storage']],
            ],
        ];
        $navGroups = [];
        foreach ($navGroupsRaw as $groupLabel => $groupItems) {
            $visible = array_values(array_filter(
                $groupItems,
                fn ($item) => $item['permissions'] === [] || $user->hasAnyPermission($item['permissions'])
            ));
            if ($visible !== []) {
                $navGroups[$groupLabel] = $visible;
            }
        }
        $nav = collect($navGroups)->flatten(1)->values()->all();
        $needsShift = $user->hasPermission('pos.use');
        $hasActiveShift = (bool) $user->activeShift();
        $shiftLocked = $needsShift && ! $hasActiveShift;
        $failedPrint = \App\Models\PrintJob::where('status', 'failed')->count();
        $storageStats = $user->hasPermission('system.storage')
            ? \Illuminate\Support\Facades\Cache::remember('storage_stats', 60, fn () => app(\App\Services\StorageGuard::class)->stats())
            : null;
    @endphp

    <div class="flex min-h-screen">
        <aside class="hidden w-64 shrink-0 flex-col bg-night px-4 py-6 md:flex">
            <a href="{{ route('home') }}" class="flex justify-center px-2 py-1" aria-label="Komiu Project">
                <img src="{{ asset('komiu-logo.png') }}" alt="Komiu Project" class="h-auto w-[136px] max-w-full object-contain" />
            </a>

            @if ($storageStats)
                @php
                    $logPct = min(100, (int) round($storageStats['activity_logs'] / max(1, $storageStats['activity_limit']) * 100));
                    $orderPct = min(100, (int) round($storageStats['orders'] / max(1, $storageStats['order_limit']) * 100));
                    $shiftPct = min(100, (int) round($storageStats['shifts'] / max(1, $storageStats['shift_limit']) * 100));
                @endphp
                <a href="{{ route('storage.index') }}" class="mt-6 block rounded-lg border border-white/15 bg-white/10 px-3 py-2.5 transition hover:bg-white/15" aria-label="Storage & auto-clean">
                    <div class="flex items-center justify-between text-[12px] text-white">
                        <span>Kuota log aktivitas</span>
                        <span class="tnum font-semibold text-white">{{ number_format($storageStats['activity_logs'], 0, ',', '.') }}/{{ number_format($storageStats['activity_limit'], 0, ',', '.') }}</span>
                    </div>
                    <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-white/25">
                        <div class="h-full rounded-full {{ $logPct >= 90 ? 'bg-danger' : 'bg-gold-soft' }}" style="width: {{ max(2, $logPct) }}%"></div>
                    </div>
                    <div class="mt-2 flex items-center justify-between text-[12px] text-white">
                        <span>Kuota transaksi selesai</span>
                        <span class="tnum font-semibold text-white">{{ number_format($storageStats['orders'], 0, ',', '.') }}/{{ number_format($storageStats['order_limit'], 0, ',', '.') }}</span>
                    </div>
                    <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-white/25">
                        <div class="h-full rounded-full {{ $orderPct >= 90 ? 'bg-danger' : 'bg-gold-soft' }}" style="width: {{ max(2, $orderPct) }}%"></div>
                    </div>
                    <div class="mt-2 flex items-center justify-between text-[12px] text-white">
                        <span>Kuota riwayat shift</span>
                        <span class="tnum font-semibold text-white">{{ number_format($storageStats['shifts'], 0, ',', '.') }}/{{ number_format($storageStats['shift_limit'], 0, ',', '.') }}</span>
                    </div>
                    <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-white/25">
                        <div class="h-full rounded-full {{ $shiftPct >= 90 ? 'bg-danger' : 'bg-gold-soft' }}" style="width: {{ max(2, $shiftPct) }}%"></div>
                    </div>
                </a>
            @endif

            <nav class="mt-5 flex-1 space-y-4 overflow-y-auto pr-0.5">
                @foreach ($navGroups as $groupLabel => $groupItems)
                    <div>
                        <p class="mb-1.5 px-3 text-[10px] font-semibold uppercase tracking-[0.18em] text-white/35">{{ $groupLabel }}</p>
                        <div class="space-y-1">
                            @foreach ($groupItems as $item)
                                @php $locked = $item['route'] === 'pos.index' && $shiftLocked; @endphp
                                @if ($locked)
                                    <button type="button" data-shift-locked
                                            class="nav-link w-full cursor-not-allowed text-left opacity-40"
                                            aria-disabled="true" title="Buka shift dulu untuk mengakses Kasir">
                                        <x-icon :name="$item['icon']" :size="17" />
                                        {{ $item['label'] }}
                                    </button>
                                @else
                                    <a href="{{ route($item['route']) }}"
                                       class="nav-link h-10 {{ request()->routeIs($item['route']) ? 'nav-link-active' : '' }}">
                                        <x-icon :name="$item['icon']" :size="17" />
                                        {{ $item['label'] }}
                                    </a>
                                @endif
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </nav>

            <p class="mt-4 px-3 text-[11px] text-white/35">Komiu Project v2</p>
        </aside>

        <div class="flex min-w-0 flex-1 flex-col">
            <header class="hidden items-center justify-between border-b border-line bg-paper px-6 py-3 md:flex">
                <p class="text-sm text-ink-soft">{{ now()->translatedFormat('l, d F Y') }}</p>
                <div class="flex items-center gap-3">
                    <div class="text-right">
                        <p class="text-sm font-semibold text-espresso">{{ $user->name }}</p>
                        <p class="text-[12px] text-ink-soft">{{ $user->role?->label() ?? '-' }}</p>
                    </div>
                    <span class="flex h-10 w-10 items-center justify-center rounded-full bg-walnut text-sm font-semibold text-white">
                        {{ strtoupper(substr($user->name, 0, 1)) }}
                    </span>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="btn btn-ghost btn-sm" aria-label="Keluar">
                            <x-icon name="logout" :size="18" /> Keluar
                        </button>
                    </form>
                </div>
            </header>

            <header class="border-b border-walnut-dark bg-night py-1 pl-0 pr-3 md:hidden">
                <div class="flex items-center justify-between gap-2">
                    <a href="{{ route('home') }}" class="flex h-10 min-w-0 flex-1 items-center justify-start" aria-label="Komiu Project">
                        <img src="{{ asset('komiu-logo.png') }}" alt="Komiu Project" class="h-[26px] w-auto max-w-none object-contain" />
                    </a>
                    <form method="POST" action="{{ route('logout') }}" class="shrink-0">
                        @csrf
                        <button type="submit" class="btn btn-sm text-white active:bg-white/10" aria-label="Keluar">
                            <x-icon name="logout" :size="18" /> Keluar
                        </button>
                    </form>
                </div>
                <nav class="mt-2 flex gap-1.5 overflow-x-auto pb-1">
                    @foreach ($nav as $item)
                        @php $locked = $item['route'] === 'pos.index' && $shiftLocked; @endphp
                        @if ($locked)
                            <button type="button" data-shift-locked
                                    class="flex h-9 shrink-0 cursor-not-allowed items-center gap-1.5 whitespace-nowrap rounded-lg bg-paper px-3 text-[13px] font-medium text-ink-soft opacity-40"
                                    aria-disabled="true" title="Buka shift dulu untuk mengakses Kasir">
                                <x-icon :name="$item['icon']" :size="16" />
                                {{ $item['label'] }}
                            </button>
                        @else
                            <a href="{{ route($item['route']) }}"
                               class="flex h-9 shrink-0 items-center gap-1.5 whitespace-nowrap rounded-lg px-3 text-[13px] font-medium {{ request()->routeIs($item['route']) ? 'bg-gold-soft text-espresso' : 'bg-paper text-ink-soft' }}"
                               aria-label="{{ $item['label'] }}">
                                <x-icon :name="$item['icon']" :size="16" />
                                {{ $item['label'] }}
                            </a>
                        @endif
                    @endforeach
                </nav>
            </header>

            <main class="flex-1 px-4 py-5 lg:px-8 lg:py-7">
                @if ($failedPrint > 0)
                    <div role="alert" class="mb-4 flex items-start gap-3 rounded-lg border border-danger/30 border-l-4 border-l-danger bg-danger-bg p-3">
                        <span class="mt-0.5 text-danger"><x-icon name="alert" :size="20" /></span>
                        <p class="flex-1 text-sm text-danger">
                            <span class="font-semibold">{{ $failedPrint }} job cetak gagal.</span>
                            Periksa printer lalu cetak ulang dari halaman Pesanan.
                        </p>
                        <a href="{{ route('orders.index') }}" class="btn btn-sm border-danger bg-paper text-danger">Lihat</a>
                    </div>
                @endif

                @if (session('success'))
                    <div data-auto-dismiss role="status" class="mb-4 flex items-center gap-3 rounded-lg bg-success-bg px-4 py-3 text-sm font-medium text-success">
                        <x-icon name="check" :size="18" />
                        {{ session('success') }}
                    </div>
                @endif

                @if ($errors->any())
                    <div data-auto-dismiss role="alert" class="mb-4 flex items-start gap-3 rounded-lg bg-danger-bg px-4 py-3 text-sm text-danger">
                        <x-icon name="alert" :size="18" class="mt-0.5" />
                        <ul class="space-y-0.5">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @yield('content')
            </main>
        </div>
    </div>

    <div id="toast" class="pointer-events-none fixed inset-x-0 top-4 z-50 flex flex-col items-center gap-2 px-4"></div>

    <div id="print-preview-modal" class="fixed inset-0 z-[70] hidden items-center justify-center bg-night/70 px-4">
        <div class="w-full max-w-sm rounded-xl bg-paper p-5 shadow-xl">
            <div class="flex items-start justify-between">
                <div>
                    <h3 id="print-preview-title" class="text-base font-semibold text-espresso">Print Struk</h3>
                    <p class="text-sm text-ink-soft">Periksa dulu sebelum dicetak.</p>
                </div>
                <button type="button" id="print-preview-cancel" class="text-ink-soft hover:text-espresso" aria-label="Tutup"><x-icon name="x" :size="18" /></button>
            </div>
            <div class="mt-3 max-h-[60vh] overflow-y-auto rounded-lg border border-[#d1d5db] bg-white px-3 py-4 text-[#111827]">
                <div class="mx-auto w-full max-w-[320px]">
                    <img id="print-preview-logo" src="{{ asset('komiu-logo-print.png') }}" alt="Logo" style="max-height: 5.4912rem" class="mx-auto mb-2 hidden w-auto object-contain" />
                    <pre id="print-preview-body" class="mx-auto w-max max-w-full whitespace-pre font-mono text-[11px] leading-[1.35] text-[#111827]"></pre>
                    <div id="print-preview-cut" class="mt-2 flex items-center gap-2 text-[10px] text-gray-500">
                        <span class="h-px flex-1 border-t border-dashed border-gray-300"></span>
                        potong di sini
                        <span class="h-px flex-1 border-t border-dashed border-gray-300"></span>
                    </div>
                </div>
            </div>
            <div class="mt-4 grid grid-cols-2 gap-2">
                <button type="button" id="print-preview-cancel-btn" class="btn btn-secondary w-full">Batal</button>
                <button type="button" id="print-preview-confirm" class="btn btn-primary w-full"><x-icon name="printer" :size="16" /> Print</button>
            </div>
        </div>
    </div>

    <div id="print-success-modal" class="fixed inset-0 z-[70] hidden items-center justify-center bg-night/70 px-4">
        <div class="w-full max-w-sm rounded-xl bg-paper p-6 text-center shadow-xl">
            <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-success-bg text-success">
                <x-icon name="check" :size="30" />
            </span>
            <h3 id="print-success-title" class="mt-3 text-base font-semibold text-espresso">Berhasil dicetak</h3>
            <p id="print-success-message" class="mt-1 text-sm text-ink-soft">Struk berhasil dikirim ke printer.</p>
            <button id="print-success-next" type="button" class="btn btn-primary mt-5 w-full">Lanjut</button>
        </div>
    </div>

    <script id="print-flow-config" type="application/json">@json(['enabled' => (bool) config('printing.bridge.enabled')])</script>

    @if ($needsShift && (! $hasActiveShift || session('shift_locked')))
    <div id="shift-locked-modal" role="dialog" aria-modal="true" aria-labelledby="shift-locked-title"
         style="display:none; position:fixed; inset:0; z-index:60; align-items:center; justify-content:center; background:rgba(2,5,12,.72); padding:16px;">
        <div style="width:100%; max-width:360px; background:#0c1322; border:1px solid #24314b; border-radius:14px; padding:20px; box-shadow:0 20px 50px rgba(0,0,0,.55);">
            <div style="display:flex; align-items:flex-start; gap:10px;">
                <span style="color:#f6c36a;"><x-icon name="alert" :size="20" /></span>
                <div>
                    <h2 id="shift-locked-title" style="font-size:16px; font-weight:600; color:#f4f7ff;">Shift belum dibuka</h2>
                    <p style="margin-top:6px; font-size:14px; line-height:1.5; color:#94a3bd;">
                        Buka shift dulu untuk mengakses Kasir. Anda tidak bisa membuka halaman kasir untuk melakukan transaksi sebelum shift dibuka.
                    </p>
                </div>
            </div>
            <div style="margin-top:18px; display:flex; gap:8px;">
                <a href="{{ route('shift.index') }}" class="btn btn-primary" style="flex:1;">Buka shift</a>
                <button type="button" data-shift-locked-close class="btn btn-secondary">Tutup</button>
            </div>
        </div>
    </div>

    <script>
        (() => {
            const modal = document.getElementById('shift-locked-modal');
            if (!modal) return;

            const openModal = () => { modal.style.display = 'flex'; };
            const closeModal = () => { modal.style.display = 'none'; };

            document.querySelectorAll('[data-shift-locked]').forEach((el) => {
                el.addEventListener('click', (event) => {
                    event.preventDefault();
                    openModal();
                });
            });

            modal.querySelectorAll('[data-shift-locked-close]').forEach((el) => {
                el.addEventListener('click', closeModal);
            });

            modal.addEventListener('click', (event) => {
                if (event.target === modal) {
                    closeModal();
                }
            });

            document.addEventListener('keydown', (event) => {
                if (event.key === 'Escape') {
                    closeModal();
                }
            });

            @if (session('shift_locked'))
                openModal();
            @endif
        })();
    </script>
    @endif
    @stack('scripts')
</body>
</html>
