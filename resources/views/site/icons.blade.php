{{-- The line icons of the public pages, drawn once, used with <use href="#i-name"> --}}
<svg width="0" height="0" style="position:absolute" aria-hidden="true">
@foreach ([
    'menu' => 'M4 7h16M4 12h16M4 17h16', 'x' => 'M6 6l12 12M18 6L6 18', 'check' => 'M5 12.5l4.5 4.5L19 7', 'plus' => 'M12 5v14M5 12h14', 'arrow' => 'M5 12h14M13 6l6 6-6 6',
    'phone' => 'M8 3h8a1.5 1.5 0 0 1 1.5 1.5v15A1.5 1.5 0 0 1 16 21H8a1.5 1.5 0 0 1-1.5-1.5v-15A1.5 1.5 0 0 1 8 3zM11 18h2', 'barcode' => 'M4 6v12M8 6v12M11 6v12M15 6v12M17.5 6v12M20 6v12',
    'calendar' => 'M5 5.5h14v14H5zM5 10h14M9 3v4M15 3v4', 'user' => 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM5 20a7 7 0 0 1 14 0', 'users' => 'M9 11.5a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7zM3 19.5a6 6 0 0 1 12 0M16 5a3.3 3.3 0 0 1 0 6.3M17.5 14.2a6 6 0 0 1 3.5 5.3',
    'chat' => 'M4 5h16v11H10l-5 4v-4H4zM8 9.5h8M8 12.5h5', 'truck' => 'M3 6h11v10H3zM14 10h4l3 3v3h-7zM7 19a2 2 0 1 0 0-4 2 2 0 0 0 0 4zM17 19a2 2 0 1 0 0-4 2 2 0 0 0 0 4z', 'wallet' => 'M4 7h15v12H4zM4 7l11-3v3M15 13h4', 'chart' => 'M4 20h16M7 16v-5M12 16V6M17 16v-8',
    'box' => 'M4 8l8-4 8 4v8l-8 4-8-4zM4 8l8 4 8-4M12 12v8', 'back' => 'M9 6L4 11l5 5M4 11h10a6 6 0 0 1 0 12', 'lock' => 'M6 11h12v9H6zM8.5 11V8a3.5 3.5 0 0 1 7 0v3', 'globe' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18',
    'eye' => 'M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12zM12 14.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z', 'store' => 'M4 10v10h16V10M3 10l2-6h14l2 6zM10 20v-6h4v6', 'cart' => 'M3 4h2.5l2.3 11h10l2-8H6.5M9 19.5h.01M17 19.5h.01', 'pill' => 'M7.5 19.5a4.2 4.2 0 0 1-3-7.2l7.8-7.8a4.2 4.2 0 0 1 6 6l-7.8 7.8a4.2 4.2 0 0 1-3 1.2zM8.4 8.4l6 6',
    'fork' => 'M7 3v18M4 3v5a3 3 0 0 0 6 0V3M17 3c-2 1-3 4-3 7h3v11', 'sofa' => 'M5 11V7a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v4M3 11h3v4h12v-4h3v7H3zM6 18v2M18 18v2', 'heart' => 'M3 12h4l2-5 4 10 2-5h6', 'bed' => 'M3 6v13M3 15h18v4M21 15v-3a3 3 0 0 0-3-3h-7v6M7 12a1.7 1.7 0 1 0 0-3.4A1.7 1.7 0 0 0 7 12z', 'file' => 'M6 3h8l4 4v14H6zM14 3v4h4M9 12h6M9 16h6',
    'bag' => 'M5 8h14l1 12H4zM8.5 8a3.5 3.5 0 0 1 7 0', 'drop' => 'M12 3s6 7 6 11a6 6 0 0 1-12 0c0-4 6-11 6-11z', 'clock' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM12 7v5l3 2',
] as $n => $d)<symbol id="i-{{ $n }}" viewBox="0 0 24 24"><path d="{{ $d }}"/></symbol>@endforeach
<symbol id="i-pause" viewBox="0 0 14 14"><path d="M3 2h3v10H3zM8 2h3v10H8z" stroke="none"/></symbol><symbol id="i-play" viewBox="0 0 14 14"><path d="M4 2l8 5-8 5z" stroke="none"/></symbol>
</svg>
