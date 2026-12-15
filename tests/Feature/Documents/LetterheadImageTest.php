<?php

use App\Modules\Documents\Enums\Orientation;
use App\Modules\Documents\Enums\Paper;
use App\Modules\Documents\Models\DocumentAsset;
use App\Modules\Documents\Models\DocumentTemplate;
use App\Modules\Documents\Models\Internship;
use App\Modules\Documents\Models\IssuedDocument;
use App\Modules\Documents\Services\DocumentHtml;
use App\Modules\Documents\Services\DocumentSettings;
use App\Modules\Documents\Services\VariableCatalog;
use App\Modules\Identity\Access\Role;
use App\Modules\Identity\Enums\EmploymentType;
use App\Modules\Identity\Models\User;
use App\Modules\Shared\Audit\AuditLog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

// docs/20 section 12: a finished letterhead image from the design team in place of the text letterhead (owner 2026-12-15).

beforeEach(function () {
    Storage::fake('local');
    $this->admin = userWithRole(Role::Superadmin);
    $this->intern = User::factory()->withRole(Role::Employee)->create(['name' => 'Sinta Maharani', 'employment_type' => EmploymentType::Intern]);
    Internship::query()->create([
        'user_id' => $this->intern->id, 'institution' => 'Universitas Contoh', 'program' => 'Animasi',
        'student_number' => '2201001', 'division' => 'Animasi 2D', 'starts_on' => '2026-09-01', 'ends_on' => '2026-11-30',
    ]);
    $this->letter = DocumentTemplate::query()->where('name', 'Surat keterangan selesai magang')->firstOrFail();
    $this->letter->update(['signer_name' => 'Budi Santoso', 'signer_title' => 'Direktur']);
    app(DocumentSettings::class)->set('city', 'Yogyakarta');
});

function uploadLetterhead($test, int $width = 2000, int $height = 400)
{
    return $test->actingAs($test->admin)->post(route('admin.documents.settings.letterhead'), [
        'letterhead' => UploadedFile::fake()->image('kop-studio.png', $width, $height),
    ]);
}

function settingsPayload(array $extra = []): array
{
    return [
        'legal_name' => '', 'address' => '', 'city' => 'Yogyakarta', 'phone' => '', 'email' => '', 'website' => '',
        'org_code' => 'OCL', 'recipient_download' => false, 'assessment_mode' => 'optional', 'assessment_aspects' => ['Disiplin'],
        ...$extra,
    ];
}

it('saves an uploaded letterhead image, switches the letterhead to it, and writes the audit log', function () {
    uploadLetterhead($this)->assertSessionHasNoErrors();

    $settings = app(DocumentSettings::class);
    $asset = DocumentAsset::query()->sole();

    expect($settings->letterheadMode())->toBe('image')
        ->and($settings->letterheadImage()?->id)->toBe($asset->id)
        ->and(Storage::disk('local')->exists($asset->path))->toBeTrue()
        ->and([$asset->width, $asset->height])->toBe([2000, 400])
        ->and(AuditLog::query()->where('action', 'document_settings.updated')->sole()->after)->toBe(['letterhead_mode' => 'image', 'letterhead_asset_id' => $asset->id]);

    $this->actingAs($this->admin)->get(route('admin.documents.settings.edit'))->assertInertia(fn ($page) => $page
        ->where('values.letterhead_mode', 'image')
        ->where('letterhead_image.id', $asset->id));

    $this->actingAs($this->admin)->get(route('documents.templates.edit', $this->letter))->assertInertia(fn ($page) => $page
        ->where('letterhead.image.id', $asset->id));
});

it('refuses an image too narrow to print sharply, and anything that is not PNG or JPG', function () {
    uploadLetterhead($this, 300, 60)->assertSessionHasErrors(['letterhead' => __('documents::messages.letterhead_dimensions', ['px' => 600])]);

    $this->actingAs($this->admin)->post(route('admin.documents.settings.letterhead'), [
        'letterhead' => UploadedFile::fake()->create('kop.pdf', 100, 'application/pdf'),
    ])->assertSessionHasErrors('letterhead');

    expect(DocumentAsset::query()->count())->toBe(0)
        ->and(app(DocumentSettings::class)->letterheadMode())->toBe('text');
});

it('keeps the letterhead image for Superadmin only', function () {
    $this->actingAs(userWithRole(Role::ProjectDirector))->post(route('admin.documents.settings.letterhead'), [
        'letterhead' => UploadedFile::fake()->image('kop.png', 2000, 400),
    ])->assertForbidden();
});

