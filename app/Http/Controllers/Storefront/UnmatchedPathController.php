<?php

declare(strict_types=1);

namespace App\Http\Controllers\Storefront;

use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Fallback for GET paths no route claims. It exists so the 404 page runs through the web
 * middleware group (session, visitor language, theme) instead of the bare kernel. A path that
 * only exists for another HTTP method keeps answering 405, as it did without a fallback.
 */
final class UnmatchedPathController
{
    private const OTHER_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    public function __construct(private readonly Router $router) {}

    public function __invoke(Request $request): never
    {
        $allowed = [];

        foreach (self::OTHER_METHODS as $method) {
            $probe = Request::create($request->getPathInfo(), $method);

            foreach ($this->router->getRoutes()->get($method) as $route) {
                if ($route instanceof Route && ! $route->isFallback && $route->matches($probe)) {
                    $allowed[] = $method;

                    break;
                }
            }
        }

        if ($allowed !== []) {
            throw new MethodNotAllowedHttpException($allowed);
        }

        throw new NotFoundHttpException;
    }
}
