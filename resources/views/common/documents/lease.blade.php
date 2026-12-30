@extends('common.documents.layout')

@php
    $a = $agreement;
    $name = trim(($tenant->first_name ?? '') . ' ' . ($tenant->last_name ?? ''));
    $start = \Carbon\Carbon::parse($a->start_date);
    $end = \Carbon\Carbon::parse($a->end_date);
    $months = (int) round($start->floatDiffInMonths($end->copy()->addDay()));
    $premises = trim(($tenant->unit_name ? $tenant->unit_name . ', ' : '') . ($tenant->property_name ?? ''));
    $lateFee = (float) $a->late_fee > 0
        ? ((int) $a->late_fee_type === TYPE_PERCENTAGE ? __(':p% of the monthly rent', ['p' => rtrim(rtrim(number_format((float) $a->late_fee, 2), '0'), '.')]) : cxMoney($a->late_fee))
        : null;
    $ordinal = fn (int $d) => $d . (in_array($d % 100, [11, 12, 13]) ? 'th' : (['th', 'st', 'nd', 'rd'][$d % 10] ?? 'th'));
@endphp

@section('title', __('Lease agreement') . ' · ' . $name)
@section('heading', __('Lease agreement'))

@section('toolbar')
    @if ((int) auth()->user()->role !== USER_ROLE_TENANT)
        <form method="post" action="{{ route('owner.lease-agreement.email', $a->id) }}" style="display:inline;">
            @csrf
            <button type="submit" class="doc-tb-btn"><span class="iconify" data-icon="solar:letter-linear"></span>{{ __('Email tenant') }}</button>
        </form>
    @endif
@endsection

@section('meta')
    <dl class="doc-meta">
        <div><dt>{{ __('Reference') }}</dt><dd>{{ $a->reference }}</dd></div>
        <div><dt>{{ __('Term') }}</dt><dd>{{ $start->format('d M Y') }} – {{ $end->format('d M Y') }}</dd></div>
        <div><dt>{{ __('Monthly rent') }}</dt><dd>{{ cxMoney($a->rent) }}</dd></div>
    </dl>
@endsection

