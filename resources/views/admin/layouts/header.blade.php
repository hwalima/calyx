<header id="page-topbar">
    @if (env('LOGIN_HELP') == 'active')
        <div class="p-1 text-center" id="notice" role="alert" style="background-color: #f8d7da;color: #842029;">
            <p>
                This Panel Page is only available for the <strong><a href="{{LINK_SAAS_ADDON}}" target="_blank">SAAS Addon</a></strong>. To access this,
                you need to purchase the <strong><a href="{{LINK_SAAS_ADDON}}" target="_blank">SAAS Addon</a></strong>.
                Please note that the Addon will not work without the <strong><a href="{{LINK_MAIN_SCRIPT}}" target="_blank">Main Script</a></strong>.
                <button type="button" id="topBannerClose" class="close float-end" data-dismiss="alert" aria-label="Close"><span
                        aria-hidden="true">&times;</span></button>
            </p>
        </div>
    @endif
    <div class="navbar-header">
        <div class="d-flex align-items-center">
            <div class="navbar-brand-box">
                <a href="{{ route('admin.dashboard') }}" class="logo logo-light">
                    <span class="logo-sm">
                        <img src="{{ getSettingImage('app_logo') }}" alt="logo-sm-light">
                    </span>
                    <span class="logo-lg">
                        <img src="{{ getSettingImage('app_logo') }}" alt="logo-light">
                    </span>
                </a>
            </div>
            <button type="button" class="btn-sm px-3 font-24 header-item" id="vertical-menu-btn">
                <i class="iconify" data-icon="solar:hamburger-menu-linear"></i>
            </button>
        </div>
        <div class="d-flex">
            @include('common.layouts.portal-switch')
            @include('common.layouts.theme-toggle')
            @include('common.layouts.language-switch')

            <div class="dropdown d-inline-block">
                <button type="button" class="header-item noti-icon" id="page-header-notifications-dropdown"
                    data-bs-toggle="dropdown" aria-expanded="false">
                    <i class="iconify" data-icon="solar:bell-bing-bold-duotone"></i>
                    <span class="noti-dot pulse"></span>
                </button>
                <div class="dropdown-menu dropdown-menu-lg {{ selectedLanguage()->rtl == 1 ? 'dropdown-menu-start' : 'dropdown-menu-end' }} p-0"
                    aria-labelledby="page-header-notifications-dropdown">
                    <div class="p-3">
                        <div class="row align-items-center">
                            <div class="col">
                                <h5 class="m-0 text-start">{{ __('Notifications') }}</h5>
                            </div>
                            <div class="col-auto">
                            </div>
                        </div>
                    </div>
                    <div data-simplebar>
                        @foreach (getNotificationLimit(auth()->id()) as $notification)
                            <a href="{{ route('notification.status', $notification->id) }}" class="notification-item">
                                <div class="d-flex">
                                    <img src="{{ getFileUrl($notification->folder_name, $notification->file_name) }}"
                                        class="me-3 rounded-circle avatar-xs" alt="user-pic">

                                    <div class="flex-1">
                                        <h6 class="mb-1">{{ $notification->first_name }}</h6>
                                        <div class="">
                                            <p class="mb-1">{{ $notification->title }}</p>
                                            <p class="mb-0 font-12"><i class="iconify" data-icon="solar:clock-circle-linear"></i>
                                                {{ $notification->created_at->diffForHumans() }}
                                            </p>
                                        </div>
                                    </div>
                                </div>
                            </a>
                        @endforeach
                    </div>
                    <div class="p-2 border-top">
                        <div class="d-grid">
                            <a class="btn-sm theme-link font-size-14 d-flex align-items-center justify-content-center"
                                href="{{ route('admin.notification') }}">
                                {{ __('See All') }}
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            @include('common.layouts.user-menu')
        </div>
    </div>
</header>
