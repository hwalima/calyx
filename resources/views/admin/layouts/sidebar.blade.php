<div class="vertical-menu">
    <div data-simplebar class="h-100">
        <div id="sidebar-menu">
            <ul class="metismenu list-unstyled" id="side-menu">
                <li>
                    <a href="{{ route('admin.dashboard') }}">
                        <i class="cx-nav-ic"><span class="iconify" data-icon="solar:widget-5-bold-duotone"></span></i>
                        <span>{{ __('Dashboard') }}</span>
                    </a>
                </li>
                <li>
                    <a href="{{ route('admin.ai.index') }}">
                        <i class="cx-nav-ic"><span class="iconify" data-icon="solar:magic-stick-3-bold-duotone"></span></i>
                        <span>{{ __('AI Insights') }}</span>
                        <span class="cx-nav-badge">{{ __('New') }}</span>
                    </a>
                </li>
                @if (isAddonInstalled('PROTYSAAS') > 3)
                    <li>
                        <a href="{{ route('admin.packages.index') }}">
                            <i class="cx-nav-ic"><span class="iconify" data-icon="solar:box-bold-duotone"></span></i>
                            <span>{{ __('Packages') }}</span>
                        </a>
                    </li>
                    <li>
                        <a href="{{ route('admin.subscriptions.orders') }}">
                            <i class="cx-nav-ic"><span class="iconify" data-icon="solar:bill-list-bold-duotone"></span></i>
                            <span>{{ __('All Orders') }}</span>
                        </a>
                    </li>
                    <li>
                        <a href="{{ route('admin.packages.owner') }}">
                            <i class="cx-nav-ic"><span class="iconify" data-icon="solar:case-round-bold-duotone"></span></i>
                            <span>{{ __('Owner Packages') }}</span>
                        </a>
                    </li>
                    <li>
                        <a href="{{ route('admin.message.index') }}">
                            <i class="cx-nav-ic"><span class="iconify" data-icon="solar:chat-round-dots-bold-duotone"></span></i>
                            <span>{{ __('Message') }}</span>
                        </a>
                    </li>
                    <li>
                        <a href="javascript: void(0);" class="has-arrow">
                            <i class="cx-nav-ic"><span class="iconify" data-icon="solar:shield-keyhole-bold-duotone"></span></i>
                            <span>{{ __('Manage Policy') }}</span>
                        </a>
                        <ul class="sub-menu" aria-expanded="false">
                            <li>
                                <a
                                    href="{{ route('admin.setting.terms-conditions') }}">{{ __('Terms & Conditions') }}</a>
                            </li>
                            <li>
                                <a href="{{ route('admin.setting.privacy-policy') }}">{{ __('Privacy Policy') }}</a>
                            </li>
                            <li>
                                <a href="{{ route('admin.setting.cookie-policy') }}">{{ __('Cookie Policy') }}</a>
                            </li>
                        </ul>
                    </li>
                @endif
                <li>
                    <a href="{{ route('admin.owner.index') }}">
                        <i class="cx-nav-ic"><span class="iconify" data-icon="solar:users-group-rounded-bold-duotone"></span></i>
                        <span>{{ __('Owner') }}</span>
                    </a>
                </li>
                <li>
                    <a href="{{ route('admin.setting.general-setting') }}">
                        <i class="cx-nav-ic"><span class="iconify" data-icon="solar:settings-bold-duotone"></span></i>
                        <span>{{ __('Settings') }}</span>
                    </a>
                </li>
                <li>
                    <a href="javascript: void(0);" class="has-arrow">
                        <i class="cx-nav-ic"><span class="iconify" data-icon="solar:user-circle-bold-duotone"></span></i>
                        <span>{{ __('Profile') }}</span>
                    </a>
                    <ul class="sub-menu {{ @$navProfileMMShowClass }}" aria-expanded="false">
                        <li class="{{ @$subNavProfileMMActiveClass }}"><a class="{{ @$subNavProfileActiveClass }}"
                                href="{{ route('profile') }}">{{ __('My Profile') }}</a></li>
                        <li><a href="{{ route('change-password') }}">{{ __('Change Password') }}</a></li>
                    </ul>
                </li>
                <li class="{{ @$subNavVersionUpdateActiveClass }}">
                    <a href="{{ route('admin.file-version-update') }}"
                        class="{{ @$subNavVersionUpdateActiveClass ? 'active' : '' }}">
                        <i class="cx-nav-ic"><span class="iconify" data-icon="solar:refresh-bold-duotone"></span></i>
                        <span>{{ __('Version Update') }}</span>
                    </a>
                </li>
                <li class="cx-side-version">{{ __('Version') }} {{ getOption('current_version', 'v1.0') }}</li>
            </ul>
        </div>
    </div>
    @include('common.layouts.sidebar-user')
</div>
