<div class="vertical-menu">
    <div data-simplebar class="h-100">
        <div id="sidebar-menu">
            <ul class="metismenu list-unstyled" id="side-menu">

                <li>
                    <a href="{{ route('maintainer.dashboard') }}">
                        <i class="cx-nav-ic"><span class="iconify" data-icon="solar:widget-5-bold-duotone"></span></i>
                        <span>{{ __('Dashboard') }}</span>
                    </a>
                </li>

                <li>
                    <a href="{{ route('maintainer.ticket.index') }}">
                        <i class="cx-nav-ic"><span class="iconify" data-icon="solar:ticket-bold-duotone"></span></i>
                        <span>{{ __('Tickets') }}</span>
                    </a>
                </li>

                <li>
                    <a href="{{ route('maintainer.information.index') }}">
                        <i class="cx-nav-ic"><span class="iconify" data-icon="solar:notebook-bookmark-bold-duotone"></span></i>
                        <span>{{ __('Information') }}</span>
                    </a>
                </li>

                <li>
                    <a href="{{ route('maintainer.maintenance-request.index') }}">
                        <i class="cx-nav-ic"><span class="iconify" data-icon="solar:wrench-bold-duotone"></span></i>
                        <span>{{ __('Maintenance Request') }}</span>
                    </a>
                </li>

                <li>
                    <a href="javascript: void(0);" class="has-arrow">
                        <i class="cx-nav-ic"><span class="iconify" data-icon="solar:user-circle-bold-duotone"></span></i>
                        <span>{{ __('Profile') }}</span>
                    </a>
                    <ul class="sub-menu" aria-expanded="false">
                        <li><a href="{{ route('profile') }}">{{ __('My Profile') }}</a></li>
                        <li><a href="{{ route('change-password') }}">{{ __('Change Password') }}</a></li>
                    </ul>
                </li>

            </ul>
        </div>
    </div>
    @include('common.layouts.sidebar-user')
</div>
