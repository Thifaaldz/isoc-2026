<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CertificateTemplate extends Model
{
    /** Background bawaan (relatif ke folder public) bila template belum punya background sendiri. */
    public const DEFAULT_BACKGROUND = 'certificate-templates/esertifikat-litdig-2026.png';

    /** Template bawaan sertifikat tutor sebagai narasumber. */
    public const TUTOR_TEMPLATE_NAME = 'Template Sertifikat Narasumber - Landscape';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'elements' => 'array',
            'is_default' => 'boolean',
            'width_mm' => 'integer',
            'height_mm' => 'integer',
        ];
    }

    /**
     * Ketebalan huruf yang benar-benar tercetak. Font PDF (DejaVu Sans di dompdf) hanya punya Normal (400)
     * dan Bold (700); nilai lain (mis. 600/800) membuat dompdf jatuh ke font serif cadangan.
     * Dipakai PDF dan Studio Sertifikat agar tampilannya sama.
     */
    public static function printedFontWeight(mixed $weight): int
    {
        $weight = is_numeric($weight) ? (int) $weight : (strtolower((string) $weight) === 'bold' ? 700 : 400);

        return $weight >= 600 ? 700 : 400;
    }

    /**
     * Salin desain (kanvas, background, elemen) menjadi template baru yang bisa diedit tanpa mengubah aslinya.
     * File background/gambar dipakai bersama karena template tidak menghapus file saat dihapus.
     * Salinan tidak pernah menjadi default dan tidak terikat ke event.
     */
    public function duplicate(?array $elements = null): self
    {
        $copy = $this->replicate(['is_default', 'learning_event_id']);
        $copy->name = static::copyName($this->name);
        $copy->is_default = false;
        $copy->learning_event_id = null;

        if ($elements !== null) {
            $copy->elements = array_values($elements);
        }

        $copy->save();

        return $copy;
    }

    /** "Nama (Salinan)", lalu "Nama (Salinan 2)", dst. bila nama sudah dipakai. */
    public static function copyName(string $name): string
    {
        $base = preg_replace('/ \(Salinan(?: \d+)?\)$/', '', $name);
        $candidate = $base . ' (Salinan)';

        for ($i = 2; static::query()->where('name', $candidate)->exists(); $i++) {
            $candidate = $base . " (Salinan {$i})";
        }

        return $candidate;
    }

    /**
     * Mitra untuk pratinjau desain (Studio & tombol Preview): logo mitra sertifikat dari event yang memakai
     * desain ini, atau mitra aktif bila belum ada event yang memakainya.
     */
    public function previewPartners(): \Illuminate\Support\Collection
    {
        $event = LearningEvent::query()
            ->where(fn ($query) => $query
                ->where('certificate_template_id', $this->id)
                ->orWhere('tutor_certificate_template_id', $this->id))
            ->with('certificatePartners')
            ->first();

        return $event
            ? $event->certificatePartners
            : Partner::query()->where('status', 'active')->limit(6)->get();
    }

    public function learningEvent(): BelongsTo
    {
        return $this->belongsTo(LearningEvent::class);
    }

    public function certificates(): HasMany
    {
        return $this->hasMany(Certificate::class);
    }
}
