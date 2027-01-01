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
        Schema::create('notification_attempts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('outbox_id')->constrained('notification_outbox')->restrictOnDelete();
            $table->smallInteger('attempt_number');
            $table->string('status', 16);
            $table->string('error_code', 64)->nullable();
            $table->text('error_message')->nullable();
            $table->timestampTz('attempted_at')->useCurrent();
            $table->timestampTz('created_at')->useCurrent();

            $table->unique(['outbox_id', 'attempt_number'], 'notif_attempts_outbox_num_unique');
        });

        DB::statement('ALTER TABLE notification_attempts ALTER COLUMN id SET DEFAULT uuidv7()');
        DB::statement('ALTER TABLE notification_attempts ADD CONSTRAINT notif_attempts_num_check CHECK (attempt_number >= 1)');
        DB::statement("ALTER TABLE notification_attempts ADD CONSTRAINT notif_attempts_status_check CHECK (status IN ('sent', 'failed', 'suppressed'))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('notification_attempts');
    }
};
