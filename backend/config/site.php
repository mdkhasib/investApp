<?php

/**
 * Website defaults. Every value here can be overridden in Admin > Settings (stored in the `settings` table).
 * To add a new setting: add a default here, then a field in resources/views/admin/settings.blade.php.
 */
return [
    'defaults' => [
        'site_name' => 'Investor App',
        'tagline' => 'Track every investment. Trust every partner.',
        'contact_email' => 'support@example.com',
        'contact_phone' => '',
        'contact_address' => 'Dhaka, Bangladesh',
        'support_hours' => 'Sat - Thu, 10:00 - 18:00 (Dhaka time)',
        'whatsapp' => '',
        'facebook_url' => '',
        // Empty = detect automatically from the address visitors use to open this website.
        'api_base_url' => '',
        'app_version' => '1.1.0',
        'release_notes' => 'News and offers from business owners, owner accounts, phone confirmation with a one-time code.',
        // OTP delivery. A gateway URL looks like https://sms.example.com/send?key=SECRET&to={phone}&text={message}
        'sms_gateway_url' => '',
        'otp_show_code' => '0',
    ],

    /** The downloadable builds: key => [label, file in storage/app/apk, who it is for]. */
    'apks' => [
        'arm64' => ['label' => '64-bit (arm64-v8a)', 'hint' => 'Recommended. Almost every phone made after 2017.'],
        'v7a' => ['label' => '32-bit (armeabi-v7a)', 'hint' => 'For older or low-cost phones that cannot install the 64-bit build.'],
    ],
];
