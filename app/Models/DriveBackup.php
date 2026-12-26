<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DriveBackup extends Model
{
    protected $fillable = [
        'workspace_id',
        'user_id',
        'destination',
        'file_name',
        'local_path',
        'external_file_id',
        'external_url',
        'size_bytes',
        'status',
        'error_message',
    ];

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
