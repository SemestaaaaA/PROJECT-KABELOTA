<?php

namespace App\Filament\Resources\Testimonials\Pages;

use App\Filament\Resources\Testimonials\TestimonialResource;
use App\Filament\Support\RequiresFeature;
use App\Support\Testimonials;
use Filament\Resources\Pages\CreateRecord;

class CreateTestimonial extends CreateRecord
{
    use RequiresFeature;

    protected static string $feature = 'testimonials';

    protected static string $resource = TestimonialResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        foreach (['name', 'role', 'quote'] as $field) {
            $data[$field] = Testimonials::clean($data[$field] ?? '');
        }

        // Written by the admin, so it needs no approval.
        return $data + ['status' => 'disetujui'];
    }
}
