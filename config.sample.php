<?php
/**
 * Copy this file OUTSIDE the web root as fieldnote-config/config.php
 * (or set the FIELDNOTE_CONFIG environment variable), then fill in real values.
 *
 * This sample is safe to commit because it contains fake values only.
 */
return [
    'app' => [
        'name'          => 'Fieldnote',
        'prospect_name' => 'Fieldnote — Personal Daily Journal',
        'base_url'      => 'http://localhost/testnote',
        'env'           => 'local',
        'copyright'     => '© 2026 Fieldnote. All rights reserved.',
        'contact_email' => 'privacy@example.com',
    ],

    // Fixed class-wide security settings (no D1/D2 formulas).
    'security' => [
        'min_username'         => 6,
        'max_username'         => 20,
        'min_password'         => 8,
        'max_password'         => 64,
        'max_name'             => 50,
        'forgot_after'         => 2,
        'lockout_tier_1'       => 15,
        'lockout_tier_2'       => 30,
        'lockout_tier_3'       => 60,
        'otp_expiry_minutes'   => 5,
        'idle_timeout_seconds' => 10,
        'ip_block_threshold'   => 10,
        'ip_block_minutes'     => 10,
    ],

    'db' => [
        'host' => '127.0.0.1',
        'port' => '3306',
        'name' => 'notefield',
        'user' => 'db_user_here',
        'pass' => 'db_password_here',
    ],

    'paths' => [
        'storage' => 'C:/xampp/fieldnote-storage',
        'logs'    => 'C:/xampp/fieldnote-storage/logs',
        'mail'    => 'C:/xampp/fieldnote-storage/mail',
    ],

    'encryption_key' => 'REPLACE_WITH_BASE64_OF_32_RANDOM_BYTES',

    'mail' => [
        'driver'     => 'smtp',
        'from_email' => 'sandiganaira@gmail.com',
        'from_name'  => 'Fieldnote',
        'smtp'       => [
            'host'     => 'smtp.gmail.com',
            'port'     => 587,
            'username' => 'sandiganaira@gmail.com',
            'password' => 'YOUR_16_CHARACTER_APP_PASSWORD',
            'secure'   => 'tls',
        ],
    ],

    // Local-only mailbox viewer token. Generate with:
    // php -r "echo bin2hex(random_bytes(16));"
    'mailbox' => [
        'token' => 'replace_with_a_random_token',
    ],

    'trust_proxy' => false,
];
