<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/**
 * Tata letak baris logo mitra di sertifikat, dipakai bersama oleh PDF dan Studio Sertifikat
 * agar pratinjau sama dengan hasil cetak.
 *
 * Tiap mitra bisa diberi skala (mis. 150%) lewat elemen "Logo Mitra Event" di Studio; nilainya disimpan
 * di JSON elemen desain (`logo_scales` => [partner_id => persen]), jadi tanpa perubahan database.
 */
class CertificateLogoRow
{
    public const MIN_SCALE = 50;

    public const MAX_SCALE = 250;

    /** Jarak kiri-kanan tiap logo (mm), sama dengan padding sel tabel di PDF. */
    public const GAP_MM = 2.6;

    /** Lebar slot logo maksimal (mm) pada skala 100%. */
    public const MAX_SLOT_MM = 32;

    /** Skala logo mitra (persen) dari elemen desain; default 100. */
    public static function scalePercent(?array $element, int|string|null $partnerId): int
    {
        $value = $partnerId !== null ? ($element['logo_scales'][$partnerId] ?? null) : null;

        return is_numeric($value)
            ? (int) max(self::MIN_SCALE, min(self::MAX_SCALE, round((float) $value)))
            : 100;
    }

    /**
     * @param  list<array{ratio: float, scale: float}>  $logos  ratio = lebar/tinggi gambar, scale = 1.0 untuk 100%
     * @return array{cells: list<array{width: float, height: float, cell: float}>, width: float, row_height: float, offset_y: float}
     */
    public static function layout(array $logos, float $boxWidthMm, float $boxHeightMm): array
    {
        $count = max(1, count($logos));
        $slot = max(1, min(self::MAX_SLOT_MM, ($boxWidthMm / $count) - self::GAP_MM));

        $cells = [];

        foreach ($logos as $logo) {
            $ratio = max(0.1, (float) ($logo['ratio'] ?? 1));
            $scale = max(self::MIN_SCALE, min(self::MAX_SCALE, (float) ($logo['scale'] ?? 1) * 100)) / 100;
            // Ukuran 100%: logo utuh (tidak gepeng) di dalam slot; lalu dikali skala mitra.
            $width = min($slot, $boxHeightMm * $ratio) * $scale;

            $cells[] = ['width' => $width, 'height' => $width / $ratio, 'cell' => max($slot, $width) + self::GAP_MM];
        }

        // Logo yang diperbesar melebihi lebar kotak: seluruh baris diperkecil merata agar tetap muat satu baris.
        $total = array_sum(array_column($cells, 'cell'));
        $factor = $total > $boxWidthMm && $total > 0 ? $boxWidthMm / $total : 1;

        $cells = array_map(fn (array $cell): array => [
            'width' => round($cell['width'] * $factor, 2),
            'height' => round($cell['height'] * $factor, 2),
            'cell' => round($cell['cell'] * $factor, 2),
        ], $cells);

        $rowHeight = max($boxHeightMm, ...array_column($cells, 'height') ?: [0]);

        return [
            'cells' => $cells,
            'width' => round(array_sum(array_column($cells, 'cell')), 2),
            'row_height' => round($rowHeight, 2),
            // Logo yang lebih tinggi dari kotak tetap rata tengah terhadap kotak.
            'offset_y' => round(($boxHeightMm - $rowHeight) / 2, 2),
        ];
    }

    /** Rasio lebar/tinggi dari isi gambar (biner); SVG memakai viewBox. */
    public static function ratioFromBinary(string $binary, bool $isSvg = false): float
    {
        if ($isSvg || str_contains(substr(ltrim($binary), 0, 200), '<svg')) {
            if (preg_match('/viewBox="\s*[-\d.]+[\s,]+[-\d.]+[\s,]+([\d.]+)[\s,]+([\d.]+)/', $binary, $match) && (float) $match[2] > 0) {
                return (float) $match[1] / (float) $match[2];
            }

            return 1.0;
        }

        $size = @getimagesizefromstring($binary);

        return $size && $size[1] > 0 ? $size[0] / $size[1] : 1.0;
    }

    /** Rasio dari path logo lokal (disk public atau folder public); URL luar dianggap persegi. */
    public static function ratioFromPath(?string $path): float
    {
        if (blank($path) || str_starts_with($path, 'http')) {
            return 1.0;
        }

        $absolute = str_starts_with($path, '/') ? public_path(ltrim($path, '/')) : Storage::disk('public')->path($path);

        if (! is_file($absolute)) {
            $absolute = public_path(ltrim($path, '/'));
        }

        if (! is_file($absolute)) {
            return 1.0;
        }

        return self::ratioFromBinary((string) file_get_contents($absolute), str_ends_with(strtolower($absolute), '.svg'));
    }
}
