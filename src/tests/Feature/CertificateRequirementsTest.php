<?php

use App\Models\Attendance;
use App\Services\CertificateEligibilityService;
use App\Services\TutorCertificateService;
use App\Support\CertificateRequirements;

test('event tanpa pengaturan memakai syarat lama: pre-test, post-test, dan link s.id', function () {
    $event = makeEvent();

    expect(CertificateRequirements::isConfigured($event))->toBeFalse()
        ->and(CertificateRequirements::participant($event))->toBe(['pre_test', 'post_test', 'microsite'])
        ->and(CertificateRequirements::tutor($event))->toBe([]);
});

test('hanya syarat peserta yang dicentang di event yang wajib untuk cetak sertifikat', function () {
    $event = makeEvent();
    $participant = enrol($event);
    $service = app(CertificateEligibilityService::class);

    expect($service->check($participant, $event)['eligible'])->toBeFalse();

    // Hanya absensi yang dicentang.
    CertificateRequirements::save($event, ['attendance'], []);
    expect($service->check($participant, $event)['notes'])->toBe(['Absensi hadir belum tercatat.']);

    Attendance::query()->create(['learning_event_id' => $event->id, 'participant_id' => $participant->id, 'status' => 'hadir', 'checked_in_at' => now()]);

    $certificate = $service->ensureCertificate($participant, $event);
    expect($certificate->isIssued())->toBeTrue();

    // Tanpa centang sama sekali: langsung bisa dicetak.
    $other = enrol($event, 'siswa.dua@isoc.id');
    CertificateRequirements::save($event, [], []);
    expect($service->ensureCertificate($other, $event)->isIssued())->toBeTrue();
});

test('tutor hanya bisa mencetak sertifikat bila syarat tutor yang dicentang terpenuhi', function () {
    [$event, $user, $tutor] = tutorCertificateFixture();
    $event->tutors()->attach($tutor->id, ['status' => 'assigned', 'assigned_at' => now()]);

    CertificateRequirements::save($event, [], ['tot', 'attendance']);

    $this->actingAs($user)->get(route('tutor-certificates.download', $event))->assertForbidden();
    $this->actingAs($user)->get('/tutor/sertifikat-tutor')->assertOk()->assertSee('Sertifikat belum bisa dicetak.');

    $tutor->update(['tot_completed' => true]);
    Attendance::query()->create(['learning_event_id' => $event->id, 'tutor_id' => $tutor->id, 'status' => 'hadir', 'checked_in_at' => now()]);

    expect(app(TutorCertificateService::class)->check($event, $tutor->fresh())['eligible'])->toBeTrue();
    $this->actingAs($user->fresh())->get(route('tutor-certificates.download', $event))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

test('join grup WhatsApp dan follow Instagram ISOC bisa dijadikan syarat sertifikat peserta', function () {
    $event = makeEvent();
    $participant = enrol($event);
    $service = app(CertificateEligibilityService::class);

    CertificateRequirements::save($event, ['whatsapp_group', 'instagram'], []);
    expect($service->check($participant, $event)['notes'])->toBe(['Belum join grup WhatsApp.', 'Belum follow Instagram ISOC.']);

    $participant->update(['joined_wag' => true, 'followed_instagram' => true]);
    expect($service->ensureCertificate($participant->fresh(), $event)->isIssued())->toBeTrue();
});

test('halaman 2 sertifikat peserta (lampiran Modul & JP) bisa dimatikan per event', function () {
    $event = makeEvent();
    $participant = enrol($event);
    completeLearning($event, $participant);
    $certificate = makeCertificate($event, $participant, ['status' => 'issued', 'issued_at' => now(), 'eligibility_status' => 'eligible']);
    $pages = fn () => preg_match_all('/\/Type\s*\/Page[^s]/', $this->actingAs($participant->user)->get(route('certificates.download-pdf', $certificate))->assertOk()->getContent());

    // Event lama (belum diatur): tetap 2 halaman seperti sebelumnya.
    expect(CertificateRequirements::showTranscript($event))->toBeTrue()
        ->and($pages())->toBe(2);

    CertificateRequirements::save($event, CertificateRequirements::PARTICIPANT_DEFAULT, [], showTranscript: false);
    expect($pages())->toBe(1);
});

test('bukti kelengkapan menampilkan hanya syarat sertifikat yang dicentang di event beserta tombol unduh', function () {
    $event = makeEvent();
    $participant = enrol($event);
    CertificateRequirements::save($event, ['attendance'], []);
    \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('peserta'));

    $page = fn () => \Livewire\Livewire::actingAs($participant->user)->test(\App\Filament\Pages\ParticipantCompleteness::class, ['selectedEventId' => $event->id]);

    $page()->assertSee('Syarat Cetak Sertifikat')
        ->assertSee('Absensi hadir')
        ->assertDontSee('Pre-Test selesai')
        ->assertSee('Belum bisa dicetak');

    Attendance::query()->create(['learning_event_id' => $event->id, 'participant_id' => $participant->id, 'status' => 'hadir', 'checked_in_at' => now()]);

    $page()->assertSee('Bisa dicetak')->assertSee('Unduh PDF');
});
