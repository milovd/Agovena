<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\Admin;

use App\Agovena\Audit\AuditLogger;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An audit log entry with the same redaction as the Admin audit detail page.
 *
 * @mixin AuditLog
 */
final class AdminAuditLogResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var AuditLog $log */
        $log = $this->resource;
        $audit = app(AuditLogger::class);

        return [
            'id' => $log->id,
            'event_id' => $log->event_id,
            'action' => $log->action,
            'category' => $log->category,
            'severity' => $log->severity,
            'outcome' => $log->outcome,
            'actor_type' => $log->actor_type,
            'actor_id' => $log->actor_id,
            'subject_type' => $log->subject_type,
            'subject_id' => $log->subject_id,
            'properties' => (object) $audit->redactForOutput($log->properties ?? []),
            'before' => (object) $audit->redactForOutput($log->before ?? []),
            'after' => (object) $audit->redactForOutput($log->after ?? []),
            'ip' => $log->ip,
            'request_id' => $log->request_id,
            'route' => $log->route,
            'method' => $log->method,
            'status_code' => $log->status_code,
            'created_at' => $log->created_at->toIso8601String(),
        ];
    }
}
