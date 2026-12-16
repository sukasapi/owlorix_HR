<?php

use App\Modules\Identity\Access\SyncRolesAndPermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pengumuman: what Management tells the whole studio, and who marked an important one as read. Also gives Project
 * Manager, Project Director, and Superadmin the new `announcements.manage` permission.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->string('title', 120);
            $table->text('body');
            // Important: rings the bell once and asks everyone to mark it as read
            $table->boolean('important')->default(false);
            // Goes up each time people are asked to read it again; a read mark counts for the revision it was given on
            $table->unsignedSmallInteger('revision')->default(1);
            $table->dateTime('published_at', 3);
            $table->dateTime('edited_at', 3)->nullable();
            // Last studio date it is shown as current; null has no end
            $table->date('expires_on')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();

            $table->index(['expires_on', 'published_at']);
        });

        Schema::create('announcement_reads', function (Blueprint $table) {
            $table->foreignId('announcement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('revision');
            $table->dateTime('read_at', 3);

            $table->primary(['announcement_id', 'user_id']);
        });

        app(SyncRolesAndPermissions::class)();
    }

    public function down(): void
    {
        Schema::dropIfExists('announcement_reads');
        Schema::dropIfExists('announcements');
    }
};
