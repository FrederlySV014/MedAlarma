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
        Schema::create('treatment_medications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('treatment_id')->constrained('treatments')->restrictOnDelete();
            $table->foreignUuid('medication_id')->constrained('medications')->restrictOnDelete();
            $table->uuid('version_group_id');
            $table->integer('version_number')->default(1);
            $table->uuid('previous_version_id')->nullable();
            $table->boolean('is_current')->default(true);
            $table->timestampTz('effective_from')->useCurrent();
            $table->timestampTz('effective_to')->nullable();
            $table->string('schedule_mode', 16)->default('scheduled');
            $table->decimal('dosage_quantity', 10, 3);
            $table->string('dosage_unit', 32);
            $table->string('route', 64)->nullable();
            $table->text('instructions')->nullable();
            $table->text('prn_indication')->nullable();
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->string('status', 24)->default('active');
            $table->foreignUuid('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();

            $table->unique(['version_group_id', 'version_number'], 'tm_version_group_number_unique');
            $table->index(['treatment_id', 'is_current', 'status'], 'tm_treatment_current_status_index');
            $table->index('medication_id', 'tm_medication_index');
        });

        Schema::table('treatment_medications', function (Blueprint $table) {
            $table->foreign('previous_version_id')
                ->references('id')
                ->on('treatment_medications')
                ->restrictOnDelete();
        });

        DB::statement('ALTER TABLE treatment_medications ALTER COLUMN id SET DEFAULT uuidv7()');
        DB::statement('ALTER TABLE treatment_medications ALTER COLUMN version_group_id SET DEFAULT uuidv7()');
        DB::statement('ALTER TABLE treatment_medications ADD CONSTRAINT tm_version_number_check CHECK (version_number >= 1)');
        DB::statement('ALTER TABLE treatment_medications ADD CONSTRAINT tm_no_self_prev_check CHECK (previous_version_id IS NULL OR previous_version_id <> id)');
        DB::statement('ALTER TABLE treatment_medications ADD CONSTRAINT tm_effective_range_check CHECK (effective_to IS NULL OR effective_to >= effective_from)');
        DB::statement("ALTER TABLE treatment_medications ADD CONSTRAINT tm_schedule_mode_check CHECK (schedule_mode IN ('scheduled', 'as_needed'))");
        DB::statement('ALTER TABLE treatment_medications ADD CONSTRAINT tm_dosage_quantity_check CHECK (dosage_quantity > 0)');
        DB::statement('ALTER TABLE treatment_medications ADD CONSTRAINT tm_date_range_check CHECK (end_date IS NULL OR end_date >= start_date)');
        DB::statement("ALTER TABLE treatment_medications ADD CONSTRAINT tm_status_check CHECK (status IN ('active', 'paused', 'completed', 'cancelled', 'superseded'))");
        DB::statement("ALTER TABLE treatment_medications ADD CONSTRAINT tm_current_coherence_check CHECK ((is_current = true AND status <> 'superseded' AND effective_to IS NULL) OR (is_current = false))");
        DB::statement('CREATE UNIQUE INDEX tm_single_current_per_group_unique ON treatment_medications (version_group_id) WHERE is_current = true');
        DB::statement('CREATE UNIQUE INDEX tm_single_successor_unique ON treatment_medications (previous_version_id) WHERE previous_version_id IS NOT NULL');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('treatment_medications');
    }
};
