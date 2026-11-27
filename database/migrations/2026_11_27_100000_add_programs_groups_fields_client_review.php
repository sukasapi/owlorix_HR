<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The flexible half of project tracking (docs/18 section 9):
 * - programs: related projects under one name, such as the episodes of one series or the jobs of one client;
 * - a group inside a project (scene SC01, page set, sprint) that sub projects can share;
 * - extra fields per kind of sub project (duration in frames, render device), with values on each sub project;
 * - per stage of a kind: optional (not ticked by default) and client review (a client decision after the lead's);
 * - on tasks: whether the client still has to approve it, and that decision.
 */
return new class extends Migration
{
    /** Kind fields to start with, by type name and kind name: [label, type, unit] */
    private const FIELDS = [
        'Serial / film animasi' => ['Shot' => [['Durasi', 'number', 'f'], ['Render device', 'text', null], ['Prioritas', 'checkbox', null]]],
        'Iklan / komersial' => ['Shot' => [['Durasi', 'number', 'f'], ['Render device', 'text', null], ['Prioritas', 'checkbox', null]]],
    ];

    /** Stages that are optional, and stages the client approves, by type name and kind name */
    private const OPTIONAL = [
        'Serial / film animasi' => ['Shot' => ['FX']],
        'Iklan / komersial' => ['Shot' => ['FX']],
        'Desain grafis / web' => ['Desain' => ['Revisi']],
    ];

    private const CLIENT = [
        'Serial / film animasi' => ['Pra-produksi' => ['Naskah', 'Shotlist', 'Storyboard', 'Animatic', 'Scoring'], 'Pasca-produksi' => ['Editing']],
        'Iklan / komersial' => ['Pra-produksi' => ['Naskah', 'Storyboard', 'Animatic'], 'Pasca-produksi' => ['Editing']],
        'Desain grafis / web' => ['Desain' => ['Konsep', 'Desain', 'File final'], 'Web' => ['Wireframe', 'Desain UI', 'QA']],
    ];

    public function up(): void
    {
        Schema::create('programs', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->unique();
            $table->string('description', 1000)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->foreignId('program_id')->nullable()->after('project_type_id')->constrained('programs')->nullOnDelete();
        });

        Schema::table('sub_projects', function (Blueprint $table) {
            $table->string('group_name', 60)->nullable()->after('part_id');
            $table->json('field_values')->nullable()->after('description');
        });

        Schema::table('project_type_part_stages', function (Blueprint $table) {
            $table->boolean('is_optional')->default(false);
            $table->boolean('client_review')->default(false);
        });

        Schema::create('project_type_part_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('part_id')->constrained('project_type_parts')->cascadeOnDelete();
            $table->string('label', 40);
            $table->enum('type', ['number', 'text', 'select', 'checkbox']);
            $table->string('unit', 12)->nullable();
            $table->json('options')->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::table('tasks', function (Blueprint $table) {
            $table->boolean('client_review')->default(false)->after('evidence_required');
            $table->dateTime('client_approved_at')->nullable()->after('client_review');
            $table->foreignId('client_approved_by')->nullable()->after('client_approved_at')->constrained('users')->nullOnDelete();
            $table->text('client_note')->nullable()->after('client_approved_by');
        });

        $this->seed();
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('client_approved_by');
            $table->dropColumn(['client_review', 'client_approved_at', 'client_note']);
        });

        Schema::dropIfExists('project_type_part_fields');

        Schema::table('project_type_part_stages', function (Blueprint $table) {
            $table->dropColumn(['is_optional', 'client_review']);
        });

        Schema::table('sub_projects', function (Blueprint $table) {
            $table->dropColumn(['group_name', 'field_values']);
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->dropConstrainedForeignId('program_id');
        });

        Schema::dropIfExists('programs');
    }

    /** Matches the starting types by name; a type or kind the owner already renamed is left alone. */
    private function seed(): void
    {
        $now = now();

        foreach (self::FIELDS as $typeName => $parts) {
            foreach ($parts as $partName => $fields) {
                $partId = $this->partId($typeName, $partName);

                if ($partId === null) {
                    continue;
                }

                foreach ($fields as $i => [$label, $type, $unit]) {
                    DB::table('project_type_part_fields')->insert([
                        'part_id' => $partId,
                        'label' => $label,
                        'type' => $type,
                        'unit' => $unit,
                        'sort' => $i + 1,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }

        foreach (['is_optional' => self::OPTIONAL, 'client_review' => self::CLIENT] as $column => $map) {
            foreach ($map as $typeName => $parts) {
                foreach ($parts as $partName => $stageNames) {
                    $partId = $this->partId($typeName, $partName);

                    if ($partId === null) {
                        continue;
                    }

                    $stageIds = DB::table('pipeline_stages')->whereIn('name', $stageNames)->pluck('id');
                    DB::table('project_type_part_stages')->where('part_id', $partId)->whereIn('stage_id', $stageIds)->update([$column => true]);
                }
            }
        }
    }

    private function partId(string $typeName, string $partName): ?int
    {
        $id = DB::table('project_type_parts')
            ->join('project_types', 'project_types.id', '=', 'project_type_parts.project_type_id')
            ->where('project_types.name', $typeName)
            ->where('project_type_parts.name', $partName)
            ->value('project_type_parts.id');

        return $id === null ? null : (int) $id;
    }
};
