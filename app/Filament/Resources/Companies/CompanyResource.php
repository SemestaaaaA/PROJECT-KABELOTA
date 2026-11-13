<?php

namespace App\Filament\Resources\Companies;

use App\Filament\Resources\Companies\Pages\EditCompany;
use App\Filament\Resources\Companies\Pages\ListCompanies;
use App\Filament\Resources\Companies\Pages\ViewCompany;
use App\Filament\Resources\Companies\Widgets\CompanyStats;
use App\Filament\Resources\JobPostings\JobPostingResource;
use App\Filament\Resources\Tenders\TenderResource;
use App\Filament\Support\DateRangeFilter;
use App\Filament\Support\RecordView;
use App\Models\AdminActivity;
use App\Models\Company;
use App\Models\JobPosting;
use App\Models\Tender;
use App\Notifications\CompanyReviewed;
use App\Support\JobPrices;
use App\Support\Package;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class CompanyResource extends Resource
{
    protected static ?string $model = Company::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static string|UnitEnum|null $navigationGroup = 'Pengguna';

    protected static ?string $modelLabel = 'perusahaan';

    protected static ?string $pluralModelLabel = 'Perusahaan';

    protected static ?int $navigationSort = 1;

    public const STATUSES = ['menunggu' => 'Menunggu verifikasi', 'terverifikasi' => 'Terverifikasi', 'ditolak' => 'Ditolak'];

    public const TYPES = ['konsultan' => 'Konsultan', 'kontraktor' => 'Kontraktor', 'pemilik_proyek' => 'Pemilik proyek', 'lainnya' => 'Lainnya'];

    public static function getNavigationBadge(): ?string
    {
        $n = Company::where('status', 'menunggu')->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Identitas perusahaan')->description('Tampil di halaman perusahaan dan di setiap lowongannya.')->columns(2)->schema([
                TextInput::make('name')->label('Nama')->required()->maxLength(160),
                Select::make('type')->label('Jenis')->options(self::TYPES)->required(),
                TextInput::make('nib')->label('NIB')->maxLength(40)->helperText('Cocokkan dengan dokumen NIB/SBU yang diunggah perusahaan.'),
                Select::make('city')->label('Kota')->options(array_combine(config('kabelota.locations'), config('kabelota.locations'))),
                TextInput::make('website')->label('Situs web')->url()->placeholder('https://')->columnSpanFull(),
                Textarea::make('about')->label('Profil singkat')->rows(4)->columnSpanFull(),
            ]),
            Section::make('Kontak')->description('Penanggung jawab akun. Hanya admin yang melihat ini.')->columns(2)->schema([
                TextInput::make('contact_name')->label('Penanggung jawab')->maxLength(120),
                TextInput::make('contact_phone')->label('Nomor HP')->tel()->maxLength(30),
            ]),
            Section::make('Verifikasi')->description('Ubah di sini hanya untuk koreksi. Untuk memverifikasi atau menolak, pakai tombol di halaman ringkasan agar perusahaan menerima pemberitahuan.')->columns(2)->schema([
                Select::make('status')->options(self::STATUSES)->required()->native(false),
                TextInput::make('rejection_reason')->label('Alasan penolakan')->maxLength(300)
                    ->helperText('Dilihat perusahaan bila statusnya Ditolak.'),
            ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        $filled = fn (TextEntry $e) => $e->hidden(fn ($state) => blank($state));
        $date = fn ($state) => RecordView::date($state);
        $statusColor = fn ($state) => ['menunggu' => 'warning', 'terverifikasi' => 'success', 'ditolak' => 'danger'][$state] ?? 'gray';

        return $schema->columns(2)->components([
            RecordView::header(fn (Company $c) => [
                'image' => $c->logoUrl(), 'initials' => RecordView::initials($c->name), 'title' => $c->name,
                'subtitle' => collect([self::TYPES[$c->type] ?? null, $c->city])->filter()->implode(' · '),
                'badges' => array_values(array_filter([
                    [self::STATUSES[$c->status] ?? $c->status, $statusColor($c->status)],
                    $c->legal_doc_path ? ['Dokumen NIB/SBU ada', 'gray'] : ['Belum ada dokumen NIB/SBU', 'warning'],
                ])),
                'facts' => [
                    ['Lowongan', $c->jobPostings()->count() ?: null],
                    ['Sedang tayang', $c->jobPostings()->open()->count() ?: null],
                    ['Tender', Package::has('war_tender') ? ($c->tenders()->count() ?: null) : null],
                    ['Kredit lowongan', Package::has('job_bundle') ? $c->job_credits : null],
                    ['Terdaftar', RecordView::date($c->created_at)],
                    ['Diverifikasi', RecordView::date($c->verified_at)],
                ],
            ]),
            Section::make('Identitas')->description('Data yang diisi perusahaan.')->columnSpan(1)->columns(2)->schema([
                TextEntry::make('type')->label('Jenis')->formatStateUsing(fn ($state) => self::TYPES[$state] ?? $state),
                $filled(TextEntry::make('nib')->label('NIB')->fontFamily('mono')->copyable()),
                $filled(TextEntry::make('city')->label('Kota')),
                $filled(TextEntry::make('website')->label('Situs web')->url(fn (Company $c) => $c->website, shouldOpenInNewTab: true)->color('primary')),
                $filled(TextEntry::make('contact_name')->label('Penanggung jawab')),
                $filled(TextEntry::make('contact_phone')->label('Nomor HP')->copyable()),
                $filled(TextEntry::make('user.email')->label('Email akun')->copyable()->columnSpanFull()),
                $filled(TextEntry::make('about')->label('Profil singkat')->columnSpanFull()->prose()),
            ]),
            Section::make('Verifikasi')->description('Hasil pengecekan admin dan dokumen yang diperiksa.')->columnSpan(1)->columns(2)->schema([
                TextEntry::make('status')->badge()->formatStateUsing(fn ($state) => self::STATUSES[$state] ?? $state)->color($statusColor),
                $filled(TextEntry::make('verified_at')->label('Diverifikasi')->formatStateUsing($date)),
                $filled(TextEntry::make('rejection_reason')->label('Alasan penolakan')->color('danger')->columnSpanFull()),
                TextEntry::make('legal_doc_path')->label('Dokumen NIB/SBU')->columnSpanFull()->placeholder('Belum diunggah. Minta perusahaan melengkapinya sebelum verifikasi.')
                    ->formatStateUsing(fn () => 'Buka dokumen NIB/SBU')->icon(Heroicon::OutlinedDocumentText)->color('primary')
                    ->url(fn (Company $c) => $c->legal_doc_path ? route('admin.file', ['legalitas', $c->id]) : null, shouldOpenInNewTab: true),
            ]),
            RecordView::rows('Lowongan', 'Delapan lowongan terbaru perusahaan ini.',
                'Belum memasang lowongan. Lowongan muncul di sini setelah perusahaan memasangnya.',
                function (Company $c) {
                    $total = $c->jobPostings()->count();

                    return [
                        'items' => $c->jobPostings()->latest('id')->limit(8)->get()->map(fn (JobPosting $j) => [
                            'title' => $j->title,
                            'sub' => $j->location.' · '.($j->paid_with_credit ? '1 kredit' : JobPrices::rupiah($j->paidPrice())),
                            'href' => JobPostingResource::getUrl('view', ['record' => $j]),
                            'badge' => [JobPostingResource::STATUSES[$j->status] ?? $j->status, ['menunggu_verifikasi' => 'warning', 'aktif' => 'success', 'ditolak' => 'danger'][$j->status] ?? 'gray'],
                        ]),
                        'more' => $total > 8 ? "Menampilkan 8 dari $total lowongan. Cari nama perusahaan di daftar Lowongan untuk semuanya." : null,
                    ];
                }),
            RecordView::rows('Tender Proyek', 'Tender terbaru perusahaan ini.', 'Belum memasang tender.',
                fn (Company $c) => ['items' => $c->tenders()->latest('id')->limit(5)->get()->map(fn (Tender $t) => [
                    'title' => $t->title,
                    'sub' => JobPrices::rupiah((int) $t->price),
                    'href' => TenderResource::canAccess() ? TenderResource::getUrl('view', ['record' => $t]) : null,
                    'badge' => [Tender::STATUSES[$t->status] ?? $t->status, 'gray'],
                ])])->visible(fn () => Package::has('war_tender')),
            Section::make('Pembayaran')->description('Ringkasan uang yang masuk dari perusahaan ini.')->columnSpanFull()->columns(3)->schema([
                TextEntry::make('paid_total')->label('Total lowongan berbayar tayang')
                    ->state(fn (Company $c) => JobPrices::rupiah((int) $c->jobPostings()->where('paid_with_credit', false)->whereIn('status', ['aktif', 'ditutup'])->sum('price')))
                    ->helperText('Lowongan yang disetujui dan dibayar transfer.'),
                TextEntry::make('job_credits')->label('Sisa kredit lowongan')->visible(fn () => Package::has('job_bundle')),
                TextEntry::make('bundles')->label('Pembelian bundel kredit')->visible(fn () => Package::has('job_bundle'))->listWithLineBreaks()
                    ->placeholder('Belum pernah membeli bundel.')
                    ->state(fn (Company $c) => $c->creditPurchases()->latest('id')->limit(5)->get()
                        ->map(fn ($p) => $p->quantity.' kredit, '.JobPrices::rupiah($p->price).' ('.mb_strtolower($p->statusLabel()).')')->all()),
            ]),
            RecordView::activity(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['user']))
            ->defaultSort('created_at', 'desc')
            ->recordUrl(fn (Company $record) => static::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('name')->label('Nama')->searchable()->extraHeaderAttributes(['class' => 'kb-col-wide'])->description(fn (Company $r) => $r->user?->email),
                TextColumn::make('type')->label('Jenis')->formatStateUsing(fn ($state) => ucfirst(str_replace('_', ' ', $state))),
                TextColumn::make('city')->label('Kota'),
                TextColumn::make('nib')->label('NIB')->fontFamily('mono')->placeholder('-'),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn ($state) => self::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => ['menunggu' => 'warning', 'terverifikasi' => 'success', 'ditolak' => 'danger'][$state] ?? 'gray'),
                TextColumn::make('created_at')->label('Daftar')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(self::STATUSES),
                SelectFilter::make('city')->label('Kota')
                    ->options(fn () => Company::query()->distinct()->orderBy('city')->pluck('city', 'city')->all()),
                SelectFilter::make('type')->label('Jenis')->options(self::TYPES),
                TernaryFilter::make('legal_doc')->label('Dokumen NIB/SBU')->attribute('legal_doc_path')->nullable()
                    ->trueLabel('Ada dokumen')->falseLabel('Belum ada dokumen'),
                Filter::make('has_live_job')->label('Punya lowongan tayang')
                    ->query(fn (Builder $query) => $query->whereHas('jobPostings', fn ($q) => $q->open())),
                DateRangeFilter::make('created_at', 'Tanggal daftar'),
            ])
            ->recordActions([
                // Periksa opens the full record; decisions, files and edit sit one click away in the menu.
                ViewAction::make()->label('Periksa'),
                ActionGroup::make([...self::reviewActions(), EditAction::make()])->tooltip('Tindakan'),
            ]);
    }

    /** Row actions, also the header actions of the View page. */
    public static function reviewActions(): array
    {
        return [
            Action::make('dokumen')->label('NIB/SBU')->icon(Heroicon::OutlinedDocumentText)->color('gray')
                ->url(fn (Company $r) => route('admin.file', ['legalitas', $r->id]), shouldOpenInNewTab: true)
                ->visible(fn (Company $r) => (bool) $r->legal_doc_path),
            Action::make('verifikasi')->label('Verifikasi')->icon(Heroicon::OutlinedCheckBadge)->color('success')
                ->requiresConfirmation()->modalDescription('Perusahaan ini akan bisa mengajukan rekrut, membuka CV talenta, dan memasang lowongan.')
                ->visible(fn (Company $r) => $r->status !== 'terverifikasi')
                ->action(function (Company $r) {
                    $r->update(['status' => 'terverifikasi', 'verified_at' => now(), 'rejection_reason' => null]);
                    AdminActivity::record('company_verified', $r, $r->name);
                    $r->user?->notify(new CompanyReviewed($r));
                    Notification::make()->title("{$r->name} terverifikasi")->success()->send();
                }),
            Action::make('tolak')->label('Tolak')->icon(Heroicon::OutlinedXCircle)->color('danger')
                ->visible(fn (Company $r) => $r->status === 'menunggu')
                ->schema([Textarea::make('reason')->label('Alasan (dikirim ke perusahaan)')->required()->default('NIB tidak terbaca atau tidak sesuai nama perusahaan.')])
                ->action(function (Company $r, array $data) {
                    $r->update(['status' => 'ditolak', 'rejection_reason' => $data['reason']]);
                    AdminActivity::record('company_rejected', $r, AdminActivity::withReason($r->name, $data['reason']));
                    $r->user?->notify(new CompanyReviewed($r));
                    Notification::make()->title("{$r->name} ditolak")->warning()->send();
                }),
        ];
    }

    public static function getWidgets(): array
    {
        return [CompanyStats::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCompanies::route('/'),
            'view' => ViewCompany::route('/{record}'),
            'edit' => EditCompany::route('/{record}/edit'),
        ];
    }
}
