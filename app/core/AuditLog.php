<?php

declare(strict_types=1);

/**
 * Append-only record of security-sensitive actions (AGENTS.md section 5): permission and account
 * changes, access codes, consent, publication, payments, file releases.
 * Never put passwords, access codes or session tokens in $details.
 */
final class AuditLog
{
    public static function record(string $action, string $entityType, ?int $entityId = null, array $details = [], ?int $actorId = null): void
    {
        Database::execute(
            'INSERT INTO audit_log (actor_user_id, action, entity_type, entity_id, details, ip_address)
             VALUES (:actor_user_id, :action, :entity_type, :entity_id, :details, :ip_address)',
            [
                'actor_user_id' => $actorId ?? Auth::id(),
                'action' => $action,
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'details' => $details === [] ? null : json_encode($details, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                'ip_address' => PHP_SAPI === 'cli' ? null : (client_ip() ?: null),
            ]
        );
    }
}
