<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlantScan extends Model
{
    protected $fillable = [
        'scan_uuid',
        'image_path',
        'plant_name',
        'symptoms_input',
        'duration_input',
        'ai_provider',
        'detected_tags_json',
        'observed_symptoms_bn',
        'possible_causes_json',
        'uncertainty_note_bn',
        'action_steps_json',
        'recommended_guide_ids_json',
        'recommended_product_ids_json',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'detected_tags_json' => 'array',
            'possible_causes_json' => 'array',
            'action_steps_json' => 'array',
            'recommended_guide_ids_json' => 'array',
            'recommended_product_ids_json' => 'array',
        ];
    }
}
