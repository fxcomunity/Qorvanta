<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ModelProvider extends Model
{
    protected $fillable = [
        'workspace_id',
        'user_id',
        'name',
        'driver',
        'base_url',
        'key_storage_mode',
        'key_fingerprint',
        'key_hint',
        'api_key_encrypted',
        'default_model',
        'available_models',
        'capabilities',
        'is_active',
        'is_default',
    ];

    protected $hidden = [
        'api_key_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'api_key_encrypted' => 'encrypted',
            'available_models' => 'array',
            'capabilities' => 'array',
            'is_active' => 'boolean',
            'is_default' => 'boolean',
        ];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
