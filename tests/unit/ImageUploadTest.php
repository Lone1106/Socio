<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Libraries\ImageCompressor;
use App\Libraries\Logo;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * Uploaded logos are compressed into small, upright WebP images (ImageCompressor) that keep their transparency.
 *
 * @internal
 */
final class ImageUploadTest extends CIUnitTestCase
{
    /** @var list<string> */
    private array $cleanup = [];

    protected function tearDown(): void
    {
        foreach ($this->cleanup as $path) {
            @unlink($path);
        }
        parent::tearDown();
    }

    public function testLogoKeepsItsTransparency(): void
    {
        foreach (['png', 'gif'] as $format) { // GIF: CodeIgniter's resize drops its transparency unless converted first
            $img = imagecreatetruecolor(1000, 1000);
            imagesavealpha($img, true);
            imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
            imagefilledrectangle($img, 400, 400, 600, 600, imagecolorallocate($img, 200, 30, 30));
            $src = $this->tempFile('.' . $format);
            if ($format === 'gif') {
                imagecolortransparent($img, imagecolorallocatealpha($img, 0, 0, 0, 127));
                imagetruecolortopalette($img, false, 255);
                imagegif($img, $src);
            } else {
                imagepng($img, $src);
            }

            $path = $this->store($src, 'image/' . $format);
            [$w, $h] = getimagesize($path);
            $this->assertSame([Logo::MAX_SIZE, Logo::MAX_SIZE], [$w, $h], $format);
            $out = imagecreatefromstring((string) file_get_contents($path));
            $this->assertSame(127, imagecolorsforindex($out, imagecolorat($out, 5, 5))['alpha'], "{$format}: corner stays transparent");
            $this->assertSame(0, imagecolorsforindex($out, imagecolorat($out, 256, 256))['alpha'], "{$format}: centre stays opaque");
        }
    }

    public function testPhoneFotoIsTurnedUprightBeforeTheLimitsApply(): void
    {
        // Landscape pixels with EXIF orientation 6 ("turn 90° clockwise") – how phones store portrait photos
        $img = imagecreatetruecolor(1200, 800);
        imagefill($img, 0, 0, imagecolorallocate($img, 200, 30, 30));
        ob_start();
        imagejpeg($img, null, 90);
        $src = $this->tempFile('.jpg');
        file_put_contents($src, self::withOrientation((string) ob_get_clean(), 6));
        $this->assertSame(6, @exif_read_data($src)['Orientation'] ?? null, 'fixture needs the EXIF tag');

        [$w, $h] = getimagesize($this->store($src, 'image/jpeg'));

        $this->assertSame([341, 512], [$w, $h]); // upright 800 × 1200, scaled to fit 512 × 512 – not distorted
    }

    public function testSmallImageIsNotEnlarged(): void
    {
        $src = $this->tempFile('.gif');
        imagegif(imagecreatetruecolor(150, 220), $src);

        [$w, $h] = getimagesize($this->store($src, 'image/gif'));

        $this->assertSame([150, 220], [$w, $h]);
    }

    public function testNoFileMeansNoRules(): void
    {
        $this->assertSame([], Logo::rules(null));
        $this->assertSame([], Logo::rules(new UploadedFile('', '', null, 0, UPLOAD_ERR_NO_FILE)));
        $this->assertMatchesRegularExpression('/^\d+ (MB|KB)$/', Logo::maxLabel());
    }

    /** Store $src as the logo; returns the stored file's path. */
    private function store(string $src, string $mime): string
    {
        $name = Logo::store(new UploadedFile($src, basename($src), $mime, filesize($src), UPLOAD_ERR_OK));
        $this->assertNotNull($name);
        $this->assertMatchesRegularExpression('/^logo-[0-9a-f]{16}\.' . ImageCompressor::outputType(false)[1] . '$/', $name);
        $path            = Logo::DIR . DIRECTORY_SEPARATOR . $name;
        $this->cleanup[] = $path;

        return $path;
    }

    private function tempFile(string $ext): string
    {
        $base            = tempnam(sys_get_temp_dir(), 'logo');
        $this->cleanup[] = $base; // tempnam() creates the file without the extension
        $this->cleanup[] = $base . $ext;

        return $base . $ext;
    }

    /** Insert a minimal EXIF block (only the Orientation tag) right after the JPEG's start marker. */
    private static function withOrientation(string $jpeg, int $orientation): string
    {
        $tiff = "MM\x00\x2A\x00\x00\x00\x08"                  // big-endian TIFF header, first IFD at offset 8
              . "\x00\x01"                                    // one entry
              . "\x01\x12\x00\x03\x00\x00\x00\x01" . pack('n', $orientation) . "\x00\x00" // Orientation, SHORT
              . "\x00\x00\x00\x00";                           // no next IFD
        $app1 = "Exif\x00\x00" . $tiff;

        return substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($app1) + 2) . $app1 . substr($jpeg, 2);
    }
}
