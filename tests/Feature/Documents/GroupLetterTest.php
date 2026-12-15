<?php

use App\Modules\Documents\Models\DocumentTemplate;
use App\Modules\Documents\Models\Internship;
use App\Modules\Documents\Models\IssuedDocument;
use App\Modules\Documents\Services\DocumentSettings;
use App\Modules\Documents\Services\LayoutRules;
use App\Modules\Documents\Services\PeopleTable;
use App\Modules\Documents\Services\VariableCatalog;
use App\Modules\Identity\Access\Role;
use App\Modules\Identity\Enums\EmploymentType;
use App\Modules\Identity\Models\User;
use App\Modules\Shared\Audit\AuditLog;
use Illuminate\Support\Facades\Storage;

// docs/20 section 12.8: one acceptance letter for everyone a campus sent, addressed to the sending institution.

beforeEach(function () {
    Storage::fake('local');
    $this->admin = userWithRole(Role::Superadmin);
    $this->director = userWithRole(Role::ProjectDirector);
    $this->letter = DocumentTemplate::query()->where('name', 'Surat penerimaan magang')->firstOrFail();
    $this->letter->update(['signer_name' => 'Budi Santoso', 'signer_title' => 'Direktur']);
    app(DocumentSettings::class)->set('city', 'Yogyakarta');

    $this->interns = collect([['Alya Prameswari', '2311200001'], ['Bagas Nugroho', '2311200002'], ['Citra Lestari', '2311200003']])
        ->map(function (array $row) {
            $user = User::factory()->withRole(Role::Employee)->create(['name' => $row[0], 'employment_type' => EmploymentType::Intern]);
            Internship::query()->create([
                'user_id' => $user->id, 'institution' => 'Institut Seni Indonesia Yogyakarta', 'program' => 'Animasi',
                'student_number' => $row[1], 'starts_on' => '2026-09-01', 'ends_on' => '2026-11-30', 'request_letter_number' => '045/DKV/2026',
            ]);

            return $user;
        });
});

function issueLetter(User $actor, DocumentTemplate $template, iterable $people, ?string $sender = 'Program Studi Animasi, ISI Yogyakarta')
{
    return test()->actingAs($actor)->post(route('documents.store'), [
        'template_id' => $template->id,
        'issued_on' => '2026-12-15',
        'recipients' => collect($people)->map(fn (User $p) => ['user_id' => $p->id, 'manual' => []])->values()->all(),
        ...($sender === null ? [] : ['sender_institution' => $sender]),
    ]);
}

it('issues one letter with one number for everyone chosen, in the order chosen', function () {
    $people = $this->interns->reverse()->values();

    issueLetter($this->director, $this->letter, $people)
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', '1 surat terbit untuk 3 orang.');

    $document = IssuedDocument::query()->sole();
    $rows = json_decode($document->values[VariableCatalog::PEOPLE], true);

    expect($document->recipient_id)->toBe($people[0]->id)
        ->and($document->sender_institution)->toBe('Program Studi Animasi, ISI Yogyakarta')
        ->and($document->number)->toStartWith('001/SPM/')
        ->and($document->people->pluck('user_id')->all())->toBe($people->pluck('id')->all())
        ->and(array_column($rows, 'name'))->toBe(['Citra Lestari', 'Bagas Nugroho', 'Alya Prameswari'])
        ->and(array_column($rows, 'student_number'))->toBe(['2311200003', '2311200002', '2311200001'])
        ->and($document->values['internship.sender_institution'])->toBe('Program Studi Animasi, ISI Yogyakarta')
        ->and(Storage::disk('local')->exists($document->pdf_path))->toBeTrue()
        ->and(AuditLog::query()->where('action', 'document.issued')->sole()->after)
        ->toMatchArray(['people' => $people->pluck('id')->all(), 'sender_institution' => 'Program Studi Animasi, ISI Yogyakarta']);
});

it('issues nothing while someone lacks data or what the letter shares differs between them', function () {
    Internship::query()->where('user_id', $this->interns[1]->id)->update(['student_number' => null]);
    Internship::query()->where('user_id', $this->interns[2]->id)->update(['starts_on' => '2026-10-01']);

    issueLetter($this->director, $this->letter, $this->interns)
        ->assertSessionHasErrors(['recipients.1', 'recipients']);

    $errors = session('errors')->getBag('default');
    expect($errors->first('recipients.1'))->toContain('Bagas Nugroho')->toContain('NIM atau NIS')
        ->and($errors->first('recipients'))->toContain('Tanggal mulai')
        ->and(IssuedDocument::query()->count())->toBe(0);
});

