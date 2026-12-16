@props(['name' => 'circle', 'size' => 20])

<svg xmlns="http://www.w3.org/2000/svg" width="{{ $size }}" height="{{ $size }}" viewBox="0 0 24 24"
    fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"
    aria-hidden="true" {{ $attributes }}>
    @switch($name)
        @case('dashboard')
            <rect x="3" y="3" width="7" height="7" rx="1.5" />
            <rect x="14" y="3" width="7" height="7" rx="1.5" />
            <rect x="3" y="14" width="7" height="7" rx="1.5" />
            <rect x="14" y="14" width="7" height="7" rx="1.5" />
            @break
        @case('pos')
            <path d="M4 4h16l-1.5 11.5a2 2 0 0 1-2 1.5H7.5a2 2 0 0 1-2-1.5L4 4Z" />
            <path d="M4 4H3" />
            <path d="M7 8h10" />
            @break
        @case('orders')
            <path d="M6 3h12a1 1 0 0 1 1 1v17l-3-2-2 2-2-2-2 2-2-2-3 2V4a1 1 0 0 1 1-1Z" />
            <path d="M9 8h6" />
            <path d="M9 12h6" />
            @break
        @case('menu')
            <path d="M4 5a2 2 0 0 1 2-2h13v18H6a2 2 0 0 1-2-2V5Z" />
            <path d="M8 7h7" />
            <path d="M8 11h7" />
            @break
        @case('printer')
            <path d="M7 8V4h10v4" />
            <rect x="4" y="8" width="16" height="9" rx="2" />
            <path d="M7 14h10v6H7z" />
            @break
        @case('shift')
            <circle cx="12" cy="12" r="9" />
            <path d="M12 7v5l3 2" />
            @break
        @case('settings')
            <path d="M4 6h16M4 12h16M4 18h16" />
            <circle cx="9" cy="6" r="2" />
            <circle cx="15" cy="12" r="2" />
            <circle cx="8" cy="18" r="2" />
            @break
        @case('ingredient')
            <path d="M4 8 12 4l8 4-8 4-8-4Z" />
            <path d="M4 8v8l8 4 8-4V8" />
            <path d="M12 12v8" />
            @break
        @case('stock')
            <path d="M5 7h14v13H5z" />
            <path d="M5 7l2-3h10l2 3" />
            <path d="M9 11h6" />
            <path d="M9 15h6" />
            @break
        @case('modifier')
            <path d="M4 7h7M15 7h5" />
            <circle cx="13" cy="7" r="2" />
            <path d="M4 17h5M13 17h7" />
            <circle cx="11" cy="17" r="2" />
            @break
        @case('hpp')
            <path d="M4 19V5" />
            <path d="M4 19h16" />
            <path d="m7 15 4-5 3 3 5-7" />
            @break
        @case('edit')
            <path d="M4 20h4L18 10a2.8 2.8 0 0 0-4-4L4 16v4Z" />
            <path d="m13 7 4 4" />
            @break
        @case('logout')
            <path d="M14 4h4a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1h-4" />
            <path d="M10 8l-4 4 4 4" />
            <path d="M6 12h9" />
            @break
        @case('search')
            <circle cx="11" cy="11" r="7" />
            <path d="m20 20-3.5-3.5" />
            @break
        @case('plus')
            <path d="M12 5v14M5 12h14" />
            @break
        @case('minus')
            <path d="M5 12h14" />
            @break
        @case('trash')
            <path d="M4 7h16" />
            <path d="M9 7V5h6v2" />
            <path d="M6 7l1 13h10l1-13" />
            @break
        @case('x')
            <path d="M6 6l12 12M18 6 6 18" />
            @break
        @case('check')
            <path d="m5 12 4 4L19 6" />
            @break
        @case('alert')
            <path d="M12 3 2 20h20L12 3Z" />
            <path d="M12 9v5" />
            <path d="M12 17h.01" />
            @break
        @case('clock')
            <circle cx="12" cy="12" r="9" />
            <path d="M12 7v5l3 2" />
            @break
        @case('coffee')
            <path d="M4 8h13v6a4 4 0 0 1-4 4H8a4 4 0 0 1-4-4V8Z" />
            <path d="M17 10h2a2 2 0 0 1 0 4h-2" />
            <path d="M7 3v2M11 3v2" />
            @break
        @case('cake')
            <path d="M4 20h16v-6H4v6Z" />
            <path d="M4 14c0-2 4-2 4 0 0-2 4-2 4 0 0-2 4-2 4 0 0-2 4-2 4 0" />
            <path d="M12 8V4" />
            @break
        @case('wallet')
            <path d="M4 7h15a1 1 0 0 1 1 1v10H4a1 1 0 0 1-1-1V6a2 2 0 0 1 2-2h12" />
            <path d="M16 12h4" />
            @break
        @case('user')
            <circle cx="12" cy="8" r="4" />
            <path d="M4 21a8 8 0 0 1 16 0" />
            @break
        @case('copy')
            <rect x="8" y="8" width="12" height="12" rx="2" />
            <path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2" />
            @break
        @case('ban')
            <circle cx="12" cy="12" r="9" />
            <path d="m6 6 12 12" />
            @break
        @case('chevron-right')
            <path d="m9 6 6 6-6 6" />
            @break
        @case('calendar')
            <rect x="3" y="5" width="18" height="16" rx="2" />
            <path d="M8 3v4M16 3v4M3 10h18" />
            @break
        @case('activity')
            <path d="M3 12h4l2.5-7 4 14L16 12h5" />
            @break
        @case('utensils')
            <path d="M6 3v7a2 2 0 0 0 4 0V3" />
            <path d="M8 10v11" />
            <path d="M17 3c-2 0-3 2-3 5s1 4 3 4v9" />
            @break
        @default
            <circle cx="12" cy="12" r="9" />
    @endswitch
</svg>
