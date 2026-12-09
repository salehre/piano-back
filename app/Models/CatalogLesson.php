<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['slug', 'titles', 'descs', 'steps', 'is_published', 'sort_order'])]
class CatalogLesson extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'titles' => 'array',
            'descs' => 'array',
            'steps' => 'array',
            'is_published' => 'boolean',
        ];
    }

    /**
     * شناسه‌ای که سایت برای این درس استفاده می‌کنه (همون شناسه‌ای که پیشرفت کاربر باهاش ذخیره می‌شه):
     * درس‌های داخلی قبلی همون شناسه‌ی قدیمی‌شون (slug)، درس‌های جدید «lesson-<id>».
     */
    public function publicId(): string
    {
        return $this->slug ?: 'lesson-'.$this->id;
    }
}