it('starts the sending institution from Data magang and reports in the check what must match', function () {
    Internship::query()->where('user_id', $this->interns[1]->id)->update(['sender_institution' => 'Program Studi Animasi, FSMR, ISI Yogyakarta']);
    Internship::query()->where('user_id', $this->interns[2]->id)->update(['ends_on' => '2026-12-31']);

    $check = $this->actingAs($this->director)->getJson(route('documents.check', ['template' => $this->letter->id, 'people' => $this->interns->pluck('id')->all(), 'issued_on' => '2026-12-15']))
        ->assertOk();

    // Alya has no sending institution of her own, so it falls back to her campus
    expect($check->json('group.sender'))->toBe('Institut Seni Indonesia Yogyakarta')
        ->and($check->json('group.uses_sender'))->toBeTrue()
        ->and(collect($check->json('group.shared'))->pluck('key')->all())->toBe(['internship.ends_on'])
        ->and(collect($check->json('people'))->every(fn ($row) => $row['missing'] === []))->toBeTrue();

    // Issued with the sender left empty, the letter takes the first one filled in
    Internship::query()->where('user_id', $this->interns[2]->id)->update(['ends_on' => '2026-11-30']);
    issueLetter($this->director, $this->letter, $this->interns->slice(1), null)->assertSessionHasNoErrors();
    expect(IssuedDocument::query()->sole()->sender_institution)->toBe('Program Studi Animasi, FSMR, ISI Yogyakarta');
});

it('lets everyone listed open the letter and shows their names, not their numbers, on the public page', function () {
    app(DocumentSettings::class)->set('recipient_download', true);
    issueLetter($this->director, $this->letter, $this->interns)->assertSessionHasNoErrors();
    $document = IssuedDocument::query()->sole();
    $outsider = User::factory()->withRole(Role::Employee)->create(['employment_type' => EmploymentType::Intern]);

    $this->actingAs($this->interns[2])->get(route('documents.mine'))
        ->assertInertia(fn ($page) => $page->component('documents/Mine')->where('documents.0.number', $document->number));
    $this->actingAs($this->interns[2])->get(route('documents.download', $document))->assertOk();
    $this->actingAs($outsider)->get(route('documents.download', $document))->assertForbidden();

    $this->actingAs($this->director)->get(route('documents.index', ['q' => 'Citra']))
        ->assertInertia(fn ($page) => $page->where('documents.data.0.people.2.name', 'Citra Lestari')->where('documents.data.0.sender_institution', 'Program Studi Animasi, ISI Yogyakarta'));

    $verify = $this->get(route('documents.verify', ['code' => $document->verify_code]))->assertOk();
    $verify->assertInertia(fn ($page) => $page->where('document.people', ['Alya Prameswari', 'Bagas Nugroho', 'Citra Lestari'])
        ->where('document.sender', 'Program Studi Animasi, ISI Yogyakarta'));
    expect($verify->getContent())->not->toContain('2311200001');

    $this->actingAs($this->director)->post(route('documents.revoke', $document), ['reason' => 'Salah tanggal'])->assertSessionHasNoErrors();
    $this->actingAs($this->interns[2])->get(route('documents.download', $document))->assertForbidden();
});

it('makes the stored letter again when someone listed changes, and counts it for everyone on the Interns page', function () {
    issueLetter($this->director, $this->letter, $this->interns)->assertSessionHasNoErrors();
    $document = IssuedDocument::query()->sole();
    $before = $document->pdf_path;

    Internship::query()->where('user_id', $this->interns[1]->id)->update(['student_number' => '2311299999']);
    $this->actingAs($this->director)->get(route('documents.download', $document))->assertOk();

    $document->refresh();
    expect($document->pdf_path)->not->toBe($before)
        ->and(array_column(json_decode($document->values[VariableCatalog::PEOPLE], true), 'student_number'))->toBe(['2311200001', '2311299999', '2311200003'])
        ->and(AuditLog::query()->where('action', 'document.regenerated')->sole()->after)->toHaveKey(VariableCatalog::PEOPLE);

    $this->actingAs($this->director)->get(route('documents.interns'))
        ->assertInertia(fn ($page) => $page->where('interns.0.documents', 1)->where('interns.1.documents', 1)->where('interns.2.documents', 1));
});

it('saves the sending institution in Data magang', function () {
    $this->actingAs($this->director)->put(route('documents.interns.update', $this->interns[0]), [
        'institution' => 'Institut Seni Indonesia Yogyakarta', 'sender_institution' => "  Program Studi Animasi\nISI Yogyakarta  ", 'starts_on' => '2026-09-01',
    ])->assertSessionHasNoErrors();

    expect(Internship::latestFor($this->interns[0]->id)->sender_institution)->toBe("Program Studi Animasi\nISI Yogyakarta")
        ->and(AuditLog::query()->where('action', 'internship.updated')->sole()->after)->toHaveKey('sender_institution');
});

