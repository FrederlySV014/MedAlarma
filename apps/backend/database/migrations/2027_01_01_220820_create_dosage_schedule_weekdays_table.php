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
        Schema::create('dosage_schedule_weekdays', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('dosage_schedule_id')->constrained('dosage_schedules')->restrictOnDelete();
            $table->smallInteger('day_of_week');
            $table->timestampTz('created_at')->useCurrent();

            $table->unique(['dosage_schedule_id', 'day_of_week'], 'dsw_schedule_weekday_unique');
        });

        DB::statement('ALTER TABLE dosage_schedule_weekdays ALTER COLUMN id SET DEFAULT uuidv7()');
        DB::statement('ALTER TABLE dosage_schedule_weekdays ADD CONSTRAINT dsw_day_of_week_check CHECK (day_of_week BETWEEN 1 AND 7)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('dosage_schedule_weekdays');
    }
};
