<?php

namespace App\Filament\Resources\PartnerLogos;

use App\Filament\Resources\PartnerLogos\Pages\CreatePartnerLogo;
use App\Filament\Resources\PartnerLogos\Pages\EditPartnerLogo;
use App\Filament\Resources\PartnerLogos\Pages\ListPartnerLogos;
use App\Models\PartnerLogo;
use App\Support\ImageStore;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use UnitEnum;

/** Logo mitra: the "Dipercaya para ahli" strip on the landing page. */
class PartnerLogoResource extends Resource
{
    protected static ?string $model = PartnerLogo::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static string|UnitEnum|null $navigationGroup = 'Konten dan pesan';

    protected static ?string $modelLabel = 'logo mitra';

    protected static ?string $pluralModelLabel = 'Logo Mitra';

    protected static ?string $slug = 'logo-mitra';

    protected static ?int $navigationSort = 7;

    private static function upload(string $field, string $label): FileUpload
    {
        return FileUpload::make($field)->label($label)
            ->image()
            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
            ->maxSize(2048)
            ->disk('public')
            ->directory('partner-logos')
            ->preventFilePathTampering()
            // Re-encode through GD (drops metadata and anything hidden in the file); max 400px.
            ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file): string => ImageStore::fit($file, 'partner-logos')
                ?? throw ValidationException::withMessages(['data.'.$field => 'Gambar tidak bisa dibaca. Coba file JPG, PNG, atau WebP lain.']));
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Mitra')->columns(2)->schema([
                TextInput::make('name')->label('Nama')->required()->maxLength(120),
                TextInput::make('url')->label('Tautan')->url()->maxLength(255)
                    ->rules(['regex:#^https?://#i'])
                    ->validationMessages(['regex' => 'Tautan harus diawali http:// atau https://.'])
                    ->helperText('Opsional. Kalau diisi, logo bisa diklik.'),
                self::upload('logo_path', 'Logo')->required()
                    ->helperText('JPG, PNG, atau WebP, maksimal 2 MB. Latar transparan paling rapi.'),
                self::upload('logo_dark_path', 'Logo mode gelap')
                    ->helperText('Opsional. Unggah versi putih untuk mode gelap. Kalau kosong, logo tampil di atas kapsul terang.'),
            ]),
            Section::make('Tampil')->columns(2)->schema([
                TextInput::make('sort_order')->label('Urutan')->numeric()->minValue(0)->default(0)->helperText('Bisa juga diseret di daftar.'),
                Toggle::make('is_visible')->label('Tampil di beranda')->default(true),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->columns([
                ImageColumn::make('logo_path')->label('')->disk('public')->height(32)
                    ->getStateUsing(fn (PartnerLogo $r) => $r->url()),
                TextColumn::make('name')->label('Nama')->searchable()->description(fn (PartnerLogo $r) => $r->url),
                ToggleColumn::make('is_visible')->label('Tampil'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->after(fn ($record) => self::dropFiles($record->logo_path, $record->logo_dark_path)),
            ]);
    }

    public static function dropFiles(?string ...$paths): void
    {
        foreach ($paths as $path) {
            PartnerLogo::forget($path);
        }
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPartnerLogos::route('/'),
            'create' => CreatePartnerLogo::route('/create'),
            'edit' => EditPartnerLogo::route('/{record}/edit'),
        ];
    }
}
