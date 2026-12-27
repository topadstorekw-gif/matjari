<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * عميل المتجر
 *
 * @property int $id
 * @property string $full_name
 * @property string $email
 * @property string $phone_country
 * @property string $phone
 * @property ?\Illuminate\Support\Carbon $email_verified_at
 * @property ?\Illuminate\Support\Carbon $phone_verified_at  تأكد أن الجوال لصاحب الحساب (الدخول والاستعادة بواتساب)
 * @property string $status active | blocked
 */
class Customer extends Authenticatable
{
    protected $fillable = ['full_name', 'email', 'phone_country', 'phone', 'password', 'status'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    public function isVerified(): bool
    {
        return $this->email_verified_at !== null;
    }

    /** بيانات العميل التي تُرسل للمتجر (بدون كلمة المرور) */
    public function toPublic(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->full_name,
            'email' => $this->email,
            'phone_country' => $this->phone_country,
            'phone' => $this->phone,
            'verified' => $this->isVerified(),
            'created_at' => $this->created_at?->toDateString(),
        ];
    }
}
