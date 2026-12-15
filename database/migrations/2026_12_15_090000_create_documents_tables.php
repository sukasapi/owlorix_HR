<?php

use App\Modules\Documents\Templates\DefaultTemplates;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Documents module (docs/20): internship records, document templates built in the editor, uploaded images, issued
 * documents with their stored PDF, and the yearly counters behind letter numbers. Seeds the starting templates.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('internships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('institution', 150);
            $table->string('program', 120)->nullable();
            $table->string('student_number', 40)->nullable();
            $table->string('division', 120)->nullable();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->foreignId('mentor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('school_supervisor', 120)->nullable();
            $table->string('request_letter_number', 80)->nullable();
            // Scores per aspect as [{aspect, score}], kept as given even when the aspect list in settings changes later
            $table->json('assessment')->nullable();
            $table->foreignId('assessed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('assessed_at', 3)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'starts_on']);
        });

        Schema::create('document_assets', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('path');
            $table->string('mime', 40);
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('document_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('kind', 20);
            $table->string('audience', 20);
            $table->string('paper', 10);
            $table->string('orientation', 10);
            $table->string('locale', 2)->default('id');
            $table->json('layout');
            $table->string('number_series', 30);
            $table->string('number_format', 120);
            $table->string('signer_name', 120)->nullable();
            $table->string('signer_title', 120)->nullable();
            $table->json('manual_fields')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('issued_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('template_id')->constrained('document_templates')->restrictOnDelete();
            $table->foreignId('recipient_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('internship_id')->nullable()->constrained('internships')->nullOnDelete();
            $table->string('title', 120);
            $table->string('number', 120)->unique();
            $table->string('series', 30);
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('sequence');
            $table->date('issued_on');
            $table->string('kind', 20);
            $table->string('locale', 2);
            $table->string('paper', 10);
            $table->string('orientation', 10);
            // Copied from the template when issued, so later template edits never change an issued document
            $table->json('layout');
            $table->string('signer_name', 120)->nullable();
            $table->string('signer_title', 120)->nullable();
            $table->json('manual_values')->nullable();
            // The values the stored PDF was made from; a different set on the next download makes a new PDF
            $table->json('values');
            $table->char('values_hash', 64);
            $table->string('pdf_path')->nullable();
            $table->dateTime('pdf_rendered_at', 3)->nullable();
            $table->string('verify_code', 24)->unique();
            $table->string('status', 10)->default('issued');
            $table->dateTime('revoked_at', 3)->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('revoke_reason', 300)->nullable();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['series', 'year', 'sequence']);
            $table->index(['recipient_id', 'issued_on']);
            $table->index(['status', 'issued_on']);
        });

        Schema::create('document_number_counters', function (Blueprint $table) {
            $table->string('series', 30);
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('last_number')->default(0);
            $table->primary(['series', 'year']);
        });

        $now = now();
        foreach (DefaultTemplates::all() as $template) {
            // one_for_all arrives with the next migration, which also sets it
            DB::table('document_templates')->insert([
                ...Arr::except($template, ['one_for_all']),
                'layout' => json_encode($template['layout']),
                'manual_fields' => json_encode($template['manual_fields'] ?? []),
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('document_number_counters');
        Schema::dropIfExists('issued_documents');
        Schema::dropIfExists('document_templates');
        Schema::dropIfExists('document_assets');
        Schema::dropIfExists('internships');
    }
};
