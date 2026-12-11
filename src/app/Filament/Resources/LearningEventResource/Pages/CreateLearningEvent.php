<?php

namespace App\Filament\Resources\LearningEventResource\Pages;

use App\Enums\UserRole;
use App\Filament\Resources\LearningEventResource;
use App\Services\LearningEventProvisioner;
use App\Services\ModuleTemplateApplier;
use Filament\Resources\Pages\CreateRecord;

class CreateLearningEvent extends CreateRecord
{
    protected static string $resource = LearningEventResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data = LearningEventResource::normalizeEventScheduleData($data);

        if (auth()->user()?->role === UserRole::Admin) {
            $data['created_by'] = auth()->id();
            $data['local_updated_at'] = now();
            $data['local_update_summary'] = 'Event baru dibuat oleh Admin RTIK Daerah.';
            // Event baru dari daerah selalu mulai dari draft; status dan publikasi ditentukan Pusat.
            $data['workflow_status'] = 'draft';
            $data['is_published'] = false;
            $data['registration_open'] = false;
            $data['publish_approval_status'] = 'draft';
        }

        return $data;
    }

    protected function afterCreate(): void
    {
        LearningEventResource::syncCertificatePartners($this->record, (array) ($this->data['certificate_partner_ids'] ?? []));
        LearningEventResource::syncCertificateRequirements($this->record, $this->data);

        // Rundown TOR sudah disusun (dan mungkin disesuaikan) di wizard, jadi tidak ditimpa.
        app(ModuleTemplateApplier::class)->applyToEvent($this->record, regenerateRundown: blank($this->record->rundown_items));
        app(LearningEventProvisioner::class)->provisionPaymentTerms($this->record);
    }
}
