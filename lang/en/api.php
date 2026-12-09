<?php

declare(strict_types=1);

return [
    'unauthenticated' => 'Authentication is required.',
    'unauthorized' => 'You are not allowed to perform this action.',
    'not_found' => 'The requested resource was not found.',
    'rate_limited' => 'Too many requests. Try again shortly.',
    'ip_not_allowed' => 'This IP address is not allowed to access the API.',
    'insufficient_scope' => 'This API token does not have the required access.',
    'insufficient_permission' => 'Your staff account does not have the required permission.',
    'not_installed' => 'This store is not installed yet.',
    'payment_failed' => 'Payment could not be started.',
    'checkout_failed' => 'Checkout could not be completed.',
    'http' => [
        '401' => 'Authentication is required.',
        '403' => 'You are not allowed to perform this action.',
        '404' => 'The requested resource was not found.',
        '409' => 'That action is not valid in the current state.',
        '422' => 'The request could not be processed.',
        '429' => 'Too many requests. Try again shortly.',
    ],
    'auth' => [
        'invalid' => 'Those credentials do not match our records.',
        'unavailable' => 'This account cannot use the API.',
        'email_unverified' => 'Verify your email address in your account before using this part of the API.',
        'two_factor_required' => 'This account uses two-factor authentication. Send the current code from your authenticator app as two_factor_code.',
        'two_factor_invalid' => 'That two-factor code is not valid.',
        'two_factor_session_required' => 'Complete two-factor authentication in Admin before using the management API from this session, or use an API token.',
        'sensitive_requires_admin' => 'Tokens with sensitive access are created in Admin under API tokens. Request only the abilities you need.',
    ],
    'customers' => [
        'anonymized' => 'This customer has been anonymized and can no longer be changed.',
        'password_reset_unavailable' => 'This customer has no account that can receive a password reset email.',
    ],
    'admin' => [
        'no_open_invoice' => 'This order has no open invoice to reissue.',
        'no_payment' => 'This order has no payment to refund.',
        'referral_not_in_review' => 'Only referrals held for review can be approved or rejected.',
        'setting_unknown' => 'This setting does not exist in this group.',
        'setting_read_only' => 'This setting can only be changed in Admin.',
        'menu_reorder_mismatch' => 'List every top-level item of this menu exactly once.',
        'menu_translation_locale' => 'Use a store language other than the base language.',
        'capability_requires' => 'Enable :requires together with :capability.',
        'rates_sync_failed' => 'Exchange rates could not be fetched. Try again later or set rates manually.',
        'base_currency_inactive' => 'Only an active currency can become the base currency.',
    ],
    'maintenance' => 'The store is temporarily closed for maintenance. Try again later.',
];
