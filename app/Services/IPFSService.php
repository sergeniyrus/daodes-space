<?php

namespace App\Services;

use Cloutier\PhpIpfsApi\IPFS;
use Illuminate\Http\UploadedFile;
use RuntimeException;

class IPFSService
{
    protected IPFS $ipfs;


    public function __construct()
    {
        $this->ipfs = new IPFS(
            config('services.ipfs.host', 'localhost'),
            config('services.ipfs.port', 5001)
        );
    }


    /**
     * ============================================================
     * ЗАГРУЗКА ФАЙЛА В IPFS
     * ============================================================
     *
     * Загружает файл непосредственно через Kubo HTTP API:
     *
     * POST /api/v0/add
     *
     * Это важно для APK, потому что мы не используем
     * старую multipart-реализацию cloutier/php-ipfs-api.
     *
     * Возвращает CID.
     */
    public function uploadFile(
        UploadedFile $file
    ): string {

        if (!$file->isValid()) {

            throw new RuntimeException(
                'Загружаемый файл недействителен.'
            );
        }


        /*
         * Получаем реальный временный путь файла.
         */
        $path =
            $file->getRealPath();


        if (
            !$path
            || !is_file($path)
            || !is_readable($path)
        ) {

            throw new RuntimeException(
                'Не удалось получить временный файл APK.'
            );
        }


        /*
         * ========================================================
         * IPFS API
         * ========================================================
         */

        $host =
            config('services.ipfs.host', 'localhost');


        $port =
            config('services.ipfs.port', 5001);


        $url =
            'http://'
            . $host
            . ':'
            . $port
            . '/api/v0/add'
            . '?pin=true';


        /*
         * ========================================================
         * CURL
         * ========================================================
         */

        $ch =
            curl_init(
                $url
            );


        if ($ch === false) {

            throw new RuntimeException(
                'Не удалось инициализировать CURL для IPFS.'
            );
        }


        /*
         * Передаём непосредственно файл.
         *
         * Важно:
         *
         * CURLFile заставляет PHP сформировать
         * корректный multipart/form-data запрос.
         */
        $curlFile =
            new \CURLFile(
                $path,
                $file->getMimeType()
                    ?: 'application/vnd.android.package-archive',
                $file->getClientOriginalName()
                    ?: 'app.apk'
            );


        curl_setopt_array(
            $ch,
            [

                CURLOPT_RETURNTRANSFER =>
                    true,

                CURLOPT_POST =>
                    true,

                CURLOPT_POSTFIELDS =>
                    [
                        'file' =>
                            $curlFile,
                    ],

                CURLOPT_CONNECTTIMEOUT =>
                    20,

                CURLOPT_TIMEOUT =>
                    900,

                CURLOPT_FOLLOWLOCATION =>
                    true,

            ]
        );


        /*
         * Выполняем загрузку.
         */
        $response =
            curl_exec(
                $ch
            );


        $httpCode =
            curl_getinfo(
                $ch,
                CURLINFO_HTTP_CODE
            );


        $curlError =
            curl_error(
                $ch
            );


        curl_close(
            $ch
        );


        /*
         * ========================================================
         * CURL ERROR
         * ========================================================
         */

        if (
            $response === false
        ) {

            throw new RuntimeException(
                'Ошибка загрузки файла в IPFS: '
                . $curlError
            );
        }


        /*
         * ========================================================
         * HTTP ERROR
         * ========================================================
         */

        if (
            $httpCode < 200
            || $httpCode >= 300
        ) {

            throw new RuntimeException(
                'IPFS вернул HTTP '
                . $httpCode
                . '. Ответ: '
                . $response
            );
        }


        /*
         * ========================================================
         * РАЗБОР ОТВЕТА
         * ========================================================
         *
         * Kubo может вернуть JSON:
         *
         * {
         *   "Name": "...",
         *   "Hash": "...",
         *   "Size": "..."
         * }
         *
         * Также возможен NDJSON.
         */

        $lines =
            preg_split(
                '/\r\n|\r|\n/',
                trim($response)
            );


        $cid =
            null;


        foreach (
            $lines as $line
        ) {

            if (
                trim($line) === ''
            ) {
                continue;
            }


            $data =
                json_decode(
                    $line,
                    true
                );


            if (
                !is_array($data)
            ) {
                continue;
            }


            if (
                !empty($data['Hash'])
            ) {

                $cid =
                    trim(
                        (string) $data['Hash']
                    );

                break;
            }


            if (
                !empty($data['hash'])
            ) {

                $cid =
                    trim(
                        (string) $data['hash']
                    );

                break;
            }
        }


        if (
            !$cid
        ) {

            /*
             * Попытка разобрать единый JSON.
             */
            $data =
                json_decode(
                    trim($response),
                    true
                );


            if (
                is_array($data)
                && !empty($data['Hash'])
            ) {

                $cid =
                    trim(
                        (string) $data['Hash']
                    );
            }
        }


        if (
            !$cid
        ) {

            throw new RuntimeException(
                'IPFS не вернул CID. Ответ: '
                . $response
            );
        }


        return $cid;
    }


