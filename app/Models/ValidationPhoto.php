<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ValidationPhoto extends Model
{
    protected $fillable = [
        'validation_id', 'disk', 'file_path', 'original_name', 'mime_type',
        'file_size', 'width', 'height', 'exif_data', 'thumbnail_path', 'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'exif_data' => 'array',
            'processed_at' => 'datetime',
        ];
    }

    public function validation(): BelongsTo
    {
        return $this->belongsTo(ShipmentValidation::class, 'validation_id');
    }
}