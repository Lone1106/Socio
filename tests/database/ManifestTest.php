<?php

declare(strict_types=1);

namespace Tests\Database;

use App\Libraries\Logo;
use App\Models\SettingModel;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * The web app manifest: open without signing in and without a session, with the club's name and – once there is
 * one – its logo as the app icon.
 *
 * @internal
 */
final class ManifestTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $migrate     = true;
    protected $migrateOnce = true;
    protected $refresh     = false;
    protected $namespace   = 'App';

    protected function setUp(): void
    {
        parent::setUp();
        $now = date('Y-m-d H:i:s');
        $this->db->table('users')->emptyTable();
        $this->db->table('users')->insert(['name' => 'Admin Test', 'email' => 'admin@example.org', 'role' => 'admin',
            'password_hash' => '', 'created_at' => $now]); // set up: no redirect to the setup page
        model(SettingModel::class)->store('club_name', 'Sportverein Süd');
    }

    protected function tearDown(): void
    {
        if (setting('logo') !== '') {
            Logo::replace(null);
        }
        parent::tearDown();
    }

    public function testNameAndSocioIcons(): void
    {
        $result = $this->get('manifest.webmanifest');

        $result->assertOK();
        $this->assertStringStartsWith('application/manifest+json', $result->response()->getHeaderLine('Content-Type'));
        $this->assertSame('', $result->response()->getHeaderLine('Set-Cookie'), 'no session');
        $manifest = json_decode((string) $result->response()->getBody(), true);
        $this->assertSame('Sportverein Süd', $manifest['name']);
        $this->assertSame(primary_color(), $manifest['theme_color']);
        $this->assertCount(4, $manifest['icons']); // 192 and 512, each "any" and "maskable"
        $this->assertStringContainsString('assets/favicon/web-app-manifest-512x512.png', $manifest['icons'][3]['src']);
    }

    public function testLogoBecomesTheAppIcon(): void
    {
        $img = imagecreatetruecolor(300, 300);
        imagefill($img, 0, 0, imagecolorallocate($img, 20, 80, 160));
        $src = tempnam(sys_get_temp_dir(), 'logo') . '.png';
        imagepng($img, $src);
        $name = Logo::store(new UploadedFile($src, 'logo.png', 'image/png', filesize($src), UPLOAD_ERR_OK));
        @unlink($src);
        $this->assertNotNull($name);
        Logo::replace($name);

        $manifest = json_decode((string) $this->get('manifest.webmanifest')->response()->getBody(), true);

        $this->assertSame(['192x192', '192x192', '512x512', '512x512'], array_column($manifest['icons'], 'sizes'));
        foreach ($manifest['icons'] as $icon) {
            $this->assertStringContainsString('uploads/' . pathinfo($name, PATHINFO_FILENAME) . '-', $icon['src']);
        }
    }
}
