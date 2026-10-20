<?php

namespace App\Filament\Resources\Testimonials;

use App\Filament\Resources\Testimonials\Pages\CreateTestimonial;
use App\Filament\Resources\Testimonials\Pages\EditTestimonial;
use App\Filament\Resources\Testimonials\Pages\ListTestimonials;
use App\Models\Testimonial;
use App\Support\Package;
use App\Support\Testimonials;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/** Testimoni: admin-written cards, the self-submitted queue (approve or reject with a reason), and the order on /testimoni. */
class TestimonialResource extends Resource
{
    protected static ?string $model = Testimonial::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleBottomCenterText;

    protected static string|UnitEnum|null $navigationGroup = 'Konten dan pesan';

    protected static ?string $modelLabel = 'testimoni';

    protected static ?string $pluralModelLabel = 'Testimoni';

    protected static ?string $slug = 'testimoni';

    protected static ?int $navigationSort = 6;

    public static function canAccess(): bool
    {
        return Package::has('testimonials') && parent::canAccess();
    }

    public static function getNavigationBadge(): ?string
    {
        $n = Testimonial::where('status', 'menunggu')->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Testimoni')->columns(2)->schema([
                TextInput::make('name')->label('Nama')->required()->maxLength(120),
                TextInput::make('role')->label('Peran')->required()->maxLength(160)->placeholder('Alumni Teknik Sipil 2022'),
                Select::make('kind')->label('Jenis')->options(Testimonial::KINDS)->required()->default('alumni'),
                Select::make('rating')->label('Skor')->options(Testimonial::ratingOptions())->required()->default('5.0'),
                Textarea::make('quote')->label('Kutipan')->required()->maxLength(280)->rows(4)->columnSpanFull(),
                FileUpload::make('photo_path')->label('Foto')->image()->avatar()->disk('public')->directory('testimonials')
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(2048),
            ]),
            Section::make('Tampil')->columns(2)->schema([
                TextInput::make('sort_order')->label('Urutan')->numeric()->minValue(0)->default(0)->helperText('Bisa juga diseret di daftar.'),
                Toggle::make('is_visible')->label('Tampil di halaman Testimoni')->default(true),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->columns([
                ImageColumn::make('photo_path')->label('')->disk('public')->circular()->size(36),
                TextColumn::make('name')->label('Nama')->searchable()->description(fn (Testimonial $r) => $r->role),
                TextColumn::make('kind')->label('Jenis')->badge()->formatStateUsing(fn ($state) => Testimonial::KINDS[$state] ?? $state)->color('gray'),
                TextColumn::make('rating')->label('Skor')->formatStateUsing(fn ($state) => Testimonial::format($state)),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn ($state) => Testimonial::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => ['menunggu' => 'warning', 'disetujui' => 'success', 'ditolak' => 'danger'][$state] ?? 'gray')
                    ->description(fn (Testimonial $r) => $r->status === 'ditolak' ? $r->reject_reason : ($r->is_sample ? 'Contoh, ganti dengan testimoni asli' : null)),
                ToggleColumn::make('is_visible')->label('Tampil'),
            ])
            ->filters([SelectFilter::make('status')->options(Testimonial::STATUSES)])
            ->recordActions([
                Action::make('setujui')->label('Setujui')->icon(Heroicon::OutlinedCheckCircle)->color('success')
                    ->requiresConfirmation()
                    ->modalDescription('Testimoni langsung tayang di halaman Testimoni dan penulisnya diberi tahu lewat email.')
                    ->visible(fn (Testimonial $r) => $r->status === 'menunggu')
                    ->action(function (Testimonial $r) {
                        Testimonials::approve($r, auth()->user());
                        Notification::make()->title('Testimoni disetujui')->success()->send();
                    }),
                Action::make('tolak')->label('Tolak')->icon(Heroicon::OutlinedXCircle)->color('danger')
                    ->modalDescription('Penulis menerima alasan ini lewat email dan bisa menyunting lalu mengirim ulang.')
                    ->schema([Textarea::make('reason')->label('Alasan')->required()->maxLength(300)])
                    ->visible(fn (Testimonial $r) => $r->status === 'menunggu')
                    ->action(function (Testimonial $r, array $data) {
                        Testimonials::reject($r, auth()->user(), $data['reason']);
                        Notification::make()->title('Testimoni ditolak')->warning()->send();
                    }),
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTestimonials::route('/'),
            'create' => CreateTestimonial::route('/create'),
            'edit' => EditTestimonial::route('/{record}/edit'),
        ];
    }
}
