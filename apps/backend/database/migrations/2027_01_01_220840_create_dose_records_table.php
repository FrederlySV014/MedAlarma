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
        Schema::create('dose_records', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('administration_type', 16);
            $table->foreignUuid('scheduled_dose_id')->nullable()->constrained('scheduled_doses')->restrictOnDelete();
            $table->foreignUuid('treatment_medication_id')->constrained('treatment_medications')->restrictOnDelete();
            $table->foreignUuid('patient_id')->constrained('patient_profiles')->restrictOnDelete();
            $table->foreignUuid('recorded_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('record_type', 24);
            $table->string('outcome', 24);
            $table->uuid('supersedes_record_id')->nullable();
            $table->text('correction_reason')->nullable();
            $table->decimal('quantity_taken', 10, 3)->nullable();
            $table->string('quantity_unit', 32)->nullable();
            $table->text('note')->nullable();
            $table->string('source', 16);
            $table->uuid('client_event_id')->unique();
            $table->timestampTz('recorded_at_device');
            $table->timestampTz('synced_at')->useCurrent();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['patient_id', 'recorded_at_device'], 'dr_patient_recorded_index');
            $table->index('treatment_medication_id', 'dr_tm_index');
        });

        Schema::table('dose_records', function (Blueprint $table) {
            $table->foreign('supersedes_record_id')
                ->references('id')
                ->on('dose_records')
                ->restrictOnDelete();
        });

        Schema::table('scheduled_doses', function (Blueprint $table) {
            $table->foreign('current_dose_record_id')
                ->references('id')
                ->on('dose_records')
                ->restrictOnDelete();
        });

        DB::statement('ALTER TABLE dose_records ALTER COLUMN id SET DEFAULT uuidv7()');
        DB::statement("ALTER TABLE dose_records ADD CONSTRAINT dr_administration_type_check CHECK (administration_type IN ('scheduled', 'prn'))");
        DB::statement("ALTER TABLE dose_records ADD CONSTRAINT dr_admin_scheduled_link_check CHECK ((administration_type = 'scheduled' AND scheduled_dose_id IS NOT NULL) OR (administration_type = 'prn' AND scheduled_dose_id IS NULL))");
        DB::statement("ALTER TABLE dose_records ADD CONSTRAINT dr_record_type_check CHECK (record_type IN ('declaration', 'correction', 'system_missed'))");
        DB::statement("ALTER TABLE dose_records ADD CONSTRAINT dr_outcome_check CHECK (outcome IN ('confirmed', 'skipped', 'unable_to_confirm', 'missed'))");
        DB::statement("ALTER TABLE dose_records ADD CONSTRAINT dr_source_check CHECK (source IN ('mobile', 'web', 'system'))");
        DB::statement("ALTER TABLE dose_records ADD CONSTRAINT dr_system_missed_coherence_check CHECK ((record_type = 'system_missed' AND administration_type = 'scheduled' AND outcome = 'missed' AND source = 'system' AND recorded_by_user_id IS NULL) OR (record_type IN ('declaration', 'correction') AND outcome IN ('confirmed', 'skipped', 'unable_to_confirm') AND source IN ('mobile', 'web') AND recorded_by_user_id IS NOT NULL))");
        DB::statement("ALTER TABLE dose_records ADD CONSTRAINT dr_correction_coherence_check CHECK ((record_type = 'correction' AND supersedes_record_id IS NOT NULL AND correction_reason IS NOT NULL AND length(trim(correction_reason)) > 0) OR (record_type <> 'correction' AND supersedes_record_id IS NULL))");
        DB::statement('ALTER TABLE dose_records ADD CONSTRAINT dr_no_self_supersede_check CHECK (supersedes_record_id IS NULL OR supersedes_record_id <> id)');
        DB::statement('ALTER TABLE dose_records ADD CONSTRAINT dr_quantity_taken_check CHECK (quantity_taken IS NULL OR quantity_taken > 0)');
        DB::statement('CREATE UNIQUE INDEX dr_single_correction_per_record_unique ON dose_records (supersedes_record_id) WHERE supersedes_record_id IS NOT NULL');
        DB::statement('CREATE INDEX dr_scheduled_dose_created_index ON dose_records (scheduled_dose_id, created_at DESC) WHERE scheduled_dose_id IS NOT NULL');

        // PostgreSQL trigger enforcing cross-table integrity for scheduled_doses & supersedes_record_id
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION enforce_dose_records_integrity()
            RETURNS TRIGGER AS $$
            DECLARE
                sd_patient_id uuid;
                sd_tm_id uuid;
                prev_rec RECORD;
            BEGIN
                IF NEW.administration_type = 'scheduled' THEN
                    SELECT patient_id, treatment_medication_id
                    INTO sd_patient_id, sd_tm_id
                    FROM scheduled_doses
                    WHERE id = NEW.scheduled_dose_id;

                    IF sd_patient_id IS DISTINCT FROM NEW.patient_id
                       OR sd_tm_id IS DISTINCT FROM NEW.treatment_medication_id THEN
                        RAISE EXCEPTION 'dose_records patient_id/treatment_medication_id must match scheduled_doses';
                    END IF;
                END IF;

                IF NEW.supersedes_record_id IS NOT NULL THEN
                    SELECT patient_id, treatment_medication_id, scheduled_dose_id, administration_type
                    INTO prev_rec
                    FROM dose_records
                    WHERE id = NEW.supersedes_record_id;

                    IF NOT FOUND THEN
                        RAISE EXCEPTION 'supersedes_record_id does not exist';
                    END IF;

                    IF prev_rec.patient_id IS DISTINCT FROM NEW.patient_id
                       OR prev_rec.treatment_medication_id IS DISTINCT FROM NEW.treatment_medication_id
                       OR prev_rec.scheduled_dose_id IS DISTINCT FROM NEW.scheduled_dose_id
                       OR prev_rec.administration_type IS DISTINCT FROM NEW.administration_type THEN
                        RAISE EXCEPTION 'supersedes_record_id must belong to the same patient, regimen, and dose';
                    END IF;
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER trg_dose_records_integrity
            BEFORE INSERT ON dose_records
            FOR EACH ROW
            EXECUTE FUNCTION enforce_dose_records_integrity();
        SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS trg_dose_records_integrity ON dose_records;');
        DB::unprepared('DROP FUNCTION IF EXISTS enforce_dose_records_integrity();');

        Schema::table('scheduled_doses', function (Blueprint $table) {
            $table->dropForeign(['current_dose_record_id']);
        });

        Schema::dropIfExists('dose_records');
    }
};
