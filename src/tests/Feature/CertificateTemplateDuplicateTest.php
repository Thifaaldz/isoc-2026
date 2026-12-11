<?php

use App\Enums\UserRole;
use App\Filament\Pages\CertificateDesignStudio;
use App\Filament\Resources\CertificateTemplateResource\Pages\ManageCertificateTemplate;
use App\Models\CertificateTemplate;
use Filament\Facades\Filament;
use Livewire\Livewire;

function duplicateTemplateFixture(): CertificateTemplate
{
    return CertificateTemplate::query()->create([
        'name' => 'Desain Utama',
        'orientation' => 'landscape',
        'background_color' => '#fafafa',
        'background_image' => 'certificate-templates/bg.png',
        'elements' => [['type' => 'participant_name', 'label' => 'Nama', 'x' => 10, 'y' => 20]],
        'is_default' => true,
    ]);
}

test('duplikat desain sertifikat menyalin desain tanpa mengubah aslinya', function () {
    $original = duplicateTemplateFixture();

    $copy = $original->duplicate();
    $second = $original->duplicate();
    $fromCopy = $copy->duplicate();

    expect($copy->name)->toBe('Desain Utama (Salinan)')
        ->and($second->name)->toBe('Desain Utama (Salinan 2)')
        ->and($fromCopy->name)->toBe('Desain Utama (Salinan 3)')
        ->and($copy->is_default)->toBeFalse()
        ->and($copy->background_image)->toBe('certificate-templates/bg.png')
        ->and($copy->background_color)->toBe('#fafafa')
        ->and($copy->elements)->toBe($original->elements)
        ->and($original->fresh()->is_default)->toBeTrue()
        ->and($original->fresh()->name)->toBe('Desain Utama');
});

test('admin pusat bisa menduplikat desain dari tabel dan dari studio', function () {
    $original = duplicateTemplateFixture();
    $admin = makeUser(UserRole::SuperAdmin, 'pusat.duplikat@isoc.id');
    Filament::setCurrentPanel(Filament::getPanel('superadmin'));

    Livewire::actingAs($admin)->test(ManageCertificateTemplate::class)
        ->callTableAction('duplicate', $original);

    expect(CertificateTemplate::query()->where('name', 'Desain Utama (Salinan)')->exists())->toBeTrue();

    Livewire::actingAs($admin)->test(CertificateDesignStudio::class, ['templateId' => $original->id])
        ->set('templateId', $original->id)
        ->set('elements', [['type' => 'event_title', 'label' => 'Event', 'x' => 5, 'y' => 5]])
        ->call('duplicateDesign');

    $studioCopy = CertificateTemplate::query()->where('name', 'Desain Utama (Salinan 2)')->firstOrFail();
    expect($studioCopy->elements[0]['type'])->toBe('event_title')
        ->and($original->fresh()->elements[0]['type'])->toBe('participant_name');
});
