<?php

namespace App\Http\Controllers;

use App\Models\DeschatRelease;
use App\Services\IPFSService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class DeschatReleaseController extends Controller
{
    public function __construct(
        private readonly IPFSService $ipfsService
    ) {
    }

    public function show(): View
    {
        $releases = DeschatRelease::query()
            ->where('is_active', true)
            ->orderByDesc('version_code')
            ->limit(10)
            ->get();

        $release = $releases->first();

        return view('deschat.release', compact('release', 'releases'));
    }

    public function latest(): JsonResponse
    {
        $release = DeschatRelease::query()
            ->where('is_active', true)
            ->orderByDesc('version_code')
            ->first();

        if (!$release) {
            return response()->json([
                'success' => false,
                'message' => 'Публичный релиз DESChat пока не опубликован.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'release' => [
                'version' => $release->version,
                'version_code' => $release->version_code,
                'title' => $release->title,
                'description' => $release->description,
                'package_name' => 'space.daodes.chat',
                'download_url' => route('deschat.release.download'),
                'release_notes_cid' => $release->release_notes_cid,
                'release_notes_url' => $this->ipfsService->gatewayUrl(
                    $release->release_notes_cid,
                    'deschat-release.json'
                ),
                'apk_sha256' => $release->apk_sha256,
                'apk_size' => $release->apk_size,
                'is_required' => $release->is_required,
                'released_at' => $release->released_at?->toISOString(),
            ],
        ]);
    }

    public function download(): StreamedResponse
    {
        set_time_limit(0);

        $release = DeschatRelease::query()
            ->where('is_active', true)
            ->orderByDesc('version_code')
            ->first();

        abort_unless($release, 404, 'Релиз DESChat пока не опубликован.');

        try {
            $stream = $this->ipfsService->downloadFileToStream($release->ipfs_cid);
        } catch (Throwable $e) {
            report($e);
            abort(502, 'Не удалось получить APK из IPFS.');
        }

        $stats = fstat($stream);
        $actualSize = (int) ($stats['size'] ?? 0);

        if ($actualSize <= 0) {
            fclose($stream);
            abort(502, 'IPFS вернул пустой APK.');
        }

        $hashContext = hash_init('sha256');
        hash_update_stream($hashContext, $stream);
        $actualSha256 = hash_final($hashContext);

        if (fseek($stream, 0) !== 0) {
            fclose($stream);
            abort(502, 'Не удалось подготовить APK к скачиванию.');
        }

        if (
            !hash_equals(strtolower($release->apk_sha256), strtolower($actualSha256))
            || $actualSize !== (int) $release->apk_size
        ) {
            fclose($stream);

            report(new \RuntimeException(
                'DESChat APK integrity check failed for release '
                . $release->version . ' (ID ' . $release->id . ').'
            ));

            abort(502, 'Контрольная сумма или размер APK не совпадает. Скачивание заблокировано.');
        }

        $filename = 'daodes-deschat-' . $release->version . '.apk';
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
                'Cache-Control' => 'public, max-age=300',
                'X-Content-Type-Options' => 'nosniff',
                'X-APK-SHA256' => $actualSha256,
                'X-APK-SIZE' => (string) $actualSize,
            ]
        );
    }

    public function adminIndex(): View
    {
        $releases = DeschatRelease::query()
            ->orderByDesc('version_code')
            ->paginate(20);

        return view('admin.deschat.releases.index', compact('releases'));
    }

    public function adminStore(Request $request): RedirectResponse
    {
        $validated = Validator::make($request->all(), [
            'version' => ['required', 'string', 'max:32', 'regex:/^\d+\.\d+\.\d+(?:[-+][A-Za-z0-9.-]+)?$/', 'unique:deschat_releases,version'],
            'version_code' => ['required', 'integer', 'min:1', 'unique:deschat_releases,version_code'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:20000'],
            'apk_file' => ['required', 'file', 'extensions:apk', 'max:240000'],
            'is_required' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'version.regex' => 'Версия должна иметь формат 1.0.0 или 1.0.0-rc.1.',
        ])->validate();

        $apkCid = null;
        $notesCid = null;

        try {
            $apk = $this->ipfsService->uploadFileAndVerify($request->file('apk_file'));
            $apkCid = $apk['cid'];

            $releasedAt = now();
            $description = trim($validated['description']);
            $changelog = collect(preg_split('/\r\n|\r|\n/', $description) ?: [])
                ->map(fn (string $line): string => trim($line))
                ->filter(fn (string $line): bool => $line !== '')
                ->values()
                ->all();

            $metadata = [
                'schema_version' => 1,
                'application' => 'DAODES DESChat',
                'package_name' => 'space.daodes.chat',
                'version' => $validated['version'],
                'version_code' => (int) $validated['version_code'],
                'title' => $validated['title'],
                'description' => $description,
                'changelog' => $changelog,
                'is_required' => $request->boolean('is_required'),
                'apk' => [
                    'cid' => $apkCid,
                    'sha256' => $apk['sha256'],
                    'size' => $apk['size'],
                ],
                'released_at' => $releasedAt->toISOString(),
            ];

            $metadataJson = json_encode(
                $metadata,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR
            );

            $notes = $this->ipfsService->uploadContent(
                $metadataJson,
                'deschat-release-' . $validated['version'] . '.json'
            );
            $notesCid = $notes['cid'];

            DeschatRelease::create([
                'version' => $validated['version'],
                'version_code' => (int) $validated['version_code'],
                'title' => $validated['title'],
                'description' => $description,
                'ipfs_cid' => $apkCid,
                'release_notes_cid' => $notesCid,
                'apk_sha256' => $apk['sha256'],
                'apk_size' => $apk['size'],
                'is_required' => $request->boolean('is_required'),
                'is_active' => $request->boolean('is_active', true),
                'released_at' => $releasedAt,
            ]);
        } catch (Throwable $e) {
            report($e);

            foreach ([$notesCid, $apkCid] as $cid) {
                if ($cid) {
                    try {
                        $this->ipfsService->unpinFile($cid);
                    } catch (Throwable $cleanupException) {
                        report($cleanupException);
                    }
                }
            }

            return back()
                ->withInput()
                ->with('error', 'Не удалось опубликовать релиз DESChat в IPFS: ' . $e->getMessage());
        }

        return redirect()
            ->route('admin.deschat.releases.index')
            ->with('success', 'Релиз DESChat опубликован. APK и описание изменений сохранены в IPFS и проверены.');
    }
}