it('keeps only known columns of a recipient list and reads its columns as used data', function () {
    $layout = LayoutRules::clean(['pages' => [['elements' => [
        ['type' => 'people', 'x' => 25, 'y' => 140, 'w' => 160, 'h' => 70, 'columns' => ['program', 'password', 'student_number'], 'borders' => 'dotted'],
    ]]]]);
    $el = $layout['pages'][0]['elements'][0];

    expect($el['columns'])->toBe(['student_number', 'program'])
        ->and($el['borders'])->toBe('grid')
        ->and($el['header'])->toBeTrue()
        ->and($el['split'])->toBeTrue()
        ->and($el['pull_up'])->toBeTrue()
        ->and(VariableCatalog::used($layout))->toBe(['person.name', 'internship.student_number', 'internship.program'])
        ->and(VariableCatalog::used($layout, false))->toBe([]);
});

it('fits a long list by shrinking it, then splitting it in two, and says when it cannot fit', function () {
    // Every glyph half the font size wide: enough to see the steps without dompdf
    $measure = fn (string $text, string $font, bool $bold, bool $italic, float $size) => mb_strlen($text) * $size * 0.5;
    $el = LayoutRules::clean(['pages' => [['elements' => [['type' => 'people', 'x' => 25, 'y' => 141, 'w' => 160, 'h' => 76, 'size' => 12, 'line_height' => 1.3, 'font' => 'tinos']]]]])['pages'][0]['elements'][0];
    $rows = fn (int $n) => array_map(fn (int $i) => ['name' => 'Peserta Magang '.$i, 'student_number' => (string) (2311200000 + $i)], range(1, $n));
    $labels = PeopleTable::labels('id');

    $short = PeopleTable::plan($el, $rows(3), $labels, $measure);
    $long = PeopleTable::plan($el, $rows(22), $labels, $measure);
    $tooLong = PeopleTable::plan($el, $rows(50), $labels, $measure);

    expect($short)->toMatchArray(['split' => 1, 'size' => 12.0, 'fits' => true, 'chunks' => [3]])
        ->and($short['height'])->toBeLessThan(30)
        ->and($long)->toMatchArray(['split' => 2, 'fits' => true, 'chunks' => [11, 11]])
        ->and($long['size'])->toBeLessThan(12.0)->toBeGreaterThanOrEqual(7.0)
        ->and($tooLong['fits'])->toBeFalse();

    // A short list pulls up what is below it; a footer at the bottom of the page stays
    $below = ['type' => 'text', 'x' => 25, 'y' => 220, 'w' => 160, 'h' => 14];
    $footer = ['type' => 'text', 'x' => 25, 'y' => 285, 'w' => 160, 'h' => 8];
    $above = ['type' => 'text', 'x' => 25, 'y' => 100, 'w' => 160, 'h' => 30];
    $values = [VariableCatalog::PEOPLE => json_encode($rows(3))];
    [$list, $closing, $foot, $opening] = PeopleTable::pullUp([$el, $below, $footer, $above], 297, $values, $labels, $measure);

    expect($closing['y'])->toBe(round(220 - (76 - $short['height']), 2))
        ->and($foot['y'])->toBe(285)
        ->and($opening['y'])->toBe(100)
        ->and($list['y'])->toEqual(141);
});

it('blocks a letter whose list does not fit its box, and saves the one-for-all switch on the template', function () {
    $layout = $this->letter->layout;
    foreach ($layout['pages'][0]['elements'] as $i => $el) {
        if ($el['type'] === 'people') {
            $layout['pages'][0]['elements'][$i]['h'] = 12;
        }
    }
    $this->letter->update(['layout' => $layout]);

    issueLetter($this->director, $this->letter, $this->interns)->assertSessionHasErrors('recipients');
    expect(session('errors')->getBag('default')->first('recipients'))->toContain('tidak muat');

    $this->letter->update(['one_for_all' => false]);
    $this->actingAs($this->admin)->put(route('documents.templates.update', $this->letter), [
        ...$this->letter->only(['name', 'locale', 'number_series', 'number_format', 'signer_name', 'signer_title', 'manual_fields']),
        'kind' => 'letter', 'audience' => 'intern', 'paper' => 'a4', 'orientation' => 'portrait', 'one_for_all' => true, 'layout' => $layout,
    ])->assertSessionHasNoErrors();
    expect($this->letter->fresh()->one_for_all)->toBeTrue();
});
