<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('notification_outbox', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('deduplication_key', 160)->unique();
            $table->string('event_type', 40);
            $table->foreignUuid('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignUuid('scheduled_dose_id')->nullable()->constrained('scheduled_doses')->restrictOnDelete();
            $table->foreignUuid('dose_record_id')->nullable()->constrained('dose_records')->restrictOnDelete();
            $table->foreignUuid('alert_rule_id')->nullable()->constrained('alert_rules')->restrictOnDelete();
            $table->string('channel', 16);
            $table->string('status', 16)->default('queued');
            $table->jsonb('payload')->default(DB::raw("'{}'::jsonb"));
            $table->timestampTz('sent_at')->nullable();
            $table->timestampsTz();

            $table->index(['user_id', 'created_at'], 'notif_outbox_user_created_index');
            $table->index(['scheduled_dose_id', 'alert_rule_id'], 'notif_outbox_dose_rule_index');
            $table->index(['status', 'created_at'], 'notif_outbox_status_created_index');
        });

        DB::statement('ALTER TABLE notification_outbox ALTER COLUMN id SET DEFAULT uuidv7()');
        DB::statement("ALTER TABLE notification_outbox ADD CONSTRAINT notif_outbox_event_type_check CHECK (event_type IN ('missed_dose_alert', 'skipped_dose_alert', 'caregiver_invitation', 'system_notice'))");
        DB::statement("ALTER TABLE notification_outbox ADD CONSTRAINT notif_outbox_channel_check CHECK (channel IN ('push', 'email', 'in_app'))");
        DB::statement("ALTER TABLE notification_outbox ADD CONSTRAINT notif_outbox_status_check CHECK (status IN ('queued', 'sent', 'failed', 'suppressed'))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('notification_outbox');
    }
};
