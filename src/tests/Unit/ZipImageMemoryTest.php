<?php

namespace Tests\Unit;

use App\Models\LanguagePack;
use App\Services\GenerateZipExportService;
use Tests\TestCase;
use ZipArchive;

class ZipImageMemoryTest extends TestCase
{
    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function test_large_image_is_resized_and_memory_limit_is_restored(): void
    {
        $id = random_int(1000000000, 2000000000);
        $directory = storage_path("app/public/languagepacks/{$id}/res/raw");
        mkdir($directory, 0777, true);
        $imagePath = "{$directory}/{$id}.png";
        $resizedPath = sys_get_temp_dir() . "/temp_files/{$id}_2.png";
        $zipPath = sys_get_temp_dir() . "/{$id}.zip";
        $originalLimit = ini_get('memory_limit');

        try {
            ini_set('memory_limit', '-1');
            $image = imagecreatetruecolor(5000, 3000);
            imagepng($image, $imagePath);
            imagedestroy($image);
            unset($image);

            $limit = (string) (memory_get_usage(true) + 16 * 1024 * 1024);
            ini_set('memory_limit', $limit);
            $pack = new LanguagePack();
            $pack->id = $id;
            $service = new GenerateZipExportService($pack);
            $zip = new ZipArchive();
            $this->assertTrue($zip->open($zipPath, ZipArchive::CREATE));
            $method = new \ReflectionMethod($service, 'createAndAddResizedImage');
            $method->setAccessible(true);
            $method->invoke($service, $imagePath, $zip, 'testapp');
            // A second word using the same image should reuse the resized file.
            $replacement = imagecreatetruecolor(10, 10);
            imagepng($replacement, $imagePath);
            imagedestroy($replacement);
            $method->invoke($service, $imagePath, $zip, 'testapp');
            $this->assertSame($limit, ini_get('memory_limit'));
            $this->assertTrue($zip->close());
            $this->assertSame([512, 307], array_slice(getimagesize($resizedPath), 0, 2));
            $this->assertTrue($zip->open($zipPath));
            $this->assertNotFalse($zip->locateName("testapp/res/drawable/{$id}_2.png"));
            $zip->close();
        } finally {
            ini_set('memory_limit', $originalLimit);
            @unlink($imagePath);
            @unlink($resizedPath);
            @unlink($zipPath);
            @rmdir($directory);
            @rmdir(dirname($directory));
            @rmdir(dirname($directory, 2));
            @rmdir(dirname($directory, 3));
        }
    }
}
