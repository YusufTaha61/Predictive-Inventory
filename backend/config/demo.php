<?php

/*
 * Demo account details (DemoDataSeeder creates this account).
 *
 * The password is deliberately not a common one like "password": browsers find common
 * passwords in "leaked password" lists and show a warning. You can change it in .env.
 *
 * The demo account is protected: it cannot be deleted and its password and email cannot change (User::isDemo()).
 * The demo box on the login page is only shown when APP_ENV=local.
 */
return [
    'email' => env('DEMO_EMAIL', 'demo@predictive-inventory.test'),
    'password' => env('DEMO_PASSWORD', 'PiDemo-Stok-2026!'),
];
