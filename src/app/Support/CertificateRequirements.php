<?php

namespace App\Support;

use App\Models\LearningEvent;
use App\Models\SiteSetting;

/**
 * Syarat wajib cetak sertifikat per event (dicentang di form event).
 * Disimpan sebagai JSON di site_settings (tanpa kolom/tabel baru) dengan key
 * "certificate_requirements.{id event}": {"participant": [...], "tutor": [...], "show_transcript": bool}.
 * Event yang belum pernah diatur memakai syarat bawaan (sama dengan aturan lama):
 * peserta Pre-Test, Post-Test, dan link s.id; tutor tanpa syarat.
 */
class CertificateRequirements
{
    public const KEY_PREFIX = 'certificate_requirements.';

    public const PARTICIPANT = [
        'pre_test' => 'Pre-Test selesai',
        'post_test' => 'Post-Test selesai',
        'attendance' => 'Absensi hadir',
        'microsite' => 'Link s.id / microsite diisi',
        'whatsapp_group' => 'Join grup WhatsApp',
        'instagram' => 'Follow Instagram ISOC',
    ];

    /** Syarat peserta bawaan. Absensi tidak termasuk karena Post-Test baru terbuka setelah absen hadir. */
    public const PARTICIPANT_DEFAULT = ['pre_test', 'post_test', 'microsite'];

    public const TUTOR = [
        'tot' => 'Lulus ToT (Post-Test ToT nilai 100)',
        'attendance' => 'Absensi hadir di event',
    ];

    /** @return array<int, string> */
    public static function participant(LearningEvent|int $event): array
    {
        $selected = static::stored($event)['participant'] ?? null;

        return array_values(array_intersect(array_keys(self::PARTICIPANT), $selected === null ? self::PARTICIPANT_DEFAULT : (array) $selected));
    }

    /** @return array<int, string> */
    public static function tutor(LearningEvent|int $event): array
    {
        return array_values(array_intersect(array_keys(self::TUTOR), (array) (static::stored($event)['tutor'] ?? [])));
    }

    /** Event sudah pernah diatur syaratnya lewat form event (event lama = belum). */
    public static function isConfigured(LearningEvent|int $event): bool
    {
        return static::stored($event) !== null;
    }

    /** Halaman 2 sertifikat peserta (lampiran modul & JP) ditampilkan; event yang belum diatur = tampil. */
    public static function showTranscript(LearningEvent|int $event): bool
    {
        return (bool) (static::stored($event)['show_transcript'] ?? true);
    }

    public static function save(LearningEvent|int $event, array $participant, array $tutor, bool $showTranscript = true): void
    {
        $value = [
            'participant' => array_values(array_intersect(array_keys(self::PARTICIPANT), $participant)),
            'tutor' => array_values(array_intersect(array_keys(self::TUTOR), $tutor)),
            'show_transcript' => $showTranscript,
        ];

        SiteSetting::putValue(self::KEY_PREFIX . static::id($event), $value);
    }

    private static function stored(LearningEvent|int $event): ?array
    {
        $value = SiteSetting::getValue(self::KEY_PREFIX . static::id($event));

        return is_array($value) ? $value : null;
    }

    private static function id(LearningEvent|int $event): int
    {
        return $event instanceof LearningEvent ? (int) $event->getKey() : $event;
    }
}
