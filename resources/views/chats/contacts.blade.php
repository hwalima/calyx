@forelse ($contacts as $c)
    <button type="button" role="listitem"
        class="cx-chat__item{{ $c->id === $activeId ? ' is-active' : '' }}{{ $c->unread ? ' has-unread' : '' }}"
        data-id="{{ $c->id }}" data-name="{{ $c->name }}" data-initials="{{ $c->initials }}" data-colour="{{ $c->colour }}"
        data-image="{{ $c->image }}" data-subtitle="{{ $c->subtitle }}" data-presence="{{ $c->presence }}"
        data-profile="{{ $c->profile }}" data-search="{{ mb_strtolower($c->name . ' ' . $c->subtitle) }}">
        <span class="cx-cav" style="--av: {{ $c->colour }}">
            @if ($c->image)
                <img src="{{ $c->image }}" alt="" loading="lazy">
            @else
                {{ $c->initials }}
            @endif
            @if ($c->presence === __('online'))
                <i class="cx-cav__dot" title="{{ __('online') }}"></i>
            @endif
        </span>
        <span class="cx-chat__item-body">
            <span class="cx-chat__item-row">
                <span class="cx-chat__item-name">{{ $c->name }}</span>
                <span class="cx-chat__item-time">{{ $c->time }}</span>
            </span>
            <span class="cx-chat__item-row">
                <span class="cx-chat__item-preview">
                    @if ($c->preview !== '')
                        @if ($c->from_me)
                            <svg class="cx-ticks{{ $c->last_seen_by_them ? ' is-seen' : '' }}" viewBox="0 0 18 12" aria-hidden="true"><path class="t1" d="M1 6.5l3.2 3.2L11 2.5"/><path class="t2" d="M6.6 9.7L7.2 10.3 14 3"/></svg>
                        @endif
                        {{ $c->preview }}
                    @else
                        <em>{{ $c->subtitle ?: __('Say hello') }}</em>
                    @endif
                </span>
                @if ($c->unread)
                    <span class="cx-chat__count" aria-label="{{ __(':n unread', ['n' => $c->unread]) }}">{{ $c->unread > 99 ? '99+' : $c->unread }}</span>
                @endif
            </span>
        </span>
    </button>
@empty
    <div class="cx-chat__none">
        <span class="iconify" data-icon="solar:users-group-rounded-bold-duotone"></span>
        @if (auth()->user()->role == USER_ROLE_TENANT)
            <p>{{ __('Your landlord will appear here once your lease is set up.') }}</p>
        @else
            <p>{{ __('Your tenants will appear here once you add them.') }}</p>
        @endif
    </div>
@endforelse
