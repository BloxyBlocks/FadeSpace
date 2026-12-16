<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Reserva Zero-Login (RF-08…RF-16)
    |--------------------------------------------------------------------------
    |
    | Parámetros operativos que la capa de aplicación recibe como
    | `BookingPolicy`. Los valores del tenant (ventana de cancelación, gracia,
    | etc.) viven en `tenants.settings`; estos son los del flujo público.
    |
    */
    'otp' => [
        'ttl_seconds' => (int) env('BOOKING_OTP_TTL', 300),
        'max_attempts' => (int) env('BOOKING_OTP_MAX_ATTEMPTS', 5),
        'phone_limit' => (int) env('BOOKING_OTP_PHONE_LIMIT', 3),
        'ip_limit' => (int) env('BOOKING_OTP_IP_LIMIT', 10),
        'window_seconds' => (int) env('BOOKING_OTP_WINDOW', 3600),
        'channel' => env('BOOKING_OTP_CHANNEL', 'log'),
        'debug' => (bool) env('BOOKING_OTP_DEBUG', false),
    ],

    'hold_ttl_seconds' => (int) env('BOOKING_HOLD_TTL', 180),
    'customer_token_days' => (int) env('BOOKING_TOKEN_DAYS', 30),
    'pending_expiry_minutes' => (int) env('BOOKING_PENDING_EXPIRY', 60),

    /*
    |--------------------------------------------------------------------------
    | Twilio (ADR-006)
    |--------------------------------------------------------------------------
    */
    'sms' => [
        'account_sid' => (string) env('TWILIO_ACCOUNT_SID', ''),
        'auth_token' => (string) env('TWILIO_AUTH_TOKEN', ''),
        'from' => (string) env('TWILIO_FROM', ''),
    ],
];
