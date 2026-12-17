<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where a PC stands (D31, rule L8), marked by Superadmin on Perangkat: `unmarked` until then, or `studio`. A string
 * instead of an enum column, because home PCs come later with their own columns (owner, signed form).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            $table->string('location', 20)->default('unmarked')->after('app_version');
            $table->foreignId('location_marked_by')->nullable()->after('location')->constrained('users')->nullOnDelete();
            $table->dateTime('location_marked_at', 3)->nullable()->after('location_marked_by');
        });
    }

    public function down(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('location_marked_by');
            $table->dropColumn(['location', 'location_marked_at']);
        });
    }
};
