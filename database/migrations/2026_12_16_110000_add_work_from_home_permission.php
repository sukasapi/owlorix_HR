<?php

use App\Modules\Identity\Access\SyncRolesAndPermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Permission to work from home (D31, W1 to W12 for the web). A leave type gets a kind, so a permission that says where
 * someone works is never counted as a day away. `shift_reviews` holds the marks a lead looks at.
 * Also gives leads the new `attendance.review_location` permission.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leave_types', function (Blueprint $table) {
            $table->enum('kind', ['absence', 'work_location'])->default('absence')->after('name');
        });

        Schema::table('leave_requests', function (Blueprint $table) {
            // `expired`: nobody decided a work from home request before its first date
            $table->enum('status', ['pending', 'approved', 'rejected', 'cancelled', 'expired'])->default('pending')->change();
        });

        $now = now();
        $fixed = ['kind' => 'work_location', 'counts_against_quota' => false, 'requires_note' => true, 'updated_at' => $now];

        // A studio may already have added its own type with this code; it keeps its name and its requests
        if (DB::table('leave_types')->where('code', 'wfh')->update($fixed) === 0) {
            DB::table('leave_types')->insert([
                ...$fixed,
                'code' => 'wfh',
                'name' => 'Kerja dari rumah',
                'is_active' => true,
                'sort' => (int) DB::table('leave_types')->max('sort') + 10,
                'created_at' => $now,
            ]);
        }

        Schema::create('shift_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shift_id')->constrained()->cascadeOnDelete();
            $table->string('flag', 30);
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('reviewed_at', 3)->nullable();
            $table->string('note', 500)->nullable();
            $table->dateTime('created_at', 3);

            $table->unique(['shift_id', 'flag']);
            $table->index('reviewed_at');
        });

        app(SyncRolesAndPermissions::class)();
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_reviews');

        DB::table('leave_requests')->where('status', 'expired')->update(['status' => 'cancelled']);

        Schema::table('leave_requests', function (Blueprint $table) {
            $table->enum('status', ['pending', 'approved', 'rejected', 'cancelled'])->default('pending')->change();
        });

        // With requests on it the type has to stay, as an ordinary one
        DB::table('leave_types')->where('code', 'wfh')->whereNotExists(
            fn ($q) => $q->from('leave_requests')->whereColumn('leave_requests.leave_type_id', 'leave_types.id'),
        )->delete();

        Schema::table('leave_types', function (Blueprint $table) {
            $table->dropColumn('kind');
        });
    }
};
