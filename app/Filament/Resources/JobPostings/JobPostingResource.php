<?php

namespace App\Filament\Resources\JobPostings;

use App\Filament\Resources\Companies\CompanyResource;
use App\Filament\Resources\JobPostings\Pages\CreateJobPosting;
use App\Filament\Resources\JobPostings\Pages\EditJobPosting;
use App\Filament\Resources\JobPostings\Pages\ListJobPostings;
use App\Filament\Resources\JobPostings\Pages\ViewJobPosting;
use App\Filament\Resources\JobPostings\Widgets\JobPostingStats;
use App\Filament\Resources\Talent\TalentResource;
use App\Filament\Support\DateRangeFilter;
use App\Filament\Support\RecordView;
use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Support\Invoice;
use App\Support\JobPrices;
use App\Support\JobReview;
use App\Support\Package;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class JobPostingResource extends Resource
{
    protected static ?string $model = JobPosting::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBriefcase;

    protected static string|UnitEnum|null $navigationGroup = 'Rekrutmen';

    protected static ?string $modelLabel = 'lowongan';

    protected static ?string $pluralModelLabel = 'Lowongan';

    protected static ?int $navigationSort = 2;

    public const STATUSES = ['menunggu_verifikasi' => 'Menunggu pembayaran dicek', 'perlu_revisi' => 'Perlu revisi', 'aktif' => 'Aktif (disetujui)', 'ditolak' => 'Ditolak', 'ditutup' => 'Ditutup'];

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
        return $schema->columns(1)->components([
            Section::make('Lowongan')->description('Yang dilihat talenta di daftar dan halaman lowongan.')->columns(2)->schema([
                TextInput::make('title')->label('Judul')->required()->maxLength(160)->columnSpanFull(),
                Select::make('company_id')->label('Perusahaan')->relationship('company', 'name')->searchable()->preload()->required(),
                Select::make('location')->label('Lokasi')->options(array_combine(config('kabelota.locations'), config('kabelota.locations')))->required(),
                TextInput::make('duration_months')->label('Durasi kerja (bulan)')->numeric()->required()->minValue(1)
                    ->helperText('Lama kontrak kerja, bukan lama tayang.'),
                Textarea::make('description')->label('Deskripsi')->rows(6)->columnSpanFull(),
            ]),
            Section::make('Paket dan tayang')->description('Yang dibayar perusahaan dan berapa lama lowongan tampil.')->columns(2)->schema([
                Select::make('package')->label('Paket')->options(collect(JobPrices::packages())->map(fn ($p) => $p['label']))->required()
                    ->helperText('Mengganti paket juga mengganti siapa yang boleh melamar.'),
                TextInput::make('days')->label('Lama tayang (hari)')->numeric()->integer()->minValue(1)->maxValue(365)
                    ->helperText('Hari tayang yang dibayar. Dipakai saat lowongan disetujui.'),
                DatePicker::make('closes_at')->label('Tanggal tutup')->required(),
                Toggle::make('is_featured')->label('Disorot')->helperText('Tampil paling atas di daftar lowongan selama tayang.')
                    ->visible(fn () => Package::has('featured_listing')),
            ]),
            Section::make('Status')->description('Ubah status di sini hanya untuk koreksi. Untuk menyetujui atau menolak, pakai tombol di halaman ringkasan.')->schema([
                Select::make('status')->options(self::STATUSES)->required()->native(false),
            ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        $filled = fn (TextEntry $e) => $e->hidden(fn ($state) => blank($state));
        $date = fn ($state) => RecordView::date($state);

        return $schema->columns(2)->components([
            RecordView::header(fn (JobPosting $j) => [
                'image' => $j->company?->logoUrl(), 'initials' => RecordView::initials($j->company?->name), 'title' => $j->title,
                'subtitle' => $j->company?->name, 'subtitleHref' => $j->company ? CompanyResource::getUrl('view', ['record' => $j->company]) : null,
                'badges' => array_values(array_filter([
                    [self::STATUSES[$j->status] ?? $j->status, ['menunggu_verifikasi' => 'warning', 'perlu_revisi' => 'info', 'aktif' => 'success', 'ditolak' => 'danger'][$j->status] ?? 'gray'],
                    [$j->packageLabel(), 'gray'],
                    [JobPosting::AUDIENCES[$j->audience] ?? $j->audience, 'info'],
                    $j->isFeatured() ? ['Disorot', 'warning'] : null,
                    $j->paid_with_credit ? ['Dibayar kredit', 'gray'] : null,
                    $j->free_trial ? ['Gratis (masa coba)', 'success'] : null,
                ])),
                'facts' => [
                    ['Lokasi', $j->location],
                    ['Bayar', $j->free_trial ? 'Gratis (masa coba)' : ($j->paid_with_credit ? '1 kredit' : JobPrices::rupiah($j->paidPrice()))],
                    ['Lama tayang', $j->daysOnAir().' hari'],
                    ['Tutup', RecordView::date($j->closes_at)],
                    ['Pelamar', $j->applications()->count()],
                    ['Dibuat', RecordView::date($j->created_at)],
                ],
            ]),
            Section::make('Catatan admin')->columnSpanFull()
                ->visible(fn (JobPosting $j) => filled($j->revision_note) || filled($j->reject_reason))->schema([
                    TextEntry::make('revision_note')->label('Catatan revisi')->color('info')->visible(fn (JobPosting $j) => filled($j->revision_note)),
                    TextEntry::make('reject_reason')->label('Alasan penolakan')->color('danger')->visible(fn (JobPosting $j) => filled($j->reject_reason)),
                ]),
            Section::make('Ringkasan')->description('Syarat dan isi lowongan.')->columnSpan(1)->columns(2)->schema([
                $filled(TextEntry::make('concentration')->label('Konsentrasi')),
                $filled(TextEntry::make('min_jenjang')->label('Jenjang SKK minimal')),
                $filled(TextEntry::make('min_experience')->label('Pengalaman minimal')->suffix(' tahun')),
                $filled(TextEntry::make('duration_months')->label('Durasi kerja')->suffix(' bulan')),
                $filled(TextEntry::make('description')->label('Deskripsi')->columnSpanFull()->prose()),
            ]),
            Section::make('Paket, harga, dan tayang')->description('Harga yang tersimpan saat lowongan dibuat, bukan harga hari ini.')->columnSpan(1)->columns(2)->schema([
                TextEntry::make('package')->label('Paket')->formatStateUsing(fn (JobPosting $j) => $j->packageLabel()),
                TextEntry::make('price')->label('Dibayar')->state(fn (JobPosting $j) => $j->free_trial ? 'Gratis (masa coba)' : ($j->paid_with_credit ? '1 kredit lowongan' : JobPrices::rupiah($j->paidPrice()))),
                TextEntry::make('days')->label('Lama tayang')->state(fn (JobPosting $j) => $j->daysOnAir().' hari'),
                $filled(TextEntry::make('approved_at')->label('Disetujui')->formatStateUsing($date)),
                $filled(TextEntry::make('closes_at')->label('Tutup')->formatStateUsing($date)),
                $filled(TextEntry::make('featured_until')->label('Disorot sampai')->formatStateUsing($date)->visible(fn () => Package::has('featured_listing'))),
                $filled(TextEntry::make('credit_refunded_at')->label('Kredit dikembalikan')->formatStateUsing($date)),
                TextEntry::make('payment_proof_path')->label('Bukti transfer')->columnSpanFull()
                    ->visible(fn (JobPosting $j) => ! $j->paid_with_credit && ! $j->free_trial)->placeholder('Belum ada bukti transfer')
                    ->formatStateUsing(fn () => 'Buka bukti transfer')->icon(Heroicon::OutlinedBanknotes)->color('primary')
                    ->url(fn (JobPosting $j) => $j->payment_proof_path ? route('admin.file', ['bukti-transfer', $j->id]) : null, shouldOpenInNewTab: true),
            ]),
            Section::make('Perusahaan')->columnSpanFull()->columns(4)->schema([
                TextEntry::make('company.name')->label('Nama')->placeholder('Perusahaan terhapus')
                    ->url(fn (JobPosting $j) => $j->company ? CompanyResource::getUrl('view', ['record' => $j->company]) : null)->color('primary'),
                TextEntry::make('company.status')->label('Verifikasi')->badge()->placeholder('-')
                    ->formatStateUsing(fn ($state) => CompanyResource::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => ['menunggu' => 'warning', 'terverifikasi' => 'success', 'ditolak' => 'danger'][$state] ?? 'gray'),
                $filled(TextEntry::make('company.city')->label('Kota')),
                $filled(TextEntry::make('company.contact_name')->label('Penanggung jawab')),
            ]),
            RecordView::rows('Pelamar', 'Sepuluh lamaran terbaru dengan status terakhirnya.',
                'Belum ada pelamar. Lamaran muncul di sini setelah lowongan tayang dan talenta melamar.',
                function (JobPosting $j) {
                    $total = $j->applications()->count();
                    $apps = $j->applications()->with('talent')->latest('id')->limit(10)->get();

                    return [
                        'items' => $apps->map(fn ($a) => [
                            'title' => $a->talent?->name ?? 'Talenta terhapus',
                            'sub' => 'Melamar '.$a->created_at->translatedFormat('j M Y').($a->status_changed_at ? ' · status diubah '.$a->status_changed_at->translatedFormat('j M Y') : ''),
                            'href' => $a->talent ? TalentResource::getUrl('view', ['record' => $a->talent]) : null,
                            'badge' => [JobApplication::STATUSES[$a->status] ?? $a->status, 'gray'],
                        ]),
                        'more' => $total > 10 ? "Menampilkan 10 dari $total lamaran." : null,
                    ];
                }),
            RecordView::activity(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['company.user']))
            ->defaultSort('created_at', 'desc')
            ->recordUrl(fn (JobPosting $record) => static::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('title')->label('Judul')->searchable()->wrap()->extraHeaderAttributes(['class' => 'kb-col-wide'])->description(fn (JobPosting $r) => $r->company?->name),
                TextColumn::make('package')->label('Paket')->badge()
                    ->formatStateUsing(fn ($state) => JobPrices::label((string) $state))
                    ->color(fn ($state) => $state === 'tenaga_ahli' ? 'warning' : 'gray'),
                TextColumn::make('audience')->label('Pelamar')->badge()
                    ->formatStateUsing(fn ($state) => JobPosting::AUDIENCES[$state] ?? $state)
                    ->color(fn ($state) => ['mahasiswa' => 'info', 'alumni' => 'gray'][$state] ?? 'success')->toggleable(),
                TextColumn::make('price')->label('Bayar')->state(fn (JobPosting $r) => $r->free_trial ? 'Gratis' : ($r->paid_with_credit ? '1 kredit' : JobPrices::rupiah($r->paidPrice())))->sortable(),
                TextColumn::make('days')->label('Tayang')->suffix(' hari')->sortable()->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('is_featured')->label('Disorot')->boolean()
                    ->trueIcon(Heroicon::OutlinedStar)->falseIcon(null)->trueColor('warning')->toggleable(isToggledHiddenByDefault: true)
                    ->tooltip(fn (JobPosting $r) => $r->is_featured && $r->featured_until ? 'Disorot sampai '.$r->featured_until->translatedFormat('j M Y') : null)
                    ->visible(fn () => Package::has('featured_listing')),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn ($state) => self::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => ['menunggu_verifikasi' => 'warning', 'perlu_revisi' => 'info', 'aktif' => 'success', 'ditolak' => 'danger'][$state] ?? 'gray'),
                TextColumn::make('closes_at')->label('Tutup')->date('j M Y')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(self::STATUSES),
                SelectFilter::make('package')->label('Paket')
                    ->options(collect(JobPrices::packages())->map(fn ($p) => $p['label'])->all()),
                SelectFilter::make('audience')->label('Pelamar')->options(JobPosting::AUDIENCES),
                SelectFilter::make('concentration')->label('Konsentrasi')
                    ->options(array_combine(config('kabelota.concentrations'), config('kabelota.concentrations'))),
                SelectFilter::make('location')->label('Lokasi')
                    ->options(fn () => JobPosting::query()->distinct()->orderBy('location')->pluck('location', 'location')->all()),
                TernaryFilter::make('is_featured')->label('Disorot')
                    ->trueLabel('Hanya Disorot')->falseLabel('Tanpa Disorot')
                    ->visible(fn () => Package::has('featured_listing')),
                Filter::make('live')->label('Sedang tayang')
                    ->query(fn (Builder $query) => $query->open()),
                Filter::make('payment_pending')->label('Pembayaran menunggu cek')
                    ->query(fn (Builder $query) => $query->awaitingPaymentCheck()),
                DateRangeFilter::make('created_at', 'Tanggal dibuat'),
            ])
            ->recordActions([
                // Periksa opens the full record; decisions, files and edit sit one click away in the menu.
                ViewAction::make()->label('Periksa'),
                ActionGroup::make([...self::reviewActions(), EditAction::make()])->tooltip('Tindakan'),
            ]);
    }

    /** Row actions, also the header actions of the View page. */
    /**
     * Quick reasons (tick any) plus free text; at least one of them is required.
     *
     * @param  list<string>  $presets
     */
    public static function reasonFields(array $presets, string $label, string $noteLabel): array
    {
        return [
            CheckboxList::make('points')->label($label)->options(array_combine($presets, $presets))
                ->requiredWithout('note')->validationMessages(['required_without' => 'Pilih alasan atau tulis catatan.']),
            Textarea::make('note')->label($noteLabel)->rows(3)->maxLength(300)
                ->placeholder('Tulis sejelas mungkin apa yang harus dilakukan perusahaan.'),
        ];
    }

    /** The ticked reasons and the note as one text for the email and the company page. */
    public static function reasonText(array $data): string
    {
        return collect($data['points'] ?? [])->push(trim((string) ($data['note'] ?? '')))->filter()->implode(' ');
    }

    public static function reviewActions(): array
    {
        return [
            Action::make('bukti')->label('Bukti transfer')->icon(Heroicon::OutlinedBanknotes)->color('gray')
                ->url(fn (JobPosting $r) => route('admin.file', ['bukti-transfer', $r->id]), shouldOpenInNewTab: true)
                ->visible(fn (JobPosting $r) => (bool) $r->payment_proof_path),
            Action::make('setujui')->label('Setujui')->icon(Heroicon::OutlinedCheckCircle)->color('success')
                ->requiresConfirmation()->modalDescription(fn (JobPosting $r) => ($r->free_trial ? 'Gratis (masa coba), tidak ada pembayaran. Cek isi lowongannya.' : ($r->paid_with_credit ? 'Dibayar dengan 1 kredit lowongan, cek isi lowongannya.' : 'Pastikan dana '.JobPrices::rupiah($r->paidPrice()).' sudah masuk ke rekening.')).' Lowongan langsung tayang '.$r->daysOnAir().' hari.')
                ->visible(fn (JobPosting $r) => $r->status === 'menunggu_verifikasi')
                ->action(fn (JobPosting $r) => JobReview::approve($r)
                    ? Notification::make()->title('Lowongan tayang')->success()->send()
                    : Notification::make()->title('Lowongan ini sudah diproses admin lain')->warning()->send()),
            Action::make('revisi')->label('Minta revisi')->icon(Heroicon::OutlinedArrowUturnLeft)->color('info')
                ->modalHeading('Minta revisi lowongan')
                ->modalDescription('Perusahaan menerima catatan ini lewat email, memperbaiki lowongan, lalu mengirim ulang tanpa membayar lagi.')
                ->schema(self::reasonFields(JobReview::REVISION_PRESETS, 'Apa yang perlu diperbaiki?', 'Catatan untuk perusahaan'))
                ->visible(fn (JobPosting $r) => $r->status === 'menunggu_verifikasi')
                ->action(fn (JobPosting $r, array $data) => JobReview::requestRevision($r, self::reasonText($data))
                    ? Notification::make()->title('Revisi diminta, perusahaan diberi tahu')->info()->send()
                    : Notification::make()->title('Lowongan ini sudah diproses admin lain')->warning()->send()),
            Action::make('tolak')->label('Tolak')->icon(Heroicon::OutlinedXCircle)->color('danger')
                ->modalHeading('Tolak lowongan')
                ->modalDescription(fn (JobPosting $r) => 'Keputusan final, perusahaan menerima alasannya lewat email. '.($r->paid_with_credit
                    ? 'Kreditnya dikembalikan ke perusahaan.'
                    : 'Kalau isinya masih bisa diperbaiki, pakai Minta revisi.'))
                ->schema(self::reasonFields(JobReview::REJECT_PRESETS, 'Alasan penolakan', 'Keterangan tambahan'))
                ->visible(fn (JobPosting $r) => $r->status === 'menunggu_verifikasi')
                // The credit of a credit-paid posting comes back through JobPosting's model events.
                ->action(fn (JobPosting $r, array $data) => JobReview::reject($r, self::reasonText($data))
                    ? Notification::make()->title('Lowongan ditolak, perusahaan diberi tahu')->send()
                    : Notification::make()->title('Lowongan ini sudah diproses admin lain')->warning()->send()),
            Action::make('invoice')->label('Invoice')->icon(Heroicon::OutlinedDocumentArrowDown)->color('gray')
                ->action(fn (JobPosting $r) => Invoice::forJob($r)->streamDownload()),
        ];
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
            'view' => ViewJobPosting::route('/{record}'),
            'edit' => EditJobPosting::route('/{record}/edit'),
        ];
    }
}