    /**
     * ============================================================
     * ПРОВЕРКА ФАЙЛА В IPFS
     * ============================================================
     *
     * Загружает файл, получает CID, затем читает его обратно
     * непосредственно через IPFS API и сравнивает SHA-256.
     *
     * Возвращает:
     *
     * [
     *     'cid' => string,
     *     'size' => int,
     *     'sha256' => string,
     *     'source_sha256' => string,
     * ]
     */
    /**
     * Загружает небольшой текстовый/JSON-документ в IPFS и проверяет его целостность.
     *
     * @return array{cid:string,size:int,sha256:string,source_sha256:string}
     */
    public function uploadContent(string $content, string $filename = 'release-metadata.json'): array
    {
        if ($content === '') {
            throw new RuntimeException('Содержимое для IPFS не может быть пустым.');
        }

        $temporaryPath = tempnam(sys_get_temp_dir(), 'daodes-ipfs-');

        if ($temporaryPath === false) {
            throw new RuntimeException('Не удалось создать временный файл для IPFS.');
        }

        try {
            if (file_put_contents($temporaryPath, $content, LOCK_EX) === false) {
                throw new RuntimeException('Не удалось записать временный файл для IPFS.');
            }

            $file = new UploadedFile(
                $temporaryPath,
                $filename,
                'application/json',
                null,
                true
            );

            return $this->uploadFileAndVerify($file);
        } finally {
            if (is_file($temporaryPath)) {
                @unlink($temporaryPath);
            }
        }
    }

    /**
     * Загружает файл, получает CID, затем потоково читает его обратно из IPFS
     * и сравнивает SHA-256 и размер. Не загружает APK целиком в память.
     *
     * @return array{cid:string,size:int,sha256:string,source_sha256:string}
     */
    public function uploadFileAndVerify(UploadedFile $file): array
    {
        set_time_limit(0);

        if (!$file->isValid()) {
            throw new RuntimeException('Загружаемый файл недействителен.');
        }

        $path = $file->getRealPath();

        if (!$path || !is_file($path) || !is_readable($path)) {
            throw new RuntimeException('Не удалось получить временный файл для загрузки в IPFS.');
        }

        $sourceSize = filesize($path);
        $sourceSha256 = hash_file('sha256', $path);

        if ($sourceSize === false || $sourceSize <= 0 || $sourceSha256 === false) {
            throw new RuntimeException('Не удалось прочитать исходный файл для проверки SHA-256.');
        }

        $cid = $this->uploadFile($file);
        $stream = null;

        try {
            $stream = $this->downloadFileToStream($cid);
            $streamStats = fstat($stream);
            $ipfsSize = (int) ($streamStats['size'] ?? 0);

            $hashContext = hash_init('sha256');
            hash_update_stream($hashContext, $stream);
            $ipfsSha256 = hash_final($hashContext);
        } catch (\Throwable $e) {
            if (is_resource($stream)) {
                fclose($stream);
            }

            throw $e;
        }

        if (is_resource($stream)) {
            fclose($stream);
        }

        if (
            $sourceSize !== $ipfsSize
            || !hash_equals(strtolower($sourceSha256), strtolower($ipfsSha256))
        ) {
            try {
                $this->unpinFile($cid);
            } catch (\Throwable $cleanupException) {
                report($cleanupException);
            }

            throw new RuntimeException(
                'КРИТИЧЕСКАЯ ОШИБКА: файл после загрузки в IPFS не совпадает с исходным. '
                . 'Исходный размер: ' . $sourceSize
                . ', IPFS размер: ' . $ipfsSize
                . '. Исходный SHA-256: ' . $sourceSha256
                . ', IPFS SHA-256: ' . $ipfsSha256
            );
        }

        return [
            'cid' => $cid,
            'size' => $ipfsSize,
            'sha256' => $ipfsSha256,
            'source_sha256' => $sourceSha256,
        ];
    }


