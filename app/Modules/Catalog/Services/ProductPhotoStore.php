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

    public const MAX_INPUT_DIMENSION = 4096;

    public const WEBP_QUALITY = 80;

    /** @var list<int> */
    private const ALLOWED_IMAGE_TYPES = [
        IMAGETYPE_JPEG,
        IMAGETYPE_PNG,
        IMAGETYPE_WEBP,
    ];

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

        $imageInfo = @getimagesizefromstring($raw);

        if ($imageInfo === false) {
            throw new RuntimeException('Berkas bukan gambar yang valid.');
        }

        $inputWidth = (int) $imageInfo[0];
        $inputHeight = (int) $imageInfo[1];
        $inputType = (int) $imageInfo[2];

        if (! in_array($inputType, self::ALLOWED_IMAGE_TYPES, true)) {
            throw new RuntimeException('Format gambar harus JPG, PNG, atau WebP.');
        }

        if (
            $inputWidth <= 0
            || $inputHeight <= 0
            || $inputWidth > self::MAX_INPUT_DIMENSION
            || $inputHeight > self::MAX_INPUT_DIMENSION
        ) {
            throw new RuntimeException('Dimensi gambar terlalu besar (maksimal 4096×4096 piksel).');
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

    public function delete(?string $path, ?int $expectedStoreId = null): void
    {
        if ($path === null || $path === '') {
            return;
        }

        if (preg_match('/^products\/(\d+)\/[0-9a-f-]{36}\.webp$/i', $path, $matches) !== 1) {
            return;
        }

        if ($expectedStoreId !== null && (int) $matches[1] !== $expectedStoreId) {
            return;
        }

        Storage::disk('public')->delete($path);
    }
}
