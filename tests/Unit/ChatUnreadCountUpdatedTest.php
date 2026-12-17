<?php

namespace Tests\Unit;

use App\Events\ChatUnreadCountUpdated;
use Illuminate\Broadcasting\PrivateChannel;
use PHPUnit\Framework\TestCase;

class ChatUnreadCountUpdatedTest extends TestCase
{
    public function test_unread_count_is_sent_only_to_the_owning_users_private_channel(): void
    {
        $event = new ChatUnreadCountUpdated(
            userId: 23,
            chatId: 12,
            unreadCount: 4,
        );

        $channels = $event->broadcastOn();

        $this->assertCount(1, $channels);
        $this->assertInstanceOf(PrivateChannel::class, $channels[0]);
        $this->assertSame('private-user.23', $channels[0]->name);
        $this->assertSame([
            'chat_id' => 12,
            'unread_count' => 4,
        ], $event->broadcastWith());
    }
}
