<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

// status و فیلدهای نتیجه عمداً توی fillable نیستن؛ فقط جریان پرداخت مقدارشون رو می‌ذاره
#[Fillable(['user_id', 'provider', 'period', 'amount', 'coupon_id', 'coupon_code', 'original_amount', 'return_path'])]
class Payment extends Model
{
    public const PENDING = 'pending';

    public const PAID = 'paid';

    public const FAILED = 'failed';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['amount' => 'integer', 'original_amount' => 'integer', 'paid_at' => 'datetime'];
    }
}
