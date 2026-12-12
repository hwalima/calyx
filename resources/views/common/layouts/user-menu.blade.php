{{-- Header profile menu, shared by every portal. --}}
@php
    $cxUser = auth()->user();
    $cxRole = [
        USER_ROLE_OWNER => __('Owner'),
        USER_ROLE_TENANT => __('Tenant'),
        USER_ROLE_MAINTAINER => __('Maintainer'),
        USER_ROLE_ADMIN => __('Administrator'),
        USER_ROLE_TEAM_MEMBER => __('Team member'),
    ][$cxUser->role ?? 0] ?? '';
    $cxSettingsUrl = match ((int) ($cxUser->role ?? 0)) {
        USER_ROLE_ADMIN => route('admin.setting.general-setting'),
        USER_ROLE_OWNER => route('owner.setting.general-setting'),
        default => null,
    };
    $cxMenuEnd = (selectedLanguage()->rtl ?? 0) == 1 ? 'dropdown-menu-start' : 'dropdown-menu-end';
@endphp
@if ($cxUser)
    <div class="dropdown d-inline-block user-dropdown cx-user">
        <button type="button" class="header-item cx-user__btn" id="page-header-user-dropdown"
            data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
            @include('common.layouts.avatar', ['user' => $cxUser, 'class' => 'cx-avatar--sm'])
            <span class="cx-user__who d-none d-xl-flex">
                <strong>{{ $cxUser->name }}</strong>
                <span>{{ $cxRole }}</span>
            </span>
            <span class="iconify cx-user__chev" data-icon="solar:alt-arrow-down-linear"></span>
        </button>
        <div class="dropdown-menu {{ $cxMenuEnd }} cx-menu cx-user__menu" aria-labelledby="page-header-user-dropdown">
            <div class="cx-user__card">
                @include('common.layouts.avatar', ['user' => $cxUser, 'class' => 'cx-avatar--lg'])
                <div class="cx-user__card-meta">
                    <strong>{{ $cxUser->name }}</strong>
                    <span class="cx-user__email">{{ $cxUser->email }}</span>
                    @if ($cxRole)
                        <span class="cx-user__role">{{ $cxRole }}</span>
                    @endif
                </div>
            </div>
            <a class="cx-menu__item" href="{{ route('profile') }}">
                <span class="iconify" data-icon="solar:user-circle-linear"></span>{{ __('My profile') }}
            </a>
            <a class="cx-menu__item" href="{{ route('change-password') }}">
                <span class="iconify" data-icon="solar:lock-password-linear"></span>{{ __('Change password') }}
            </a>
            @if ($cxSettingsUrl)
                <a class="cx-menu__item" href="{{ $cxSettingsUrl }}">
                    <span class="iconify" data-icon="solar:settings-linear"></span>{{ __('Settings') }}
                </a>
            @endif
            <div class="cx-menu__sep"></div>
            <a class="cx-menu__item cx-menu__item--danger" href="{{ route('logout') }}">
                <span class="iconify" data-icon="solar:logout-2-linear"></span>{{ __('Log out') }}
            </a>
        </div>
    </div>
@endif
