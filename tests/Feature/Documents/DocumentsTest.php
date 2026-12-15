<?php

use App\Modules\Documents\Models\DocumentAsset;
use App\Modules\Documents\Models\DocumentTemplate;
use App\Modules\Documents\Models\Internship;
use App\Modules\Documents\Models\IssuedDocument;
use App\Modules\Documents\Services\DocumentHtml;
use App\Modules\Documents\Services\DocumentSettings;
use App\Modules\Documents\Services\LayoutRules;
use App\Modules\Documents\Services\LetterNumber;
use App\Modules\Documents\Templates\DefaultTemplates;
use App\Modules\Identity\Access\Role;
use App\Modules\Identity\Enums\EmploymentType;
use App\Modules\Identity\Models\User;
use App\Modules\Shared\Audit\AuditLog;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

// docs/20: intern documents and the document builder. Superadmin and Project Director issue; templates are Superadmin's.

beforeEach(function () {
    Storage::fake('local');
    $this->admin = userWithRole(Role::Superadmin);
    $this->director = userWithRole(Role::ProjectDirector);
    $this->intern = User::factory()->withRole(Role::Employee)->create([
        'name' => 'Sinta Maharani', 'employment_type' => EmploymentType::Intern, 'gender' => 'female',
    ]);
    $this->internship = Internship::query()->create([
        'user_id' => $this->intern->id, 'institution' => 'Universitas Contoh', 'program' => 'Desain Komunikasi Visual',
        'student_number' => '2201001', 'division' => 'Animasi 2D', 'starts_on' => '2026-09-01', 'ends_on' => '2026-11-30',
    ]);
    $this->certificate = DocumentTemplate::query()->where('name', 'Sertifikat magang')->firstOrFail();
    $this->certificate->update(['signer_name' => 'Budi Santoso', 'signer_title' => 'Direktur']);
    app(DocumentSettings::class)->set('city', 'Yogyakarta');
});

function issueTo(User $actor, DocumentTemplate $template, array $people, string $date = '2026-12-15')
{
    return test()->actingAs($actor)->post(route('documents.store'), [
        'template_id' => $template->id,
        'issued_on' => $date,
        'recipients' => array_map(fn (User $p) => ['user_id' => $p->id, 'manual' => []], $people),
    ]);
}

