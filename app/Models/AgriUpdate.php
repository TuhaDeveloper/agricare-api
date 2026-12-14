<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AgriUpdate extends Model
{
    protected $fillable = [
        'slug',
        'source_name',
        'source_url',
        'content_hash',
        'title_bn',
        'summary_bn',
        'what_changed_bn',
        'who_it_affects_bn',
        'practical_takeaway_bn',
        'relevance_score',
        'status',
        'published_at',
    ];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
        ];
    }
}
