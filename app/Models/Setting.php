<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** تنظیمات قابل‌ویرایش از پنل؛ کلید اصلی همون name ـه (مثلاً 'plan') و value یه آرایه‌ی JSON */
#[Fillable(['name', 'value'])]
class Setting extends Model
{
    protected $primaryKey = 'name';

    public $incrementing = false;

    protected $keyType = 'string';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['value' => 'array'];
    }
}
