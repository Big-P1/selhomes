<?php
/*
 * SELHOMES — audit trail for staff actions and security events.
 * Records who did what to which record and whether it succeeded. Never
 * stores passwords, tokens, contact details or message bodies.
 * AI contribution declaration (supplied estimate; not independently verified): AI 45%, Human 55%.
 * AI-assisted sections, reasons and implications: Assisted with activity logging and security event tracking. Log accuracy requires verification.
 * Human contribution (as reported): Defined staff accountability requirements and activities requiring monitoring.
 */

declare(strict_types=1);

function audit(string $action, ?string $entityType = null, ?int $entityId = null, string $outcome = 'success', ?int $staffId = null): void
{
    if ($staffId === null && function_exists('current_user')) {
        $staffId = current_user()['id'] ?? null;
    }
    try {
        db_run(
            'INSERT INTO activity_log (staff_id, action, entity_type, entity_id, outcome, request_id)
             VALUES (?, ?, ?, ?, ?, ?)',
            [$staffId, substr($action, 0, 60), $entityType, $entityId, $outcome, request_id()]
        );
    } catch (Throwable $e) {
        // Auditing must not break the request, but the failure itself is logged.
        log_event('error', 'Audit write failed', ['action' => $action, 'error' => $e->getMessage()]);
    }
}
