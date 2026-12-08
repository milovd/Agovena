@php
    $cfg = $themeConfig ?? app(\App\Agovena\Theme\ThemeManager::class)->config();
    $tagline = $cfg->footerTagline();
    $brandingLogoUrl = $brandingLogoUrl ?? app(\App\Agovena\Theme\StorefrontBrand::class)->logoUrl();
    $storeName = $siteName ?? __('storefront.shop');
    $categoriesOn = $cfg->bool('header.show_discovery_bar', true);
    $showAccount = $cfg->bool('header.show_account', true);
    $footerNav = collect($themeFooterNav ?? [])->filter(fn ($item) => ! empty($item['url']))->values();
    $legalNav = collect($themeLegalNav ?? [])->filter(fn ($item) => ! empty($item['url']))->values();

    // Business details come from the store and invoice settings; only configured values are shown.
    $storeSettings = app(\App\Agovena\Settings\SettingsRepository::class);
    $sellerName = trim((string) $storeSettings->get('store', 'seller_name', ''));
    $sellerAddress = array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $storeSettings->get('store', 'seller_address', '')) ?: [])));
    $sellerVat = trim((string) $storeSettings->get('store', 'seller_vat_number', ''));
    $sellerCompany = trim((string) $storeSettings->get('store', 'seller_company_number', ''));
    $contactDesign = app(\App\Agovena\Invoices\InvoiceDesignRepository::class)->current();
    $contactEmail = $contactDesign->contactEmail;
    $contactPhone = $contactDesign->contactPhone;
    $hasContact = $sellerName !== '' || $sellerAddress !== [] || $sellerVat !== '' || $sellerCompany !== '' || $contactEmail || $contactPhone;
@endphp

<footer class="store-footer" role="contentinfo">
    <div class="store-footer__inner">
        <div class="store-footer__brand">
            <a class="store-footer__brand-link" href="{{ route('storefront.home') }}">
                <img class="store-footer__logo" src="{{ $brandingLogoUrl }}" alt="" width="40" height="40" loading="lazy" decoding="async">
                <span class="store-footer__name">{{ $storeName }}</span>
            </a>
            @if ($tagline !== '')
                <p class="store-footer__tagline" @previewText('footerTagline', 240)>{{ $tagline }}</p>
            @endif
            @if ($hasContact)
                <address class="store-footer__contact" aria-label="{{ __('storefront.footer.contact') }}">
                    @if ($sellerName !== '')
                        <span class="store-footer__contact-name">{{ $sellerName }}</span>
                    @endif
                    @foreach ($sellerAddress as $line)
                        <span>{{ $line }}</span>
                    @endforeach
                    @if ($contactEmail)
                        <a href="mailto:{{ $contactEmail }}">{{ $contactEmail }}</a>
                    @endif
                    @if ($contactPhone)
                        <a href="tel:{{ preg_replace('/[^0-9+]/', '', $contactPhone) }}">{{ $contactPhone }}</a>
                    @endif
                    @if ($sellerVat !== '' || $sellerCompany !== '')
                        <span class="store-footer__contact-meta">
                            @if ($sellerVat !== ''){{ __('storefront.footer.vat', ['number' => $sellerVat]) }}@endif
                            @if ($sellerVat !== '' && $sellerCompany !== '') <span aria-hidden="true">·</span> @endif
                            @if ($sellerCompany !== ''){{ __('storefront.footer.company_number', ['number' => $sellerCompany]) }}@endif
                        </span>
                    @endif
                </address>
            @endif
        </div>

        <nav class="store-footer__col" aria-labelledby="store-footer-shop-heading">
            <p id="store-footer-shop-heading" class="store-footer__heading" @previewKey('storefront.footer.shop')>{{ __('storefront.footer.shop') }}</p>
            <ul class="store-footer__list" role="list">
                <li><a href="{{ route('storefront.home') }}#catalog" @previewKey('storefront.nav.shop_products')>{{ __('storefront.nav.shop_products') }}</a></li>
                @if ($categoriesOn)
                    <li><a href="{{ route('storefront.categories') }}" @previewKey('storefront.nav.categories')>{{ __('storefront.nav.categories') }}</a></li>
                @endif
                @foreach ($footerNav as $item)
                    @continue(in_array(mb_strtolower((string) $item['label']), ['cart', 'winkelwagen', 'categories', 'categorieën', 'shop', 'products', 'producten'], true))
                    <li><a href="{{ $item['url'] }}" data-ag-content @previewMenu($item['id'] ?? null)>{{ $item['label'] }}</a></li>
                @endforeach
            </ul>
        </nav>

        @if ($showAccount)
            <nav class="store-footer__col" aria-labelledby="store-footer-account-heading">
                <p id="store-footer-account-heading" class="store-footer__heading" @previewKey('storefront.footer.account')>{{ __('storefront.footer.account') }}</p>
                <ul class="store-footer__list" role="list">
                    @auth
                        <li><a href="{{ route('customer.account') }}" @previewKey('storefront.nav.dashboard')>{{ __('storefront.nav.dashboard') }}</a></li>
                        <li><a href="{{ route('customer.orders.index') }}" @previewKey('storefront.nav.orders')>{{ __('storefront.nav.orders') }}</a></li>
                        @if (Route::has('customer.tickets.index'))
                            <li><a href="{{ route('customer.tickets.index') }}" @previewKey('storefront.footer.support')>{{ __('storefront.footer.support') }}</a></li>
                        @endif
                    @else
                        <li><a href="{{ route('login') }}" @previewKey('storefront.nav.login')>{{ __('storefront.nav.login') }}</a></li>
                        <li><a href="{{ route('register') }}" @previewKey('storefront.nav.register')>{{ __('storefront.nav.register') }}</a></li>
                    @endauth
                </ul>
            </nav>
        @endif

        <nav class="store-footer__col" aria-labelledby="store-footer-legal-heading">
            <p id="store-footer-legal-heading" class="store-footer__heading" @previewKey('storefront.footer.legal')>{{ __('storefront.footer.legal') }}</p>
            <ul class="store-footer__list" role="list">
                @foreach ($legalNav as $item)
                    <li><a href="{{ $item['url'] }}" data-ag-content @previewMenu($item['id'] ?? null)>{{ $item['label'] }}</a></li>
                @endforeach
                <li>
                    <button type="button" class="store-footer__inline-btn" data-cookie-open>
                        <span @previewKey('storefront.cookie_consent.settings_link')>{{ __('storefront.cookie_consent.settings_link') }}</span>
                    </button>
                </li>
            </ul>
        </nav>
    </div>

    <div class="store-footer__bottom">
        <p class="store-footer__copy">&copy; {{ now()->year }} {{ $sellerName !== '' ? $sellerName : $storeName }}. <span @previewKey('storefront.footer.rights')>{{ __('storefront.footer.rights') }}</span></p>
    </div>
</footer>
