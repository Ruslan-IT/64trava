<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderNotificationSetting extends Model
{
    protected $fillable = [
        'manager_email',
    ];

    public static function current(): self
    {
        return static::query()->firstOrCreate([]);
    }

    public function managerEmail(): ?string
    {
        $email = trim((string) $this->manager_email);

        return $email !== '' ? $email : null;
    }
}
