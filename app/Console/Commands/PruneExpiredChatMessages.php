<?php

namespace App\Console\Commands;

use App\Models\Message;
use App\Services\IPFSService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class PruneExpiredChatMessages extends Command
{
    protected $signature = 'chat:prune-expired-messages {--limit=500}';

    protected $description = 'Delete expired encrypted chat messages and unpin unreferenced IPFS content';

    public function handle(IPFSService $ipfs): int
    {
        $limit = max(1, min(5000, (int) $this->option('limit')));
        $deleted = 0;

        Message::query()
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->with('attachments:id,message_id,ipfs_cid')
            ->orderBy('id')
            ->limit($limit)
            ->get()
            ->each(function (Message $message) use ($ipfs, &$deleted) {
                $chatId = (int) $message->chat_id;
                $messageId = (int) $message->id;
                $cids = collect([$message->ipfs_cid])
                    ->merge($message->attachments->pluck('ipfs_cid'))
                    ->filter()
                    ->unique()
                    ->values();

                DB::transaction(function () use ($message) {
                    Message::query()
                        ->whereKey($message->id)
                        ->whereNotNull('expires_at')
                        ->where('expires_at', '<=', now())
                        ->delete();
                });

                Cache::forget("message:{$messageId}:reply_info");
                Cache::forget("chat:{$chatId}:message_ids");
                Cache::forget("chat:{$chatId}:messages:0:0:0");

                foreach ($cids as $cid) {
                    Cache::forget("ipfs:message:{$cid}");

                    $stillReferenced = Message::query()
                        ->where('ipfs_cid', $cid)
                        ->exists()
                        || DB::table('message_attachments')->where('ipfs_cid', $cid)->exists()
                        || (DB::getSchemaBuilder()->hasTable('chat_stories') && DB::table('chat_stories')->where('ipfs_cid', $cid)->exists())
                        || (DB::getSchemaBuilder()->hasTable('chat_channel_stories')
                            && DB::table('chat_channel_stories')->where('ipfs_cid', $cid)->exists());

                    if (!$stillReferenced) {
                        try {
                            $ipfs->unpinFile((string) $cid);
                        } catch (\Throwable $exception) {
                            report($exception);
                        }
                    }
                }

                $deleted++;
            });

        $this->info("Expired messages deleted: {$deleted}");

        return self::SUCCESS;
    }
}
