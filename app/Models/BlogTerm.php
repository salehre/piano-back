<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** دسته‌بندی (kind = category) یا برچسب (kind = tag) بلاگ */
#[Fillable(['kind', 'slug', 'sort_order'])]
class BlogTerm extends Model
{
    public function translations(): HasMany
    {
        return $this->hasMany(BlogTermTranslation::class);
    }

    /** مقاله‌هایی که این برچسب رو دارن (برای دسته‌بندی استفاده نمی‌شه؛ اون با blog_posts.tag وصله) */
    public function posts(): BelongsToMany
    {
        return $this->belongsToMany(BlogPost::class, 'blog_post_term', 'blog_term_id', 'blog_post_id');
    }
}
