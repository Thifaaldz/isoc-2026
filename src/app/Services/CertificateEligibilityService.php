<?php

namespace App\Services;

use App\Models\AssessmentAttempt;
use App\Models\Certificate;
use App\Models\CertificateTemplate;
use App\Models\LearningEvent;
use App\Models\MicrositePractice;
use App\Models\Participant;
use App\Support\CertificateRequirements;

class CertificateEligibilityService
{
    /**
     * Syarat sertifikat peserta mengikuti centang "Syarat wajib cetak sertifikat" di event
     * (Pre-Test, Post-Test, absensi hadir, link s.id/microsite, join grup WhatsApp, follow Instagram ISOC). Syarat yang tidak dicentang dilewati.
     * Bila terpenuhi sertifikat langsung terbit tanpa cek eligibility oleh Admin RTIK.
     *
     * @return array{eligible: bool, notes: array<int, string>}
     */
    public function check(Participant $participant, ?LearningEvent $event): array
    {
        if (! $event) {
            return ['eligible' => false, 'notes' => ['Event belum ditentukan.']];
        }

        $notes = collect($this->requirementStatuses($participant, $event))
            ->reject(fn (array $requirement) => $requirement['done'])
            ->pluck('note')
            ->values()
            ->all();

        return [
            'eligible' => $notes === [],
            'notes' => $notes,
        ];
    }

    /**
     * Status tiap syarat sertifikat yang dicentang di event (untuk ditampilkan ke peserta).
     *
     * @return array<int, array{key: string, label: string, done: bool, note: string}>
     */
    public function requirementStatuses(Participant $participant, LearningEvent $event): array
    {
        $checks = [
            'pre_test' => fn () => [$this->hasAttempt($participant, $event, 'pre'), 'Pre-test belum selesai.'],
            'post_test' => fn () => [$this->hasAttempt($participant, $event, 'post'), 'Post-test belum selesai.'],
            'attendance' => fn () => [app(EventAttendanceService::class)->hasCheckedIn($participant, $event), 'Absensi hadir belum tercatat.'],
            'microsite' => fn () => [MicrositePractice::query()
                ->where('participant_id', $participant->id)
                ->where('learning_event_id', $event->id)
                ->whereNotNull('sid_url')
                ->exists(), 'Link s.id / microsite belum diisi.'],
            'whatsapp_group' => fn () => [(bool) $participant->joined_wag, 'Belum join grup WhatsApp.'],
            'instagram' => fn () => [(bool) $participant->followed_instagram, 'Belum follow Instagram ISOC.'],
        ];

        return collect($event->participantCertificateRequirements())
            ->map(function (string $key) use ($checks): array {
                [$done, $note] = $checks[$key]();

                return ['key' => $key, 'label' => CertificateRequirements::PARTICIPANT[$key], 'done' => $done, 'note' => $note];
            })
            ->values()
            ->all();
    }

    /** Nomor sertifikat peserta: DSC/{tahun}/{id event 4 digit}/{id peserta 5 digit}. */
    public static function numberFor(int|string $eventId, int|string $participantId): string
    {
        return 'DSC/' . now()->format('Y') . '/' . str_pad((string) $eventId, 4, '0', STR_PAD_LEFT) . '/' . str_pad((string) $participantId, 5, '0', STR_PAD_LEFT);
    }

    /** Ambil (atau buat) sertifikat peserta untuk event, lalu perbarui status eligibility & terbitnya. */
    public function ensureCertificate(Participant $participant, LearningEvent $event): Certificate
    {
        $certificate = Certificate::query()->firstOrCreate(
            [
                'learning_event_id' => $event->id,
                'participant_id' => $participant->id,
            ],
            [
                'certificate_template_id' => $event->certificate_template_id,
                'number' => static::numberFor($event->id, $participant->id),
                'status' => 'pending',
                'eligibility_status' => 'pending',
            ],
        );

        return $this->updateCertificate($certificate);
    }

    public function updateCertificate(Certificate $certificate): Certificate
    {
        $result = $this->check($certificate->participant, $certificate->learningEvent);

        $updates = [
            'eligibility_status' => $result['eligible'] ? 'eligible' : 'blocked',
            'eligibility_checked_at' => now(),
            'eligibility_notes' => implode("\n", $result['notes']),
        ];

        if (! $certificate->certificate_template_id) {
            $updates['certificate_template_id'] = $certificate->learningEvent?->certificate_template_id
                ?: CertificateTemplate::query()->orderByDesc('is_default')->orderBy('name')->value('id');
        }

        // Syarat terpenuhi: sertifikat langsung terbit (kecuali sudah dicabut).
        if ($result['eligible'] && $certificate->status === 'pending') {
            $updates['status'] = 'issued';
            $updates['issued_at'] = now();
        }

        // Hanya menulis bila status/catatan berubah (halaman peserta memanggil ini setiap kali dibuka).
        $changed = collect($updates)
            ->except('eligibility_checked_at')
            ->contains(fn ($value, string $key) => $certificate->getAttribute($key) != $value);

        if ($changed || ! $certificate->eligibility_checked_at) {
            $certificate->update($updates);
        }

        return $certificate;
    }

    private function hasAttempt(Participant $participant, LearningEvent $event, string $type): bool
    {
        return AssessmentAttempt::query()
            ->where('participant_id', $participant->id)
            ->whereHas('assessment', fn ($query) => $query
                ->where('learning_event_id', $event->id)
                ->where('type', $type))
            ->exists();
    }
}
