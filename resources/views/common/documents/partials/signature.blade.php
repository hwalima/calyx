{{-- The owner's signature block. $owner comes from App\Support\DocumentOwner::info().
     $role: the capacity line; $date: when it was signed (Carbon or null). --}}
@php
    $sigRole = $role ?? $owner->signatory_title;
    $sigDate = $date ?? null;
@endphp
<div class="doc-sig">
    <div class="doc-sig__mark">
        @if ($owner->signature)
            <img src="{{ $owner->signature }}" alt="{{ __('Signature of :name', ['name' => $owner->signatory ?: $owner->name]) }}">
        @endif
    </div>
    <strong>{{ $sigRole }}</strong>
    <span>{{ $owner->signatory ? $owner->signatory . ' · ' . $owner->name : $owner->name }}</span>
    @if ($owner->signature && $sigDate)
        <span>{{ __('Signed on :date', ['date' => $sigDate->format('j F Y')]) }}</span>
    @elseif (!$owner->signature)
        <span>{{ __('Signed at') }} ____________________ {{ __('on') }} ______________</span>
    @endif
</div>