describe('who may do what', function () {
    it('lets Superadmin and Project Director issue, and keeps everyone else out', function () {
        foreach ([$this->admin, $this->director] as $issuer) {
            $this->actingAs($issuer)->get(route('documents.index'))->assertOk()->assertInertia(fn ($page) => $page->component('documents/Index'));
            $this->actingAs($issuer)->get(route('documents.interns'))->assertOk();
            $this->actingAs($issuer)->get(route('documents.create'))->assertOk();
        }

        foreach ([Role::Employee, Role::TeamLead, Role::ProjectManager] as $role) {
            $this->actingAs(userWithRole($role))->get(route('documents.index'))->assertForbidden();
        }
    });

    it('keeps templates and document settings for Superadmin', function () {
        $this->actingAs($this->director)->get(route('documents.templates.index'))->assertForbidden();
        $this->actingAs($this->director)->get(route('admin.documents.settings.edit'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('documents.templates.index'))->assertOk()->assertInertia(fn ($page) => $page->component('admin/documents/Templates')->has('templates', 4));
        $this->actingAs($this->admin)->get(route('admin.documents.settings.edit'))->assertOk();
    });
});

describe('starting templates', function () {
    it('seeds four intern templates whose layouts already pass the layout rules', function () {
        $templates = DocumentTemplate::query()->orderBy('id')->get();

        expect($templates->pluck('name')->all())->toBe(collect(DefaultTemplates::all())->pluck('name')->all())
            ->and($templates->pluck('number_series')->all())->toBe(['SERT-MAG', 'SKM', 'SPM', 'PNM']);

        foreach ($templates as $template) {
            expect(LayoutRules::clean($template->layout))->toEqual($template->layout);
        }
    });
});

describe('issuing', function () {
    it('gives each document the next number of its series, stores the PDF, and writes the audit log', function () {
        issueTo($this->admin, $this->certificate, [$this->intern])->assertRedirect(route('documents.index'))->assertSessionHas('status', '1 dokumen terbit.');
        issueTo($this->director, $this->certificate, [$this->intern])->assertRedirect();
        issueTo($this->admin, $this->certificate, [$this->intern], '2027-01-04')->assertRedirect();

        $numbers = IssuedDocument::query()->orderBy('id')->pluck('number')->all();
        expect($numbers)->toBe(['001/SERT-MAG/OCL/XII/2026', '002/SERT-MAG/OCL/XII/2026', '001/SERT-MAG/OCL/I/2027']);

        $first = IssuedDocument::query()->orderBy('id')->first();
        expect($first->pdf_path)->not->toBeNull()
            ->and(Storage::disk('local')->exists($first->pdf_path))->toBeTrue()
            ->and(Storage::disk('local')->get($first->pdf_path))->toStartWith('%PDF')
            ->and($first->verify_code)->toMatch('/^[A-Z2-9]{16}$/')
            ->and($first->values['person.name'])->toBe('Sinta Maharani')
            ->and($first->values['document.city_date'])->toBe('Yogyakarta, 15 Desember 2026')
            ->and($first->values['internship.duration'])->toBe('3 bulan')
            ->and($first->signer_name)->toBe('Budi Santoso');

        expect(AuditLog::query()->where('action', 'document.issued')->count())->toBe(3);
    });

    it('issues nothing while someone lacks data, and says what is missing', function () {
        $noRecord = User::factory()->withRole(Role::Employee)->create(['name' => 'Raka', 'employment_type' => EmploymentType::Intern]);
        app(DocumentSettings::class)->set('city', '');

        issueTo($this->admin, $this->certificate, [$this->intern, $noRecord])
            ->assertSessionHasErrors(['recipients.0', 'recipients.1']);

        expect(session('errors')->get('recipients.0')[0])->toContain('Kota dan tanggal')
            ->and(session('errors')->get('recipients.1')[0])->toContain('Data magang belum diisi')
            ->and(IssuedDocument::query()->count())->toBe(0)
            ->and(DB::table('document_number_counters')->count())->toBe(0);
    });

    it('needs the signer set on the template', function () {
        $this->certificate->update(['signer_name' => null]);

        issueTo($this->admin, $this->certificate, [$this->intern])->assertSessionHasErrors('recipients.0');
        expect(session('errors')->get('recipients.0')[0])->toContain('Nama penanda tangan');
    });

    it('requires typed fields that the template marks as required', function () {
        $this->certificate->update(['manual_fields' => [['key' => 'predikat', 'label' => 'Predikat', 'required' => true]]]);

        issueTo($this->admin, $this->certificate, [$this->intern])->assertSessionHasErrors('recipients.0');

        $this->actingAs($this->admin)->post(route('documents.store'), [
            'template_id' => $this->certificate->id,
            'issued_on' => '2026-12-15',
            'recipients' => [['user_id' => $this->intern->id, 'manual' => ['predikat' => 'Sangat baik']]],
        ])->assertSessionHasNoErrors();

        expect(IssuedDocument::query()->first()->manual_values)->toBe(['predikat' => 'Sangat baik']);
    });

    it('reports missing data per person before issuing', function () {
        $noRecord = User::factory()->withRole(Role::Employee)->create(['employment_type' => EmploymentType::Intern]);

        $this->actingAs($this->director)->getJson(route('documents.check', ['template' => $this->certificate->id, 'people' => [$this->intern->id, $noRecord->id], 'issued_on' => '2026-12-15']))
            ->assertOk()
            ->assertJsonPath('first_number', '001/SERT-MAG/OCL/XII/2026')
            ->assertJsonPath('people.0.missing', [])
            ->assertJsonPath('people.1.missing.0.where', 'interns');
    });

    it('blocks an intern certificate without scores when scores are required', function () {
        app(DocumentSettings::class)->set('assessment_mode', 'required');

        issueTo($this->admin, $this->certificate, [$this->intern])->assertSessionHasErrors('recipients.0');
        expect(session('errors')->get('recipients.0')[0])->toContain('Nilai magang belum diisi');

        $this->internship->update(['assessment' => [['aspect' => 'Disiplin', 'score' => 90]]]);
        issueTo($this->admin, $this->certificate, [$this->intern])->assertSessionHasNoErrors();
    });
});

describe('the stored PDF', function () {
    it('is made again when the data behind it changed, and kept when it did not', function () {
        issueTo($this->admin, $this->certificate, [$this->intern]);
        $document = IssuedDocument::query()->firstOrFail();
        $firstPath = $document->pdf_path;

        $this->actingAs($this->admin)->get(route('documents.download', $document))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        expect($document->fresh()->pdf_path)->toBe($firstPath);

        $this->intern->update(['name' => 'Sinta Maharani Putri']);
        $this->actingAs($this->admin)->get(route('documents.download', $document))->assertOk();

        $document->refresh();
        expect($document->pdf_path)->not->toBe($firstPath)
            ->and(Storage::disk('local')->exists($firstPath))->toBeFalse()
            ->and($document->values['person.name'])->toBe('Sinta Maharani Putri')
            ->and($document->number)->toBe('001/SERT-MAG/OCL/XII/2026');

        $audit = AuditLog::query()->where('action', 'document.regenerated')->sole();
        expect($audit->before)->toBe(['person.name' => 'Sinta Maharani'])
            ->and($audit->after)->toBe(['person.name' => 'Sinta Maharani Putri']);
    });

    it('lets the recipient download only when Pengaturan dokumen allows it', function () {
        issueTo($this->admin, $this->certificate, [$this->intern]);
        $document = IssuedDocument::query()->firstOrFail();

        $this->actingAs($this->intern)->get(route('documents.download', $document))->assertForbidden();
        $this->actingAs($this->intern)->get(route('documents.mine'))->assertNotFound();

        app(DocumentSettings::class)->set('recipient_download', true);

        $this->actingAs($this->intern)->get(route('documents.download', $document))->assertOk();
        $this->actingAs($this->intern)->get(route('documents.mine'))->assertOk()->assertInertia(fn ($page) => $page->component('documents/Mine')->has('documents', 1));
        $this->actingAs($this->intern)->get(route('my-day'))->assertInertia(fn ($page) => $page->where('nav', fn ($nav) => navKeys($nav)->contains('my_documents')));
        $this->actingAs(userWithRole(Role::Employee))->get(route('documents.download', $document))->assertForbidden();
        $this->actingAs(userWithRole(Role::Employee))->get(route('my-day'))->assertInertia(fn ($page) => $page->where('nav', fn ($nav) => ! navKeys($nav)->contains('my_documents')));
    });
});

describe('revoking and verifying', function () {
    it('revokes with a reason, shows it on the public page, and stops the recipient download', function () {
        app(DocumentSettings::class)->set('recipient_download', true);
        issueTo($this->admin, $this->certificate, [$this->intern]);
        $document = IssuedDocument::query()->firstOrFail();

        $this->get(route('documents.verify', ['code' => strtolower($document->verify_code)]))
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertInertia(fn ($page) => $page->component('documents/Verify')
                ->where('document.number', $document->number)
                ->where('document.recipient', 'Sinta Maharani')
                ->where('document.period', '1 September 2026 sampai 30 November 2026')
                ->where('document.status', 'issued')
                ->missing('document.student_number'));

        $this->actingAs($this->director)->post(route('documents.revoke', $document), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->actingAs($this->director)->post(route('documents.revoke', $document), ['reason' => 'Salah divisi'])->assertSessionHasNoErrors();

        expect($document->fresh()->status->value)->toBe('revoked')
            ->and(AuditLog::query()->where('action', 'document.revoked')->exists())->toBeTrue();

        auth()->logout();
        $this->get(route('documents.verify', ['code' => $document->verify_code]))->assertInertia(fn ($page) => $page->where('document.status', 'revoked'));
        $this->actingAs($this->intern)->get(route('documents.download', $document))->assertForbidden();
        $this->actingAs($this->admin)->get(route('documents.download', $document))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    });

    it('answers 404 for an unknown code', function () {
        $this->get(route('documents.verify', ['code' => 'ABCDEFGHJKLMNPQR']))->assertNotFound()->assertInertia(fn ($page) => $page->where('document', null));
    });
});

describe('interns', function () {
    it('lists interns with their internship and saves changes to the latest one with an audit entry', function () {
        $this->actingAs($this->director)->get(route('documents.interns'))
            ->assertInertia(fn ($page) => $page->component('documents/Interns')
                ->where('interns.0.name', 'Sinta Maharani')
                ->where('interns.0.internship.institution', 'Universitas Contoh')
                ->where('assessment_mode', 'optional'));

        $this->actingAs($this->director)->put(route('documents.interns.update', $this->intern), [
            'institution' => 'Universitas Contoh', 'starts_on' => '2026-09-01', 'ends_on' => '2026-08-01',
        ])->assertSessionHasErrors('ends_on');

        $this->actingAs($this->director)->put(route('documents.interns.update', $this->intern), [
            'institution' => 'Universitas Contoh', 'program' => 'Animasi', 'starts_on' => '2026-09-01', 'ends_on' => '2026-12-31', 'mentor_id' => $this->director->id,
        ])->assertSessionHasNoErrors();

        expect($this->internship->fresh()->program)->toBe('Animasi')
            ->and($this->internship->fresh()->mentor_id)->toBe($this->director->id)
            ->and(Internship::query()->count())->toBe(1)
            ->and(AuditLog::query()->where('action', 'internship.updated')->sole()->after)->toMatchArray(['program' => 'Animasi', 'ends_on' => '2026-12-31']);
    });

    it('saves scores, turns them into a grade, and hides scores when switched off', function () {
        $this->actingAs($this->admin)->put(route('documents.interns.scores', $this->intern), [
            'scores' => [['aspect' => 'Disiplin', 'score' => 101]],
        ])->assertSessionHasErrors('scores.0.score');

        $this->actingAs($this->admin)->put(route('documents.interns.scores', $this->intern), [
            'scores' => [['aspect' => 'Disiplin', 'score' => 90], ['aspect' => 'Kerja sama', 'score' => 81]],
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->admin)->get(route('documents.interns'))
            ->assertInertia(fn ($page) => $page->where('interns.0.internship.average', 85.5)->where('interns.0.internship.grade', 'Sangat baik'));

        app(DocumentSettings::class)->set('assessment_mode', 'off');
        $this->actingAs($this->admin)->put(route('documents.interns.scores', $this->intern), ['scores' => []])->assertNotFound();
    });
});

describe('templates', function () {
    it('creates a blank template and opens the editor', function () {
        $this->actingAs($this->admin)->post(route('documents.templates.store'), [
            'name' => 'Surat keterangan kerja', 'kind' => 'letter', 'audience' => 'any', 'paper' => 'f4', 'orientation' => 'portrait',
        ])->assertRedirect();

        $template = DocumentTemplate::query()->where('name', 'Surat keterangan kerja')->sole();
        expect($template->number_series)->toBe('SKK');

        $this->actingAs($this->admin)->get(route('documents.templates.edit', $template))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('admin/documents/Editor')
                ->where('template.paper', 'f4')
                ->where('paper_sizes.f4', [215, 330])
                ->has('fonts', 4)
                ->where('variables.0.group', 'person'));
    });

    it('cleans the layout it saves and refuses a number format without the running number', function () {
        $payload = fn (array $overrides = []) => array_merge([
            'name' => 'Sertifikat magang', 'kind' => 'certificate', 'audience' => 'intern', 'paper' => 'a4', 'orientation' => 'landscape',
            'locale' => 'id', 'number_series' => 'sert-mag', 'number_format' => '{n:3}/{seri}/{tahun}', 'signer_name' => 'Budi', 'signer_title' => 'Direktur',
            'manual_fields' => [],
            'layout' => ['pages' => [['background' => ['color' => 'red'], 'elements' => [
                ['type' => 'text', 'id' => 'a', 'x' => 10, 'y' => 10, 'w' => 50, 'h' => 10, 'content' => 'Halo', 'color' => 'javascript:x', 'size' => 999, 'onclick' => 'x'],
                ['type' => 'script', 'id' => 'b'],
                ['type' => 'image', 'id' => 'c', 'asset_id' => 999999],
            ]]]],
        ], $overrides);

        $this->actingAs($this->admin)->put(route('documents.templates.update', $this->certificate), $payload(['number_format' => '{seri}/{tahun}']))->assertSessionHasErrors('number_format');
        $this->actingAs($this->admin)->put(route('documents.templates.update', $this->certificate), $payload())->assertSessionHasNoErrors();

        $layout = $this->certificate->fresh()->layout;
        expect($this->certificate->fresh()->number_series)->toBe('SERT-MAG')
            ->and($layout['pages'][0]['background']['color'])->toBe('#FFFFFF')
            ->and($layout['pages'][0]['elements'])->toHaveCount(2)
            ->and($layout['pages'][0]['elements'][0]['color'])->toBe('#1D2939')
            ->and($layout['pages'][0]['elements'][0]['size'])->toEqual(120)
            ->and($layout['pages'][0]['elements'][0])->not->toHaveKey('onclick')
            ->and($layout['pages'][0]['elements'][1]['asset_id'])->toBeNull()
            ->and(AuditLog::query()->where('action', 'document_template.updated')->exists())->toBeTrue();
    });

    it('previews the saved template as a PDF, filled or with variable names', function () {
        $this->actingAs($this->admin)->get(route('documents.templates.preview', $this->certificate))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($this->admin)->get(route('documents.templates.preview', [$this->certificate, 'person' => $this->intern->id]))->assertOk();
        $values = $this->actingAs($this->admin)->getJson(route('documents.templates.sample', [$this->certificate, 'person' => $this->intern->id]))->assertOk()->json('values');
        $today = now('Asia/Jakarta');
        $roman = ['', 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'][(int) $today->format('n')];

        expect($values['person.name'])->toBe('Sinta Maharani')
            ->and($values['document.number'])->toBe("001/SERT-MAG/OCL/{$roman}/".$today->format('Y'));
    });

    it('copies a template and switches one off so it cannot be issued', function () {
        $this->actingAs($this->admin)->post(route('documents.templates.duplicate', $this->certificate))->assertRedirect();
        expect(DocumentTemplate::query()->where('name', 'Sertifikat magang (salinan)')->exists())->toBeTrue();

        $this->actingAs($this->admin)->post(route('documents.templates.toggle', $this->certificate))->assertRedirect();
        issueTo($this->admin, $this->certificate->fresh(), [$this->intern])->assertSessionHasErrors('template_id');
    });
});

describe('images', function () {
    it('uploads an image and refuses to delete it while a template uses it', function () {
        $this->actingAs($this->admin)->post(route('documents.assets.store'), ['file' => UploadedFile::fake()->image('ttd.png', 400, 200)])->assertSessionHasNoErrors();
        $asset = DocumentAsset::query()->sole();
        expect([$asset->width, $asset->height, $asset->mime])->toBe([400, 200, 'image/png']);

        $this->actingAs($this->director)->get(route('documents.assets.show', $asset))->assertOk();
        $this->actingAs(userWithRole(Role::Employee))->get(route('documents.assets.show', $asset))->assertForbidden();

        $layout = $this->certificate->layout;
        $layout['pages'][0]['elements'][] = ['id' => 'sig', 'type' => 'image', 'source' => 'asset', 'asset_id' => $asset->id, 'fit' => 'contain', 'x' => 1, 'y' => 1, 'w' => 10, 'h' => 10, 'name' => '', 'locked' => false, 'hidden' => false];
        $this->certificate->update(['layout' => $layout]);

        $this->actingAs($this->admin)->delete(route('documents.assets.destroy', $asset))->assertSessionHasErrors('asset');

        issueTo($this->admin, $this->certificate, [$this->intern])->assertSessionHasNoErrors();

        $this->certificate->update(['layout' => DefaultTemplates::all()[0]['layout']]);
        $this->actingAs($this->admin)->delete(route('documents.assets.destroy', $asset))->assertSessionHasErrors('asset');
    });
});

describe('settings', function () {
    it('saves the letterhead and options, audits each change, and uses the organization code in numbers', function () {
        $this->actingAs($this->admin)->put(route('admin.documents.settings.update'), [
            'legal_name' => 'PT Contoh Kreasi', 'address' => 'Jl. Contoh 1', 'city' => 'Yogyakarta', 'phone' => '', 'email' => '', 'website' => '',
            'org_code' => 'PTCK', 'recipient_download' => true, 'assessment_mode' => 'optional', 'assessment_aspects' => ['Disiplin', 'Disiplin'],
        ])->assertSessionHasErrors('assessment_aspects.1');

        $this->actingAs($this->admin)->put(route('admin.documents.settings.update'), [
            'legal_name' => 'PT Contoh Kreasi', 'address' => 'Jl. Contoh 1', 'city' => 'Yogyakarta', 'phone' => '', 'email' => '', 'website' => '',
            'org_code' => 'PTCK', 'recipient_download' => true, 'assessment_mode' => 'optional', 'assessment_aspects' => ['Disiplin'],
        ])->assertSessionHasNoErrors();

        $settings = app(DocumentSettings::class);
        expect($settings->legalName())->toBe('PT Contoh Kreasi')
            ->and($settings->recipientDownload())->toBeTrue()
            ->and($settings->aspects())->toBe(['Disiplin'])
            ->and(AuditLog::query()->where('action', 'document_settings.updated')->count())->toBe(5);

        issueTo($this->admin, $this->certificate, [$this->intern]);
        expect(IssuedDocument::query()->value('number'))->toBe('001/SERT-MAG/PTCK/XII/2026');
    });
});

describe('letter numbers and text', function () {
    it('formats numbers and accepts only formats with the running number and the year', function () {
        $numbers = app(LetterNumber::class);

        expect($numbers->format('{n:3}/{seri}/{kode}/{romawi}/{bulan}/{tahun}', 7, 'SKM', CarbonImmutable::parse('2026-04-02')))->toBe('007/SKM/OCL/IV/04/2026')
            ->and(LetterNumber::valid('{n}/{tahun}'))->toBeTrue()
            ->and(LetterNumber::valid('{seri}/{tahun}'))->toBeFalse()
            ->and(LetterNumber::valid('{n}/{tahun}/{oops}'))->toBeFalse();
    });

    it('escapes template text and values before adding bold', function () {
        $html = new DocumentHtml(['person.name' => '<b>**Raka**</b>'], [], null, null, fn () => 0.0);

        expect($html->rich("Halo **{{person.name}}**\n<script>x</script>"))
            ->toBe("Halo <strong>&lt;b&gt;&#42;&#42;Raka&#42;&#42;&lt;/b&gt;</strong><br>\n&lt;script&gt;x&lt;/script&gt;");
    });
});
