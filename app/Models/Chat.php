<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Chat extends Model
{
    protected $fillable = ['name','type', 'initiator_id', ]; // Убедитесь, что 'name' указан здесь

    // Отношение "многие ко многим" с пользователями
    public function users()
    {
        return $this->belongsToMany(User::class, 'chat_user')
            ->withPivot(['role', 'joined_at', 'muted_until', 'is_favorite', 'folder_id']);
    }
    
    // Отношение "многие ко многим" с моделью User (альтернативное название)
    public function participants(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'chat_user', 'chat_id', 'user_id');
    }

    // Отношение "один ко многим" с сообщениями
    public function messages()
    {
        return $this->hasMany(Message::class);
    }

    /**
     * Последнее сообщение используется только для безопасных метаданных списка чатов.
     * Зашифрованный payload из IPFS здесь не загружается.
     */
    public function latestMessage(): HasOne
    {
        return $this->hasOne(Message::class)->latestOfMany('id');
    }

    // Количество непрочитанных сообщений
    // public function getUnreadMessagesCountAttribute()
    // {
    //     return $this->messages()->where('is_read', false)->count();
    // }

    // В модели Chat
public function getChatNameForUser($userId)
{
    // Если это групповой чат, возвращаем общее название
    if (in_array($this->type, ['group', 'channel', 'saved'], true)) {
        return $this->name;
    }

    // Если это личный чат, возвращаем имя собеседника
    $otherUser = $this->users()->where('user_id', '!=', $userId)->first();
    return $otherUser ? $otherUser->name : 'Чат';
}

public function unreadMessagesCount($userId)
{
    return $this->messages()
        ->whereHas('notifications', function ($query) use ($userId) {
            $query->where('user_id', $userId)->where('is_read', false);
        })
        ->count();
}

/**
 * Возвращает количество участников чата, которые онлайн прямо сейчас.
 */
public function onlineParticipantsCount(): int
{
    return $this->users->filter(fn($user) => $user->isOnline())->count();
}

/**
 * Возвращает общее количество участников чата.
 */
public function totalParticipantsCount(): int
{
    return $this->users->count();
}

public function memberKeys()
{
    return $this->hasMany(ChatMemberKey::class, 'chat_id');
}

public function topics()
{
    return $this->hasMany(ChatTopic::class, 'chat_id');
}

public function initiator()
{
    return $this->belongsTo(User::class, 'initiator_id');
}


}