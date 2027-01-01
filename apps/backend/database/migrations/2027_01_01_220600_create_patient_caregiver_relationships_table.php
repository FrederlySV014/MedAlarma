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
        Schema::create('patient_caregiver_relationships', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('patient_id')->constrained('patient_profiles')->restrictOnDelete();
            $table->foreignUuid('caregiver_id')->constrained('caregiver_profiles')->restrictOnDelete();
            $table->boolean('is_primary')->default(false);
            $table->string('status', 24)->default('pending');
            $table->string('relationship_label', 64)->nullable();
            $table->foreignUuid('initiated_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestampTz('invited_at')->useCurrent();
            $table->timestampTz('accepted_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->foreignUuid('revoked_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('revocation_reason')->nullable();
            $table->timestampsTz();

            $table->index(['caregiver_id', 'status'], 'pcr_caregiver_status_index');
        });

        DB::statement('ALTER TABLE patient_caregiver_relationships ALTER COLUMN id SET DEFAULT uuidv7()');
        DB::statement("ALTER TABLE patient_caregiver_relationships ADD CONSTRAINT pcr_status_check CHECK (status IN ('pending', 'active', 'rejected', 'revoked'))");
        DB::statement("ALTER TABLE patient_caregiver_relationships ADD CONSTRAINT pcr_primary_active_check CHECK (NOT is_primary OR status = 'active')");
        DB::statement("CREATE UNIQUE INDEX pcr_active_or_pending_unique ON patient_caregiver_relationships (patient_id, caregiver_id) WHERE status IN ('pending', 'active')");
        DB::statement("CREATE UNIQUE INDEX pcr_single_primary_active_unique ON patient_caregiver_relationships (patient_id) WHERE is_primary = true AND status = 'active'");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('patient_caregiver_relationships');
    }
};
