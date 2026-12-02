<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'email', 'subject', 'message'])]
class ContactMessage extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        // read_at عمداً توی fillable نیست؛ فقط پنل ادمین مقدارش رو می‌ذاره
        return ['read_at' => 'datetime'];
    }
}