    /**
     * ============================================================
     * IPFS GATEWAY URL
     * ============================================================
     */
    public function gatewayUrl(
        string $cid,
        ?string $filename = null
    ): string {

        $gateway =
            rtrim(
                config('services.ipfs.gateway', 'https://daodes.space'),
                '/'
            );


        $url =
            $gateway
            . '/ipfs/'
            . $cid;


        /*
         * filename остаётся только для обычного
         * gateway-доступа.
         *
         * Критическое скачивание APK через него
         * больше не выполняем.
         */
        if (
            $filename !== null
            && $filename !== ''
        ) {

            $url .=
                '?filename='
                . rawurlencode(
                    $filename
                );
        }


        return $url;
    }


    /**
     * ============================================================
     * ЗАГРУЗКА ФАЙЛА + URL
     * ============================================================
     */
    public function uploadFileAndGetUrl(
        UploadedFile $file
    ): string {

        $cid =
            $this->uploadFile(
                $file
            );


        return $this->gatewayUrl(
            $cid
        );
    }


    /**
     * ============================================================
     * МЕТАДАННЫЕ ФАЙЛА В IPFS
     * ============================================================
     */
    public function getFileMetadata(
        string $cid
    ): array {

        $content =
            $this->downloadFile(
                $cid
            );


        if (
            $content === ''
        ) {

            throw new RuntimeException(
                'IPFS вернул пустой файл.'
            );
        }


        return [

            'size' =>
                strlen(
                    $content
                ),

            'sha256' =>
                hash(
                    'sha256',
                    $content
                ),

        ];
    }


