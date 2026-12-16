<?php

return [

    // Times are stored in UTC and shown in this zone.
    'display_timezone' => env('APP_DISPLAY_TIMEZONE', 'Asia/Jakarta'),

    // Defaults for the `settings` table (docs/04-data-model.md). A row in the table overrides the value here.
    'settings' => [
        'attendance.regular_limit_minutes' => 480,
        'attendance.overtime_idle_check_minutes' => 60,
        'attendance.overtime_idle_answer_minutes' => 30,
        'attendance.idle_threshold_minutes' => 10,
        'attendance.prompt_repeat_minutes' => 10,
        'attendance.prompt_auto_close_minutes' => 30,
        'attendance.resume_window_minutes' => 90,
        'attendance.offline_sign_in_days' => 14,
        'attendance.clock_mismatch_seconds' => 120,
        'sync.heartbeat_local_seconds' => 60,
        'sync.heartbeat_upload_seconds' => 120,
        'overtime.late_claim_hours' => 24,
        // Clock in and out from the web app as well as the desktop app (owner decision 2026-09-14, docs/02 3.11)
        'attendance.web_clock_in' => true,
        // Permission to work from home (D31): off hides the request type and stops the marks on web shifts without one
        'attendance.wfh_enabled' => true,
        'app.timezone' => 'Asia/Jakarta',
        // Days kept in access_logs for Monitor aktivitas (docs/14); the audit log is never pruned
        'monitoring.access_log_days' => 365,
        // Aktivitas detail (2026-09-25): the desktop app records the application and window title in front while
        // the person is clocked in, after they confirmed the notice. Older rows move to the archive, never deleted.
        'monitoring.app_usage' => true,
        'monitoring.app_usage_active_days' => 90,
        // Which employment types are recorded (owner 2026-09-25: permanent and contract only)
        'monitoring.app_usage_permanent' => true,
        'monitoring.app_usage_contract' => true,
        'monitoring.app_usage_freelance' => false,
        'monitoring.app_usage_intern' => false,
        // Yearly annual-leave days when a person has no leave_quotas row (docs/14)
        'leave.annual_quota_days' => 12,
        // Weekly work targets per employment type (docs/02 3.12). Shown to people, never used to cut pay or time.
        'target.weekly_hours' => 40,
        'target.intern_days_per_week' => 2,
        'target.intern_minutes_per_day' => 480,
    ],

    // Defaults for Pengaturan aplikasi (docs/13). Rows `branding.<key>` in the `settings` table override these.
    'branding' => [
        'app_name' => 'Owlorix HR',
        'studio_name' => 'Owlorix Creative Lab',
        // What the page at /studio is called in the menu, its title, and the guide
        'hub_name' => 'Digital Studio',
        'footer_text' => 'created by',
        'footer_link_label' => 'Sukasapi',
        'footer_link_url' => 'https://sukasap.com',
        'contact_email' => '',
        'logo_path' => null,
    ],

    // Defaults for Pengaturan dokumen (docs/20). Rows `documents.<key>` in the `settings` table override these.
    'documents' => [
        // Letterhead (kop surat). An empty legal name or email falls back to the studio name and contact email.
        'legal_name' => '',
        'address' => '',
        'city' => '',
        'phone' => '',
        'email' => '',
        'website' => '',
        // Letterhead drawn from the text above ('text'), or a finished letterhead image from the design team ('image',
        // owner 2026-12-15), kept as a document asset
        'letterhead_mode' => 'text',
        'letterhead_asset_id' => null,
        // The organization code in letter numbers: 001/SKM/OCL/XII/2026
        'org_code' => 'OCL',
        // Recipients download their own documents on Dokumen saya (owner 2026-12-15: an option, Superadmin decides)
        'recipient_download' => false,
        // Intern scores: off, optional (owner default), or required before an intern certificate is issued
        'assessment_mode' => 'optional',
        'assessment_aspects' => ['Disiplin', 'Tanggung jawab', 'Kerja sama', 'Inisiatif', 'Kemampuan teknis', 'Komunikasi'],
    ],

    // Domains a room or meeting link may open (docs/24). The row `meetings.domains` in the `settings` table overrides
    // this. Not under `settings`, because all of those are sent to the desktop app.
    'meetings' => [
        'domains' => ['discord.com', 'discord.gg', 'meet.google.com'],
    ],

    'login' => [
        // Failures per username before the first wait, and the waits in minutes after each further block of failures.
        'failures_per_step' => 5,
        'wait_minutes' => [1, 5, 15],
        // All studio PCs share one public IP, so the per-IP limit is high.
        'ip_max_failures' => 100,
        'ip_decay_minutes' => 10,
    ],

    'password_min_length' => 12,

    // How long a password issued by Superadmin works before the person must ask for a new one
    'temporary_password_hours' => 24,

    // Superadmin can sign in as another person for support. Off in production unless set.
    'imposter' => [
        'enabled' => (bool) env('IMPOSTER_MODE', false),
    ],

];
