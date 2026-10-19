<?php

namespace App\Filament\Resources\Testimonials\Pages;

use App\Filament\Resources\Testimonials\TestimonialResource;
use App\Filament\Support\RequiresFeature;
use App\Support\Testimonials;
use Filament\Resources\Pages\EditRecord;

class EditTestimonial extends EditRecord
{
    use RequiresFeature;

    protected static string $feature = 'testimonials';

    protected static string $resource = TestimonialResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        // An edited example is real content from now on; text is cleaned like user submissions.
        foreach (['name', 'role', 'quote'] as $field) {
            $data[$field] = Testimonials::clean($data[$field] ?? '');
        }

        return $data + ['is_sample' => false];
    }
}
