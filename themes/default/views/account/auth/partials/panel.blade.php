{{--
    The panel beside the sign-in, register, password and two-factor forms (direction A with a photo).
    $screen: login, register, recovery, verify or two_factor. $step: the current step (recovery, verify).

    Customizer (group "auth"): auth.panel_style photo (default) or ink; auth.photo a path on the public
    disk (empty = the photo this Theme ships, public/images/auth); auth.photo_position keeps that part of
    the merchant's photo in view. A custom photo that is missing shows the ink panel, never an empty box.
    The eyebrow and title of each screen are EditableTexts (group "auth").

    The panel comes after the form in the DOM, so the form's heading and fields come first for keyboard
    and screen reader users; CSS places it left on desktop and as a banner above the form on phones.
    The image is decorative (alt=""), low fetch priority (the form matters first) and fills a box whose
    size never depends on it, so loading it causes no layout shift.
--}}
@php
    $config = app(\App\Agovena\Theme\ThemeManager::class)->config();
    $panelStyle = $config->string('auth.panel_style', 'photo') === 'ink' ? 'ink' : 'photo';
    $photoPath = $config->mediaPath($config->string('auth.photo'));
    $position = $config->string('auth.photo_position', 'center');
    $position = in_array($position, ['center', 'top', 'bottom', 'left', 'right'], true) ? $position : 'center';

    $customPhoto = null;
    if ($panelStyle === 'photo' && $photoPath !== '') {
        $customPhoto = \App\Agovena\Media\ResponsiveImage::fromPath($photoPath);
        if ($customPhoto === null) {
            $panelStyle = 'ink';
        }
    }
    $defaultPhoto = $panelStyle === 'photo' && $customPhoto === null;

    // Tall box on desktop (shown at its height, so the needed width is about 1.5 x the height), full width on phones.
    $photoSizes = '(min-width: 900px) 135vh, 100vw';
    $defaultSet = static fn (string $format): string => collect([480, 768, 1024, 1536])
        ->map(static fn (int $width): string => asset('images/auth/sign-in-products-'.$width.'.'.$format).' '.$width.'w')
        ->implode(', ');

    $base = 'storefront.auth_panel.'.$screen;
    $items = __($base.'.items');
    $steps = __($base.'.steps');
    $icons = [
        'login' => ['package', 'download', 'server'],
        'register' => ['zap', 'package', 'download'],
        'two_factor' => ['shield-check', 'key'],
    ][$screen] ?? [];
    $currentStep = (int) ($step ?? 1);
@endphp
<aside @class(['store-auth-panel', 'store-auth-panel--'.$panelStyle]) aria-label="{{ __('storefront.auth_panel.aria') }}" data-auth-panel="{{ $panelStyle }}">
    <div class="store-auth-panel__inner">
        @if ($defaultPhoto)
            <picture class="store-auth-panel__media">
                <source type="image/avif" srcset="{{ $defaultSet('avif') }}" sizes="{{ $photoSizes }}">
                <source type="image/webp" srcset="{{ $defaultSet('webp') }}" sizes="{{ $photoSizes }}">
                <img class="store-auth-panel__img store-auth-panel__img--default" src="{{ asset('images/auth/sign-in-products-1024.webp') }}" width="1536" height="1024" alt="" decoding="async" fetchpriority="low">
            </picture>
        @elseif ($customPhoto !== null)
            <div class="store-auth-panel__media">
                <x-ag.image :image="$customPhoto" :sizes="$photoSizes" alt="" loading="eager" fetchpriority="low" class="store-auth-panel__img store-auth-panel__img--{{ $position }}" />
            </div>
        @endif

        <div class="store-auth-panel__body">
            <p class="store-auth-panel__eyebrow"><span @previewKey($base.'.eyebrow')>{{ __($base.'.eyebrow') }}</span></p>
            <p class="store-auth-panel__title"><span @previewKey($base.'.title')>{{ __($base.'.title') }}</span></p>

            @if (is_array($items) && $items !== [])
                <ul class="store-auth-panel__list">
                    @foreach ($items as $index => $item)
                        <li class="store-auth-panel__item">
                            <x-ag.icon :name="$icons[$index] ?? 'check'" :size="20" class="store-auth-panel__icon" />
                            <span>
                                <strong class="store-auth-panel__item-title">{{ $item['title'] ?? '' }}</strong>
                                <span class="store-auth-panel__item-text">{{ $item['text'] ?? '' }}</span>
                            </span>
                        </li>
                    @endforeach
                </ul>
            @elseif (is_array($steps) && $steps !== [])
                <ol class="store-auth-panel__steps">
                    @foreach ($steps as $index => $stepLabel)
                        @php $state = $index + 1 < $currentStep ? 'done' : ($index + 1 === $currentStep ? 'current' : 'next'); @endphp
                        <li class="store-auth-panel__step store-auth-panel__step--{{ $state }}" @if ($state === 'current') aria-current="step" @endif>
                            <span class="store-auth-panel__step-mark" aria-hidden="true">
                                @if ($state === 'done')
                                    <x-ag.icon name="check" :size="14" />
                                @else
                                    {{ $index + 1 }}
                                @endif
                            </span>
                            <span>{{ $stepLabel }}</span>
                            @if ($state === 'done')
                                <span class="visually-hidden">({{ __('storefront.auth_panel.step_done') }})</span>
                            @endif
                        </li>
                    @endforeach
                </ol>
            @endif
        </div>
    </div>
</aside>
