<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Guide extends Model
{
    protected $fillable = [
        'author_id',
        'slug',
        'title_bn',
        'summary_bn',
        'meta_title_bn',
        'meta_description_bn',
        'focus_keyword_bn',
        'keywords_json',
        'key_takeaways_json',
        'category_bn',
        'care_tags_json',
        'cover_image_url',
        'image_prompt',
        'image_provider',
        'content_paragraphs_json',
        'sections_json',
        'tips_json',
        'faq_json',
        'read_time_minutes',
        'sources_json',
        'is_ai_generated',
        'status',
        'scheduled_at',
        'published_at',
    ];

    protected function casts(): array
    {
        return [
            'keywords_json' => 'array',
            'key_takeaways_json' => 'array',
            'care_tags_json' => 'array',
            'content_paragraphs_json' => 'array',
            'sections_json' => 'array',
            'tips_json' => 'array',
            'faq_json' => 'array',
            'sources_json' => 'array',
            'is_ai_generated' => 'boolean',
            'scheduled_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
