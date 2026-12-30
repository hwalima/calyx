@extends('common.documents.layout')

@php
    use App\Services\TenantNoticeService as N;
    $n = $notice;
    $name = trim(($tenant->first_name ?? '') . ' ' . ($tenant->last_name ?? ''));
    $date = \Carbon\Carbon::parse($n->notice_date);
    $remedyBy = $n->remedy_by ? \Carbon\Carbon::parse($n->remedy_by) : null;
    $vacateBy = $n->vacate_by ? \Carbon\Carbon::parse($n->vacate_by) : null;
    $premises = trim(($tenant->unit_name ? $tenant->unit_name . ', ' : '') . ($tenant->property_name ?? ''));
    $lines = $n->lines ? json_decode($n->lines, true) : [];
    $title = N::title($n->type);
    $leaseRef = $lease ? __('lease :ref', ['ref' => $lease->reference]) : __('your lease');
    $leaseEnd = $lease ? \Carbon\Carbon::parse($lease->end_date) : null;
    $prevDate = $previous ? \Carbon\Carbon::parse($previous->notice_date) : null;
    $prevRemedy = $previous && $previous->remedy_by ? \Carbon\Carbon::parse($previous->remedy_by) : null;
@endphp

@section('title', $title . ' · ' . $name)
@section('heading', __('Notice'))

@section('toolbar')
    @if ((int) auth()->user()->role !== USER_ROLE_TENANT)
        <form method="post" action="{{ route('owner.notices.email', $n->id) }}" style="display:inline;">
            @csrf
            <button type="submit" class="doc-tb-btn"><span class="iconify" data-icon="solar:letter-linear"></span>{{ __('Email tenant') }}</button>
        </form>
    @endif
@endsection

@section('meta')
    <dl class="doc-meta">
        <div><dt>{{ __('Reference') }}</dt><dd>{{ $n->reference }}</dd></div>
        <div><dt>{{ __('Date') }}</dt><dd>{{ $date->format('d M Y') }}</dd></div>
        @if ($remedyBy)
            <div><dt>{{ __('Put right by') }}</dt><dd>{{ $remedyBy->format('d M Y') }}</dd></div>
        @endif
        @if ($vacateBy)
            <div><dt>{{ __('Move out by') }}</dt><dd>{{ $vacateBy->format('d M Y') }}</dd></div>
        @endif
    </dl>
@endsection

