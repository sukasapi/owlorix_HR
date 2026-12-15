<?php

use App\Modules\Documents\Templates\DefaultTemplates;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One letter for many interns (owner, 15 Dec 2026, docs/20 section 12.8): the sending institution on the internship,
 * templates that make one letter for everyone chosen, and the people a letter lists. Built-in templates nobody has
 * edited yet take the reworked layouts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('internships', function (Blueprint $table) {
            // Who sent the intern, as written on the letter's address; empty means the campus or school
            $table->string('sender_institution', 300)->nullable()->after('institution');
        });

        Schema::table('document_templates', function (Blueprint $table) {
            $table->boolean('one_for_all')->default(false)->after('audience');
        });

        Schema::table('issued_documents', function (Blueprint $table) {
            // The sending institution as issued: typed on the issue page, so later edits to an internship leave it
            $table->string('sender_institution', 300)->nullable()->after('internship_id');
        });

        Schema::create('issued_document_people', function (Blueprint $table) {
            $table->id();
            $table->foreignId('issued_document_id')->constrained('issued_documents')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('internship_id')->nullable()->constrained('internships')->nullOnDelete();
            $table->unsignedSmallInteger('position');
            $table->timestamps();

            $table->unique(['issued_document_id', 'user_id']);
            $table->index('user_id');
        });

        $now = now();
        foreach (DefaultTemplates::all() as $template) {
            DB::table('document_templates')
                ->where('name', $template['name'])
                ->whereNull('created_by')
                ->whereNull('updated_by')
                ->update([
                    'layout' => json_encode($template['layout']),
                    'one_for_all' => $template['one_for_all'] ?? false,
                    'manual_fields' => json_encode($template['manual_fields'] ?? []),
                    'updated_at' => $now,
                ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('issued_document_people');

        Schema::table('issued_documents', fn (Blueprint $table) => $table->dropColumn('sender_institution'));
        Schema::table('document_templates', fn (Blueprint $table) => $table->dropColumn('one_for_all'));
        Schema::table('internships', fn (Blueprint $table) => $table->dropColumn('sender_institution'));
    }
};
