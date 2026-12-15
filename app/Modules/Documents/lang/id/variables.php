<?php

return [
    'groups' => [
        'person' => 'Orang', 'internship' => 'Magang', 'assessment' => 'Nilai', 'studio' => 'Studio',
        'document' => 'Dokumen', 'signer' => 'Penanda tangan', 'manual' => 'Diisi saat terbit',
    ],
    'person' => [
        'name' => 'Nama lengkap', 'nickname' => 'Nama panggilan', 'honorific' => 'Saudara atau Saudari',
        'employee_code' => 'Kode karyawan', 'job_title' => 'Jabatan', 'team' => 'Tim',
        'birth_place_date' => 'Tempat, tanggal lahir', 'address' => 'Alamat', 'email' => 'Email', 'phone' => 'Telepon',
    ],
    'internship' => [
        'institution' => 'Kampus atau sekolah', 'sender_institution' => 'Instansi pengirim', 'program' => 'Program studi', 'student_number' => 'NIM atau NIS',
        'division' => 'Divisi', 'starts_on' => 'Tanggal mulai', 'ends_on' => 'Tanggal selesai', 'period' => 'Periode',
        'duration' => 'Lama magang', 'mentor_name' => 'Pembimbing studio', 'mentor_title' => 'Jabatan pembimbing',
        'school_supervisor' => 'Pembimbing kampus', 'request_letter_number' => 'Nomor surat pengantar',
    ],
    'assessment' => ['average' => 'Nilai rata-rata', 'grade' => 'Predikat'],
    'studio' => [
        'legal_name' => 'Nama resmi', 'name' => 'Nama studio', 'address' => 'Alamat', 'city' => 'Kota',
        'phone' => 'Telepon', 'email' => 'Email', 'website' => 'Situs',
    ],
    'document' => ['number' => 'Nomor surat', 'title' => 'Nama dokumen', 'issued_on' => 'Tanggal terbit', 'city_date' => 'Kota dan tanggal'],
    'signer' => ['name' => 'Nama penanda tangan', 'title' => 'Jabatan penanda tangan'],
];
