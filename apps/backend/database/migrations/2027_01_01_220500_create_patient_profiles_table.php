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
        Schema::create('patient_profiles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('profile_type', 16);
            $table->string('display_name', 160);
            $table->date('birth_date')->nullable();
            $table->string('timezone', 64)->default('America/Lima');
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampTz('anonymized_at')->nullable();
            $table->timestampsTz();
        });

        DB::statement('ALTER TABLE patient_profiles ALTER COLUMN id SET DEFAULT uuidv7()');
        DB::statement("ALTER TABLE patient_profiles ADD CONSTRAINT patient_profiles_type_check CHECK (profile_type IN ('autonomous', 'dependent'))");
        DB::statement("ALTER TABLE patient_profiles ADD CONSTRAINT patient_profiles_owner_check CHECK ((profile_type = 'autonomous' AND user_id IS NOT NULL) OR (profile_type = 'dependent' AND user_id IS NULL))");
        DB::statement('CREATE UNIQUE INDEX patient_profiles_user_id_unique ON patient_profiles (user_id) WHERE user_id IS NOT NULL');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('patient_profiles');
    }
};