@section('body')
    <section class="doc-parties doc-parties--two">
        <div>
            <h2>{{ __('Landlord') }}</h2>
            <strong>{{ $owner->name }}</strong>
            @if ($owner->address)<span>{{ $owner->address }}</span>@endif
            @if ($owner->contact)<span>{{ $owner->contact }}</span>@endif
            @if ($owner->email)<span>{{ $owner->email }}</span>@endif
        </div>
        <div>
            <h2>{{ __('Tenant') }}</h2>
            <strong>{{ $name }}</strong>
            <span>{{ __('ID / passport no.') }} ______________________</span>
            @if (!empty($tenant->contact_number))<span>{{ $tenant->contact_number }}</span>@endif
            @if (!empty($tenant->email))<span>{{ $tenant->email }}</span>@endif
        </div>
    </section>

    <dl class="doc-kv doc-lease-key">
        <div><dt>{{ __('Premises') }}</dt><dd>{{ $premises ?: '—' }}@if (!empty($tenant->property_address))<br><span class="doc-lease-sub">{{ $tenant->property_address }}</span>@endif</dd></div>
        <div><dt>{{ __('Lease period') }}</dt><dd>{{ $start->format('j F Y') }} {{ __('to') }} {{ $end->format('j F Y') }} ({{ trans_choice('{1} 1 month|[2,*] :count months', $months, ['count' => $months]) }})</dd></div>
        <div><dt>{{ __('Monthly rent') }}</dt><dd>{{ cxMoney($a->rent) }}, {{ __('due on or before the :day of each month', ['day' => $ordinal((int) $a->due_day)]) }}</dd></div>
        <div><dt>{{ __('Deposit') }}</dt><dd>{{ (float) $a->deposit > 0 ? cxMoney($a->deposit) : __('No deposit') }}</dd></div>
        <div><dt>{{ __('Occupants') }}</dt><dd>{{ $a->occupants ?: $name }}</dd></div>
        <div><dt>{{ __('Late fee') }}</dt><dd>{{ $lateFee ?: __('None') }}</dd></div>
    </dl>

    <p class="doc-lease-intro">
        {{ __('This lease is made between :landlord ("the Landlord") and :tenant ("the Tenant"). The Landlord lets the premises described above to the Tenant, and the Tenant rents them, on the terms below. Where this lease says "the Tenant" and more than one person signs as tenant, it means each of them.', ['landlord' => $owner->name, 'tenant' => $name]) }}
    </p>

    <ol class="doc-lease">
        <li>
            <h3>{{ __('Lease period') }}</h3>
            <p>{{ __('This lease runs for a fixed term from :start to midnight on :end.', ['start' => $start->format('j F Y'), 'end' => $end->format('j F Y')]) }}</p>
            <p>{{ __('Between 40 and 80 business days before the lease ends, the Landlord will tell the Tenant in writing that it is ending and what changes, if any, would apply if it is renewed. If the Tenant stays on after the end date with the Landlord\'s agreement and no new lease is signed, the lease continues from month to month on the same terms, and either party may end it by giving one full calendar month\'s written notice.') }}</p>
        </li>
        <li>
            <h3>{{ __('Rent') }}</h3>
            <p>{{ __('The rent is :rent per month, paid in advance on or before the :day day of each month, without deduction. The Tenant pays by electronic transfer into the bank account the Landlord gives in writing, or in any other way the Landlord accepts, using the reference shown on the invoice. Rent is only paid once it has reached the Landlord\'s account.', ['rent' => cxMoney($a->rent), 'day' => $ordinal((int) $a->due_day)]) }}</p>
            @if ($lateFee)
                <p>{{ __('If the rent is not paid in full by the due date, the Landlord may charge a late fee of :fee for that month.', ['fee' => $lateFee]) }}</p>
            @endif
            <p>{{ __('The rent cannot be increased during the fixed term. Any increase on renewal must be given in writing at least one calendar month before it starts. The Landlord gives the Tenant a written receipt or statement for every payment; the Tenant can also see these in the Calyx tenant portal.') }}</p>
        </li>
        @if ((float) $a->deposit > 0)
        <li>
            <h3>{{ __('Deposit') }}</h3>
            <p>{{ __('Before moving in, the Tenant pays a deposit of :deposit. The Landlord keeps the deposit in an interest-bearing account, and the interest belongs to the Tenant. The Tenant may ask at any time for written proof of the interest earned.', ['deposit' => cxMoney($a->deposit)]) }}</p>
            <p>{{ __('When the lease ends, the Landlord may use the deposit and interest to pay rent or other amounts the Tenant still owes, and the reasonable cost of repairing damage to the premises beyond fair wear and tear. If nothing is owed, the deposit and interest are refunded in full within 7 days of the end of the lease. If amounts are deducted, the balance is refunded within 14 days of the Tenant handing back the premises, together with the receipts or quotes for the deductions. If the Landlord does not attend the outgoing inspection, the full deposit and interest are refunded within 14 days.') }}</p>
        </li>
        @endif
        <li>
            <h3>{{ __('Inspections') }}</h3>
            <p>{{ __('Before the Tenant moves in, the Landlord and the Tenant inspect the premises together and record any defects or damage in writing; that list forms part of this lease. Within 3 days before the Tenant moves out, they inspect the premises together again to agree on any damage caused during the lease.') }}</p>
        </li>
        <li>
            <h3>{{ __('Who may live there and how the premises are used') }}</h3>
            <p>{{ __('The premises may be lived in only by: :occupants. Nobody else may live there without the Landlord\'s written consent, which will not be unreasonably withheld. The premises are for living in only, not for running a business, and nothing illegal may be done there.', ['occupants' => $a->occupants ?: $name]) }}</p>
            <p>{{ __('The Tenant may not sublet the premises, give up this lease to someone else, or let anyone else use the premises without the Landlord\'s written consent.') }}</p>
        </li>
        <li>
            <h3>{{ __('Utilities and municipal charges') }}</h3>
            <p>
                @if ($a->utilities)
                    {{ __('The Tenant pays for: :utilities.', ['utilities' => rtrim($a->utilities, '.')]) }}
                @else
                    {{ __('The Tenant pays for the electricity and water used in the premises.') }}
                @endif
                {{ __('The Landlord pays the municipal rates and taxes and any levies on the property.') }}
            </p>
        </li>
        <li>
            <h3>{{ __('Repairs and looking after the premises') }}</h3>
            <p>{{ __('The Tenant keeps the premises, fittings and appliances clean and in good order, and reports any defect or repair needed promptly, through a maintenance request in the Calyx tenant portal or in writing to the Landlord.') }}</p>
            <p>{{ __('The Landlord keeps the premises fit to live in and repairs the structure, roof, plumbing, electrical installation and anything worn out through fair wear and tear. The Tenant pays for repairing damage caused by the Tenant, the occupants or their visitors. If the Tenant does not repair such damage after being asked in writing, the Landlord may do so and charge the reasonable cost to the Tenant\'s account.') }}</p>
        </li>
        <li>
            <h3>{{ __('Changes to the premises and pets') }}</h3>
            <p>{{ __('The Tenant may not paint, make holes in walls, change locks or make any other change to the premises without the Landlord\'s written consent. No pets may be kept without the Landlord\'s written consent, which will not be unreasonably withheld. Assistance animals are not pets.') }}</p>
        </li>
        <li>
            <h3>{{ __('Landlord\'s access') }}</h3>
            <p>{{ __('The Landlord, or someone the Landlord sends, may enter the premises at reasonable times to inspect them, do repairs, or show them to prospective tenants or buyers, after giving the Tenant at least 24 hours\' notice. In an emergency the Landlord may enter without notice.') }}</p>
        </li>
        <li>
            <h3>{{ __('Rules and behaviour') }}</h3>
            <p>{{ __('The Tenant, the occupants and their visitors must follow the house rules of the property and any body corporate rules, and must not cause a nuisance or disturb neighbours.') }}</p>
        </li>
        <li>
            <h3>{{ __('Belongings and insurance') }}</h3>
            <p>{{ __('The Tenant\'s belongings are kept at the premises at the Tenant\'s own risk. The Landlord insures the building; the Tenant is responsible for insuring their own belongings.') }}</p>
        </li>
        <li>
            <h3>{{ __('If the premises are damaged') }}</h3>
            <p>{{ __('If the premises are damaged by fire or another event not caused by the Tenant, the occupants or their visitors, and part of them cannot be lived in, the rent is reduced in proportion until they are repaired. If they cannot be lived in at all, either party may cancel this lease in writing and rent is paid only up to the date of the damage.') }}</p>
        </li>
        <li>
            <h3>{{ __('Breach of the lease') }}</h3>
            <p>{{ __('If either party breaks a term of this lease, including by not paying rent on time, the other party may give written notice asking for it to be put right within 20 business days. If it is not put right in that time, the party who gave notice may cancel the lease and claim any loss caused.') }}</p>
            <p>{{ __('The Landlord will not cut off the water or electricity, change the locks or remove the Tenant\'s belongings to force the Tenant to leave. A tenant can only be evicted with a court order.') }}</p>
        </li>
        <li>
            <h3>{{ __('Ending the lease early') }}</h3>
            <p>{{ __('The Tenant may cancel this lease before it ends by giving the Landlord 20 business days\' written notice. The Landlord may then charge a reasonable cancellation fee, taking into account how much of the lease is left, the Landlord\'s costs and whether the premises can be let again quickly. The Tenant remains liable for rent and other amounts owed up to the date the lease ends.') }}</p>
        </li>
        <li>
            <h3>{{ __('Moving out') }}</h3>
            <p>{{ __('When the lease ends, the Tenant hands back the premises clean and in the same condition as when they moved in, apart from fair wear and tear, removes all their belongings and returns all keys, remotes and access cards.') }}</p>
        </li>
        <li>
            <h3>{{ __('Notices and personal information') }}</h3>
            <p>{{ __('Notices under this lease must be in writing and may be delivered by hand, by email to the addresses above, or through the Calyx portal. The Tenant\'s address for legal notices is the premises; the Landlord\'s is the address shown above.') }}</p>
            <p>{{ __('The Landlord keeps the Tenant\'s personal information in the Calyx system only to manage this lease, collect rent and handle maintenance, and protects it as required by the Protection of Personal Information Act.') }}</p>
        </li>
        <li>
            <h3>{{ __('General') }}</h3>
            <p>{{ __('This lease is the whole agreement between the parties. Any change must be in writing and signed by both. If more than one person signs as tenant, each of them is responsible for the full rent and all the Tenant\'s obligations. This lease is governed by the law of South Africa, including the Rental Housing Act, 1999 and the Consumer Protection Act, 2008. Either party may refer a dispute to the Rental Housing Tribunal of the province.') }}</p>
        </li>
        @if ($a->extra_terms)
            <li>
                <h3>{{ __('Additional terms agreed for this lease') }}</h3>
                <p class="doc-lease-extra">{{ $a->extra_terms }}</p>
            </li>
        @endif
    </ol>

    <p class="doc-lease-intro doc-lease-close">{{ __('This lease comes into effect once signed by both parties.') }}</p>

    <section class="doc-sign" aria-label="{{ __('Signatures') }}">
        <div class="doc-sign__block">
            @include('common.documents.partials.signature', [
                'role' => __('Landlord or authorised agent'),
                'date' => \Carbon\Carbon::parse($a->created_at),
            ])
            <div class="doc-sign__line doc-sign__line--witness"></div>
            <span>{{ __('Witness') }}</span>
        </div>
        <div class="doc-sign__block">
            <div class="doc-sig">
                <div class="doc-sig__mark"></div>
                <strong>{{ __('Tenant') }}</strong>
                <span>{{ $name }}</span>
                <span>{{ __('Signed at') }} ____________________ {{ __('on') }} ______________</span>
            </div>
            <div class="doc-sign__line doc-sign__line--witness"></div>
            <span>{{ __('Witness') }}</span>
        </div>
    </section>
@endsection
