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
        Schema::create('dosage_schedules', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('treatment_medication_id')->constrained('treatment_medications')->restrictOnDelete();
            $table->uuid('version_group_id');
            $table->integer('version_number')->default(1);
            $table->uuid('previous_version_id')->nullable();
            $table->boolean('is_current')->default(true);
            $table->timestampTz('effective_from')->useCurrent();
            $table->timestampTz('effective_to')->nullable();
            $table->string('frequency_type', 32);
            $table->smallInteger('interval_hours')->nullable();
            $table->string('timezone', 64)->default('America/Lima');
            $table->smallInteger('grace_period_minutes')->default(60);
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->unique(['version_group_id', 'version_number'], 'ds_version_group_number_unique');
            $table->index(['treatment_medication_id', 'is_current', 'is_active'], 'ds_tm_current_active_index');
        });

        Schema::table('dosage_schedules', function (Blueprint $table) {
            $table->foreign('previous_version_id')
                ->references('id')
                ->on('dosage_schedules')
                ->restrictOnDelete();
        });

        DB::statement('ALTER TABLE dosage_schedules ALTER COLUMN id SET DEFAULT uuidv7()');
        DB::statement('ALTER TABLE dosage_schedules ALTER COLUMN version_group_id SET DEFAULT uuidv7()');
        DB::statement('ALTER TABLE dosage_schedules ADD CONSTRAINT ds_version_number_check CHECK (version_number >= 1)');
        DB::statement('ALTER TABLE dosage_schedules ADD CONSTRAINT ds_no_self_prev_check CHECK (previous_version_id IS NULL OR previous_version_id <> id)');
        DB::statement('ALTER TABLE dosage_schedules ADD CONSTRAINT ds_effective_range_check CHECK (effective_to IS NULL OR effective_to >= effective_from)');
        DB::statement("ALTER TABLE dosage_schedules ADD CONSTRAINT ds_frequency_type_check CHECK (frequency_type IN ('daily_times', 'interval_hours', 'specific_weekdays'))");
        DB::statement("ALTER TABLE dosage_schedules ADD CONSTRAINT ds_interval_hours_check CHECK ((frequency_type = 'interval_hours' AND interval_hours > 0) OR (frequency_type <> 'interval_hours' AND interval_hours IS NULL))");
        DB::statement('ALTER TABLE dosage_schedules ADD CONSTRAINT ds_grace_period_check CHECK (grace_period_minutes >= 0)');
        DB::statement('ALTER TABLE dosage_schedules ADD CONSTRAINT ds_starts_ends_check CHECK (ends_at IS NULL OR ends_at >= starts_at)');
        DB::statement('ALTER TABLE dosage_schedules ADD CONSTRAINT ds_current_coherence_check CHECK ((is_current = true AND effective_to IS NULL) OR (is_current = false))');
        DB::statement('CREATE UNIQUE INDEX ds_single_current_per_group_unique ON dosage_schedules (version_group_id) WHERE is_current = true');
        DB::statement('CREATE UNIQUE INDEX ds_single_successor_unique ON dosage_schedules (previous_version_id) WHERE previous_version_id IS NOT NULL');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('dosage_schedules');
    }
};
