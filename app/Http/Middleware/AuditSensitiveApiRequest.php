<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Agovena\Api\AdminApiAbilities;
use App\Agovena\Audit\AuditLogger;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Records every management API write that needs a sensitive ability: who, through which token,
 * from which IP, on which route and with what result. Admin re-asks the password for these
 * actions; the API cannot, so it observes them instead. Denied attempts are recorded too.
 * Domain actions keep their own audit entries; this adds the uniform token context.
 */
final class AuditSensitiveApiRequest
{
    private const READ_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    public function __construct(
        private readonly AuditLogger $audit,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $abilities = in_array($request->method(), self::READ_METHODS, true) ? [] : $this->sensitiveAbilities($request);
        $response = $next($request);

        if ($abilities === []) {
            return $response;
        }

        $user = $request->user();
        $status = $response->getStatusCode();
        $request->attributes->set('audit_status_code', $status);
        $this->audit->log('api.sensitive_request', null, [
            'abilities' => $abilities,
            'user_id' => $user instanceof User ? $user->getKey() : null,
            'via' => $this->credential($user),
        ], outcome: match (true) {
            $status < 400 => 'success',
            in_array($status, [401, 403], true) => 'denied',
            default => 'failure',
        }, category: 'security');

        return $response;
    }

    /** @return list<string> */
    private function sensitiveAbilities(Request $request): array
    {
        $abilities = [];
        foreach ($request->route()?->gatherMiddleware() ?? [] as $middleware) {
            if (! is_string($middleware) || ! str_starts_with($middleware, 'api.permission:')) {
                continue;
            }
            foreach (explode(',', substr($middleware, strlen('api.permission:'))) as $ability) {
                if (AdminApiAbilities::isSensitive($ability)) {
                    $abilities[] = $ability;
                }
            }
        }

        return array_values(array_unique($abilities));
    }

    /**
     * Keys avoid the word "token": the audit redactor masks any key containing it.
     *
     * @return array{type: string, id?: int|string, name?: string}
     */
    private function credential(?User $user): array
    {
        $token = $user?->currentAccessToken();
        if ($token instanceof PersonalAccessToken) {
            return ['type' => 'personal_access_token', 'id' => $token->getKey(), 'name' => (string) $token->name];
        }

        return ['type' => 'session'];
    }
}
