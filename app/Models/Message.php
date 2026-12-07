<?php // app/Models/Message.php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use GuzzleHttp\Client;
use Exception;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;

class Message extends Model
{
    protected $fillable = [
        'chat_id',
        'sender_id',
        'ipfs_cid',
        'reply_to_message_id',
        'topic_id',
        'message_type',
        'edited_at',
        'expires_at',
        'view_once',
        'key_epoch',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'view_once' => 'boolean',
    ];

    public function chat()
    {
        return $this->belongsTo(Chat::class);
    }

    public function sender()
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function notifications()
    {
        return $this->hasMany(Notification::class);
    }

    /**
     * Загружает строку вида "nonce|ciphertext" в IPFS.
     */
    public function uploadMessageToIPFS(string $fullPayload): string
    {
        try {
            // Сообщения должны загружаться в тот же локальный Kubo API,
            // который уже используется IPFSService для файлов и голосовых.
            // Публичный gateway предназначен для чтения /ipfs/{CID}, а не для записи.
            $host = (string) config('services.ipfs.host', 'localhost');
            $port = (int) config('services.ipfs.port', 5001);

            if ($host === '' || $port < 1 || $port > 65535) {
                throw new Exception('IPFS API host or port is not configured');
            }

            $client = new Client([
                'connect_timeout' => 5.0,
                'timeout' => 60.0,
                'http_errors' => true,
            ]);

            $response = $client->request(
                'POST',
                'http://' . $host . ':' . $port . '/api/v0/add?pin=true',
                [
                    'multipart' => [
                        [
                            'name' => 'file',
                            'contents' => $fullPayload,
                            'filename' => 'message.txt',
                            'headers' => [
                                'Content-Type' => 'text/plain; charset=utf-8',
                            ],
                        ],
                    ],
                ]
            );

            // Kubo обычно возвращает NDJSON; поддерживаем также единый JSON-ответ.
            $responseBody = trim((string) $response->getBody());
            $cid = null;

            foreach (preg_split('/\\r\\n|\\r|\\n/', $responseBody) as $line) {
                if (trim($line) === '') {
                    continue;
                }

                $data = json_decode($line, true);
                if (is_array($data) && !empty($data['Hash'])) {
                    $cid = trim((string) $data['Hash']);
                    break;
                }

                if (is_array($data) && !empty($data['hash'])) {
                    $cid = trim((string) $data['hash']);
                    break;
                }
            }

            if (!$cid) {
                throw new Exception('IPFS did not return a CID: ' . mb_substr($responseBody, 0, 500));
            }

            return $cid;
        } catch (Exception $e) {
            Log::error('IPFS upload error', [
                'host' => config('services.ipfs.host', 'localhost'),
                'port' => config('services.ipfs.port', 5001),
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    /**
     * Получает полный payload из IPFS: "nonce|ciphertext"
     */
    public function getMessageFromIPFS(string $cid): string
    {
        if (!$cid) {
            return '';
        }

        $cacheKey = "ipfs:message:{$cid}";

        if (Cache::has($cacheKey)) {
            return (string) Cache::get($cacheKey);
        }

        $apiError = null;

        // Сначала читаем из того же локального Kubo API, куда загружаются сообщения.
        // Так доставка не зависит от доступности публичного gateway или его кеша.
        try {
            $host = (string) config('services.ipfs.host', 'localhost');
            $port = (int) config('services.ipfs.port', 5001);

            if ($host === '' || $port < 1 || $port > 65535) {
                throw new Exception('IPFS API host or port is not configured');
            }

            $client = new Client([
                'connect_timeout' => 5.0,
                'timeout' => 60.0,
                'http_errors' => true,
            ]);

            $response = $client->request(
                'POST',
                'http://' . $host . ':' . $port . '/api/v0/cat?arg=' . rawurlencode($cid)
            );

            $payload = (string) $response->getBody();

            if ($payload === '') {
                throw new Exception('Local IPFS API returned an empty message payload');
            }

            Cache::put($cacheKey, $payload, now()->addDays(7));

            return $payload;
        } catch (\Throwable $e) {
            $apiError = $e->getMessage();

            Log::warning('Local IPFS message fetch failed; trying gateway', [
                'cid' => $cid,
                'error' => $apiError,
            ]);
        }

        // Резервный путь нужен, если локальный узел временно недоступен,
        // но CID уже доступен через настроенный публичный gateway.
        try {
            $gateway = rtrim((string) config('services.ipfs.gateway', 'https://daodes.space'), '/');

            if ($gateway === '') {
                throw new Exception('IPFS gateway is not configured');
            }

            $client = new Client([
                'base_uri' => $gateway,
                'connect_timeout' => 5.0,
                'timeout' => 20.0,
                'http_errors' => true,
            ]);

            $response = $client->request('GET', '/ipfs/' . rawurlencode($cid));
            $payload = (string) $response->getBody();

            if ($payload === '') {
                throw new Exception('IPFS gateway returned an empty message payload');
            }

            Cache::put($cacheKey, $payload, now()->addDays(7));

            return $payload;
        } catch (\Throwable $e) {
            Log::error('IPFS message fetch failed on both API and gateway', [
                'cid' => $cid,
                'api_error' => $apiError,
                'gateway_error' => $e->getMessage(),
            ]);

            return '[Ошибка загрузки]';
        }
    }

    /**
     * Обновляет содержимое сообщения: загружает новый payload в IPFS и обновляет CID.
     */
    public function updateMessageContent(string $newFullPayload): string
    {
        $newCid = $this->uploadMessageToIPFS($newFullPayload);
        $this->ipfs_cid = $newCid;
        $this->save();
        return $newCid;
    }
// Сообщение, на которое отвечаем
public function replyToMessage()
{
    return $this->belongsTo(Message::class, 'reply_to_message_id');
}

// Ответы на это сообщение
public function replies()
{
    return $this->hasMany(Message::class, 'reply_to_message_id');
}


    public function attachments()
    {
        return $this->hasMany(MessageAttachment::class)->orderBy('position');
    }

    public function reactions()
    {
        return $this->hasMany(MessageReaction::class);
    }

    public function topic()
    {
        return $this->belongsTo(ChatTopic::class, 'topic_id');
    }


    public function mentions()
    {
        return $this->hasMany(MessageMention::class);
    }

}