    /**
     * Получает файл из IPFS во временный поток, не загружая его целиком в память.
     *
     * Использует IPFS API POST /api/v0/cat?arg=CID без gateway.
     * Поток php://temp автоматически переносит содержимое на диск после 2 МБ.
     *
     * @return resource
     */
    public function downloadFileToStream(string $cid)
    {
        if (trim($cid) === '') {
            throw new RuntimeException('IPFS CID не указан.');
        }

        $host = config('services.ipfs.host', 'localhost');
        $port = config('services.ipfs.port', 5001);
        $url = 'http://' . $host . ':' . $port
            . '/api/v0/cat?arg=' . rawurlencode($cid);

        $stream = fopen('php://temp/maxmemory:2097152', 'w+b');
        if ($stream === false) {
            throw new RuntimeException('Не удалось создать временный поток для файла IPFS.');
        }

        $ch = curl_init($url);
        if ($ch === false) {
            fclose($stream);
            throw new RuntimeException('Не удалось инициализировать CURL для IPFS.');
        }

        $receivedBytes = 0;
        $writeFailed = false;

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => 20,
            CURLOPT_TIMEOUT => 900,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => '',
            CURLOPT_HTTPHEADER => ['Accept: application/octet-stream'],
            CURLOPT_WRITEFUNCTION => static function ($curlHandle, string $data) use ($stream, &$receivedBytes, &$writeFailed): int {
                $length = strlen($data);
                $offset = 0;

                while ($offset < $length) {
                    $written = fwrite($stream, substr($data, $offset));

                    if ($written === false || $written === 0) {
                        $writeFailed = true;
                        return 0;
                    }

                    $offset += $written;
                }

                $receivedBytes += $offset;

                return $length;
            },
        ]);

        $result = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($result === false) {
            fclose($stream);
            $reason = $writeFailed
                ? 'Не удалось записать полученные данные во временный поток.'
                : $curlError;

            throw new RuntimeException('Ошибка получения файла из IPFS: ' . $reason);
        }

        if ($httpCode < 200 || $httpCode >= 300) {
            fclose($stream);
            throw new RuntimeException('IPFS вернул HTTP ' . $httpCode);
        }

        if ($receivedBytes <= 0) {
            fclose($stream);
            throw new RuntimeException('IPFS вернул пустой или недоступный поток файла.');
        }

        if (fseek($stream, 0) !== 0) {
            fclose($stream);
            throw new RuntimeException('Не удалось перемотать временный поток файла IPFS.');
        }

        $firstByte = fread($stream, 1);
        if ($firstByte === false || $firstByte === '') {
            fclose($stream);
            throw new RuntimeException('IPFS вернул пустой или недоступный поток файла.');
        }

        if (fseek($stream, 0) !== 0) {
            fclose($stream);
            throw new RuntimeException('Не удалось подготовить поток файла IPFS к отправке.');
        }

        return $stream;
    }

    /**
     * Получает файл из IPFS как строку.
     *
     * Для больших вложений используйте downloadFileToStream().
     */
    public function downloadFile(
        string $cid
    ): string {

        if (
            trim($cid) === ''
        ) {

            throw new RuntimeException(
                'IPFS CID не указан.'
            );
        }


        $host =
            config('services.ipfs.host', 'localhost');


        $port =
            config('services.ipfs.port', 5001);


        $url =
            'http://'
            . $host
            . ':'
            . $port
            . '/api/v0/cat?arg='
            . rawurlencode(
                $cid
            );


        $ch =
            curl_init(
                $url
            );


        if (
            $ch === false
        ) {

            throw new RuntimeException(
                'Не удалось инициализировать CURL для IPFS.'
            );
        }


        curl_setopt_array(
            $ch,
            [

                CURLOPT_RETURNTRANSFER =>
                    true,

                CURLOPT_FOLLOWLOCATION =>
                    true,

                CURLOPT_CONNECTTIMEOUT =>
                    20,

                CURLOPT_TIMEOUT =>
                    900,

                CURLOPT_POST =>
                    true,

                CURLOPT_POSTFIELDS =>
                    [],

            ]
        );


        $content =
            curl_exec(
                $ch
            );


        $httpCode =
            curl_getinfo(
                $ch,
                CURLINFO_HTTP_CODE
            );


        $curlError =
            curl_error(
                $ch
            );


        curl_close(
            $ch
        );


        if (
            $content === false
        ) {

            throw new RuntimeException(
                'Ошибка получения файла из IPFS: '
                . $curlError
            );
        }


        if (
            $httpCode < 200
            || $httpCode >= 300
        ) {

            throw new RuntimeException(
                'IPFS вернул HTTP '
                . $httpCode
            );
        }


        if (
            $content === ''
        ) {

            throw new RuntimeException(
                'IPFS вернул пустой файл.'
            );
        }


        return $content;
    }

    /**
     * Снимает pin с временного зашифрованного файла истории.
     */
    public function unpinFile(string $cid): bool
    {
        if (trim($cid) === '') {
            throw new RuntimeException('IPFS CID не указан.');
        }

        $host = config('services.ipfs.host', 'localhost');
        $port = config('services.ipfs.port', 5001);
        $url = 'http://' . $host . ':' . $port
            . '/api/v0/pin/rm?arg=' . rawurlencode($cid) . '&recursive=true';

        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('Не удалось инициализировать CURL для IPFS unpin.');
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => '',
            CURLOPT_CONNECTTIMEOUT => 20,
            CURLOPT_TIMEOUT => 60,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            throw new RuntimeException('Ошибка снятия pin в IPFS: ' . $curlError);
        }

        if ($httpCode < 200 || $httpCode >= 300) {
            throw new RuntimeException('IPFS unpin вернул HTTP ' . $httpCode . ': ' . $response);
        }

        return true;
    }
}