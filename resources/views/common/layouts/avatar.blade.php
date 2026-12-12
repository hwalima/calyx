{{-- Shows the user's photo, or their initials when they have not uploaded one. --}}
@php
    $cxAvUser = $user ?? auth()->user();
    $cxAvImg = $cxAvUser?->image;
    $cxAvHasImg = $cxAvImg && !str_contains($cxAvImg, 'no-image');
    $cxAvInitials = collect([$cxAvUser?->first_name, $cxAvUser?->last_name])
        ->filter()
        ->map(fn ($p) => mb_strtoupper(mb_substr(trim($p), 0, 1)))
        ->implode('');
@endphp
<span class="cx-avatar {{ $class ?? '' }}" aria-hidden="true">
    @if ($cxAvHasImg)
        <img src="{{ $cxAvImg }}" alt="">
    @else
        <span class="cx-avatar__initials">{{ $cxAvInitials ?: '?' }}</span>
    @endif
</span>
