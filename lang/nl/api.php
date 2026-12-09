<?php

declare(strict_types=1);

return [
    'unauthenticated' => 'Authenticatie is vereist.',
    'unauthorized' => 'Je mag deze actie niet uitvoeren.',
    'not_found' => 'De gevraagde bron is niet gevonden.',
    'rate_limited' => 'Te veel verzoeken. Probeer het zo opnieuw.',
    'ip_not_allowed' => 'Dit IP-adres heeft geen toegang tot de API.',
    'insufficient_scope' => 'Dit API-token heeft niet de vereiste toegang.',
    'insufficient_permission' => 'Je medewerkersaccount heeft niet de vereiste rechten.',
    'not_installed' => 'Deze winkel is nog niet geïnstalleerd.',
    'payment_failed' => 'Betaling kon niet worden gestart.',
    'checkout_failed' => 'Afrekenen kon niet worden afgerond.',
    'auth' => [
        'invalid' => 'Deze inloggegevens komen niet overeen.',
        'unavailable' => 'Dit account kan de API niet gebruiken.',
        'email_unverified' => 'Bevestig eerst je e-mailadres in je account voordat je dit deel van de API gebruikt.',
        'two_factor_required' => 'Dit account gebruikt tweestapsverificatie. Stuur de huidige code uit je authenticator-app mee als two_factor_code.',
        'two_factor_invalid' => 'Die tweestapscode is niet geldig.',
        'two_factor_session_required' => 'Rond eerst tweestapsverificatie af in Admin voordat je de beheer-API vanuit deze sessie gebruikt, of gebruik een API-token.',
        'sensitive_requires_admin' => 'Tokens met gevoelige toegang maak je in Admin onder API-tokens. Vraag alleen de rechten aan die je nodig hebt.',
    ],
    'http' => [
        '401' => 'Authenticatie is vereist.',
        '403' => 'Je mag deze actie niet uitvoeren.',
        '404' => 'De gevraagde bron is niet gevonden.',
        '409' => 'Die actie is in de huidige status niet geldig.',
        '422' => 'Het verzoek kon niet worden verwerkt.',
        '429' => 'Te veel verzoeken. Probeer het zo opnieuw.',
    ],
    'customers' => [
        'anonymized' => 'Deze klant is geanonimiseerd en kan niet meer worden gewijzigd.',
        'password_reset_unavailable' => 'Deze klant heeft geen account dat een e-mail voor het herstellen van het wachtwoord kan ontvangen.',
    ],
    'admin' => [
        'no_open_invoice' => 'Deze bestelling heeft geen openstaande factuur om opnieuw uit te geven.',
        'no_payment' => 'Deze bestelling heeft geen betaling om terug te betalen.',
        'referral_not_in_review' => 'Alleen verwijzingen die op beoordeling wachten, kunnen worden goedgekeurd of afgewezen.',
        'setting_unknown' => 'Deze instelling bestaat niet in deze groep.',
        'setting_read_only' => 'Deze instelling kan alleen in Admin worden gewijzigd.',
        'menu_reorder_mismatch' => 'Noem elk hoofditem van dit menu precies één keer.',
        'menu_translation_locale' => 'Gebruik een winkeltaal die niet de basistaal is.',
        'capability_requires' => 'Schakel :requires samen met :capability in.',
        'rates_sync_failed' => 'Wisselkoersen konden niet worden opgehaald. Probeer het later opnieuw of stel de koersen handmatig in.',
        'base_currency_inactive' => 'Alleen een actieve valuta kan de basisvaluta worden.',
    ],
    'maintenance' => 'De winkel is tijdelijk gesloten voor onderhoud. Probeer het later opnieuw.',
];
