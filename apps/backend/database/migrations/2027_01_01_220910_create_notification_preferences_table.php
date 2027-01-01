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
        Schema::create('notification_preferences', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('notification_type', 40);
            $table->string('channel', 16);
            $table->boolean('is_enabled')->default(true);
            $table->time('quiet_hours_start')->nullable();
            $table->time('quiet_hours_end')->nullable();
            $table->timestampsTz();

            $table->unique(['user_id', 'notification_type', 'channel'], 'notif_pref_user_type_channel_unique');
        });

        DB::statement('ALTER TABLE notification_preferences ALTER COLUMN id SET DEFAULT uuidv7()');
        DB::statement("ALTER TABLE notification_preferences ADD CONSTRAINT notif_pref_type_check CHECK (notification_type IN ('missed_dose_alert', 'skipped_dose_alert', 'caregiver_invitation', 'system_notice'))");
        DB::statement("ALTER TABLE notification_preferences ADD CONSTRAINT notif_pref_channel_check CHECK (channel IN ('push', 'email', 'in_app'))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('notification_preferences');
    }
};
