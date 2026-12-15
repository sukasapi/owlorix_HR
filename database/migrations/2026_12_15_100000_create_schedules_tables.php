<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Jadwal (docs/21): dated events and periods that Project Managers and Project Directors put on the studio's week,
 * optionally tied to a project. Superadmin sets the kinds in Pengaturan; each kind says whether it has a time of day
 * and whether it may run over several days.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('schedule_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->boolean('uses_time')->default(true);
            $table->boolean('multi_day')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('schedule_type_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('title', 120);
            // Studio calendar dates, always set; a one-day entry has the same date twice
            $table->date('starts_on');
            $table->date('ends_on');
            // UTC, only for kinds with a time of day
            $table->dateTime('starts_at', 3)->nullable();
            $table->dateTime('ends_at', 3)->nullable();
            $table->text('note')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['starts_on', 'ends_on']);
        });

        Schema::create('schedule_people', function (Blueprint $table) {
            $table->foreignId('schedule_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();

            $table->primary(['schedule_id', 'user_id']);
            $table->index('user_id');
        });

        // Starting kinds so the form works on day one; Superadmin renames, adds, or switches them off in Pengaturan
        $now = now();
        DB::table('schedule_types')->insert([
            ['name' => 'Rapat', 'uses_time' => true, 'multi_day' => false, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Review klien', 'uses_time' => true, 'multi_day' => false, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Render', 'uses_time' => true, 'multi_day' => true, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Periode produksi', 'uses_time' => false, 'multi_day' => true, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('schedule_people');
        Schema::dropIfExists('schedules');
        Schema::dropIfExists('schedule_types');
    }
};
