@php
    $configurationPage = $configuration ?? false;
    $domainsLang = static fn (string $key, ?string $legacyKey = null): ?string => \Illuminate\Support\Facades\Lang::has('domains::storefront.'.$key)
        ? (string) __('domains::storefront.'.$key)
        : ($legacyKey !== null ? (string) __('domains::storefront.'.$legacyKey) : null);
    // A domain name as base plus extension, so the extension can carry the accent colour.
    $domainParts = static fn (string $domain): array => [
        'base' => \Illuminate\Support\Str::before($domain, '.'),
        'ext' => str_contains($domain, '.') ? '.'.\Illuminate\Support\Str::after($domain, '.') : '',
    ];

    $hasResult = is_array($result);
    $requested = $hasResult ? ($result['requested'] ?? []) : [];
    $requestedAvailable = (bool) ($requested['available'] ?? false);
    $providerDown = $hasResult && ($requested['reason'] ?? null) === 'provider_unavailable';
    $requestedDomain = (string) ($requested['domain'] ?? ($hasResult ? ($result['query'] ?? '') : ''));
    $requestedParts = $domainParts($requestedDomain);

    // Taken extensions are listed next to the available ones when the Domains Module supplies them.
    // Older Modules only return the available alternatives.
    $allExtensions = $hasResult ? ($result['extensions'] ?? $result['alternatives'] ?? []) : [];
    $listRows = $requestedAvailable ? $allExtensions : ($result['alternatives'] ?? []);
    $availableCount = collect($listRows)->where('available', true)->count();
    $listHeading = $requestedAvailable
        ? $domainsLang('other_extensions', 'alternatives')
        : __('domains::storefront.alternatives');
    $trailLast = $configurationPage
        ? __('storefront.product.configure_breadcrumb')
        : $domainsLang('search_breadcrumb', 'search');
    $selectLabel = $configurationPage ? __('domains::storefront.continue') : __('domains::storefront.select');
    $rowSelectLabel = $configurationPage ? __('domains::storefront.continue') : $domainsLang('select_short', 'select');
    $takenReasons = ['registered', 'taken'];
    $selectionExpired = $errors->has('selection');
    $queryInvalid = $errors->has('query') && ! $selectionExpired;
@endphp

