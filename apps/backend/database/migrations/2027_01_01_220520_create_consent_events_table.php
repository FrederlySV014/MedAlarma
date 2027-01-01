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
        Schema::create('consent_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('event_type', 16);
            $table->string('consent_type', 48);
            $table->string('document_version', 32);
            $table->foreignUuid('acted_by_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignUuid('subject_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignUuid('subject_patient_id')->nullable()->constrained('patient_profiles')->restrictOnDelete();
            $table->string('acting_capacity', 32);
            $table->uuid('related_consent_event_id')->nullable();
            $table->ipAddress('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->timestampTz('occurred_at')->useCurrent();
            $table->timestampTz('created_at')->useCurrent();
        });

        Schema::table('consent_events', function (Blueprint $table) {
            $table->foreign('related_consent_event_id')
                ->references('id')
                ->on('consent_events')
                ->restrictOnDelete();
        });

        DB::statement('ALTER TABLE consent_events ALTER COLUMN id SET DEFAULT uuidv7()');
        DB::statement("ALTER TABLE consent_events ADD CONSTRAINT consent_events_event_type_check CHECK (event_type IN ('granted', 'revoked'))");
        DB::statement("ALTER TABLE consent_events ADD CONSTRAINT consent_events_consent_type_check CHECK (consent_type IN ('privacy_policy', 'terms_of_service', 'health_data_processing', 'caregiver_data_sharing'))");
        DB::statement("ALTER TABLE consent_events ADD CONSTRAINT consent_events_acting_capacity_check CHECK (acting_capacity IN ('self', 'primary_caregiver_declared', 'legal_representative_declared'))");
        DB::statement('ALTER TABLE consent_events ADD CONSTRAINT consent_events_subject_check CHECK (subject_user_id IS NOT NULL OR subject_patient_id IS NOT NULL)');
        DB::statement("ALTER TABLE consent_events ADD CONSTRAINT consent_events_revocation_link_check CHECK ((event_type = 'revoked' AND related_consent_event_id IS NOT NULL) OR (event_type = 'granted' AND related_consent_event_id IS NULL))");
        DB::statement('ALTER TABLE consent_events ADD CONSTRAINT consent_events_no_self_ref_check CHECK (related_consent_event_id IS NULL OR related_consent_event_id <> id)');
        DB::statement('CREATE UNIQUE INDEX consent_events_related_unique ON consent_events (related_consent_event_id) WHERE related_consent_event_id IS NOT NULL');
        DB::statement('CREATE INDEX consent_events_subject_user_lookup ON consent_events (subject_user_id, consent_type, occurred_at DESC)');
        DB::statement('CREATE INDEX consent_events_subject_patient_lookup ON consent_events (subject_patient_id, consent_type, occurred_at DESC)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('consent_events');
    }
};
