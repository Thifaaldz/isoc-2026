<?php

use App\Http\Controllers\CertificateVerificationController;
use App\Http\Controllers\AttendanceTemplateController;
use App\Http\Controllers\CertificatePdfController;
use App\Http\Controllers\CertificateTemplatePreviewController;
use App\Http\Controllers\EventActivityReportController;
use App\Http\Controllers\EventAttendancePrintController;
use App\Http\Controllers\ImportTemplateController;
use App\Http\Controllers\ParticipantRegistrationController;
use App\Http\Controllers\PublicPageController;
use App\Http\Controllers\TutorRegistrationController;
use Illuminate\Support\Facades\Route;

Route::get('/lang/{locale}', function (string $locale) {
    if (in_array($locale, ['en', 'id'], true)) {
        session()->put('locale', $locale);
    }

    return back();
})->name('lang.switch');

Route::get('/', [PublicPageController::class, 'home'])->name('home');
Route::get('/about', [PublicPageController::class, 'about'])->name('about');
Route::get('/programs', [PublicPageController::class, 'programs'])->name('programs');
Route::get('/events', [PublicPageController::class, 'events'])->name('events');
Route::get('/resources', fn () => view('pages.resources', ['settings' => []]))->name('resources');
Route::get('/our-partner', [PublicPageController::class, 'ourPartner'])->name('our-partner');

Route::get('/events/{event}/register', [ParticipantRegistrationController::class, 'showEventRegistration'])
    ->name('event.register');
Route::get('/events/{event}/login', [ParticipantRegistrationController::class, 'login'])
    ->middleware('guest')
    ->name('event.register.login');
Route::post('/events/{event}/join', [ParticipantRegistrationController::class, 'join'])
    ->middleware(['auth', 'throttle:10,1'])
    ->name('event.join');
Route::post('/events/{event}/register', [ParticipantRegistrationController::class, 'store'])
    ->middleware(['guest', 'throttle:10,1'])
    ->name('event.register.store');

// Registrasi tutor: pilih event, lalu menunggu validasi Admin RTIK Pusat.
Route::get('/tutors/register', [TutorRegistrationController::class, 'create'])
    ->name('tutors.register');
Route::post('/tutors/register', [TutorRegistrationController::class, 'store'])
    ->middleware(['guest', 'throttle:10,1'])
    ->name('tutors.register.store');
Route::post('/tutors/register/join', [TutorRegistrationController::class, 'join'])
    ->middleware(['auth', 'throttle:10,1'])
    ->name('tutors.register.join');

Route::redirect('/webinars', '/events');
Route::redirect('/login', '/auth/login')->name('login');
Route::redirect('/student/login', '/login');
Route::redirect('/portal/login', '/login')->name('participant.login');
Route::redirect('/superadmin/login', '/login');
Route::redirect('/admin/login', '/login');
Route::redirect('/tutor/login', '/login');
Route::redirect('/peserta/login', '/login');
Route::redirect('/student/register', '/events/digital-safety-champions/register');

Route::get('/program', [ParticipantRegistrationController::class, 'showProgram'])
    ->name('program.show');

Route::get('/participants/register', [ParticipantRegistrationController::class, 'create'])
    ->middleware('guest')
    ->name('participants.register');

Route::post('/register-participant', [ParticipantRegistrationController::class, 'store'])
    ->middleware(['guest', 'throttle:10,1'])
    ->name('participants.register.store');

Route::get('/certificates/verify/{certificateNumber}', [CertificateVerificationController::class, 'show'])
    ->where('certificateNumber', '.*')
    ->middleware('throttle:30,1')
    ->name('certificates.verify');
Route::middleware('auth')->get('/certificates/{certificate}/preview-pdf', [CertificatePdfController::class, 'preview'])
    ->name('certificates.preview-pdf');
Route::middleware('auth')->get('/certificates/{certificate}/download-pdf', [CertificatePdfController::class, 'download'])
    ->name('certificates.download-pdf');
Route::middleware('auth')->get('/events/{event}/certificates/download', [CertificatePdfController::class, 'downloadEvent'])
    ->name('certificates.event-download');
// Sertifikat tutor per event (tanpa syarat, hanya untuk tutor yang ditugaskan).
Route::middleware('auth')->get('/tutor-certificates/{event}/preview-pdf', [\App\Http\Controllers\TutorCertificateController::class, 'preview'])
    ->name('tutor-certificates.preview');
Route::middleware('auth')->get('/tutor-certificates/{event}/download-pdf', [\App\Http\Controllers\TutorCertificateController::class, 'download'])
    ->name('tutor-certificates.download');
Route::middleware('auth')->get('/tutor-certificates/{event}/download-all', [\App\Http\Controllers\TutorCertificateController::class, 'downloadEvent'])
    ->name('tutor-certificates.event-download');
Route::middleware('auth')->get('/tutor-certificates/{event}/tutors/{tutor}/preview-pdf', [\App\Http\Controllers\TutorCertificateController::class, 'managerPreview'])
    ->whereNumber('tutor')
    ->name('tutor-certificates.manager-preview');
Route::middleware('auth')->get('/tutor-certificates/{event}/tutors/{tutor}/download-pdf', [\App\Http\Controllers\TutorCertificateController::class, 'managerDownload'])
    ->whereNumber('tutor')
    ->name('tutor-certificates.manager-download');
