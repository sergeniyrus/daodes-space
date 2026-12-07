<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ChatDevice extends Model
{
    protected $table = 'chat_devices';

    protected $fillable = [
        'user_id',
        'device_uuid',
        'device_name',
        'public_key',
        'encrypted_private_key',
        'nonce',
        'last_seen_at',
        'revoked_at',
    ];

    protected $hidden = [
        'encrypted_private_key',
        'nonce',
    ];

    protected $casts = [
        'last_seen_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
