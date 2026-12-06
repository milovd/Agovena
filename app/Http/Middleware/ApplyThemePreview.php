<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Agovena\Theme\ThemeConfig;
use App\Agovena\Theme\ThemePreview;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shows the signed-in editor's unsaved customizer draft on storefront GET requests that carry
 * their preview token. Everyone else, and every other request, gets the saved settings.
 */
final class ApplyThemePreview
{
    public const ATTRIBUTE = 'agovena.theme_preview';

    public function __construct(private readonly ThemePreview $preview) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // A long lived worker may reuse this instance; a draft never carries over to the next request.
        $this->preview->deactivate();
        $token = $request->query(ThemePreview::QUERY_KEY);

        if ($request->isMethod('GET') && ! $request->is('admin', 'admin/*') && ThemePreview::isValidToken($token)) {
            $user = $request->user();
            // Theme editors preview drafts; navigation editors preview the saved store with their menus.
            if ($user !== null && ($user->can('theme.manage') || $user->can('navigation.view'))) {
                $draft = $this->preview->load((int) $user->getAuthIdentifier(), (string) $token);
                if ($draft !== null) {
                    $this->preview->activate($draft);
                    if ($draft['locale'] !== null && in_array($draft['locale'], ThemeConfig::locales(), true)) {
                        App::setLocale($draft['locale']);
                    }
                    $request->attributes->set(self::ATTRIBUTE, true);
                }
            }
        }

        $response = $next($request);

        if ($request->attributes->get(self::ATTRIBUTE) === true) {
            $response->headers->set('Cache-Control', 'no-store, private');
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
