<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\LearningEvent;
use App\Models\Module;
use App\Models\Participant;
use App\Models\School;
use App\Models\User;
use App\Services\EventEnrollmentService;
use App\Support\PublicEvent;
use App\Support\IdentityNumber;
use Illuminate\Support\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ParticipantRegistrationController
{
    /** Peserta pelajar DSC hanya siswa SMA/SMK. */
    private const GRADE_OPTIONS = [
        'SMA 10' => 'SMA Kelas 10',
        'SMA 11' => 'SMA Kelas 11',
        'SMA 12' => 'SMA Kelas 12',
        'SMK 10' => 'SMK Kelas 10',
        'SMK 11' => 'SMK Kelas 11',
        'SMK 12' => 'SMK Kelas 12',
    ];

    public function create(): View
    {
        return $this->showEventRegistration();
    }

    public function showEventRegistration(?string $event = null): View
    {
        $learningEvent = LearningEvent::query()
            ->withCount('participants')
            ->with('school')
            ->where('is_published', true)
            ->where('status', 'active')
            ->when($event, fn ($query) => $this->whereEventKey($query, $event))
            ->orderBy('starts_at')
            ->first();

        // Link event yang tidak dikenal tidak boleh jatuh ke event/lokasi lain.
        abort_if($event && ! $learningEvent && $event !== 'digital-safety-champions', 404);

        $registrationEvent = $learningEvent
            ? $this->publicEventFromModel($learningEvent)
            : new PublicEvent(
                slug: 'digital-safety-champions',
                title: 'Digital Safety Champions',
                date: Carbon::create(2026, 10, 24, 9, 0),
                time_info: '09.00 - 12.00 WIB',
                location: 'Online dan sekolah mitra',
                location_type: 'hybrid',
                category: 'Literasi Digital',
                description: 'Program pendaftaran peserta ISOC untuk literasi keamanan digital, pembelajaran modul, asesmen, dan e-sertifikat.',
                registration_open: true,
                max_participants: 500,
                confirmed_count: Participant::query()->count(),
                capacity_info: Participant::query()->count() . '/500 peserta'
            );

        $user = auth()->user();
        $viewerMode = match (true) {
            ! $user => 'guest',
            $user->role === UserRole::Peserta => 'peserta',
            default => 'staff',
        };

        return view('pages.event-register', [
            'event' => $registrationEvent,
            'learningEvent' => $learningEvent,
            'viewerMode' => $viewerMode,
            'alreadyJoined' => $learningEvent && $user?->participant
                ? $user->participant->learningEvents()->whereKey($learningEvent->id)->exists()
                : false,
            'registrationCount' => $learningEvent
                ? (int) $learningEvent->participants_count
                : Participant::query()->count(),
            'gradeOptions' => self::GRADE_OPTIONS,
            'schools' => School::query()
                ->where('status', 'active')
                ->orderBy('city')
                ->orderBy('name')
                ->get(),
            'modules' => Module::query()
                ->where('is_published', true)
                ->orderBy('number')
                ->get(),
            'sessions' => collect(),
            'settings' => [
                'footer_description' => 'Mendukung pengembangan internet yang berkelanjutan, inklusif, aman, dan mudah diakses.',
            ],
        ]);
    }

    public function showProgram(): View
    {
        return view('program.show', [
            'schools' => School::query()
                ->where('status', 'active')
                ->orderBy('training_date')
                ->orderBy('name')
                ->get(),
            'modules' => Module::query()
                ->where('is_published', true)
                ->orderBy('number')
                ->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $eventSlug = $request->route('event') ?: 'digital-safety-champions';
        $learningEvent = Schema::hasTable('learning_events')
            ? $this->whereEventKey(LearningEvent::query(), $eventSlug)
                ->where('is_published', true)
                ->where('status', 'active')
                ->first()
            : null;

        abort_if($request->route('event') && ! $learningEvent && $eventSlug !== 'digital-safety-champions', 404);
        $participantCategory = $request->input('participant_category', (($learningEvent?->audience_type ?? 'school') === 'general' ? 'umum' : 'pelajar'));
        $isStudent = $participantCategory === 'pelajar';
        $identityLabel = $this->identityLabel($participantCategory);
        // NISN (pelajar) / NIM (mahasiswa) disimpan di kolom nis; NIK selalu di kolom nik tersendiri.
        // NISN 10-11 digit; NIM mahasiswa bebas maks. 30 karakter.
        $identityRules = match ($participantCategory) {
            'pelajar' => ['nullable', 'regex:' . IdentityNumber::NISN_REGEX],
            'mahasiswa' => ['nullable', 'string', 'max:30'],
            default => ['exclude'],
        };
        $programLocationId = $learningEvent?->school_id
            ?: $request->input('school_id')
            ?: School::query()->where('status', 'active')->orderBy('id')->value('id');
        // Asal sekolah pelajar hanya otomatis bila event punya lokasi; tanpa lokasi, pelajar mengisinya sendiri.
        $eventHasSchool = (bool) $learningEvent?->school_id;

        if ($learningEvent && ($reason = app(EventEnrollmentService::class)->registrationClosedReason($learningEvent))) {
            return back()->withInput()->withErrors(['event' => $reason]);
        }

        $validated = $request->validate([
            'participant_category' => ['required', Rule::in(['pelajar', 'mahasiswa', 'umum', 'karyawan'])],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'phone' => ['required', 'string', 'max:30'],
            'school_id' => ['nullable', 'integer', Rule::exists('schools', 'id')->where('status', 'active')],
            'nis' => $identityRules,
            'nik' => ['nullable', 'regex:' . IdentityNumber::NIK_REGEX],
            'grade' => [$isStudent ? 'required' : 'nullable', Rule::in(array_keys(self::GRADE_OPTIONS))],
            'organization' => [$isStudent && ! $eventHasSchool ? 'required' : 'nullable', 'string', 'max:255'],
            'position' => ['nullable', 'string', 'max:255'],
            'gender' => ['required', Rule::in(['L', 'P'])],
            'birth_date' => ['nullable', 'date', 'before:today'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'consent' => ['accepted'],
        ], [
            'nik.regex' => IdentityNumber::NIK_MESSAGE,
            'nis.regex' => IdentityNumber::NISN_MESSAGE,
            'email.unique' => 'Email ini sudah terdaftar. Silakan login dengan akun tersebut, lalu buka kembali halaman event ini dan klik "Ikuti Event".',
        ], [
            'nis' => $identityLabel,
            'nik' => 'NIK',
            'participant_category' => 'kategori peserta',
            'organization' => $isStudent ? 'nama sekolah' : 'organisasi / instansi',
        ]);

        if ($isStudent && $eventHasSchool) {
            $validated['organization'] = School::query()->whereKey($programLocationId)->value('name');
        }

        $user = DB::transaction(function () use ($validated, $learningEvent, $programLocationId): User {
            $user = User::query()->create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => $validated['password'],
                'role' => UserRole::Peserta,
                'phone' => $validated['phone'],
                'school_id' => $programLocationId,
                'is_active' => true,
            ]);

            $participant = Participant::query()->create([
                'user_id' => $user->id,
                'school_id' => $programLocationId,
                'participant_category' => $validated['participant_category'],
                'nis' => $validated['nis'] ?? null,
                'nik' => $validated['nik'] ?? null,
                'grade' => $validated['grade'] ?? null,
                'organization' => $validated['organization'] ?? null,
                'position' => $validated['position'] ?? null,
                'gender' => $validated['gender'],
                'birth_date' => $validated['birth_date'] ?? null,
                'consent_at' => now(),
                'followed_instagram' => false,
                'joined_wag' => false,
                'registered_ecert' => false,
            ]);

            if ($learningEvent) {
                app(EventEnrollmentService::class)->enroll($participant, $learningEvent);
            }

            return $user;
        });

        Auth::login($user);
        $request->session()->regenerate();

        return redirect('/peserta');
    }

    /** Peserta yang sudah punya akun mengikuti event lain tanpa membuat akun baru. */
    public function join(Request $request, string $event): RedirectResponse
    {
        $user = $request->user();
        $participant = $user?->participant;

        abort_unless($user?->role === UserRole::Peserta && $participant, 403, 'Hanya akun peserta yang dapat mengikuti event.');

        $learningEvent = $this->whereEventKey(LearningEvent::query(), $event)
            ->where('is_published', true)
            ->where('status', 'active')
            ->firstOrFail();

        if ($participant->learningEvents()->whereKey($learningEvent->id)->exists()) {
            return redirect('/peserta?event=' . $learningEvent->id);
        }

        if ($reason = app(EventEnrollmentService::class)->registrationClosedReason($learningEvent)) {
            return back()->withErrors(['event' => $reason]);
        }

        $request->validate([
            'consent' => ['accepted'],
        ], [], [
            'consent' => 'persetujuan',
        ]);

        app(EventEnrollmentService::class)->enroll($participant, $learningEvent);

        return redirect('/peserta?event=' . $learningEvent->id);
    }

    /** Simpan halaman event sebagai tujuan setelah login, lalu arahkan ke halaman login. */
    public function login(string $event): RedirectResponse
    {
        session()->put('url.intended', route('event.register', $event));

        return redirect('/login');
    }

    private function publicEventFromModel(LearningEvent $event): PublicEvent
    {
        $location = match ($event->event_type) {
            'webinar' => 'Webinar / Zoom',
            'hybrid' => ($event->school?->name ? $event->school->name . ' + Zoom' : 'Hybrid'),
            default => $event->school?->name,
        };

        return new PublicEvent(
            slug: $event->slug,
            title: $event->title,
            date: $event->starts_at,
            time_info: $event->starts_at && $event->ends_at
                ? $event->starts_at->format('H.i') . ' - ' . $event->ends_at->format('H.i') . ' WIB'
                : null,
            location: $location,
            location_type: $event->event_type,
            category: 'Literasi Digital',
            description: $event->description,
            registration_open: (bool) $event->registration_open,
            max_participants: $event->target_participants,
            confirmed_count: (int) ($event->participants_count ?? 0),
            capacity_info: ($event->participants_count ?? 0) . '/' . ($event->target_participants ?: 0) . ' peserta',
            audience_type: $event->audience_type ?? 'school',
            ends_at: $event->ends_at,
        );
    }

    /** Event dicari dari slug; ID numerik juga diterima (link lama/QR). */
    private function whereEventKey(\Illuminate\Database\Eloquent\Builder $query, string $key): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where(fn ($inner) => $inner
            ->where('slug', $key)
            ->when(ctype_digit($key), fn ($byId) => $byId->orWhere('id', (int) $key)));
    }

        private function identityLabel(string $category): string
    {
        return match ($category) {
            'pelajar' => 'NISN',
            'mahasiswa' => 'NIM',
            default => 'Nomor Identitas',
        };
    }
}
