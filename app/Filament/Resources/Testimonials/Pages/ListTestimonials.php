<?php

namespace App\Filament\Resources\Testimonials\Pages;

use App\Filament\Resources\Testimonials\TestimonialResource;
use App\Filament\Support\RequiresFeature;
use App\Models\Testimonial;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListTestimonials extends ListRecords
{
    use RequiresFeature;

    protected static string $feature = 'testimonials';

    protected static string $resource = TestimonialResource::class;

    public function getSubheading(): string|Htmlable|null
    {
        return Testimonial::where('is_sample', true)->exists()
            ? 'Contoh - ganti dengan testimoni asli. Kartu berlabel contoh ikut tampil di halaman Testimoni sampai disunting atau dihapus.'
            : null;
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
