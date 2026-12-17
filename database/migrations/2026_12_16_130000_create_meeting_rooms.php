<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ruang rapat: rooms Superadmin sets, each opening a voice channel or call outside the app. A jadwal takes place in a
 * room or has its own link, and a person's status says which room they entered.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meeting_rooms', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->string('kind', 20);
            $table->string('url', 500);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('schedules', function (Blueprint $table) {
            // At most one of the two is set, and only on entries with a time of day
            $table->foreignId('meeting_room_id')->nullable()->after('note')->constrained()->restrictOnDelete();
            $table->string('meeting_url', 500)->nullable()->after('meeting_room_id');
        });

        Schema::table('presence_statuses', function (Blueprint $table) {
            $table->foreignId('meeting_room_id')->nullable()->after('note')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('presence_statuses', fn (Blueprint $table) => $table->dropConstrainedForeignId('meeting_room_id'));
        Schema::table('schedules', function (Blueprint $table) {
            $table->dropConstrainedForeignId('meeting_room_id');
            $table->dropColumn('meeting_url');
        });
        Schema::dropIfExists('meeting_rooms');
    }
};
