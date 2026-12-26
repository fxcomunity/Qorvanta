<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WhatsappConnection extends Model
{
    protected $fillable = [
        'workspace_id',
        'user_id',
        'label',
        'gateway_mode',
        'driver',
        'gateway_url',
        'session_name',
        'phone_number',
        'api_token_encrypted',
        'status',
        'pairing_code',
        'pairing_code_expires_at',
        'qr_payload',
        'notify_enabled',
        'connected_at',
        'last_sent_at',
        'last_error',
    ];

    protected $hidden = [
        'api_token_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'api_token_encrypted' => 'encrypted',
            'pairing_code_expires_at' => 'datetime',
            'notify_enabled' => 'boolean',
            'connected_at' => 'datetime',
            'last_sent_at' => 'datetime',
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
