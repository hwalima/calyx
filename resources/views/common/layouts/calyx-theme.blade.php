{{-- Calyx Properties theme: include last in <head>, after the legacy styles. --}}
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Schibsted+Grotesk:wght@400..800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="{{ asset('assets/css/calyx.css') }}?v={{ @filemtime(public_path('assets/css/calyx.css')) }}">
<meta name="theme-color" content="#15123b">
