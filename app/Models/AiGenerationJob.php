<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiGenerationJob extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'job_type',
        'source_urls_json',
        'prompt_version',
        'model_name',
        'output_guide_id',
        'status',
        'error_message',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'source_urls_json' => 'array',
            'created_at' => 'datetime',
        ];
    }
}
