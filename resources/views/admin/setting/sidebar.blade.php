<div class="col-md-12 col-lg-4 col-xxl-3">
    <div class="account-settings-leftside bg-white theme-border radius-4 p-20 mb-25">
        <div class="tenants-details-leftsidebar-wrap d-flex">
            <ul class="account-settings-menu list-group flex-row flex-lg-column flex-wrap flex-lg-nowrap">
                <li>
                    <a href="{{ route('admin.setting.general-setting') }}"
                        class="account-settings-menu-item {{ @$subGeneralSettingActiveClass }}">
                        <span class="iconify" data-icon="solar:settings-linear"></span>{{ __('Basic Setting') }}
                    </a>
                </li>
                <li>
                    <a href="{{ route('admin.setting.color-setting') }}"
                        class="account-settings-menu-item {{ @$subColorSettingActiveClass }}">
                        <span class="iconify"
                            data-icon="solar:pallete-2-linear"></span>{{ __('Color Setting') }}
                    </a>
                </li>
                <li>
                    <a href="{{ route('admin.setting.ai.setting') }}"
                        class="account-settings-menu-item {{ @$subAiSettingActiveClass }}">
                        <span class="iconify" data-icon="solar:magic-stick-3-linear"></span>{{ __('AI Setting') }}
                    </a>
                </li>
                <li>
                    <a href="{{ route('admin.language.index') }}"
                        class="account-settings-menu-item {{ @$subLanguageActiveClass }}">
                        <span class="iconify" data-icon="solar:global-linear"></span>{{ __('Language') }}
                    </a>
                </li>
                <li>
                    <a href="{{ route('admin.setting.currency.index') }}"
                        class="account-settings-menu-item {{ @$subCurrencyActiveClass }}">
                        <span class="iconify" data-icon="solar:dollar-linear"></span>{{ __('Currency') }}
                    </a>
                </li>
                @if (isAddonInstalled('PROTYSAAS') > 1)
                    <li>
                        <a href="{{ route('admin.setting.gateway.index') }}"
                            class="account-settings-menu-item {{ @$subGatewaySettingActiveClass }}">
                            <span class="iconify"
                                data-icon="solar:card-linear"></span>{{ __('Payment Gateway') }}
                        </a>
                    </li>
                    <li>
                        <a href="{{ route('admin.setting.frontend.setting') }}"
                            class="account-settings-menu-item {{ @$subFrontendSettingActiveClass }}">
                            <span class="iconify"
                                data-icon="solar:laptop-linear"></span>{{ __('Frontend Setting') }}
                        </a>
                    </li>
                @endif
                <li>
                    <a href="{{ route('admin.setting.smtp.setting') }}"
                        class="account-settings-menu-item {{ @$subSmtpSettingActiveClass }}">
                        <span class="iconify" data-icon="solar:danger-circle-linear"></span>{{ __('SMTP Setting') }}
                    </a>
                </li>
                <li>
                    <a href="{{ route('admin.setting.recaptcha.setting') }}"
                        class="account-settings-menu-item {{ @$subRecaptchaSettingActiveClass }}">
                        <span class="iconify" data-icon="logos:recaptcha"></span>{{ __('reCaptcha Setting') }}
                    </a>
                </li>
                @if (isAddonInstalled('PROTYSMS', 0) > 0)
                    <li>
                        <a href="{{ route('admin.setting.sms.setting') }}"
                            class="account-settings-menu-item {{ @$subSmsSettingActiveClass }}">
                            <span class="iconify"
                                data-icon="solar:global-linear"></span>{{ __('Sms Setting') }}
                        </a>
                    </li>
                    <li>
                        <a href="{{ route('admin.setting.reminder.setting') }}"
                            class="account-settings-menu-item {{ @$subReminderSettingActiveClass }}">
                            <span class="iconify" data-icon="solar:alarm-linear"></span>{{ __('Reminder Setting') }}
                        </a>
                    </li>
                @endif
                @if (isAddonInstalled('PROTYAGREEMENT', 0) > 0)
                    <li>
                        <a href="{{ route('admin.setting.agreement.setting') }}"
                            class="account-settings-menu-item {{ @$subAgreementSettingActiveClass }}">
                            <span class="iconify"
                                data-icon="solar:hand-shake-linear"></span>{{ __('Agreement Setting') }}
                        </a>
                    </li>
                @endif
                @if (isAddonInstalled('PROTYTENANCY', 0) > 0)
                    <li>
                        <a href="{{ route('admin.setting.tenancy.setting') }}"
                            class="account-settings-menu-item {{ @$subTenancySettingActiveClass }}">
                            <span class="iconify"
                                data-icon="solar:key-linear"></span>{{ __('Tenancy Setting') }}
                        </a>
                    </li>
                @endif
                @if (isAddonInstalled('PROTYLISTING', 0) > 0)
                    <li>
                        <a href="{{ route('admin.setting.listing.setting') }}"
                            class="account-settings-menu-item {{ @$subListingSettingActiveClass }}">
                            <span class="iconify" data-icon="solar:chat-round-line-linear"></span>{{ __('Listing Setting') }}
                        </a>
                    </li>
                    <li>
                        <a href="{{ route('admin.setting.map-box.setting') }}"
                            class="account-settings-menu-item {{ @$subMapBoxSettingActiveClass }}">
                            <span class="iconify" data-icon="solar:map-linear"></span>{{ __('Mapbox Setting') }}
                        </a>
                    </li>
                @endif
                <li>
                    <a href="{{ route('admin.setting.cron.setting') }}"
                        class="account-settings-menu-item {{ @$subCronSettingActiveClass }}">
                        <span class="iconify" data-icon="solar:layers-linear"></span>{{ __('Cron Setting') }}
                    </a>
                </li>
                @if (isAddonInstalled('PROTYSAAS') > 1)
                    <li class="mt-25">
                        <b>{{ __('Landing Page Setting') }}</b>
                    </li>
                    <li>
                        <a href="{{ route('admin.home-setting.section') }}"
                            class="account-settings-menu-item {{ @$subHomeSectionSettingActiveClass }}">
                            <span class="iconify" data-icon="solar:settings-linear"></span>{{ __('Section Show/Hide') }}
                        </a>
                    </li>
                    <li>
                        <a href="{{ route('admin.feature.index') }}"
                            class="account-settings-menu-item {{ @$subFeatureActiveClass }}">
                            <span class="iconify" data-icon="solar:settings-linear"></span>{{ __('Amazing Features') }}
                        </a>
                    </li>

                    <li>
                        <a href="{{ route('admin.how-it-work.index') }}"
                            class="account-settings-menu-item {{ @$subHowItWorkActiveClass }}">
                            <span class="iconify" data-icon="solar:settings-linear"></span>{{ __('How It Work') }}
                        </a>
                    </li>
                    <li>
                        <a href="{{ route('admin.core-page.index') }}"
                            class="account-settings-menu-item {{ @$subCorePageActiveClass }}">
                            <span class="iconify" data-icon="solar:settings-linear"></span>{{ __('Advance Feature') }}
                        </a>
                    </li>
                    <li>
                        <a href="{{ route('admin.testimonials.index') }}"
                            class="account-settings-menu-item {{ @$subTestimonialsActiveClass }}">
                            <span class="iconify" data-icon="solar:settings-linear"></span>{{ __('Testimonials') }}
                        </a>
                    </li>
                    <li>
                        <a href="{{ route('admin.faq.index') }}"
                            class="account-settings-menu-item {{ @$subFaqActiveClass }}">
                            <span class="iconify" data-icon="solar:settings-linear"></span>{{ __('Faq') }}
                        </a>
                    </li>
                    <li>
                        <a href="{{ route('admin.blogs.categories.index') }}"
                           class="account-settings-menu-item {{ @$subBlogCategoryActiveClass }}">
                            <span class="iconify" data-icon="solar:settings-linear"></span>{{ __('Blog Category') }}
                        </a>
                    </li>
                    <li>
                        <a href="{{ route('admin.blogs.index') }}"
                           class="account-settings-menu-item {{ @$subBlogActiveClass }}">
                            <span class="iconify" data-icon="solar:settings-linear"></span>{{ __('Blog') }}
                        </a>
                    </li>
                @endif
            </ul>
        </div>
    </div>
</div>
