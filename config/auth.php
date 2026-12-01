<?php

use App\Models\Admin;
use App\Models\Customer;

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
        // حسابات العملاء في المتجر
        'customer' => [
            'driver' => 'session',
            'provider' => 'customers',
        ],
    ],

    'providers' => [
        'admins' => [
            'driver' => 'eloquent',
            'model' => Admin::class,
        ],
        'customers' => [
            'driver' => 'eloquent',
            'model' => Customer::class,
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
