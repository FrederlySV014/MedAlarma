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
        Schema::create('treatments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('patient_id')->constrained('patient_profiles')->restrictOnDelete();
            $table->string('name', 160);
            $table->text('instructions')->nullable();
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->string('status', 24)->default('active');
            $table->foreignUuid('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();

            $table->index(['patient_id', 'status'], 'treatments_patient_status_index');
        });

        DB::statement('ALTER TABLE treatments ALTER COLUMN id SET DEFAULT uuidv7()');
        DB::statement("ALTER TABLE treatments ADD CONSTRAINT treatments_status_check CHECK (status IN ('active', 'paused', 'completed', 'cancelled'))");
        DB::statement('ALTER TABLE treatments ADD CONSTRAINT treatments_date_range_check CHECK (end_date IS NULL OR end_date >= start_date)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('treatments');
    }
};
