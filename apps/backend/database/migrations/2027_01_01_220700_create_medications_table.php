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
        Schema::create('medications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('scope', 16);
            $table->foreignUuid('patient_id')->nullable()->constrained('patient_profiles')->restrictOnDelete();
            $table->string('name', 160);
            $table->string('active_ingredient', 160)->nullable();
            $table->decimal('strength_value', 10, 3)->nullable();
            $table->string('strength_unit', 32)->nullable();
            $table->string('strength_display', 120)->nullable();
            $table->string('pharmaceutical_form', 80)->nullable();
            $table->string('default_inventory_unit', 32)->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignUuid('created_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
        });

        DB::statement('ALTER TABLE medications ALTER COLUMN id SET DEFAULT uuidv7()');
        DB::statement("ALTER TABLE medications ADD CONSTRAINT medications_scope_check CHECK (scope IN ('platform', 'personal'))");
        DB::statement("ALTER TABLE medications ADD CONSTRAINT medications_scope_owner_check CHECK ((scope = 'platform' AND patient_id IS NULL) OR (scope = 'personal' AND patient_id IS NOT NULL))");
        DB::statement('ALTER TABLE medications ADD CONSTRAINT medications_strength_value_check CHECK (strength_value IS NULL OR strength_value > 0)');
        DB::statement('CREATE INDEX medications_scope_active_name_index ON medications (scope, is_active, lower(name))');
        DB::statement("CREATE INDEX medications_personal_patient_index ON medications (patient_id, is_active) WHERE scope = 'personal'");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('medications');
    }
};
