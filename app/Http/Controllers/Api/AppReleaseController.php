<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppRelease;
use App\Services\IPFSService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AppReleaseController extends Controller
{
    protected IPFSService $ipfsService;

    public function __construct(
        IPFSService $ipfsService
    ) {
        $this->ipfsService = $ipfsService;
    }

    /**
     * Получить последний активный релиз категории.
     *
     * Например:
     * /api/recipe-calculator/releases/latest?category=root
     * /api/recipe-calculator/releases/latest?category=cook
     * /api/recipe-calculator/releases/latest?category=manager
     */
    public function latest(Request $request): JsonResponse
    {
        $category = $request->query('category', 'root');

        $release = AppRelease::query()
            ->where('is_active', true)
            ->whereHas('category', function ($query) use ($category) {
                $query
                    ->where('slug', $category)
                    ->where('is_active', true);
            })
            ->with('category')
            ->orderByDesc('version_code')
            ->first();

        if (!$release) {
            return response()->json([
                'success' => false,
                'message' => 'Активный релиз категории не найден',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'release' => [
                'id' => $release->id,
                'category' => $release->category->slug,
                'category_name' => $release->category->name,
                'version' => $release->version,
                'version_code' => $release->version_code,
                'title' => $release->title,
                'description' => $release->description,
                // Старый IPFS URL оставляем для обратной совместимости.
                'apk_url' => $release->apk_url,
                'download_url' => route('releases.download', [
                    'release' => $release->id,
                ]),
                'apk_sha256' => $release->apk_sha256,
                'apk_size' => $release->apk_size,
                'is_required' => $release->is_required,
                'is_active' => $release->is_active,
                'released_at' => $release->released_at?->toISOString(),
            ],
        ]);
    }

    /**
     * Скачать APK релиза потоково, не помещая весь файл в PHP-память.
     *
     * IPFSService::downloadFileToStream() сохраняет большой ответ во временный
     * поток (с автоматическим переносом на диск), после чего мы проверяем
     * SHA-256 и размер до начала отправки клиенту.
     */
    public function download(AppRelease $release): StreamedResponse
    {
        set_time_limit(0);

        if (!$release->is_active) {
            abort(404, 'Релиз недоступен');
        }

        $cid = $release->ipfs_cid;

        if (!$cid) {
            abort(404, 'CID APK не найден');
        }

        try {
            $stream = $this->ipfsService->downloadFileToStream($cid);
        } catch (\Throwable $e) {
            report($e);
            abort(502, 'Не удалось получить APK из IPFS');
        }

        $streamStats = fstat($stream);
        $actualSize = (int) ($streamStats['size'] ?? 0);

        if ($actualSize <= 0) {
            fclose($stream);
            abort(502, 'IPFS вернул пустой APK');
        }

        $hashContext = hash_init('sha256');
        hash_update_stream($hashContext, $stream);
        $actualSha256 = hash_final($hashContext);

        if (fseek($stream, 0) !== 0) {
            fclose($stream);
            abort(502, 'Не удалось подготовить APK к скачиванию');
        }

        $databaseSha256 = strtolower(trim((string) $release->apk_sha256));

        if (
            $databaseSha256 !== ''
            && !hash_equals($databaseSha256, strtolower($actualSha256))
        ) {
            fclose($stream);

            report(new \RuntimeException(
                'SHA-256 APK не совпадает. '
                . 'Release ID: ' . $release->id
                . '. DB: ' . $databaseSha256
                . '. IPFS: ' . $actualSha256
            ));

            abort(502, 'Контрольная сумма APK не совпадает. Скачивание заблокировано.');
        }

        if (
            $release->apk_size !== null
            && (int) $release->apk_size !== $actualSize
        ) {
            fclose($stream);

            report(new \RuntimeException(
                'Размер APK не совпадает. '
                . 'Release ID: ' . $release->id
                . '. DB: ' . $release->apk_size
                . '. IPFS: ' . $actualSize
            ));

            abort(502, 'Размер APK не совпадает. Скачивание заблокировано.');
        }

        $prefix = $release->category?->slug === 'deschat'
            ? 'daodes-deschat-'
            : 'elk-i-igolki-';

        $filename = $prefix . $release->version . '.apk';
        $filename = preg_replace('/[^a-zA-Z0-9._-]/', '_', $filename);

        return response()->stream(
            function () use ($stream): void {
                try {
                    fpassthru($stream);
                } finally {
                    if (is_resource($stream)) {
                        fclose($stream);
                    }
                }
            },
            200,
            [
                'Content-Type' => 'application/vnd.android.package-archive',
                'Content-Disposition' => 'attachment; filename="' . $filename . '"',
                'Content-Length' => (string) $actualSize,
                'Cache-Control' => 'public, max-age=3600',
                'X-Content-Type-Options' => 'nosniff',
                'X-APK-SHA256' => $actualSha256,
                'X-APK-SIZE' => (string) $actualSize,
            ]
        );
    }
}