@section('body')
    <section class="doc-parties doc-parties--two">
        <div>
            <h2>{{ __('From the landlord') }}</h2>
            <strong>{{ $owner->name }}</strong>
            @if ($owner->address)<span>{{ $owner->address }}</span>@endif
            @if ($owner->contact)<span>{{ $owner->contact }}</span>@endif
            @if ($owner->email)<span>{{ $owner->email }}</span>@endif
        </div>
        <div>
            <h2>{{ __('To the tenant') }}</h2>
            <strong>{{ $name }}</strong>
            @if ($premises)<span>{{ $premises }}</span>@endif
            @if (!empty($tenant->property_address))<span>{{ $tenant->property_address }}</span>@endif
            @if (!empty($tenant->email))<span>{{ $tenant->email }}</span>@endif
        </div>
    </section>

    <h2 class="doc-notice-title">{{ $title }}</h2>

    <div class="doc-notice">
        <p>{{ __('Dear :name,', ['name' => $name]) }}</p>

        @switch($n->type)
            @case(N::ARREARS)
                <p>{{ __('This letter is about the rent and other charges under :lease for :premises.', ['lease' => $leaseRef, 'premises' => $premises ?: __('the premises you rent')]) }}</p>
                <p>{!! __('According to our records, :amount was due and has not been paid as at :date.', ['amount' => '<strong>' . e(cxMoney($n->amount_owed)) . '</strong>', 'date' => e($date->format('j F Y'))]) !!}</p>

                @if ($lines)
                    <table class="doc-table doc-table--compact">
                        <thead>
                            <tr><th>{{ __('Invoice') }}</th><th>{{ __('For') }}</th><th>{{ __('Was due') }}</th><th class="num">{{ __('Amount') }}</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($lines as $l)
                                <tr>
                                    <td>{{ $l['invoice_no'] }}</td>
                                    <td>{{ $l['period'] }}</td>
                                    <td>{{ \Carbon\Carbon::parse($l['due_date'])->format('d M Y') }}</td>
                                    <td class="num">{{ cxMoney($l['amount']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr><td colspan="3">{{ __('Total owed') }}</td><td class="num">{{ cxMoney($n->amount_owed) }}</td></tr>
                        </tfoot>
                    </table>
                @endif

                <p>{!! __('You are required to pay the full amount of :amount by :date. This gives you 20 business days from the date of this letter. Please use your invoice numbers as the payment reference. If you cannot pay in full, contact us before that date to agree in writing how it will be paid.', ['amount' => '<strong>' . e(cxMoney($n->amount_owed)) . '</strong>', 'date' => '<strong>' . e($remedyBy->format('j F Y')) . '</strong>']) !!}</p>
                <p>{{ __('If the full amount is not paid by that date, the Landlord may cancel your lease, as the "Breach of the lease" clause of your lease and section 14 of the Consumer Protection Act allow, and claim the amounts owed and any further loss.') }}</p>
                @if ($n->details)
                    <p class="doc-notice-extra">{{ $n->details }}</p>
                @endif
                <p>{{ __('This letter does not cancel your lease. Rent remains payable as it falls due, and payments are applied to the oldest amounts first. If you have already paid, please send us proof of payment and ignore this letter.') }}</p>
                @break

            @case(N::BREACH)
                <p>{{ __('This notice is about :lease for :premises. The Landlord has found that you are not complying with your lease, as follows:', ['lease' => $leaseRef, 'premises' => $premises ?: __('the premises you rent')]) }}</p>
                <blockquote class="doc-notice-quote">{{ $n->details }}</blockquote>
                <p>{!! __('You are required to put this right by :date, which gives you 20 business days from the date of this notice, and not to repeat it.', ['date' => '<strong>' . e($remedyBy->format('j F Y')) . '</strong>']) !!}</p>
                <p>{{ __('If it is not put right by that date, the Landlord may cancel your lease, as the "Breach of the lease" clause of your lease and section 14 of the Consumer Protection Act allow, and claim any loss caused. If you believe this notice is wrong, please reply in writing before that date.') }}</p>
                @break

            @case(N::CANCELLATION)
                @if ($previous)
                    <p>{!! __('On :date the Landlord gave you notice :ref (:title), asking you to :what by :by. That was not done.', [
                        'date' => e($prevDate->format('j F Y')),
                        'ref' => '<strong>' . e($previous->reference) . '</strong>',
                        'title' => e(N::title($previous->type)),
                        'what' => $previous->type === N::ARREARS ? e(__('pay :amount', ['amount' => cxMoney($previous->amount_owed)])) : e(__('put right a breach of your lease')),
                        'by' => e($prevRemedy ? $prevRemedy->format('j F Y') : '—'),
                    ]) !!}</p>
                @endif
                @if ($n->details)
                    <p>{{ $previous ? __('In addition:') : __('The Landlord is cancelling your lease for this reason:') }}</p>
                    <blockquote class="doc-notice-quote">{{ $n->details }}</blockquote>
                @endif
                <p>{!! __('The Landlord therefore cancels :lease for :premises with effect from the date of this notice. You are required to move out, remove all your belongings and hand back the premises and all keys, remotes and access cards by :date.', ['lease' => e($leaseRef), 'premises' => e($premises ?: __('the premises you rent')), 'date' => '<strong>' . e($vacateBy->format('j F Y')) . '</strong>']) !!}</p>
                @if ((float) $n->amount_owed > 0)
                    <p>{!! __('As at the date of this notice you owe :amount. You remain liable for this, and for an amount equal to the rent for every month or part of a month you stay on, until you hand back the premises.', ['amount' => '<strong>' . e(cxMoney($n->amount_owed)) . '</strong>']) !!}</p>
                @else
                    <p>{{ __('You remain liable for an amount equal to the rent for every month or part of a month you stay on, until you hand back the premises.') }}</p>
                @endif
                <p>{{ __('If you do not move out by that date, the Landlord will apply to court for an eviction order under the Prevention of Illegal Eviction from and Unlawful Occupation of Land Act, 1998. You can only be evicted with a court order: the Landlord will not change the locks, cut off the water or electricity, or remove your belongings. You may refer a dispute to the Rental Housing Tribunal of your province.') }}</p>
                <p>{{ __('We will arrange the joint outgoing inspection within 3 days before you move out. Any deposit is dealt with as your lease sets out.') }}</p>
                @break

            @case(N::NON_RENEWAL)
                <p>{!! __('The Landlord gives you notice that :lease for :premises will not be renewed and ends on :date.', ['lease' => e($leaseRef), 'premises' => e($premises ?: __('the premises you rent')), 'date' => '<strong>' . e($vacateBy->format('j F Y')) . '</strong>']) !!}
                    @if ($leaseEnd && !$leaseEnd->isSameDay($vacateBy) && $leaseEnd->lt($vacateBy))
                        {{ __('Your fixed term ended on :end and your lease has continued from month to month since then; this notice gives you at least one full calendar month\'s notice, as your lease requires.', ['end' => $leaseEnd->format('j F Y')]) }}
                    @endif
                </p>
                @if ($n->details)
                    <blockquote class="doc-notice-quote">{{ $n->details }}</blockquote>
                @endif
                <p>{{ __('Please move out, remove all your belongings and hand back the premises clean and in the same condition as when you moved in, apart from fair wear and tear, together with all keys, remotes and access cards, by that date. Rent remains payable up to then.') }}</p>
                <p>{{ __('We will contact you to arrange the joint outgoing inspection within 3 days before you move out. Any deposit and interest will be refunded, less any amounts your lease allows, within the times your lease sets out.') }}</p>
                @break
        @endswitch

        <p>{{ __('Notices under your lease may be delivered by hand, by email or through the Calyx tenant portal. This notice was made available to you in the portal on :date.', ['date' => \Carbon\Carbon::parse($n->created_at)->format('j F Y')]) }}</p>
        <p class="doc-notice-close">{{ __('Yours faithfully,') }}</p>
    </div>

    <section class="doc-sign doc-sign--notice" aria-label="{{ __('Signatures') }}">
        <div class="doc-sign__block">
            @include('common.documents.partials.signature', [
                'role' => __('Landlord or authorised agent'),
                'date' => $date,
            ])
        </div>
        <div class="doc-sign__block">
            <div class="doc-sig">
                <div class="doc-sig__mark"></div>
                <strong>{{ __('Received by the tenant') }}</strong>
                <span>{{ $name }}</span>
                <span>{{ __('Date') }} ______________</span>
            </div>
        </div>
    </section>
@endsection
