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
        Schema::create('scheduled_doses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('dosage_schedule_id')->constrained('dosage_schedules')->restrictOnDelete();
            $table->foreignUuid('treatment_medication_id')->constrained('treatment_medications')->restrictOnDelete();
            $table->foreignUuid('patient_id')->constrained('patient_profiles')->restrictOnDelete();
            $table->timestampTz('scheduled_at');
            $table->string('scheduled_timezone', 64)->default('America/Lima');
            $table->date('local_date');
            $table->time('local_time');
            $table->smallInteger('grace_period_minutes')->default(60);
            $table->string('status', 24)->default('pending');
            $table->uuid('current_dose_record_id')->nullable();
            $table->string('medication_name_snapshot', 160);
            $table->string('medication_strength_snapshot', 120)->nullable();
            $table->string('pharmaceutical_form_snapshot', 80)->nullable();
            $table->decimal('dosage_quantity_snapshot', 10, 3);
            $table->string('dosage_unit_snapshot', 32);
            $table->timestampsTz();

            $table->unique(['dosage_schedule_id', 'scheduled_at'], 'sd_schedule_at_unique');
            $table->index(['patient_id', 'local_date', 'status'], 'sd_patient_date_status_index');
            $table->index(['status', 'scheduled_at'], 'sd_status_scheduled_at_index');
            $table->index('treatment_medication_id', 'sd_tm_index');
        });

        DB::statement('ALTER TABLE scheduled_doses ALTER COLUMN id SET DEFAULT uuidv7()');
        DB::statement("ALTER TABLE scheduled_doses ADD CONSTRAINT sd_status_check CHECK (status IN ('pending', 'confirmed', 'skipped', 'missed', 'cancelled', 'unable_to_confirm'))");
        DB::statement('ALTER TABLE scheduled_doses ADD CONSTRAINT sd_grace_period_check CHECK (grace_period_minutes >= 0)');
        DB::statement('ALTER TABLE scheduled_doses ADD CONSTRAINT sd_dosage_quantity_snapshot_check CHECK (dosage_quantity_snapshot > 0)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('scheduled_doses');
    }
};
