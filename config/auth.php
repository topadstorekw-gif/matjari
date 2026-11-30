<?php

use App\Models\Admin;

/*
 * تسجيل الدخول: حراس منفصلون للمدراء والعملاء
 * - admin: لوحة التحكم (جدول admins)
 * - customer: حسابات المتجر (تُضاف في خطوة حسابات العملاء)
 */

return [

    'defaults' => [
        'guard' => 'admin',
        'passwords' => 'admins',
    ],

    'guards' => [
        'admin' => [
            'driver' => 'session',
            'provider' => 'admins',
        ],
    ],

    'providers' => [
        'admins' => [
            'driver' => 'eloquent',
            'model' => Admin::class,
        ],
    ],

    'passwords' => [
        'admins' => [
            'provider' => 'admins',
            'table' => 'password_reset_tokens',
            'expire' => 60,
            'throttle' => 60,
        ],
    ],

    'password_timeout' => 10800,

];
