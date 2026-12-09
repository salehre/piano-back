<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['slug', 'titles', 'composer', 'level', 'category', 'bpm', 'beats_per_bar', 'pickup', 'right_track', 'left_track', 'is_published', 'sort_order'])]
class CatalogSong extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'titles' => 'array',
            'level' => 'integer',
            'bpm' => 'integer',
            'beats_per_bar' => 'integer',
            'pickup' => 'float',
            'is_published' => 'boolean',
        ];
    }

    /**
     * شناسه‌ای که سایت برای این آهنگ استفاده می‌کنه: آهنگ‌های داخلی قبلی همون شناسه‌ی قدیمی‌شون رو دارن (slug)،
     * آهنگ‌های جدید پنل «catalog-<id>» (جدا از آهنگ‌های واردشده‌ی کاربر).
     */
    public function publicId(): string
    {
        return $this->slug ?: 'catalog-'.$this->id;
    }
}
