<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ChatDeviceKey extends Model
{
    protected $table = 'chat_device_keys';

    protected $fillable = [
        'chat_id',
        'key_epoch',
        'user_id',
        'device_id',
        'encrypted_key',
        'nonce',
        'sender_public_key',
    ];

    public function chat()
    {
        return $this->belongsTo(Chat::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function device()
    {
        return $this->belongsTo(ChatDevice::class, 'device_id');
    }
}
