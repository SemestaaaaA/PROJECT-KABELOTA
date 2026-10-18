<?php

namespace App\Filament\Resources\JobPostings;

use App\Filament\Resources\JobPostings\Pages\CreateJobPosting;
use App\Filament\Resources\JobPostings\Pages\EditJobPosting;
use App\Filament\Resources\JobPostings\Pages\ListJobPostings;
use App\Filament\Resources\JobPostings\Widgets\JobPostingStats;
use App\Filament\Support\DateRangeFilter;
use App\Models\AdminActivity;
use App\Models\JobPosting;
use App\Notifications\JobPostingApproved;
use App\Support\JobCredits;
use App\Support\JobPrices;
use App\Support\Package;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class JobPostingResource extends Resource
{
    protected static ?string $model = JobPosting::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBriefcase;

    protected static ?string $modelLabel = 'lowongan';

    protected static ?string $pluralModelLabel = 'Lowongan';

    protected static ?int $navigationSort = 2;

    public const STATUSES = ['menunggu_verifikasi' => 'Menunggu pembayaran dicek', 'aktif' => 'Aktif (disetujui)', 'ditolak' => 'Ditolak', 'ditutup' => 'Ditutup'];

    public static function getNavigationBadge(): ?string
    {
        $n = JobPosting::where('status', 'menunggu_verifikasi')->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('title')->label('Judul')->required()->columnSpanFull(),
            Select::make('company_id')->label('Perusahaan')->relationship('company', 'name')->required(),
            Select::make('package')->label('Paket')->options(collect(JobPrices::packages())->map(fn ($p) => $p['label']))->required(),
            Select::make('status')->options(self::STATUSES)->required(),
            Select::make('location')->label('Lokasi')->options(array_combine(config('kabelota.locations'), config('kabelota.locations')))->required(),
            TextInput::make('duration_months')->label('Durasi (bulan)')->numeric()->required(),
            DatePicker::make('closes_at')->label('Tutup')->required(),
            Toggle::make('is_featured')->label('Disorot')->helperText('Tampil paling atas di daftar lowongan selama tayang.')
                ->visible(fn () => Package::has('featured_listing')),
            TextInput::make('days')->label('Lama tayang (hari)')->numeric()->integer()->minValue(1)->maxValue(365)
                ->helperText('Hari tayang yang dibayar. Dipakai saat lowongan disetujui.'),
            Textarea::make('description')->label('Deskripsi')->rows(5)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['company.user']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('title')->label('Judul')->searchable()->wrap()->description(fn (JobPosting $r) => $r->company?->name),
                TextColumn::make('package')->label('Paket')->badge()
                    ->formatStateUsing(fn ($state) => JobPrices::label((string) $state))
                    ->color(fn ($state) => $state === 'tenaga_ahli' ? 'warning' : 'gray'),
                TextColumn::make('price')->label('Bayar')->state(fn (JobPosting $r) => $r->paid_with_credit ? '1 kredit' : JobPrices::rupiah($r->paidPrice()))->sortable(),
                TextColumn::make('days')->label('Tayang')->suffix(' hari')->sortable()->toggleable(),
                IconColumn::make('is_featured')->label('Disorot')->boolean()
                    ->trueIcon(Heroicon::OutlinedStar)->falseIcon(null)->trueColor('warning')
                    ->tooltip(fn (JobPosting $r) => $r->is_featured && $r->featured_until ? 'Disorot sampai '.$r->featured_until->translatedFormat('j M Y') : null)
                    ->visible(fn () => Package::has('featured_listing')),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn ($state) => self::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => ['menunggu_verifikasi' => 'warning', 'aktif' => 'success', 'ditolak' => 'danger'][$state] ?? 'gray'),
                TextColumn::make('closes_at')->label('Tutup')->date('j M Y')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(self::STATUSES),
                SelectFilter::make('package')->label('Paket')
                    ->options(collect(JobPrices::packages())->map(fn ($p) => $p['label'])->all()),
                SelectFilter::make('concentration')->label('Konsentrasi')
                    ->options(array_combine(config('kabelota.concentrations'), config('kabelota.concentrations'))),
                SelectFilter::make('location')->label('Lokasi')
                    ->options(fn () => JobPosting::query()->distinct()->orderBy('location')->pluck('location', 'location')->all()),
                TernaryFilter::make('is_featured')->label('Disorot')
                    ->trueLabel('Hanya Disorot')->falseLabel('Tanpa Disorot')
                    ->visible(fn () => Package::has('featured_listing')),
                Filter::make('live')->label('Sedang tayang')
                    ->query(fn (Builder $query) => $query->open()),
                Filter::make('payment_pending')->label('Bukti bayar menunggu cek')
                    ->query(fn (Builder $query) => $query->where('status', 'menunggu_verifikasi')->whereNotNull('payment_proof_path')),
                DateRangeFilter::make('created_at', 'Tanggal dibuat'),
            ])
            ->recordActions([
                Action::make('bukti')->label('Bukti transfer')->icon(Heroicon::OutlinedBanknotes)->color('gray')
                    ->url(fn (JobPosting $r) => route('admin.file', ['bukti-transfer', $r->id]), shouldOpenInNewTab: true)
                    ->visible(fn (JobPosting $r) => (bool) $r->payment_proof_path),
                Action::make('setujui')->label('Setujui')->icon(Heroicon::OutlinedCheckCircle)->color('success')
                    ->requiresConfirmation()->modalDescription(fn (JobPosting $r) => ($r->paid_with_credit ? 'Dibayar dengan 1 kredit lowongan, cek isi lowongannya.' : 'Pastikan dana '.JobPrices::rupiah($r->paidPrice()).' sudah masuk ke rekening.').' Lowongan langsung tayang '.$r->daysOnAir().' hari.')
                    ->visible(fn (JobPosting $r) => $r->status === 'menunggu_verifikasi')
                    ->action(function (JobPosting $r) {
                        $r->update(['status' => 'aktif', 'approved_at' => now(), 'closes_at' => today()->addDays($r->daysOnAir())]);
                        AdminActivity::record('job_approved', $r, $r->title.($r->company ? " ({$r->company->name})" : ''));
                        $r->company?->user?->notify(new JobPostingApproved($r));
                        Notification::make()->title('Lowongan tayang')->success()->send();
                    }),
                Action::make('tolak')->label('Tolak')->icon(Heroicon::OutlinedXCircle)->color('danger')
                    ->requiresConfirmation()->modalDescription(fn (JobPosting $r) => $r->paid_with_credit
                        ? 'Lowongan ini dibayar dengan kredit. Kreditnya dikembalikan ke perusahaan.'
                        : 'Gunakan kalau dana tidak masuk atau bukti tidak valid.')
                    ->visible(fn (JobPosting $r) => $r->status === 'menunggu_verifikasi')
                    ->action(function (JobPosting $r) {
                        // Status change and credit refund together, and only once (the row is locked first).
                        DB::transaction(function () use ($r) {
                            $row = JobPosting::whereKey($r->getKey())->lockForUpdate()->first();
                            if ($row?->status !== 'menunggu_verifikasi') {
                                return;
                            }
                            $row->update(['status' => 'ditolak']);
                            if ($row->paid_with_credit && $r->company) {
                                JobCredits::refund($r->company);
                            }
                        });
                        $r->refresh();
                        AdminActivity::record('job_rejected', $r, $r->title.($r->company ? " ({$r->company->name})" : ''));
                    }),
                EditAction::make(),
            ]);
    }

    public static function getWidgets(): array
    {
        return [JobPostingStats::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListJobPostings::route('/'),
            'create' => CreateJobPosting::route('/create'),
            'edit' => EditJobPosting::route('/{record}/edit'),
        ];
    }
}
