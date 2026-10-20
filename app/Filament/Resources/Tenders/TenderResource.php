<?php

namespace App\Filament\Resources\Tenders;

use App\Filament\Resources\Tenders\Pages\ListTenders;
use App\Filament\Resources\Tenders\Pages\ViewTender;
use App\Filament\Resources\Tenders\Widgets\TenderStats;
use App\Filament\Support\DateRangeFilter;
use App\Models\JobPosting;
use App\Models\Tender;
use App\Support\Invoice;
use App\Support\JobPrices;
use App\Support\Package;
use App\Support\TenderReview;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Tender Proyek (war_tender): the verification queue. The admin checks the payment proof and the tender document,
 * then approves (tayang), asks for a revision (no new payment) or rejects. Read-only otherwise; drafts are the
 * company's own and never listed here. Outside the feature the pages are a 404 and the menu entry is gone.
 */
class TenderResource extends Resource
{
    protected static ?string $model = Tender::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = 'Rekrutmen';

    protected static ?string $modelLabel = 'tender';

    protected static ?string $pluralModelLabel = 'Tender Proyek';

    protected static ?string $navigationLabel = 'Tender Proyek';

    protected static ?int $navigationSort = 2;

    /** Heroicon of each status, so the badge never relies on colour alone. */
    public const STATUS_ICONS = [
        'menunggu' => Heroicon::OutlinedClock,
        'perlu_revisi' => Heroicon::OutlinedPencilSquare,
        'aktif' => Heroicon::OutlinedSignal,
        'ditutup' => Heroicon::OutlinedLockClosed,
        'kedaluwarsa' => Heroicon::OutlinedCalendarDays,
        'dibatalkan' => Heroicon::OutlinedNoSymbol,
        'ditolak' => Heroicon::OutlinedXCircle,
    ];

    public const STATUS_COLORS = ['menunggu' => 'warning', 'perlu_revisi' => 'info', 'aktif' => 'success', 'ditolak' => 'danger'];

    /** Shown when an action reaches a tender that is no longer waiting. */
    public const ALREADY_DONE = 'Tender ini sudah diproses admin lain';

    public static function canAccess(): bool
    {
        return Package::has('war_tender') && parent::canAccess();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        // Drafts were never sent: they stay the company's own.
        return parent::getEloquentQuery()->where('status', '!=', 'draf');
    }

    public static function getNavigationBadge(): ?string
    {
        $n = Tender::where('status', 'menunggu')->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Menunggu verifikasi';
    }

