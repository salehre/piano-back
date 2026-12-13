<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['code', 'type', 'value', 'period', 'max_uses', 'per_user', 'starts_on', 'expires_on', 'is_active', 'note'])]
class Coupon extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'value' => 'integer',
            'max_uses' => 'integer',
            'per_user' => 'integer',
            'starts_on' => 'date',
            'expires_on' => 'date',
            'is_active' => 'boolean',
        ];
    }
}
