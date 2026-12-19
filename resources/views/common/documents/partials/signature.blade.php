{{-- The owner's signature block. $owner comes from App\Support\DocumentOwner::info().
     $role: what the signer signs as on this document; $date: when it was signed (Carbon or null).
     Underneath: the signer's name and capacity from My Profile, and the business they sign for. --}}
@php
    $sigRole = $role ?? __('Landlord or authorised agent');
    $sigDate = $date ?? null;
    $signer = trim(implode(', ', array_filter([$owner->signatory, $owner->signatory_title])));
    $onBehalf = $owner->signatory && strcasecmp(trim($owner->signatory), trim((string) $owner->name)) !== 0;
@endphp
<div class="doc-sig">
    <div class="doc-sig__mark">
        @if ($owner->signature)
            <img src="{{ $owner->signature }}" alt="{{ __('Signature of :name', ['name' => $owner->signatory ?: $owner->name]) }}">
        @endif
    </div>
    <strong>{{ $sigRole }}</strong>
    @if ($signer !== '')
        <span class="doc-sig__signer">{{ $signer }}</span>
    @endif
    @if ($onBehalf || $signer === '')
        <span>{{ $signer === '' ? $owner->name : __('For :name', ['name' => $owner->name]) }}</span>
    @endif
    @if ($owner->signature && $sigDate)
        <span>{{ __('Signed on :date', ['date' => $sigDate->format('j F Y')]) }}</span>
    @elseif (!$owner->signature)
        <span>{{ __('Signed at') }} ____________________ {{ __('on') }} ______________</span>
    @endif
</div>
