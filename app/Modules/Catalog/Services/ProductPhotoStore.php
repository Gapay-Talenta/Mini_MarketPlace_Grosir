<?php

namespace App\Modules\Catalog\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Mengonversi unggahan foto produk ke format WebP (sisi terpanjang maks 800 px, kualitas 80)
 * dan menyimpannya ke disk `public` dengan nama acak UUID per toko.
 */
final class ProductPhotoStore
{
    public const MAX_SIDE = 800;

    public const WEBP_QUALITY = 80;

    public function store(UploadedFile $file, int $storeId): string
    {
        $realPath = $file->getRealPath();

        if ($realPath === false) {
            throw new RuntimeException('Berkas unggahan tidak dapat dibaca.');
        }

        $raw = file_get_contents($realPath);

        if ($raw === false) {
            throw new RuntimeException('Gagal membaca isi berkas gambar.');
        }

        $source = @imagecreatefromstring($raw);

        if ($source === false) {
            throw new RuntimeException('Berkas bukan gambar yang valid.');
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1.0, self::MAX_SIDE / max($width, $height));
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));

        $target = imagescale($source, $targetWidth, $targetHeight);
        imagedestroy($source);

        if ($target === false) {
            throw new RuntimeException('Gambar gagal diubah ukurannya.');
        }

        ob_start();
        $encodedOk = imagewebp($target, null, self::WEBP_QUALITY);
        $webp = ob_get_clean();
        imagedestroy($target);

        if (! $encodedOk || ! is_string($webp) || $webp === '') {
            throw new RuntimeException('Gagal mengonversi gambar ke format WebP.');
        }

        $path = "products/{$storeId}/".Str::uuid().'.webp';
        Storage::disk('public')->put($path, $webp);

        return $path;
    }

    public function delete(?string $path): void
    {
        if ($path !== null && $path !== '') {
            Storage::disk('public')->delete($path);
        }
    }
}
