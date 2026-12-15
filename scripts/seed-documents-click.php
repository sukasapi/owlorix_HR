<?php

/**
 * Seeds the disposable database for scripts/clickthrough-documents.mjs (not for owlorix_hrdb).
 * Create the database and migrate it first (the migration adds the four built-in internship templates):
 *   mysql -uroot -e "CREATE DATABASE owlorix_hr_docs_click CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
 *   DB_DATABASE=owlorix_hr_docs_click php artisan migrate
 *   DB_DATABASE=owlorix_hr_docs_click php scripts/seed-documents-click.php
 */

use App\Modules\Documents\Models\DocumentTemplate;
use App\Modules\Documents\Models\Internship;
use App\Modules\Documents\Services\DocumentSettings;
use App\Modules\Identity\Access\Role;
use App\Modules\Identity\Access\SyncRolesAndPermissions;
use App\Modules\Identity\Enums\EmploymentType;
use App\Modules\Identity\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

// Without DB_DATABASE in the shell, web/.env points at owlorix_hrdb (real data).
if (DB::connection()->getDatabaseName() !== 'owlorix_hr_docs_click') {
    fwrite(STDERR, "Refused: run with DB_DATABASE=owlorix_hr_docs_click.\n");
    exit(1);
}

app(SyncRolesAndPermissions::class)();

$make = fn (string $username, string $name, Role $role, EmploymentType $type = EmploymentType::Permanent): User => User::factory()->withRole($role)->create([
    'username' => $username,
    'name' => $name,
    'employment_type' => $type,
    'password' => bcrypt('Klik-uji-2026'),
]);

$super = $make('super.klik', 'Super Klik', Role::Superadmin);
$make('pd.klik', 'Direktur Klik', Role::ProjectDirector);
$make('karyawan.klik', 'Karyawan Klik', Role::Employee);
$intern = $make('magang.klik', 'Magang Klik Dengan Nama Panjang Sekali', Role::Employee, EmploymentType::Intern);
$make('magang2.klik', 'Magang Belum Lengkap', Role::Employee, EmploymentType::Intern);

Internship::query()->create([
    'user_id' => $intern->id,
    'institution' => 'Universitas Uji Klik',
    'program' => 'Desain Komunikasi Visual',
    'student_number' => '2201001',
    'division' => 'Animasi 2D',
    'starts_on' => '2026-09-01',
    'ends_on' => '2026-11-30',
    'mentor_id' => $super->id,
    'request_letter_number' => '123/UJI/2026',
]);

$settings = app(DocumentSettings::class);
foreach (['legal_name' => 'PT Uji Klik Animasi', 'address' => 'Jl. Uji No. 1, Sleman', 'city' => 'Yogyakarta', 'phone' => '0274 000000'] as $key => $value) {
    $settings->set($key, $value, $super->id);
}

// Signer on the certificate and the completion letter only: the acceptance letter stays incomplete on purpose
DocumentTemplate::query()->whereIn('number_series', ['SERT-MAG', 'SKM'])->update(['signer_name' => 'Budi Uji', 'signer_title' => 'Direktur']);

echo "intern={$intern->id}\n";
