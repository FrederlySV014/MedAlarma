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
        Schema::create('notification_devices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('platform', 16);
            $table->text('device_token')->unique();
            $table->string('device_name', 120)->nullable();
            $table->timestampTz('token_refreshed_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->string('last_error_code', 64)->nullable();
            $table->timestampTz('last_seen_at')->useCurrent();
            $table->timestampsTz();
        });

        DB::statement('ALTER TABLE notification_devices ALTER COLUMN id SET DEFAULT uuidv7()');
        DB::statement("ALTER TABLE notification_devices ADD CONSTRAINT notif_devices_platform_check CHECK (platform IN ('android', 'ios', 'web'))");
        DB::statement('CREATE INDEX notif_devices_active_user_index ON notification_devices (user_id) WHERE revoked_at IS NULL');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('notification_devices');
    }
};
