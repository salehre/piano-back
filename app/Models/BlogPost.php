<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** tag = اسلاگ دسته‌بندی (BlogTerm با kind = category)؛ برچسب‌های چندتایی توی رابطه‌ی tags هستن */
#[Fillable(['slug', 'tag', 'image', 'read_minutes', 'comments_enabled', 'published_at'])]
class BlogPost extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['published_at' => 'date', 'comments_enabled' => 'boolean'];
    }

    public function translations(): HasMany
    {
        return $this->hasMany(BlogPostTranslation::class);
    }

    /** برچسب‌های مقاله (فقط kind = tag) */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(BlogTerm::class, 'blog_post_term', 'blog_post_id', 'blog_term_id')->where('blog_terms.kind', 'tag');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(BlogComment::class);
    }
}