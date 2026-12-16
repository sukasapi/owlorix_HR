<?php

use App\Modules\Identity\Access\SyncRolesAndPermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Digital Studio: the status a person chose for now (one row per person, no history kept) and requests for help.
 * Also gives every role the new `studio.view` permission.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('presence_statuses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('status', 20);
            $table->string('note', 80)->nullable();
            // A status belongs to the shift it was set in: one set before the current clock-in no longer counts
            $table->dateTime('set_at', 3);
            $table->dateTime('until_at', 3)->nullable();
        });

        Schema::create('help_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('task_id')->nullable()->constrained()->nullOnDelete();
            $table->string('body', 200);
            $table->string('status', 20)->default('open');
            $table->foreignId('taken_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('taken_at', 3)->nullable();
            $table->dateTime('resolved_at', 3)->nullable();
            // Set once, when a request that nobody took is sent to the leads a second time
            $table->dateTime('escalated_at', 3)->nullable();
            $table->dateTime('created_at', 3);

            $table->index(['status', 'created_at']);
        });

        app(SyncRolesAndPermissions::class)();
    }

    public function down(): void
    {
        Schema::dropIfExists('help_requests');
        Schema::dropIfExists('presence_statuses');
    }
};
