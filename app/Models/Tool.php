<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Tool extends Model
{
    protected $fillable = [
        'workspace_id',
        'name',
        'display_name',
        'description',
        'category',
        'input_schema',
        'permission_level',
        'requires_approval',
        'is_builtin',
        'is_active',
        'config',
    ];

    protected function casts(): array
    {
        return [
            'input_schema' => 'array',
            'requires_approval' => 'boolean',
            'is_builtin' => 'boolean',
            'is_active' => 'boolean',
            'config' => 'array',
        ];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }
}
