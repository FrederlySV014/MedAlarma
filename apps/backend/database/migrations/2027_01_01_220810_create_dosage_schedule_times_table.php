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
        Schema::create('dosage_schedule_times', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('dosage_schedule_id')->constrained('dosage_schedules')->restrictOnDelete();
            $table->time('time_of_day');
            $table->smallInteger('sort_order')->default(0);
            $table->timestampTz('created_at')->useCurrent();

            $table->unique(['dosage_schedule_id', 'time_of_day'], 'dst_schedule_time_unique');
        });

        DB::statement('ALTER TABLE dosage_schedule_times ALTER COLUMN id SET DEFAULT uuidv7()');
        DB::statement('ALTER TABLE dosage_schedule_times ADD CONSTRAINT dst_sort_order_check CHECK (sort_order >= 0)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('dosage_schedule_times');
    }
};
