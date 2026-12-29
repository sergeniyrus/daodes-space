<?php

namespace App\Console\Commands;

use App\Models\MessageAttachment;
use App\Services\IPFSService;
use Illuminate\Console\Command;
use Throwable;

class VerifyChatAttachments extends Command
{
    protected $signature = 'deschat:verify-attachments {ids* : Message attachment IDs to verify}';

    protected $description = 'Verify encrypted DESChat attachment size and SHA-256 against IPFS without downloading into memory';

    public function handle(IPFSService $ipfs): int
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $this->argument('ids')),
            fn (int $id): bool => $id > 0
        )));

        if ($ids === []) {
            $this->error('Укажите хотя бы один ID вложения.');
            return self::INVALID;
        }

        $attachments = MessageAttachment::query()
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->get()
            ->keyBy('id');

        $failed = false;

        foreach ($ids as $id) {
            $attachment = $attachments->get($id);

            if (!$attachment) {
                $this->line("attachment={$id} status=NOT_FOUND");
                $failed = true;
                continue;
            }

            $stream = null;

            try {
                $stream = $ipfs->downloadFileToStream($attachment->ipfs_cid);
                $stat = fstat($stream);

                if (!is_array($stat) || !array_key_exists('size', $stat)) {
                    throw new \RuntimeException('Unable to inspect IPFS stream');
                }

                $actualSize = (int) $stat['size'];
                $expectedSize = (int) ($attachment->byte_size ?? 0);

                $hashContext = hash_init('sha256');
                $hashedBytes = hash_update_stream($hashContext, $stream);

                if ($hashedBytes === false || $hashedBytes !== $actualSize) {
                    throw new \RuntimeException('Unable to hash complete IPFS stream');
                }

                $actualSha256 = hash_final($hashContext);
                $sizeMatches = $expectedSize <= 0 || $actualSize === $expectedSize;
                $hashPresent = !empty($attachment->sha256);
                $hashMatches = !$hashPresent || hash_equals(
                    strtolower((string) $attachment->sha256),
                    $actualSha256
                );

                $status = !$sizeMatches
                    ? 'SIZE_MISMATCH'
                    : (!$hashMatches ? 'HASH_MISMATCH' : ($hashPresent ? 'OK' : 'OK_LEGACY_NO_SHA256'));

                $this->line(sprintf(
                    'attachment=%d status=%s bytes=%d expected_bytes=%d sha256=%s',
                    $id,
                    $status,
                    $actualSize,
                    $expectedSize,
                    $actualSha256
                ));

                if (!$sizeMatches || !$hashMatches) {
                    $failed = true;
                }
            } catch (Throwable $exception) {
                $this->line(sprintf(
                    'attachment=%d status=IPFS_ERROR exception=%s message=%s',
                    $id,
                    class_basename($exception),
                    substr($exception->getMessage(), 0, 180)
                ));
                $failed = true;
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
