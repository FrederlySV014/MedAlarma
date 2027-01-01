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
        Schema::create('alert_rules', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('relationship_id')->constrained('patient_caregiver_relationships')->restrictOnDelete();
            $table->string('trigger_type', 32);
            $table->smallInteger('delay_minutes')->default(30);
            $table->boolean('is_active')->default(true);
            $table->foreignUuid('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();

            $table->unique(['relationship_id', 'trigger_type'], 'alert_rules_rel_trigger_unique');
        });

        DB::statement('ALTER TABLE alert_rules ALTER COLUMN id SET DEFAULT uuidv7()');
        DB::statement("ALTER TABLE alert_rules ADD CONSTRAINT alert_rules_trigger_check CHECK (trigger_type IN ('dose_missed', 'dose_skipped'))");
        DB::statement('ALTER TABLE alert_rules ADD CONSTRAINT alert_rules_delay_check CHECK (delay_minutes >= 0)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('alert_rules');
    }
};
