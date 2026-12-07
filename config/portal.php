<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Active Modules
    |--------------------------------------------------------------------------
    |
    | Institutions can toggle features on or off depending on their type.
    |
    */
    'modules' => [
        'nursery' => (bool) env('PORTAL_MODULE_NURSERY', true),
        'institute' => (bool) env('PORTAL_MODULE_INSTITUTE', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Student Configuration
    |--------------------------------------------------------------------------
    */
    'student' => [
        'id_format' => env('PORTAL_STUDENT_ID_FORMAT', 'INS-{YY}-{SEQ5}'),
    ],

    /*
    |--------------------------------------------------------------------------
    | QR Token & Card Configuration (§7.3)
    |--------------------------------------------------------------------------
    */
    'qr' => [
        'prefix' => env('PORTAL_QR_PREFIX', 'LP1.'),
        'default_size' => (int) env('PORTAL_QR_DEFAULT_SIZE', 300),
    ],

    /*
    |--------------------------------------------------------------------------
    | Attendance Rules
    |--------------------------------------------------------------------------
    */
    'attendance' => [
        'window_before_min' => (int) env('PORTAL_ATTENDANCE_WINDOW_BEFORE_MIN', 30),
        'window_after_min' => (int) env('PORTAL_ATTENDANCE_WINDOW_AFTER_MIN', 30),
        'late_after_min' => (int) env('PORTAL_ATTENDANCE_LATE_AFTER_MIN', 15),
        'block_if_unpaid' => (bool) env('PORTAL_ATTENDANCE_BLOCK_IF_UNPAID', false),
        'scan_rate_limit_per_min' => (int) env('PORTAL_ATTENDANCE_SCAN_RATE_LIMIT_PER_MIN', 120),
    ],

    /*
    |--------------------------------------------------------------------------
    | Fee Configuration
    |--------------------------------------------------------------------------
    */
    'fees' => [
        'grace_days' => (int) env('PORTAL_FEES_GRACE_DAYS', 7),
        'reminder_days_before' => (int) env('PORTAL_FEES_REMINDER_DAYS_BEFORE', 3),
    ],

    /*
    |--------------------------------------------------------------------------
    | Printing Limits
    |--------------------------------------------------------------------------
    */
    'printing' => [
        'max_per_material_per_month' => (int) env('PORTAL_PRINTING_MAX_PER_MATERIAL_PER_MONTH', 1),
    ],

    /*
    |--------------------------------------------------------------------------
    | Upload Policies & Limits
    |--------------------------------------------------------------------------
    */
    'uploads' => [
        'max_size_mb' => (int) env('PORTAL_UPLOADS_MAX_SIZE_MB', 50),
        'chunk_size_mb' => (int) env('PORTAL_UPLOADS_CHUNK_SIZE_MB', 2),
        'allowed_types' => explode(',', env('PORTAL_UPLOADS_ALLOWED_TYPES', 'mp4,mov,webm,pdf,jpg,png,zip,mp3,wav,ogg,m4a')),
        'zip_max_entries' => (int) env('PORTAL_UPLOADS_ZIP_MAX_ENTRIES', 200),
        'zip_max_uncompressed_mb' => (int) env('PORTAL_UPLOADS_ZIP_MAX_UNCOMPRESSED_MB', 200),
    ],

    /*
    |--------------------------------------------------------------------------
    | Submissions Rules
    |--------------------------------------------------------------------------
    */
    'submissions' => [
        'allow_late' => (bool) env('PORTAL_SUBMISSIONS_ALLOW_LATE', true),
        'lock_after_review' => (bool) env('PORTAL_SUBMISSIONS_LOCK_AFTER_REVIEW', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Quiz Engine
    |--------------------------------------------------------------------------
    */
    'quiz' => [
        'live' => [
            'require_checkin' => (bool) env('PORTAL_QUIZ_LIVE_REQUIRE_CHECKIN', true),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Private Chat
    |--------------------------------------------------------------------------
    */
    'chat' => [
        'enabled' => (bool) env('PORTAL_CHAT_ENABLED', true),
        'hours' => env('PORTAL_CHAT_HOURS', null),
        'retention_days' => (int) env('PORTAL_CHAT_RETENTION_DAYS', 365),
    ],

    /*
    |--------------------------------------------------------------------------
    | Notifications Channels
    |--------------------------------------------------------------------------
    */
    'notifications' => [
        'channels' => explode(',', env('PORTAL_NOTIFICATIONS_CHANNELS', 'mail,database')),
    ],

    'web_push' => [
        'enabled' => (bool) env('PORTAL_WEB_PUSH_ENABLED', true),
        'driver' => env('PORTAL_WEB_PUSH_DRIVER', 'log'),
        'vapid_public_key' => env('VAPID_PUBLIC_KEY', ''),
        'vapid_private_key' => env('VAPID_PRIVATE_KEY', ''),
        'vapid_subject' => env('VAPID_SUBJECT', 'mailto:admin@portal.local'),
    ],

    /*
    |--------------------------------------------------------------------------
    | ClamAV Antivirus Daemon
    |--------------------------------------------------------------------------
    */
    'clamav' => [
        'host' => env('CLAMAV_HOST', 'clamav'),
        'port' => (int) env('CLAMAV_PORT', 3310),
    ],

    /*
    |--------------------------------------------------------------------------
    | Default Passwords for Seeders
    |--------------------------------------------------------------------------
    */
    'passwords' => [
        'super_admin' => env('SUPER_ADMIN_PASSWORD', 'password'),
        'admin' => env('ADMIN_PASSWORD', 'password'),
        'teacher' => env('TEACHER_PASSWORD', 'password'),
        'parent' => env('PARENT_PASSWORD', 'password'),
        'student' => env('STUDENT_PASSWORD', 'password'),
        'printing_staff' => env('PRINT_STAFF_PASSWORD', 'password'),
        'cashier' => env('CASHIER_PASSWORD', 'password'),
    ],

    /*
    |--------------------------------------------------------------------------
    | HTTP Security Headers & Content Security Policy (§14, T-16.2)
    |--------------------------------------------------------------------------
    */
    'security' => [
        'headers_enabled' => (bool) env('PORTAL_SECURITY_HEADERS_ENABLED', true),
        'csp_enabled' => (bool) env('PORTAL_CSP_ENABLED', true),
        'csp_report_only' => (bool) env('PORTAL_CSP_REPORT_ONLY', false),
        'x_frame_options' => env('PORTAL_X_FRAME_OPTIONS', 'SAMEORIGIN'),
        'referrer_policy' => env('PORTAL_REFERRER_POLICY', 'strict-origin-when-cross-origin'),
        'permissions_policy' => env(
            'PORTAL_PERMISSIONS_POLICY',
            'camera=(self), microphone=(), geolocation=(), payment=(), usb=()'
        ),
        'hsts_enabled' => (bool) env('PORTAL_HSTS_ENABLED', true),
        'hsts_max_age' => (int) env('PORTAL_HSTS_MAX_AGE', 31536000),
        'csp' => [
            'extra_script_src' => env('PORTAL_CSP_EXTRA_SCRIPT_SRC', ''),
            'extra_style_src' => env('PORTAL_CSP_EXTRA_STYLE_SRC', ''),
            'extra_connect_src' => env('PORTAL_CSP_EXTRA_CONNECT_SRC', ''),
            'extra_frame_src' => env('PORTAL_CSP_EXTRA_FRAME_SRC', ''),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Queue Routing & Concurrency Tuning (§15, T-16.3)
    |--------------------------------------------------------------------------
    */
    'queues' => [
        'scans' => env('PORTAL_QUEUE_SCANS', 'default'),
        'notifications' => env('PORTAL_QUEUE_NOTIFICATIONS', 'default'),
        'maintenance' => env('PORTAL_QUEUE_MAINTENANCE', 'default'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Localization & Timezone
    |--------------------------------------------------------------------------
    */
    'locale' => [
        'default' => 'en',
    ],

    'timezone' => 'UTC',

    'seed_demo' => (bool) env('PORTAL_SEED_DEMO', false),
];
