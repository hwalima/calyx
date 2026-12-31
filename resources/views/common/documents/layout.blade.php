<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · {{ $owner->name }}</title>
    <link rel="icon" href="{{ getSettingImage('app_fav_icon') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Schibsted+Grotesk:wght@400..800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/css/calyx-documents.css') }}?v={{ @filemtime(public_path('assets/css/calyx-documents.css')) }}">
    <script src="{{ asset('assets/js/iconify.min.js') }}"></script>
</head>
<body class="doc-body doc-body--{{ $doc }}">
    @if (!($forTenant ?? false) && !(auth()->check() && (int) auth()->user()->role === USER_ROLE_TENANT))
        <nav class="doc-toolbar" aria-label="{{ __('Document actions') }}">
            <a class="doc-tb-btn" href="{{ $backUrl }}"><span class="iconify" data-icon="solar:arrow-left-linear"></span>{{ __('Back') }}</a>
            <div class="doc-toolbar__right">
                @yield('toolbar')
                <button type="button" class="doc-tb-btn doc-tb-btn--primary" onclick="window.print()">
                    <span class="iconify" data-icon="solar:printer-minimalistic-linear"></span>{{ __('Print or save as PDF') }}
                </button>
            </div>
        </nav>
    @endif

    <main class="doc-sheet">
        <header class="doc-head">
            <div class="doc-brand">
                <img src="{{ $owner->logo }}" alt="{{ $owner->name }}">
                <div>
                    <strong>{{ $owner->name }}</strong>
                    @if ($owner->address)<span>{{ $owner->address }}</span>@endif
                    @if ($owner->contact)<span>{{ $owner->contact }}</span>@endif
                </div>
            </div>
            <div class="doc-title">
                <h1>@yield('heading')</h1>
                @yield('meta')
            </div>
        </header>

        @yield('body')

        {{-- Every document is signed by the owner, except reports (internal), leases and notices (their own signing block). --}}
        @unless (in_array($doc, ['report', 'lease', 'notice'], true))
            <section class="doc-signoff" aria-label="{{ __('Signature') }}">
                @include('common.documents.partials.signature', [
                    'role' => __('Issued by'),
                    'date' => $doc === 'receipt' ? ($paidAt ?? null) : ($doc === 'statement' ? now() : ($issued ?? null)),
                ])
            </section>
        @endunless

        <footer class="doc-foot">
            <div class="doc-foot__brand">
                <strong>{{ $owner->name }}</strong>
                @php
                    $footerDetails = array_filter([
                        $owner->address,
                        $owner->contact,
                        $owner->email,
                    ]);
                @endphp
                @if ($footerDetails)<span>{{ implode(' · ', $footerDetails) }}</span>@endif
            </div>
            <div class="doc-foot__meta">
                <span>{{ __('Generated :d', ['d' => now()->format('d M Y H:i')]) }}</span>
            </div>
        </footer>
    </main>
    @if (request('print'))
        <script>window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 400); });</script>
    @endif
</body>
</html>
