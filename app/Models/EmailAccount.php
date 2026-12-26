<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmailAccount extends Model
{
    protected $fillable = [
        'workspace_id',
        'user_id',
        'label',
        'from_name',
        'from_email',
        'smtp_host',
        'smtp_port',
        'smtp_encryption',
        'imap_host',
        'imap_port',
        'username',
        'password_encrypted',
        'is_active',
        'is_default',
        'last_checked_at',
    ];

    protected $hidden = [
        'password_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'password_encrypted' => 'encrypted',
            'is_active' => 'boolean',
            'is_default' => 'boolean',
            'last_checked_at' => 'datetime',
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

    public function messages(): HasMany
    {
        return $this->hasMany(EmailMessage::class);
    }
}
