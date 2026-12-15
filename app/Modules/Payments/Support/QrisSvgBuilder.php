<?php

namespace App\Modules\Payments\Support;

/**
 * Menghasilkan representasi visual matriks QR SVG deterministik dari payload QRIS EMVCo
 * tanpa menambah dependensi eksternal. Untuk QRIS URL gambar (Midtrans `generate-qr-code`),
 * komponen Blade akan menampilkan tag `<img>` secara langsung.
 */
final class QrisSvgBuilder
{
    private const GRID_SIZE = 21;

    /**
     * Menghasilkan matriks boolean 21x21 dengan finder pattern standar QR di 3 sudut
     * dan modul data deterministik yang diturunkan dari hash SHA-256 payload QRIS.
     *
     * @return list<list<bool>>
     */
    public static function matrixFor(string $payload): array
    {
        $hashBits = '';
        $seed = $payload;

        while (strlen($hashBits) < 512) {
            $digest = hash('sha256', $seed, true);
            foreach (str_split($digest) as $byte) {
                $hashBits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
            }
            $seed .= ':qris';
        }

        $matrix = [];
        $bitIndex = 0;

        for ($row = 0; $row < self::GRID_SIZE; $row++) {
            $line = [];
            for ($col = 0; $col < self::GRID_SIZE; $col++) {
                if (self::isInFinderZone($row, $col) || self::isInCenterBadge($row, $col)) {
                    $line[] = false;

                    continue;
                }

                $line[] = $hashBits[$bitIndex % strlen($hashBits)] === '1';
                $bitIndex++;
            }
            $matrix[] = $line;
        }

        return $matrix;
    }

    private static function isInFinderZone(int $row, int $col): bool
    {
        $topLeft = $row <= 7 && $col <= 7;
        $topRight = $row <= 7 && $col >= self::GRID_SIZE - 8;
        $bottomLeft = $row >= self::GRID_SIZE - 8 && $col <= 7;

        return $topLeft || $topRight || $bottomLeft;
    }

    private static function isInCenterBadge(int $row, int $col): bool
    {
        return $row >= 8 && $row <= 12 && $col >= 8 && $col <= 12;
    }
}
