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
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('actor_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignUuid('patient_id')->nullable()->constrained('patient_profiles')->restrictOnDelete();
            $table->string('event_category', 24);
            $table->string('action', 80);
            $table->string('entity_type', 80);
            $table->uuid('entity_id')->nullable();
            $table->jsonb('metadata')->default(DB::raw("'{}'::jsonb"));
            $table->ipAddress('ip_address')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['entity_type', 'entity_id'], 'audit_logs_entity_index');
        });

        DB::statement('ALTER TABLE audit_logs ALTER COLUMN id SET DEFAULT uuidv7()');
        DB::statement("ALTER TABLE audit_logs ADD CONSTRAINT audit_logs_category_check CHECK (event_category IN ('mutation', 'sensitive_read', 'auth', 'consent'))");
        DB::statement('CREATE INDEX audit_logs_patient_created_index ON audit_logs (patient_id, created_at DESC)');
        DB::statement('CREATE INDEX audit_logs_actor_created_index ON audit_logs (actor_user_id, created_at DESC)');
        DB::statement('CREATE INDEX audit_logs_category_created_index ON audit_logs (event_category, created_at DESC)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
