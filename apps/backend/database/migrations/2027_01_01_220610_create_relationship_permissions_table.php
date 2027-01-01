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
        Schema::create('relationship_permissions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('relationship_id')->constrained('patient_caregiver_relationships')->restrictOnDelete();
            $table->string('permission_key', 48);
            $table->boolean('granted')->default(true);
            $table->foreignUuid('granted_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();

            $table->unique(['relationship_id', 'permission_key'], 'rp_relationship_permission_unique');
        });

        DB::statement('ALTER TABLE relationship_permissions ALTER COLUMN id SET DEFAULT uuidv7()');
        DB::statement("ALTER TABLE relationship_permissions ADD CONSTRAINT rp_permission_key_check CHECK (permission_key IN ('view_treatments', 'view_dose_history', 'manage_treatments', 'manage_reminders', 'receive_missed_dose_alerts', 'receive_skipped_dose_alerts', 'manage_dependent_profile', 'invite_caregivers', 'delegate_permissions'))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('relationship_permissions');
    }
};