@include('theme::partials.font-preload')
<div class="store-domain-search{{ $configurationPage ? ' store-domain-search--configuration' : '' }}">
    @if (($trailProduct ?? $product ?? null) !== null)
        @php
            $trail = $trailProduct ?? $product;
        @endphp
        @include('theme::catalog.partials.breadcrumbs', [
            'category' => $trail->category,
            'trail' => [
                ['label' => $trail->localizedName(), 'url' => route('storefront.product', $trail->slug)],
                ['label' => $trailLast],
            ],
        ])
    @endif

    <header class="store-domain-search__head">
        @if ($configurationPage && $product)
            <p class="store-domain-search__eyebrow">{{ __('domains::storefront.product_eyebrow') }}</p>
            <h1 class="store-title">{{ __('domains::storefront.configuration_title', ['product' => $product->name]) }}</h1>
            <p class="store-domain-search__lede">{{ __('domains::storefront.configuration_lede') }}</p>
        @else
            <h1 class="store-title">{{ __('domains::storefront.title') }}</h1>
            <p class="store-domain-search__lede">{{ __('domains::storefront.lede') }}</p>
        @endif
    </header>

    <form class="store-domain-search__form" wire:submit="search" role="search">
        <label class="visually-hidden" for="domain-query">{{ __('domains::storefront.search_label') }}</label>
        <div @class(['store-domain-bar', 'store-domain-bar--invalid' => $queryInvalid])>
            <div class="store-domain-bar__field">
                <x-ag.icon name="globe" :size="20" class="store-domain-bar__icon" />
                <input
                    id="domain-query"
                    class="store-domain-bar__input"
                    type="text"
                    wire:model="query"
                    placeholder="{{ __('domains::storefront.search_placeholder') }}"
                    autocomplete="url"
                    required
                    @if ($queryInvalid) aria-invalid="true" aria-describedby="domain-query-error" @endif
                >
            </div>
            <button class="store-btn store-btn--primary store-domain-bar__submit" type="submit" wire:loading.attr="disabled" wire:target="search">
                <span class="store-domain-bar__label" wire:loading.remove wire:target="search">{{ __('domains::storefront.search') }} <x-ag.icon name="arrow-right" :size="18" /></span>
                <span class="store-domain-bar__label" wire:loading.flex wire:target="search"><x-ag.icon name="loader" :size="18" class="store-spin" /> {{ $domainsLang('search_busy', 'search') }}</span>
            </button>
        </div>
        @if ($queryInvalid)
            <p id="domain-query-error" class="store-domain-search__error" role="alert"><x-ag.icon name="circle-alert" :size="16" /> {{ $errors->first('query') }}</p>
        @endif
    </form>

    @if ($selectionExpired)
        <div class="store-domain-notice store-domain-notice--info" role="status">
            <x-ag.icon name="circle-alert" :size="20" class="store-domain-notice__icon" />
            <div class="store-domain-notice__body">
                <strong>{{ $domainsLang('selection_expired_title') ?? __('domains::storefront.validation.search_again') }}</strong>
                @if ($domainsLang('selection_expired_hint'))
                    <span>{{ $domainsLang('selection_expired_hint') }}</span>
                @endif
            </div>
            <button type="button" class="store-btn store-btn--outline store-domain-notice__action" wire:click="search">
                <x-ag.icon name="refresh-cw" :size="16" /> {{ $domainsLang('search_again', 'search') }}
            </button>
        </div>
    @endif

    <div class="store-domain-skeleton" wire:loading.grid wire:target="search" role="status">
        <span class="visually-hidden">{{ $domainsLang('search_busy', 'search') }}</span>
        <div class="store-domain-skeleton__card" aria-hidden="true">
            <span class="store-skeleton store-skeleton--sm"></span>
            <span class="store-skeleton store-skeleton--xl"></span>
            <span class="store-skeleton store-skeleton--pill"></span>
        </div>
        <div class="store-domain-skeleton__list" aria-hidden="true">
            <span class="store-skeleton store-skeleton--md"></span>
            @foreach ([1, 2, 3] as $placeholder)
                <span class="store-domain-skeleton__row"><span class="store-skeleton store-skeleton--sm"></span><span class="store-skeleton store-skeleton--xs"></span></span>
            @endforeach
        </div>
    </div>

    @if ($hasResult)
        <div class="store-domain-search__results" wire:loading.remove wire:target="search" aria-live="polite">
            @if ($providerDown)
                <div class="store-domain-notice store-domain-notice--warning" role="status">
                    <x-ag.icon name="circle-alert" :size="20" class="store-domain-notice__icon" />
                    <div class="store-domain-notice__body">
                        <strong>{{ $domainsLang('provider_unavailable_title') ?? __('domains::storefront.provider_unavailable') }}</strong>
                        @if ($domainsLang('provider_unavailable_hint'))
                            <span>{{ $domainsLang('provider_unavailable_hint') }}</span>
                        @endif
                    </div>
                    <button type="button" class="store-btn store-btn--outline store-domain-notice__action" wire:click="search">
                        <x-ag.icon name="refresh-cw" :size="16" /> {{ $domainsLang('try_again', 'search') }}
                    </button>
                </div>
            @else
                <section class="store-domain-hero {{ $requestedAvailable ? 'store-domain-hero--available' : 'store-domain-hero--unavailable' }}" aria-labelledby="domain-requested">
                    <svg class="store-domain-hero__globe" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="0.6" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="10"/><path d="M2 12h20"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>
                    <div class="store-domain-hero__body">
                        <p class="store-domain-hero__label">{{ __('domains::storefront.requested') }}</p>
                        <h2 id="domain-requested" class="store-domain-hero__name">
                            <span>{{ $requestedParts['base'] }}</span><span class="store-domain-hero__ext">{{ $requestedParts['ext'] }}</span>
                        </h2>
                        <p class="store-domain-hero__meta">
                            @if ($requestedAvailable)
                                <span class="store-domain-pill store-domain-pill--ok"><x-ag.icon name="check" :size="14" /> {{ __('domains::storefront.available') }}</span>
                                @if ($domainsLang('dns_management') && $domainsLang('included'))
                                    <span class="store-domain-hero__included">{{ $domainsLang('dns_management') }}: {{ $domainsLang('included') }}</span>
                                @endif
                            @else
                                <span class="store-domain-pill store-domain-pill--no"><x-ag.icon name="x" :size="14" /> {{ __('domains::storefront.unavailable') }}</span>
                                @if (in_array($requested['reason'] ?? null, $takenReasons, true) && $domainsLang('already_registered'))
                                    <span class="store-domain-hero__included">{{ $domainsLang('already_registered') }}</span>
                                @endif
                            @endif
                        </p>
                    </div>
                    @if ($requestedAvailable)
                        <div class="store-domain-hero__action">
                            @if (! empty($requested['price']))
                                <strong class="store-domain-hero__price">{{ $requested['price'] }}</strong>
                            @endif
                            @if (! empty($requested['selection_token']))
                                <button type="button" class="store-btn store-btn--primary store-domain-hero__button" wire:click="selectDomain('{{ $requested['selection_token'] }}')">
                                    {{ $selectLabel }} <x-ag.icon name="arrow-right" :size="18" />
                                </button>
                            @endif
                        </div>
                    @endif
                </section>

                @if ($listRows === [])
                    <p class="store-domain-empty">
                        <x-ag.icon name="search" :size="18" />
                        {{ __('domains::storefront.no_alternatives') }}
                    </p>
                @else
                    <section class="store-domain-list" aria-labelledby="domain-list-heading">
                        <header class="store-domain-list__head">
                            <h2 id="domain-list-heading" class="store-domain-list__title">{{ $listHeading }}</h2>
                            @if ($domainsLang('extensions_available'))
                                <p class="store-domain-list__count">{{ __('domains::storefront.extensions_available', ['available' => $availableCount, 'total' => count($listRows)]) }}</p>
                            @endif
                        </header>
                        <ul class="store-domain-list__rows">
                            @foreach ($listRows as $row)
                                @php
                                    $rowAvailable = (bool) ($row['available'] ?? false);
                                    $rowParts = $domainParts((string) $row['domain']);
                                    $rowTaken = ! $rowAvailable && in_array($row['reason'] ?? null, $takenReasons, true);
                                @endphp
                                <li @class(['store-domain-row', 'store-domain-row--unavailable' => ! $rowAvailable]) wire:key="domain-option-{{ $row['domain'] }}">
                                    <span class="store-domain-row__name"><span>{{ $rowParts['base'] }}</span><span class="store-domain-row__ext">{{ $rowParts['ext'] }}</span></span>
                                    <span class="store-domain-row__status">
                                        @if ($rowAvailable)
                                            <span class="store-domain-pill store-domain-pill--ok"><x-ag.icon name="check" :size="14" /> {{ __('domains::storefront.available') }}</span>
                                        @else
                                            <span class="store-domain-pill store-domain-pill--no"><x-ag.icon name="x" :size="14" /> {{ $rowTaken ? $domainsLang('taken', 'unavailable') : __('domains::storefront.unavailable') }}</span>
                                        @endif
                                    </span>
                                    @if ($rowAvailable)
                                        <span class="store-domain-row__price">{{ $row['price'] ?? '' }}</span>
                                        @if (! empty($row['selection_token']))
                                            <span class="store-domain-row__action">
                                                <button type="button" class="store-btn store-btn--secondary store-domain-row__button" wire:click="selectDomain('{{ $row['selection_token'] }}')">{{ $rowSelectLabel }}</button>
                                            </span>
                                        @endif
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif
            @endif
        </div>
    @endif

    <p class="store-domain-search__note">{{ __('domains::storefront.checkout_note') }}</p>
</div>
