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

    public function learningEvent(): BelongsTo
    {
        return $this->belongsTo(LearningEvent::class);
    }

    public function certificates(): HasMany
    {
        return $this->hasMany(Certificate::class);
    }
}
