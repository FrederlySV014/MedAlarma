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
        Schema::create('reminder_preferences', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('patient_id')->unique()->constrained('patient_profiles')->cascadeOnDelete();
            $table->smallInteger('advance_minutes')->default(0);
            $table->smallInteger('snooze_minutes')->default(10);
            $table->smallInteger('max_snoozes')->default(3);
            $table->time('quiet_hours_start')->nullable();
            $table->time('quiet_hours_end')->nullable();
            $table->boolean('sound_enabled')->default(true);
            $table->boolean('vibration_enabled')->default(true);
            $table->timestampsTz();
        });

        DB::statement('ALTER TABLE reminder_preferences ALTER COLUMN id SET DEFAULT uuidv7()');
        DB::statement('ALTER TABLE reminder_preferences ADD CONSTRAINT rem_pref_advance_check CHECK (advance_minutes >= 0)');
        DB::statement('ALTER TABLE reminder_preferences ADD CONSTRAINT rem_pref_snooze_check CHECK (snooze_minutes > 0)');
        DB::statement('ALTER TABLE reminder_preferences ADD CONSTRAINT rem_pref_max_snoozes_check CHECK (max_snoozes >= 0)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('reminder_preferences');
    }
};
