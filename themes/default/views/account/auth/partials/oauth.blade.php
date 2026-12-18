{{--
    Google, Discord and other OAuth sign-in, when the store turned them on (Core OAuthProviderRegistry).
    Sign in shows them under the form ("or continue with"); register shows them first ("or use your email").
--}}
@php $authProviders = $oauthProviders ?? []; @endphp
@if ($authProviders !== [])
    <div @class(['store-auth__oauth', 'store-auth__oauth--first' => $dividerAfter ?? false])>
        @unless ($dividerAfter ?? false)
            <p class="store-auth__divider"><span>{{ $divider }}</span></p>
        @endunless
        <div class="store-auth__oauth-buttons">
            @foreach ($authProviders as $oauthProvider)
                <a class="store-btn store-btn--outline store-auth__oauth-button" href="{{ route('oauth.redirect', ['provider' => $oauthProvider->id]) }}" aria-label="{{ __('customer.auth.continue_with', ['provider' => ucfirst($oauthProvider->id)]) }}">{{ ucfirst($oauthProvider->id) }}</a>
            @endforeach
        </div>
        @if ($dividerAfter ?? false)
            <p class="store-auth__divider"><span>{{ $divider }}</span></p>
        @endif
    </div>
@endif
