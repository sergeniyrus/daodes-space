<?php

namespace Tests\\Feature;

use App\\Models\\DeschatRelease;
use App\\Services\\IPFSService;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Tests\\TestCase;

class DeschatReleaseDownloadTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_download_page_shows_the_latest_active_version(): void
    {
        DeschatRelease::create([
            'version' => '1.0.23',
            'version_code' => 23,
            'title' => 'DESChat reliability update',
            'description' => "Исправлена загрузка больших файлов.\nДобавлена аналитика.",
            'ipfs_cid' => 'bafy-release-apk',
            'release_notes_cid' => 'bafy-release-notes',
            'apk_sha256' => hash('sha256', 'apk'),
            'apk_size' => 3,
            'is_active' => true,
            'released_at' => now(),
        ]);

        $this->get(route('deschat.release.show'))
            ->assertOk()
            ->assertSee('1.0.23')
            ->assertSee('Скачать APK')
            ->assertSee('Открыть JSON-релиз в IPFS');
    }

    public function test_latest_manifest_exposes_the_ipfs_changelog_and_download_url(): void
    {
        DeschatRelease::create([
            'version' => '1.0.23',
            'version_code' => 23,
            'title' => 'DESChat reliability update',
            'description' => 'Исправлена загрузка больших файлов.',
            'ipfs_cid' => 'bafy-release-apk',
            'release_notes_cid' => 'bafy-release-notes',
            'apk_sha256' => hash('sha256', 'apk'),
            'apk_size' => 3,
            'is_active' => true,
            'released_at' => now(),
        ]);

        $this->getJson(route('api.deschat.releases.latest'))
            ->assertOk()
            ->assertJsonPath('release.version', '1.0.23')
            ->assertJsonPath('release.version_code', 23)
            ->assertJsonPath('release.package_name', 'space.daodes.chat')
            ->assertJsonPath('release.release_notes_cid', 'bafy-release-notes')
            ->assertJsonPath('release.download_url', route('deschat.release.download'));
    }

    public function test_apk_download_streams_bytes_after_integrity_verification(): void
    {
        $apk = 'verified-apk-payload';
        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, $apk);
        rewind($stream);

        $this->mock(IPFSService::class, function ($mock) use ($stream): void {
            $mock->shouldReceive('downloadFileToStream')
                ->once()
                ->with('bafy-release-apk')
                ->andReturn($stream);
        });

        DeschatRelease::create([
            'version' => '1.0.23',
            'version_code' => 23,
            'title' => 'DESChat reliability update',
            'description' => 'Исправлена загрузка больших файлов.',
            'ipfs_cid' => 'bafy-release-apk',
            'release_notes_cid' => 'bafy-release-notes',
            'apk_sha256' => hash('sha256', $apk),
            'apk_size' => strlen($apk),
            'is_active' => true,
            'released_at' => now(),
        ]);

        $response = $this->get(route('deschat.release.download'));

        $response->assertOk()
            ->assertHeader('X-APK-SHA256', hash('sha256', $apk))
            ->assertHeader('X-APK-SIZE', (string) strlen($apk));

        $this->assertSame($apk, $response->streamedContent());
    }

    public function test_apk_download_rejects_a_hash_mismatch(): void
    {
        $apk = 'unexpected-apk-payload';
        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, $apk);
        rewind($stream);

        $this->mock(IPFSService::class, function ($mock) use ($stream): void {
            $mock->shouldReceive('downloadFileToStream')
                ->once()
                ->with('bafy-release-apk')
                ->andReturn($stream);
        });

        DeschatRelease::create([
            'version' => '1.0.23',
            'version_code' => 23,
            'title' => 'DESChat reliability update',
            'description' => 'Проверка целостности.',
            'ipfs_cid' => 'bafy-release-apk',
            'release_notes_cid' => 'bafy-release-notes',
            'apk_sha256' => hash('sha256', 'different-content'),
            'apk_size' => strlen($apk),
            'is_active' => true,
            'released_at' => now(),
        ]);

        $this->get(route('deschat.release.download'))
            ->assertStatus(502);
    }
}
