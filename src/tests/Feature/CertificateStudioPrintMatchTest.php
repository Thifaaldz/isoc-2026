<?php

use App\Enums\UserRole;
use App\Filament\Pages\CertificateDesignStudio;
use App\Models\CertificateTemplate;
use Filament\Facades\Filament;
use Livewire\Livewire;

test('ketebalan huruf yang tercetak hanya normal atau bold seperti font PDF', function () {
    expect(CertificateTemplate::printedFontWeight('400'))->toBe(400)
        ->and(CertificateTemplate::printedFontWeight('500'))->toBe(400)
        ->and(CertificateTemplate::printedFontWeight('600'))->toBe(700)
        ->and(CertificateTemplate::printedFontWeight('800'))->toBe(700)
        ->and(CertificateTemplate::printedFontWeight('bold'))->toBe(700)
        ->and(CertificateTemplate::printedFontWeight(null))->toBe(400);
});

test('font sertifikat untuk Studio hanya melayani font PDF yang diizinkan', function () {
    $admin = makeUser(UserRole::SuperAdmin, 'pusat.font@isoc.id');

    $this->get(route('certificate-fonts', 'DejaVuSans-Bold.ttf'))->assertRedirect();
    $this->actingAs($admin)->get(route('certificate-fonts', 'DejaVuSans.ttf'))->assertOk();
    $this->actingAs($admin)->get('/certificate-fonts/..%2F..%2F.env')->assertNotFound();
});

test('studio menampilkan isi contoh, QR, dan tautan verifikasi yang sama dengan preview PDF', function () {
    $template = CertificateTemplate::query()->create([
        'name' => 'Desain Studio',
        'elements' => [
            ['type' => 'custom_text', 'content' => 'No. {{certificate_number}} {{event_date}}', 'x' => 70, 'y' => 58, 'width' => 157, 'height' => 8, 'font_size' => 12, 'font_weight' => '800'],
            ['type' => 'qr_code', 'x' => 270, 'y' => 180, 'width' => 22, 'height' => 22],
        ],
    ]);
    $admin = makeUser(UserRole::SuperAdmin, 'pusat.studio@isoc.id');
    Filament::setCurrentPanel(Filament::getPanel('superadmin'));
    $number = 'PREVIEW/' . str_pad((string) $template->id, 4, '0', STR_PAD_LEFT);

    Livewire::actingAs($admin)->test(CertificateDesignStudio::class, ['templateId' => $template->id])
        ->set('templateId', $template->id)
        ->assertSee('No. ' . $number . ' ' . now()->translatedFormat('d F Y'))
        ->assertSee(route('certificate.verify', $number))
        ->assertSee('font-weight: 700', false)
        ->assertSee('data:image/png;base64', false)
        ->set('printView', true)
        ->assertSee('cert-print-view', false);
});
