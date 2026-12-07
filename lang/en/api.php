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
    ],
    'customers' => [
        'anonymized' => 'This customer has been anonymized and can no longer be changed.',
    ],
    'admin' => [
        'no_open_invoice' => 'This order has no open invoice to reissue.',
        'no_payment' => 'This order has no payment to refund.',
        'setting_unknown' => 'This setting does not exist in this group.',
        'setting_read_only' => 'This setting can only be changed in Admin.',
    ],
    'maintenance' => 'The store is temporarily closed for maintenance. Try again later.',
];
