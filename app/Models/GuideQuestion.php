<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GuideQuestion extends Model
{
    protected $fillable = ['query_text', 'normalized_hash', 'occurrence_count', 'status'];
}
