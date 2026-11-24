<?php

namespace App\Filament\Resources\TenderInfos;

use App\Filament\Resources\TenderInfos\Pages\CreateTenderInfo;
use App\Filament\Resources\TenderInfos\Pages\EditTenderInfo;
use App\Filament\Resources\TenderInfos\Pages\ListTenderInfos;
use App\Models\TenderInfo;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/** Papan Info Tender: paket SIRUP LKPP untuk Sulawesi Tengah, diisi manual atau lewat impor CSV. */
class TenderInfoResource extends Resource
{
    protected static ?string $model = TenderInfo::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static string|UnitEnum|null $navigationGroup = 'Konten dan pesan';

    protected static ?string $modelLabel = 'info tender';

    protected static ?string $pluralModelLabel = 'Info Tender';

    protected static ?string $slug = 'info-tender';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        $opts = fn (array $list) => array_combine($list, $list);

        return $schema->components([
            Section::make('Paket dari SIRUP')->description('Salin dari hasil pencarian SIRUP LKPP (Sulawesi Tengah). Data tampil di /info-tender dengan sumber "SIRUP LKPP".')
                ->columns(2)->schema([
                    TextInput::make('nama_paket')->label('Nama paket')->required()->maxLength(500)->columnSpanFull(),
                    TextInput::make('kode_rup')->label('Kode RUP')->maxLength(40)->unique(ignoreRecord: true)
                        ->helperText('Opsional, tapi disarankan: impor CSV memperbarui paket dengan kode yang sama.'),
                    TextInput::make('tahun_anggaran')->label('Tahun anggaran')->numeric()->required()->minValue(2000)->maxValue(2100)->default(now()->year),
                    TextInput::make('instansi')->label('K/L/PD (instansi)')->required()->maxLength(200)->placeholder('mis. Pemerintah Daerah Kabupaten Poso'),
                    TextInput::make('satuan_kerja')->label('Satuan kerja')->maxLength(200)->placeholder('mis. Dinas Pekerjaan Umum dan Penataan Ruang'),
                    Select::make('lokasi')->label('Lokasi')->options($opts(TenderInfo::LOKASI))->required()->searchable()->default('Provinsi Sulawesi Tengah'),
                    TextInput::make('pagu')->label('Pagu (Rp)')->numeric()->minValue(0)->prefix('Rp'),
                    Select::make('jenis_pengadaan')->label('Jenis pengadaan')->options($opts(TenderInfo::JENIS)),
                    Select::make('metode_pemilihan')->label('Metode pemilihan')->options($opts(TenderInfo::METODE)),
                    TextInput::make('sumber_dana')->label('Sumber dana')->maxLength(60)->placeholder('mis. APBD'),
                    TextInput::make('waktu_pemilihan')->label('Waktu pemilihan')->maxLength(60)->placeholder('mis. Maret 2026'),
                    TextInput::make('sirup_url')->label('Tautan paket di SIRUP')->url()->maxLength(500)->columnSpanFull()
                        ->rules(['regex:#^https://([a-z0-9-]+\.)*inaproc\.id/#i'])
                        ->validationMessages(['regex' => 'Tautan harus ke situs inaproc.id (SIRUP LKPP).'])
                        ->helperText('Kalau kosong, tombol "Lihat di SIRUP" membuka halaman pencarian SIRUP.'),
                    Textarea::make('catatan')->label('Catatan admin (tampil di halaman)')->maxLength(500)->rows(2)->columnSpanFull(),
                    Toggle::make('is_published')->label('Tampilkan di Info Tender')->default(true),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('nama_paket')->label('Paket')->searchable()->wrap()->limit(90)
                    ->description(fn (TenderInfo $r) => $r->instansi.($r->kode_rup ? ' · RUP '.$r->kode_rup : '')),
                TextColumn::make('lokasi')->label('Lokasi')->sortable(),
                TextColumn::make('pagu')->label('Pagu')->state(fn (TenderInfo $r) => $r->paguLabel())->sortable(),
                TextColumn::make('metode_pemilihan')->label('Metode')->toggleable(),
                TextColumn::make('tahun_anggaran')->label('TA')->sortable(),
                ToggleColumn::make('is_published')->label('Tampil'),
            ])
            ->filters([
                SelectFilter::make('lokasi')->options(array_combine(TenderInfo::LOKASI, TenderInfo::LOKASI)),
                SelectFilter::make('tahun_anggaran')->label('Tahun')->options(fn () => TenderInfo::query()->distinct()->orderByDesc('tahun_anggaran')->pluck('tahun_anggaran', 'tahun_anggaran')->all()),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTenderInfos::route('/'),
            'create' => CreateTenderInfo::route('/create'),
            'edit' => EditTenderInfo::route('/{record}/edit'),
        ];
    }
}