    /** @return array<string, string> statuses an admin can see (no drafts) */
    public static function statuses(): array
    {
        return array_diff_key(Tender::STATUSES, ['draf' => true]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('company')->withCount(['positions', 'applications'])->withSum('positions as headcount', 'quota')->withSum('positions as filled', 'filled_count'))
            // The queue first (oldest number first), then everything else newest first.
            ->defaultSort(fn (Builder $query) => $query
                ->orderByRaw('case when status = ? then 0 else 1 end', ['menunggu'])
                ->orderByRaw('case when status = ? then queue_number else 0 end', ['menunggu'])
                ->orderByDesc('submitted_at')->orderByDesc('id'))
            ->columns([
                TextColumn::make('queue_number')->label('Antrean')
                    ->state(fn (Tender $r) => $r->status === 'menunggu' ? '#'.$r->queue_number : null)->placeholder('-'),
                // Company under the title, like Lowongan, so the row stays readable at laptop width.
                TextColumn::make('title')->label('Tender dan perusahaan')->searchable(['title', 'project_name'])->wrap()
                    ->description(fn (Tender $r) => $r->company?->name ?? 'Perusahaan terhapus'),
                TextColumn::make('positions_count')->label('Posisi')
                    ->formatStateUsing(fn ($state, Tender $r) => $state.' posisi')
                    ->description(fn (Tender $r) => $r->headcount().' orang'),
                // Read-only: people hired over people asked for, and applicants to all positions.
                TextColumn::make('filled')->label('Terisi')
                    ->state(fn (Tender $r) => $r->filledCount().'/'.$r->headcount())
                    ->description(fn (Tender $r) => $r->applications_count.' pelamar'),
                TextColumn::make('price')->label('Bayar')->formatStateUsing(fn ($state) => JobPrices::rupiah((int) $state))
                    ->description(fn (Tender $r) => $r->days.' hari tayang')->sortable(),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn ($state) => Tender::STATUSES[$state] ?? $state)
                    ->icon(fn ($state) => self::STATUS_ICONS[$state] ?? null)
                    ->color(fn ($state) => self::STATUS_COLORS[$state] ?? 'gray'),
                TextColumn::make('submitted_at')->label('Dikirim')->since()->dateTimeTooltip('j M Y H:i')->sortable()->placeholder('-'),
            ])
            ->filters([
                SelectFilter::make('status')->options(self::statuses()),
                SelectFilter::make('company')->label('Perusahaan')->relationship('company', 'name')->searchable()->preload(),
                DateRangeFilter::make('submitted_at', 'Tanggal dikirim'),
            ])
            ->recordActions([
                // Periksa opens the full tender; the decisions and files are also one click away in the menu.
                ViewAction::make()->label('Periksa'),
                ActionGroup::make([...self::reviewActions(), ...self::fileActions()])->tooltip('Tindakan'),
            ]);
    }

    /** Setujui, Minta revisi, Tolak: only on a waiting tender; TenderReview re-checks the status under a lock. */
    public static function reviewActions(): array
    {
        $waiting = fn (Tender $r) => $r->status === 'menunggu';
        $result = fn (bool $done, string $title, string $type = 'success') => $done
            ? Notification::make()->title($title)->{$type}()->send()
            : Notification::make()->title(self::ALREADY_DONE)->warning()->send();

        return [
            Action::make('setujui')->label('Setujui')->icon(Heroicon::OutlinedCheckCircle)->color('success')
                ->requiresConfirmation()->modalHeading('Setujui tender')
                ->modalDescription(fn (Tender $r) => 'Pastikan dana '.JobPrices::rupiah((int) $r->price).' sudah masuk dan persyaratan kualifikasi sesuai. Tender langsung tayang '.$r->days.' hari, sampai '.today()->addDays(max(1, (int) $r->days))->translatedFormat('j F Y').'.')
                ->visible($waiting)
                ->action(fn (Tender $r) => $result(TenderReview::approve($r), 'Tender tayang')),
            Action::make('revisi')->label('Minta revisi')->icon(Heroicon::OutlinedArrowUturnLeft)->color('info')
                ->modalHeading('Minta revisi tender')
                ->modalDescription('Perusahaan memperbaiki tender lalu mengirim lagi tanpa membayar ulang. Catatan ini dikirim ke perusahaan.')
                ->schema([Textarea::make('note')->label('Catatan untuk perusahaan')->required()->minLength(TenderReview::MIN_NOTE)->maxLength(1000)->rows(4)])
                ->modalSubmitActionLabel('Kirim permintaan revisi')
                ->visible($waiting)
                ->action(fn (Tender $r, array $data) => $result(TenderReview::requestRevision($r, $data['note']), 'Permintaan revisi dikirim', 'info')),
            Action::make('tolak')->label('Tolak')->icon(Heroicon::OutlinedXCircle)->color('danger')
                ->modalHeading('Tolak tender')
                ->modalDescription('Gunakan kalau dana tidak masuk, bukti tidak valid, atau tender bukan tender nyata. Alasan dikirim ke perusahaan.')
                ->schema([Textarea::make('reason')->label('Alasan penolakan')->required()->minLength(TenderReview::MIN_NOTE)->maxLength(1000)->rows(4)])
                ->modalSubmitActionLabel('Tolak tender')
                ->visible($waiting)
                ->action(fn (Tender $r, array $data) => $result(TenderReview::reject($r, $data['reason']), 'Tender ditolak', 'warning')),
        ];
    }

    /** Payment proof, tender document and invoice. */
    public static function fileActions(): array
    {
        return [
            Action::make('bukti')->label('Bukti transfer')->icon(Heroicon::OutlinedBanknotes)->color('gray')
                ->url(fn (Tender $r) => route('admin.file', ['bukti-tender', $r->id]), shouldOpenInNewTab: true)
                ->visible(fn (Tender $r) => (bool) $r->payment_proof_path),
            Action::make('dokumen')->label('Persyaratan Kualifikasi')->icon(Heroicon::OutlinedDocumentText)->color('gray')
                ->url(fn (Tender $r) => route('admin.file', ['dokumen-tender', $r->id]), shouldOpenInNewTab: true)
                ->visible(fn (Tender $r) => (bool) $r->document_path),
            Action::make('invoice')->label('Unduh invoice')->icon(Heroicon::OutlinedDocumentArrowDown)->color('gray')
                ->visible(fn (Tender $r) => $r->isPaid())
                ->action(fn (Tender $r) => Invoice::forTender($r)->streamDownload()),
        ];
    }

    public static function infolist(Schema $schema): Schema
    {
        $date = fn ($state) => $state?->translatedFormat('j M Y H:i');

        return $schema->columns(3)->components([
            Section::make('Tender')->columnSpan(2)->columns(2)->schema([
                TextEntry::make('title')->label('Judul')->columnSpanFull(),
                TextEntry::make('project_name')->label('Nama proyek'),
                TextEntry::make('location')->label('Lokasi'),
                TextEntry::make('status')->badge()
                    ->formatStateUsing(fn ($state) => Tender::STATUSES[$state] ?? $state)
                    ->icon(fn ($state) => self::STATUS_ICONS[$state] ?? null)
                    ->color(fn ($state) => self::STATUS_COLORS[$state] ?? 'gray'),
                TextEntry::make('queue_number')->label('Nomor antrean')->placeholder('-')
                    ->formatStateUsing(fn ($state) => '#'.$state)
                    ->visible(fn (Tender $r) => $r->status === 'menunggu'),
                TextEntry::make('description')->label('Deskripsi')->columnSpanFull()->prose(),
                TextEntry::make('revision_note')->label('Catatan revisi')->columnSpanFull()->color('info')
                    ->visible(fn (Tender $r) => filled($r->revision_note)),
                TextEntry::make('reject_reason')->label('Alasan penolakan')->columnSpanFull()->color('danger')
                    ->visible(fn (Tender $r) => filled($r->reject_reason)),
            ]),
            Section::make('Pembayaran')->columnSpan(1)->schema([
                TextEntry::make('price')->label('Dibayar')->formatStateUsing(fn ($state) => JobPrices::rupiah((int) $state)),
                TextEntry::make('days')->label('Lama tayang')->suffix(' hari'),
                TextEntry::make('headcount')->label('Posisi')->state(fn (Tender $r) => $r->positions->count().' posisi, '.$r->headcount().' orang'),
                TextEntry::make('payment_proof_path')->label('Bukti transfer')->placeholder('Belum ada')
                    ->formatStateUsing(fn () => 'Buka bukti transfer')->icon(Heroicon::OutlinedBanknotes)->color('primary')
                    ->url(fn (Tender $r) => $r->payment_proof_path ? route('admin.file', ['bukti-tender', $r->id]) : null, shouldOpenInNewTab: true),
                TextEntry::make('document_path')->label('Persyaratan Kualifikasi')->placeholder('Belum ada')
                    ->formatStateUsing(fn () => 'Buka persyaratan kualifikasi (PDF)')->icon(Heroicon::OutlinedDocumentText)->color('primary')
                    ->url(fn (Tender $r) => $r->document_path ? route('admin.file', ['dokumen-tender', $r->id]) : null, shouldOpenInNewTab: true),
                TextEntry::make('submitted_at')->label('Dikirim')->formatStateUsing($date)->placeholder('-'),
                TextEntry::make('approved_at')->label('Disetujui')->formatStateUsing($date)->placeholder('-'),
                TextEntry::make('closes_at')->label('Tayang sampai')->date('j M Y')->placeholder('-'),
            ]),
            Section::make('Perusahaan')->columnSpanFull()->columns(5)->schema([
                TextEntry::make('company.name')->label('Nama')->placeholder('Perusahaan terhapus'),
                TextEntry::make('company.city')->label('Kota')->placeholder('-'),
                TextEntry::make('company.user.email')->label('Email akun')->placeholder('-')->copyable(),
                TextEntry::make('company.contact_name')->label('Narahubung')->placeholder('-'),
                TextEntry::make('company.contact_phone')->label('Telepon narahubung')->placeholder('-'),
            ]),
            ...collect(Tender::GROUPS)->map(fn (string $label, string $group) => Section::make($label)->columnSpanFull()
                ->visible(fn (Tender $r) => $r->positions->contains('group', $group))
                ->schema([
                    RepeatableEntry::make("positions_{$group}")->hiddenLabel()
                        ->state(fn (Tender $r) => $r->positions->where('group', $group)->values()->all())
                        ->table([
                            TableColumn::make('Posisi'),
                            TableColumn::make('Pendidikan'),
                            TableColumn::make('Bidang SKK'),
                            TableColumn::make('Jenjang'),
                            TableColumn::make('Pengalaman'),
                            TableColumn::make('Kuota'),
                        ])
                        ->schema([
                            TextEntry::make('title'),
                            TextEntry::make('education')->placeholder('-'),
                            TextEntry::make('skk_field')->placeholder('-'),
                            TextEntry::make('skk_level')->state(fn (JobPosting $record) => $record->skk_level ? (Tender::SKK_LEVELS[$record->skk_level] ?? $record->skk_level) : 'Non SKK'),
                            TextEntry::make('experience_years')->state(fn (JobPosting $record) => $record->experience_years === null ? '-' : 'min. '.$record->experience_years.' tahun'),
                            TextEntry::make('quota')->suffix(' orang'),
                        ]),
                ]))->values()->all(),
        ]);
    }

    public static function getWidgets(): array
    {
        return [TenderStats::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTenders::route('/'),
            'view' => ViewTender::route('/{record}'),
        ];
    }
}
