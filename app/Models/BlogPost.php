<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['slug', 'tag', 'image', 'read_minutes', 'published_at'])]
class BlogPost extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['published_at' => 'date'];
    }

    public function translations(): HasMany
    {
        return $this->hasMany(BlogPostTranslation::class);
    }
}