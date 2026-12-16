<?php

namespace App\Modules\Identity\Auth;

use Carbon\CarbonImmutable;

/**
 * Issued passwords that are easy to read aloud or copy by hand, e.g. "hutan-kopi-kuas-4827": about a billion
 * combinations. The person must replace it at first sign-in, within `owlorix.temporary_password_hours`.
 */
class TemporaryPassword
{
    private const WORDS = [
        'hutan', 'kopi', 'bulan', 'awan', 'sungai', 'gunung', 'pantai', 'kertas',
        'pensil', 'layar', 'lampu', 'jendela', 'kamera', 'warna', 'garis', 'bayang',
        'cahaya', 'pohon', 'batu', 'angin', 'hujan', 'pelangi', 'kabut', 'daun',
        'bintang', 'ombak', 'rumput', 'kuas', 'tinta', 'sketsa', 'meja', 'kursi',
        'buku', 'pintu', 'tangga', 'taman', 'danau', 'laut', 'pulau', 'perahu',
        'sepeda', 'kereta', 'jalan', 'kota', 'desa', 'ladang', 'padi', 'jagung',
        'mangga', 'pisang', 'kelapa', 'melati', 'mawar', 'anggrek', 'kucing', 'kelinci',
        'burung', 'semut', 'ikan', 'kuda', 'rusa', 'gajah', 'topi', 'payung',
    ];

    public static function generate(): string
    {
        $word = fn () => self::WORDS[random_int(0, count(self::WORDS) - 1)];
        // No 0 or 1: they are easy to mistake for O and l when copied by hand
        $digits = implode('', array_map(fn () => random_int(2, 9), range(1, 4)));

        return implode('-', [$word(), $word(), $word(), $digits]);
    }

    public static function expiresAt(): CarbonImmutable
    {
        return CarbonImmutable::now()->addHours((int) config('owlorix.temporary_password_hours'));
    }
}
