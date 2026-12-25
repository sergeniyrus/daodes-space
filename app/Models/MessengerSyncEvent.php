<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MessengerSyncEvent extends Model
{
    public $timestamps = false;

    protected $table = 'messenger_sync_events';

    protected $fillable = [
        'chat_id',
        'sequence',
        'event_type',
        'actor_user_id',
        'subject_id',
        'metadata',
        'created_at',
    ];

    protected $casts = [
        'metadata' => 'array',
        'created_at' => 'datetime',
    ];
}
