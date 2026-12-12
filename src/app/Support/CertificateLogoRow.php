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

    /** Jarak antar-logo bawaan (mm): 1,3 mm kiri + 1,3 mm kanan tiap logo. */
    public const GAP_MM = 2.6;

    public const MAX_GAP_MM = 30;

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

    /** Jarak antar-logo bawaan (mm) dari elemen desain (`logo_gap`); default 2,6 mm. */
    public static function gapMm(?array $element): float
    {
        $value = $element['logo_gap'] ?? null;

        return is_numeric($value) ? round(max(0, min(self::MAX_GAP_MM, (float) $value)), 1) : self::GAP_MM;
    }

    /**
     * Jarak kiri / kanan (mm) khusus satu logo mitra (`logo_margins` => [partner_id => [left, right]]).
     * Kosong = separuh jarak bawaan, sehingga dua logo bersebelahan berjarak sebesar jarak bawaan.
     */
    public static function marginMm(?array $element, int|string|null $partnerId, string $side): float
    {
        $value = $partnerId !== null ? ($element['logo_margins'][$partnerId][$side] ?? null) : null;

        return is_numeric($value)
            ? round(max(0, min(self::MAX_GAP_MM, (float) $value)), 1)
            : round(self::gapMm($element) / 2, 2);
    }

    /** Masukan layout untuk satu mitra: skala dan jarak kiri/kanan dari elemen desain. */
    public static function logoSettings(?array $element, int|string|null $partnerId, float $ratio): array
    {
        return [
            'ratio' => $ratio,
            'scale' => self::scalePercent($element, $partnerId) / 100,
            'left' => self::marginMm($element, $partnerId, 'left'),
            'right' => self::marginMm($element, $partnerId, 'right'),
            // Jarak diisi khusus logo ini: dihitung dari tepi gambar logo, bukan dari tepi slot 32 mm.
            'tight' => $partnerId !== null && array_filter((array) ($element['logo_margins'][$partnerId] ?? []), 'is_numeric') !== [],
        ];
    }

    /**
     * @param  list<array{ratio: float, scale?: float, left?: float, right?: float, tight?: bool}>  $logos  ratio = lebar/tinggi gambar, scale = 1.0 untuk 100%, left/right = jarak (mm), tight = jarak dari tepi gambar
     * @return array{cells: list<array{width: float, height: float, content: float, left: float, right: float, cell: float, x: float, y: float}>, width: float, row_height: float, offset_y: float}
     */
    public static function layout(array $logos, float $boxWidthMm, float $boxHeightMm, float $gapMm = self::GAP_MM): array
    {
        $count = max(1, count($logos));
        $gapMm = max(0, $gapMm);
        $slot = max(1, min(self::MAX_SLOT_MM, ($boxWidthMm / $count) - $gapMm));

        $cells = [];

        foreach ($logos as $logo) {
            $ratio = max(0.1, (float) ($logo['ratio'] ?? 1));
            $scale = max(self::MIN_SCALE, min(self::MAX_SCALE, (float) ($logo['scale'] ?? 1) * 100)) / 100;
            // Ukuran 100%: logo utuh (tidak gepeng) di dalam slot; lalu dikali skala mitra.
            $width = min($slot, $boxHeightMm * $ratio) * $scale;
            $left = max(0, (float) ($logo['left'] ?? $gapMm / 2));
            $right = max(0, (float) ($logo['right'] ?? $gapMm / 2));
            // Bawaan: logo di tengah slot selebar sama. Bila jarak logo diatur sendiri, slot dipersempit seukuran gambarnya.
            $content = ! empty($logo['tight']) ? $width : max($slot, $width);

            $cells[] = ['width' => $width, 'height' => $width / $ratio, 'content' => $content, 'left' => $left, 'right' => $right];
        }

        // Baris melebihi lebar kotak: seluruh baris (logo & jarak) diperkecil merata agar tetap muat satu baris.
        $total = array_sum(array_map(fn (array $cell) => $cell['content'] + $cell['left'] + $cell['right'], $cells));
        $factor = $total > $boxWidthMm && $total > 0 ? $boxWidthMm / $total : 1;

        $cells = array_map(function (array $cell) use ($factor): array {
            $scaled = array_map(fn (float $value) => round($value * $factor, 2), $cell);
            $scaled['cell'] = round($scaled['content'] + $scaled['left'] + $scaled['right'], 2);

            return $scaled;
        }, $cells);

        $rowHeight = max($boxHeightMm, ...array_column($cells, 'height') ?: [0]);

        // Posisi gambar (mm) dari kiri-atas baris: dipakai PDF yang menempatkan logo secara absolut,
        // karena dompdf membagi rata lebar kolom tabel dan tidak mengikuti lebar per sel.
        $cursor = 0.0;

        foreach ($cells as $i => $cell) {
            $cells[$i]['x'] = round($cursor + $cell['left'] + ($cell['content'] - $cell['width']) / 2, 2);
            $cells[$i]['y'] = round(($rowHeight - $cell['height']) / 2, 2);
            $cursor += $cell['cell'];
        }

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
