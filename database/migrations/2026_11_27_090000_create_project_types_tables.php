<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Project types (docs/18): a type names the kinds of sub project it has (Aset, Shot, Deliverable) and the pipeline
 * stages each kind goes through, so every project of that type is built the same way. Team Leads and up edit them at
 * /admin/jenis-proyek; the rows below are a starting point.
 */
return new class extends Migration
{
    /**
     * Stages the starting types need that the pipeline did not have yet: [phase, name, the stage it comes after]. No
     * "after" means the end of the phase. Studio trackers name LRC (lighting, render, comp) as one stage per shot.
     */
    private const NEW_STAGES = [
        ['pre_production', 'Standar produksi', 'Naskah'],
        ['pre_production', 'Shotlist', 'Standar produksi'],
        ['pre_production', 'Scoring', 'Animatic'],
        ['pre_production', 'Brief', null],
        ['pre_production', 'Konsep', null],
        ['pre_production', 'Wireframe', null],
        ['production', 'LRC', 'Render'],
        ['production', 'Desain', null],
        ['production', 'Desain UI', null],
        ['production', 'Development', null],
        ['post_production', 'QC', 'Color grading'],
        ['post_production', 'Revisi', null],
        ['post_production', 'QA', null],
        ['post_production', 'File final', null],
    ];

    /** Type name => [description, [sub project kind => stage names in pipeline order]] */
    private const TYPES = [
        'Serial / film animasi' => ['Satu proyek per episode: pra-produksi, aset, shot, dan pasca-produksi.', [
            'Pra-produksi' => ['Naskah', 'Standar produksi', 'Shotlist', 'Storyboard', 'Animatic', 'Scoring'],
            'Aset' => ['Desain karakter', 'Modeling', 'Texturing', 'Rigging'],
            'Shot' => ['Layout', 'Animasi', 'FX', 'LRC'],
            'Pasca-produksi' => ['Editing', 'QC'],
        ]],
        'Iklan / komersial' => ['Beberapa shot dan aset untuk satu klien.', [
            'Pra-produksi' => ['Naskah', 'Storyboard', 'Animatic'],
            'Aset' => ['Desain karakter', 'Modeling', 'Texturing', 'Rigging'],
            'Shot' => ['Layout', 'Animasi', 'FX', 'LRC'],
            'Pasca-produksi' => ['Editing', 'Sound', 'QC'],
        ]],
        'Desain grafis / web' => ['Deliverable desain dan halaman web dengan putaran revisi.', [
            'Desain' => ['Brief', 'Konsep', 'Desain', 'Revisi', 'File final'],
            'Web' => ['Brief', 'Wireframe', 'Desain UI', 'Development', 'QA'],
        ]],
        'Internal' => ['Showreel, R&D, pelatihan, dan kegiatan studio.', [
            'Kegiatan' => [],
        ]],
    ];

    public function up(): void
    {
        Schema::create('project_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->string('description', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // A kind of sub project inside a type: Aset, Shot, Deliverable
        Schema::create('project_type_parts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_type_id')->constrained('project_types')->cascadeOnDelete();
            $table->string('name', 60);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->unique(['project_type_id', 'name']);
        });

        // The stages a kind of sub project goes through; shown in pipeline order. A stage that is deleted (only
        // possible while no task uses it) simply leaves the kinds it was on.
        Schema::create('project_type_part_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('part_id')->constrained('project_type_parts')->cascadeOnDelete();
            $table->foreignId('stage_id')->constrained('pipeline_stages')->cascadeOnDelete();
            $table->unique(['part_id', 'stage_id']);
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->foreignId('project_type_id')->nullable()->after('status')->constrained('project_types')->nullOnDelete();
        });

        Schema::table('sub_projects', function (Blueprint $table) {
            $table->foreignId('part_id')->nullable()->after('project_id')->constrained('project_type_parts')->nullOnDelete();
        });

        $this->seed();
    }

    public function down(): void
    {
        Schema::table('sub_projects', function (Blueprint $table) {
            $table->dropConstrainedForeignId('part_id');
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->dropConstrainedForeignId('project_type_id');
        });

        Schema::dropIfExists('project_type_part_stages');
        Schema::dropIfExists('project_type_parts');
        Schema::dropIfExists('project_types');

        // The added stages stay: tasks may use them by now
    }

    private function seed(): void
    {
        $now = now();

        foreach (self::NEW_STAGES as [$phase, $name, $after]) {
            if (DB::table('pipeline_stages')->where('name', $name)->exists()) {
                continue;
            }

            $afterSort = $after === null ? null : DB::table('pipeline_stages')->where('phase', $phase)->where('name', $after)->value('sort');

            if ($afterSort === null) {
                $sort = (int) DB::table('pipeline_stages')->where('phase', $phase)->max('sort') + 1;
            } else {
                // Make room right after the named stage
                DB::table('pipeline_stages')->where('phase', $phase)->where('sort', '>', $afterSort)->increment('sort');
                $sort = (int) $afterSort + 1;
            }

            DB::table('pipeline_stages')->insert(['phase' => $phase, 'name' => $name, 'sort' => $sort, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        }

        // Stages are matched by name; one the owner renamed or removed is skipped instead of failing the migration
        $stageIds = DB::table('pipeline_stages')->pluck('id', 'name');
        $typeSort = 0;

        foreach (self::TYPES as $typeName => [$description, $parts]) {
            $typeId = DB::table('project_types')->insertGetId([
                'name' => $typeName,
                'description' => $description,
                'is_active' => true,
                'sort' => ++$typeSort,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $partSort = 0;

            foreach ($parts as $partName => $stages) {
                $partId = DB::table('project_type_parts')->insertGetId([
                    'project_type_id' => $typeId,
                    'name' => $partName,
                    'sort' => ++$partSort,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $rows = collect($stages)
                    ->filter(fn (string $stage) => isset($stageIds[$stage]))
                    ->map(fn (string $stage) => ['part_id' => $partId, 'stage_id' => $stageIds[$stage]])
                    ->values()
                    ->all();

                if ($rows !== []) {
                    DB::table('project_type_part_stages')->insert($rows);
                }
            }
        }
    }
};