Route::middleware('auth')->get('/facilitator-certificates/{event}/preview-pdf', [\App\Http\Controllers\TutorCertificateController::class, 'facilitatorPreview'])
    ->name('facilitator-certificates.preview');
Route::middleware('auth')->get('/facilitator-certificates/{event}/download-pdf', [\App\Http\Controllers\TutorCertificateController::class, 'facilitatorDownload'])
    ->name('facilitator-certificates.download');
Route::middleware('auth')->get('/facilitator-certificates/{event}/users/{user}/preview-pdf', [\App\Http\Controllers\TutorCertificateController::class, 'facilitatorPreview'])
    ->whereNumber('user')
    ->name('facilitator-certificates.user-preview');
Route::middleware('auth')->get('/facilitator-certificates/{event}/users/{user}/download-pdf', [\App\Http\Controllers\TutorCertificateController::class, 'facilitatorDownload'])
    ->whereNumber('user')
    ->name('facilitator-certificates.user-download');
// Narasumber yang belum terdaftar di sistem (ditambahkan manual oleh Admin RTIK Pusat).
Route::middleware('auth')->get('/speaker-certificates/{event}/external/{speaker}/preview-pdf', [\App\Http\Controllers\TutorCertificateController::class, 'externalPreview'])
    ->whereUuid('speaker')
    ->name('speaker-certificates.external-preview');
Route::middleware('auth')->get('/speaker-certificates/{event}/external/{speaker}/download-pdf', [\App\Http\Controllers\TutorCertificateController::class, 'externalDownload'])
    ->whereUuid('speaker')
    ->name('speaker-certificates.external-download');
Route::middleware('auth')->get('/certificate-templates/{template}/preview-pdf', [CertificateTemplatePreviewController::class, 'show'])
    ->name('certificate-templates.preview-pdf');
// Font yang sama dengan PDF sertifikat (dompdf) agar Studio Sertifikat tampil persis seperti hasil cetak.
Route::middleware('auth')->get('/certificate-fonts/{font}', fn (string $font) => response()
    ->file(base_path('vendor/dompdf/dompdf/lib/fonts/' . $font), ['Content-Type' => 'font/ttf', 'Cache-Control' => 'public, max-age=31536000, immutable']))
    ->whereIn('font', ['DejaVuSans.ttf', 'DejaVuSans-Bold.ttf'])
    ->name('certificate-fonts');
Route::middleware('auth')->get('/reports/events/{event}/activity-report/preview', [EventActivityReportController::class, 'preview'])
    ->name('reports.events.activity.preview');
Route::middleware('auth')->get('/reports/events/{event}/activity-report/download', [EventActivityReportController::class, 'download'])
    ->name('reports.events.activity.download');
// QR tanda tangan elektronik tutor di laporan kegiatan (signed URL, publik).
Route::get('/signatures/tutor/{event}/{tutor}', [\App\Http\Controllers\TutorSignatureVerificationController::class, 'show'])
    ->whereNumber(['event', 'tutor'])
    ->middleware('throttle:30,1')
    ->name('signatures.tutor.verify');
Route::get('/signatures/facilitator/{event}/{user}', [\App\Http\Controllers\TutorSignatureVerificationController::class, 'showFacilitator'])
    ->whereNumber(['event', 'user'])
    ->middleware('throttle:30,1')
    ->name('signatures.facilitator.verify');
Route::get('/signatures/speaker/{event}/{speaker}', [\App\Http\Controllers\TutorSignatureVerificationController::class, 'showExternal'])
    ->whereNumber('event')
    ->whereUuid('speaker')
    ->middleware('throttle:30,1')
    ->name('signatures.speaker.verify');
Route::get('/verify/{certificateNumber}', [CertificateVerificationController::class, 'show'])
    ->where('certificateNumber', '.*')
    ->middleware('throttle:30,1')
    ->name('certificate.verify');

// Pintasan: /dashboard mengarahkan pengguna ke panel sesuai rolenya.
Route::get('/dashboard', function () {
    $user = auth()->user();

    return $user ? redirect('/' . $user->role->panelId()) : redirect('/auth/login');
});

Route::get('/attendance-template/{session}', [AttendanceTemplateController::class, 'show'])
    ->middleware('auth')
    ->name('attendance.template');

// Cetak absensi per event: template absensi basah (TOR) dan rekap absensi online lewat kode.
Route::middleware('auth')->group(function () {
    Route::get('/events/{learningEvent}/attendance/absensi-basah', [EventAttendancePrintController::class, 'wet'])
        ->name('events.attendance.wet');
    Route::get('/events/{learningEvent}/attendance/rekap', [EventAttendancePrintController::class, 'digital'])
        ->name('events.attendance.digital');
});

Route::get('/templates/import/participants.xlsx', [ImportTemplateController::class, 'participants'])
    ->middleware('auth')
    ->name('import-templates.participants');

Route::get('/templates/import/tutors.xlsx', [ImportTemplateController::class, 'tutors'])
    ->middleware('auth')
    ->name('import-templates.tutors');

Route::get('/templates/import/rab.xlsx', [ImportTemplateController::class, 'rab'])
    ->middleware('auth')
    ->name('import-templates.rab');
