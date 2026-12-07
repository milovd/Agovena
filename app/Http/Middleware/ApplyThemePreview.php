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
 * Shows the signed-in editor's unsaved customizer draft on GET requests that carry their preview
 * token: storefront pages, and Admin pages for theme editors (the customizer's Admin preview).
 * Everyone else, and every other request, gets the saved settings.
 */
final class ApplyThemePreview
{
    public const ATTRIBUTE = 'agovena.theme_preview';

    /** Admin pages that never render inside the preview frame: the customizer would nest itself. */
    public const UNFRAMED_ADMIN_ROUTES = ['admin.appearance.customize', 'admin.appearance.navigation'];

    public function __construct(private readonly ThemePreview $preview) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // A long lived worker may reuse this instance; a draft never carries over to the next request.
        $this->preview->deactivate();
        $token = $request->query(ThemePreview::QUERY_KEY);

        if ($request->isMethod('GET') && ThemePreview::isValidToken($token)) {
            $this->activate($request, (string) $token);
        }

        $response = $next($request);

        if ($request->attributes->get(self::ATTRIBUTE) === true) {
            $response->headers->set('Cache-Control', 'no-store, private');
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }

    private function activate(Request $request, string $token): void
    {
        $user = $request->user();
        if ($user === null) {
            return;
        }

        $admin = $request->is('admin', 'admin/*');
        $allowed = $admin
            ? $user->can('theme.manage') && ! $request->routeIs(...self::UNFRAMED_ADMIN_ROUTES)
            // Theme editors preview drafts; navigation editors preview the saved store with their menus.
            : $user->can('theme.manage') || $user->can('navigation.view');
        if (! $allowed) {
            return;
        }

        $draft = $this->preview->load((int) $user->getAuthIdentifier(), $token);
        if ($draft === null) {
            return;
        }

        $this->preview->activate($draft);
        // The Admin keeps the staff member's own language; only the store renders in the edited one.
        if (! $admin && $draft['locale'] !== null && in_array($draft['locale'], ThemeConfig::locales(), true)) {
            App::setLocale($draft['locale']);
        }
        $request->attributes->set(self::ATTRIBUTE, true);
    }
}
