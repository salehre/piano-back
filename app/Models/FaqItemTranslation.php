<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['locale', 'question', 'answer'])]
class FaqItemTranslation extends Model
{
    public $timestamps = false;
}