<?php

/*
|--------------------------------------------------------------------------
| HRIS (PRD v1.0.0) settings
|--------------------------------------------------------------------------
| Nilai kebijakan yang menurut PRD dikelola HR/admin ditaruh di sini agar
| bisa diubah lewat .env tanpa ubah kode.
*/

return [
    'timezone' => env('HRIS_TIMEZONE', 'Asia/Jakarta'),

    // Titik kantor perusahaan. ABS-02: radius maksimum 50 meter.
    'office' => [
        'latitude' => env('OFFICE_LATITUDE') !== null ? (float) env('OFFICE_LATITUDE') : null,
        'longitude' => env('OFFICE_LONGITUDE') !== null ? (float) env('OFFICE_LONGITUDE') : null,
        'radius_meters' => (int) env('OFFICE_RADIUS_METERS', 50),
    ],

    'attendance' => [
        'late_after' => env('ATTENDANCE_LATE_AFTER', '10:00:59'),     // lewat jam ini = terlambat
        'min_work_hours' => (int) env('ATTENDANCE_MIN_WORK_HOURS', 9), // ABS-04
        'overtime_after' => env('ATTENDANCE_OVERTIME_AFTER', '18:00'), // ABS-07
        'warning_threshold' => 3,                                       // ABS-12/13: warning jika > 3x per bulan
        'photo_disk' => env('ATTENDANCE_PHOTO_DISK', 'local'),          // private, bukan public
        'oms_url' => env('OMS_URL'),
    ],

    // Sumber hari libur nasional & cuti bersama (feed iCal publik Google Calendar "Hari libur di Indonesia")
    'holidays' => [
        'ical_url' => env('HOLIDAYS_ICAL_URL', 'https://calendar.google.com/calendar/ical/id.indonesian%23holiday%40group.v.calendar.google.com/public/basic.ics'),
    ],

    'leave' => [
        'annual_quota' => (int) env('LEAVE_ANNUAL_QUOTA', 12),          // CUT-08
        'max_days_per_request' => 3,                                    // CUT-02 (cuti tahunan)
        'min_notice_workdays' => 5,                                     // CUT-03 (H-5)
        // CUT-14: durasi mengikuti regulasi RI
        'maternity_max_days' => (int) env('LEAVE_MATERNITY_MAX_DAYS', 180),
        'emergency_email' => env('HR_EMAIL'),  // CUT-04; kosong = email akun HR di database
    ],

    'loan' => [
        'tenors' => [1, 3, 6, 12],                                      // PIN-01
        'max_salary_multiplier' => 1,                                   // dicek manual HR/Finance (PIN-02)
        'benefit_info' => [
            'title' => 'Benefit Pinjaman Karyawan',
            'summary' => 'Karyawan perusahaan dapat mengajukan pinjaman ke perusahaan dengan limit maksimal 1x gaji.',
            'points' => [
                'Tenor pembayaran: 1, 3, 6, atau 12 bulan.',
                'Limit pinjaman maksimal sebesar 1x gaji, dicek manual oleh HR/Finance saat review.',
                'Pengajuan direview oleh HR dan Finance, kontrak ditandatangani HR, Finance, dan C-level.',
                'Cicilan dicatat oleh tim Finance sampai lunas.',
            ],
        ],
    ],

    // Pemetaan nama posisi -> role aplikasi
    'roles' => [
        'admin' => ['admin', 'it administrator'],
        'hr' => ['hr'],
        'finance' => ['finance'],
        'c_level' => ['ceo', 'cmo', 'cco', 'cto', 'cfo', 'coo'],
        'karyawan' => ['staff'],
    ],
];
