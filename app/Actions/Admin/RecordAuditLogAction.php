<?php

namespace App\Actions\Admin;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class RecordAuditLogAction
{
    /**
     * Record an append-only audit trail entry with normalized actor, correlation ID,
     * and automatic sensitive-field redaction on diff payloads.
     *
     * @param  array<string, mixed>|null  $diff
     */
    public function execute(
        string $action,
        ?string $details = null,
        ?int $schoolId = null,
        ?string $targetType = null,
        string|int|null $targetId = null,
        ?array $diff = null,
        ?string $correlationId = null,
        ?User $actor = null,
        ?string $ipAddress = null,
    ): AuditLog {
        $resolvedActor = $actor ?? Auth::user();
        $request = request();

        $resolvedCorrelationId = $correlationId
            ?: $this->resolveRequestCorrelationId();

        $resolvedIp = $ipAddress
            ?? ($request ? $request->ip() : null);

        $sanitizedDiff = $diff !== null ? $this->redactArray($diff) : null;

        return AuditLog::create([
            'school_id' => $schoolId ?? $resolvedActor?->effectiveSchoolId(),
            'user_id' => $resolvedActor?->id,
            'actor_name' => $resolvedActor?->name ?? 'Sistem',
            'actor_role' => $resolvedActor?->role ?? 'system',
            'action' => trim($action),
            'target_type' => $targetType,
            'target_id' => $targetId !== null ? (string) $targetId : null,
            'diff' => $sanitizedDiff,
            'correlation_id' => $resolvedCorrelationId,
            'details' => $details,
            'ip_address' => $resolvedIp,
        ]);
    }

    private function resolveRequestCorrelationId(): string
    {
        if (! app()->bound('request')) {
            return (string) Str::uuid();
        }

        $request = request();
        $existing = $request->attributes->get('audit_correlation_id');
        if (is_string($existing) && Str::isUuid($existing)) {
            return $existing;
        }

        $headerId = $request->header('X-Correlation-ID');
        if (is_string($headerId) && Str::isUuid($headerId)) {
            $request->attributes->set('audit_correlation_id', $headerId);

            return $headerId;
        }

        $generated = (string) Str::uuid();
        $request->attributes->set('audit_correlation_id', $generated);

        return $generated;
    }

    /**
     * Recursively redact sensitive keys in diff payloads.
     *
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    private function redactArray(array $data): array
    {
        $redactKeys = array_map(
            static fn (string $key): string => mb_strtolower($key, 'UTF-8'),
            (array) config('audit.redact_keys', [])
        );

        $result = [];
        foreach ($data as $key => $value) {
            if (is_string($key) && in_array(mb_strtolower($key, 'UTF-8'), $redactKeys, true)) {
                $result[$key] = '[REDACTED]';

                continue;
            }

            if (is_array($value)) {
                $result[$key] = $this->redactArray($value);

                continue;
            }

            $result[$key] = $value;
        }

        return $result;
    }
}
