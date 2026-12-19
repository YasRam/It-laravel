<?php

// Settings of this app (not Laravel's own).
return [
    'password_min_length' => 8,

    // Wrong passwords in a row before an account is locked, and for how long.
    'lockout' => [
        'max_failures' => 5,
        'minutes' => 15,
    ],

    // Login and password-reset attempts per IP in 15 minutes (brute-force protection).
    'login_attempts_per_15_minutes' => (int) env('LOGIN_ATTEMPTS_PER_15_MINUTES', 10),

    'max_bulk_devices' => 5000,

    // First run with no users: one "admin" with this password, or a random one printed once.
    'initial_admin_password' => env('ADMIN_PASSWORD'),

    // Local development only: admin/admin123, user/user123, provider/provider123, viewer/viewer123.
    'seed_demo_users' => (bool) env('SEED_DEMO_USERS', false),

    // The Next.js address, for links in e-mails (password reset).
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:3000'),
];
