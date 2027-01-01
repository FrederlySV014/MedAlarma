<?php

namespace App\Services;

use App\Models\AlertRule;
use App\Models\DoseRecord;
use App\Models\NotificationAttempt;
use App\Models\NotificationOutbox;
use App\Models\NotificationPreference;
use App\Models\PatientCaregiverRelationship;
use App\Models\RelationshipPermission;
use App\Models\ScheduledDose;
use Illuminate\Support\Facades\DB;

class AlertDispatchService
{
    /**
     * Evaluate relationship, permission, rule, and preference before queueing an idempotent alert.
     */
    public function queueCaregiverDoseAlert(
        AlertRule $rule,
        ScheduledDose $dose,
        ?DoseRecord $doseRecord = null,
        string $channel = NotificationPreference::CHANNEL_PUSH,
    ): ?NotificationOutbox {
        if (! $rule->is_active) {
            return null;
        }

        $relationship = $rule->relationship()->with('caregiver')->first();

        if (! $relationship || $relationship->patient_id !== $dose->patient_id) {
            return null;
        }

        if ($relationship->status !== PatientCaregiverRelationship::STATUS_ACTIVE) {
            return null;
        }

        [$requiredPermission, $eventType] = match ($rule->trigger_type) {
            AlertRule::TRIGGER_DOSE_MISSED => [
                RelationshipPermission::RECEIVE_MISSED_DOSE_ALERTS,
                NotificationPreference::TYPE_MISSED_DOSE_ALERT,
            ],
            AlertRule::TRIGGER_DOSE_SKIPPED => [
                RelationshipPermission::RECEIVE_SKIPPED_DOSE_ALERTS,
                NotificationPreference::TYPE_SKIPPED_DOSE_ALERT,
            ],
            default => [null, null],
        };

        if (! $requiredPermission || ! $eventType || ! $relationship->hasPermission($requiredPermission)) {
            return null;
        }

        $recipientUserId = $relationship->caregiver?->user_id;
        if (! $recipientUserId) {
            return null;
        }

        $preference = NotificationPreference::query()
            ->where('user_id', $recipientUserId)
            ->where('notification_type', $eventType)
            ->where('channel', $channel)
            ->first();

        if ($preference && ! $preference->is_enabled) {
            return null;
        }

        $deduplicationKey = "{$eventType}:{$dose->id}:{$recipientUserId}:{$rule->id}:{$channel}";

        $existing = NotificationOutbox::query()
            ->where('deduplication_key', $deduplicationKey)
            ->first();

        if ($existing) {
            return $existing;
        }

        return NotificationOutbox::create([
            'deduplication_key' => $deduplicationKey,
            'event_type' => $eventType,
            'user_id' => $recipientUserId,
            'scheduled_dose_id' => $dose->id,
            'dose_record_id' => $doseRecord?->id,
            'alert_rule_id' => $rule->id,
            'channel' => $channel,
            'status' => NotificationOutbox::STATUS_QUEUED,
            // Minimal non-sensitive payload (avoids leaking medication/medical details on lock screen)
            'payload' => [
                'event_type' => $eventType,
                'patient_display_name' => $dose->patient?->display_name,
                'local_time' => $dose->local_time,
            ],
        ]);
    }

    /**
     * Record an append-only delivery attempt and update the outbox operational status atomically.
     */
    public function recordDeliveryAttempt(
        NotificationOutbox $outbox,
        string $status,
        ?string $errorCode = null,
        ?string $errorMessage = null,
    ): NotificationAttempt {
        return DB::transaction(function () use ($outbox, $status, $errorCode, $errorMessage): NotificationAttempt {
            $locked = NotificationOutbox::query()->whereKey($outbox->id)->lockForUpdate()->firstOrFail();

            $nextAttemptNumber = ((int) $locked->attempts()->max('attempt_number')) + 1;
            $now = now();

            $attempt = NotificationAttempt::create([
                'outbox_id' => $locked->id,
                'attempt_number' => $nextAttemptNumber,
                'status' => $status,
                'error_code' => $errorCode,
                'error_message' => $errorMessage,
                'attempted_at' => $now,
            ]);

            $locked->update([
                'status' => $status,
                'sent_at' => $status === NotificationAttempt::STATUS_SENT ? $now : $locked->sent_at,
            ]);

            return $attempt;
        });
    }
}
