<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Skill extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'workspace_id',
        'user_id',
        'name',
        'slug',
        'source_type',
        'source_url',
        'description',
        'instructions',
        'allowed_tools',
        'configuration',
        'tags',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'allowed_tools' => 'array',
            'configuration' => 'array',
            'tags' => 'array',
            'is_active' => 'boolean',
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