it('needs an image before the image letterhead can be chosen, and keeps the image when switching back to text', function () {
    $this->actingAs($this->admin)->put(route('admin.documents.settings.update'), settingsPayload(['letterhead_mode' => 'image']))
        ->assertSessionHasErrors(['letterhead_mode' => __('documents::messages.letterhead_needs_image')]);

    uploadLetterhead($this);
    $this->actingAs($this->admin)->put(route('admin.documents.settings.update'), settingsPayload(['letterhead_mode' => 'text']))->assertSessionHasNoErrors();

    $settings = app(DocumentSettings::class);
    expect($settings->letterheadMode())->toBe('text')
        ->and($settings->letterheadImage())->toBeNull()
        ->and($settings->letterheadAsset())->not->toBeNull();

    $this->actingAs($this->admin)->put(route('admin.documents.settings.update'), settingsPayload(['letterhead_mode' => 'image']))->assertSessionHasNoErrors();
    expect(app(DocumentSettings::class)->letterheadMode())->toBe('image');
});

it('prints the image in place of the name and address, left or centred, with the rule the template chose', function () {
    $element = ['type' => 'letterhead', 'x' => 20, 'y' => 12, 'w' => 170, 'h' => 32, 'font' => 'tinos', 'color' => '#13212F', 'align' => 'center',
        'show_logo' => true, 'name_size' => 16, 'info_size' => 10, 'rule' => 'none', 'rule_color' => '#13212F'];
    $layout = fn (array $el) => ['pages' => [['elements' => [$el]]]];
    $values = ['studio.legal_name' => 'PT Contoh Kreasi', 'studio.address' => 'Jl. Contoh 1', 'studio.phone' => '', 'studio.email' => '', 'studio.website' => ''];
    $image = ['data' => 'data:image/png;base64,S09Q', 'width' => 2000, 'height' => 400];
    $render = fn (?array $img, array $el) => (new DocumentHtml($values, [], null, null, fn () => 0.0, [], $img))
        ->render($layout($el), Paper::A4, Orientation::Portrait);

    $text = $render(null, $element);
    expect($text)->toContain('PT Contoh Kreasi')->not->toContain('S09Q');

    // 2000 x 400 in 170 x 32 mm: 160 mm wide and 32 mm tall, centred leaves 5 mm each side
    $centred = $render($image, $element);
    expect($centred)->toContain('src="data:image/png;base64,S09Q" style="left:25mm;top:12mm;width:160mm;height:32mm"')
        ->not->toContain('PT Contoh Kreasi');

    $left = $render($image, [...$element, 'align' => 'left', 'rule' => 'double']);
    expect($left)->toContain('style="left:20mm;top:12mm;width:145mm;height:29mm"')
        ->and(substr_count($left, '<img'))->toBe(1);
});

it('makes stored PDFs again when the letterhead image changes, and leaves text-letterhead documents alone', function () {
    $this->actingAs($this->admin)->post(route('documents.store'), [
        'template_id' => $this->letter->id, 'issued_on' => '2026-12-15',
        'recipients' => [['user_id' => $this->intern->id, 'manual' => []]],
    ])->assertSessionHasNoErrors();
    $document = IssuedDocument::query()->sole();
    $hash = $document->values_hash;

    expect($document->values)->not->toHaveKey(VariableCatalog::LETTERHEAD);

    $this->actingAs($this->admin)->get(route('documents.download', $document))->assertOk();
    expect($document->fresh()->values_hash)->toBe($hash);

    uploadLetterhead($this);
    $this->actingAs($this->admin)->get(route('documents.download', $document))->assertOk()->assertHeader('Content-Type', 'application/pdf');

    $document->refresh();
    expect($document->values_hash)->not->toBe($hash)
        ->and($document->values[VariableCatalog::LETTERHEAD])->toStartWith('asset:'.DocumentAsset::query()->sole()->id.':')
        ->and(AuditLog::query()->where('action', 'document.regenerated')->count())->toBe(1);
});

it('refuses to delete the image the letterhead uses', function () {
    uploadLetterhead($this);
    $asset = DocumentAsset::query()->sole();

    $this->actingAs($this->admin)->delete(route('documents.assets.destroy', $asset))
        ->assertSessionHasErrors(['asset' => __('documents::messages.asset_is_letterhead')]);

    expect(DocumentAsset::query()->count())->toBe(1);
});
