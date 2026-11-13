<?php

namespace App\Filament\Resources\Talent;

use App\Enums\Availability;
use App\Filament\Resources\JobPostings\JobPostingResource;
use App\Filament\Resources\Talent\Pages\EditTalent;
use App\Filament\Resources\Talent\Pages\ListTalent;
use App\Filament\Resources\Talent\Pages\ViewTalent;
use App\Filament\Resources\Talent\Widgets\TalentStats;
use App\Filament\Support\RecordView;
use App\Models\AdminActivity;
use App\Models\JobApplication;
use App\Models\Talent;
use App\Support\HmtsExport;
use App\Support\Package;
use App\Support\SkkReview;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class TalentResource extends Resource
{
    protected static ?string $model = Talent::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = 'Pengguna';

    protected static ?string $modelLabel = 'talenta';

    protected static ?string $pluralModelLabel = 'Talenta';

    protected static ?int $navigationSort = 3;

    /** SKK waiting for a check, when the package verifies SKK. */
    public static function getNavigationBadge(): ?string
    {
        if (! Package::has('skk_verification')) {
            return null;
        }
        $n = Talent::skkQueue()->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Identitas')->description('Tampil di kartu pencarian dan di profil publik talenta.')->columns(2)->schema([
                TextInput::make('name')->label('Nama')->required()->maxLength(120),
                Select::make('type')->label('Status')->options(['alumni' => 'Alumni', 'mahasiswa' => 'Mahasiswa'])->required()
                    ->helperText('Alumni mengisi SKK, mahasiswa mengisi transkrip.'),
                TextInput::make('headline')->label('Jabatan utama')->required()->maxLength(160)->columnSpanFull()
                    ->helperText('Satu baris di bawah nama, misalnya jabatan atau bidang keahlian.'),
                // A value the talent typed in ("Lainnya") stays selectable so saving never blanks it.
                Select::make('concentration')->label('Konsentrasi')->options(fn (?Talent $record) => collect(config('kabelota.concentrations'))
                    ->push($record?->concentration)->filter()->unique()->mapWithKeys(fn ($c) => [$c => $c])->all()),
                Select::make('availability')->label('Ketersediaan')->options(collect(Availability::cases())->mapWithKeys(fn ($a) => [$a->value => $a->label()]))
                    ->helperText('Menentukan lencana ketersediaan di kartu talenta.'),
            ]),
            Section::make('Ringkasan')->description('Perkenalan singkat dari talenta. Ubah hanya bila ada isi yang tidak pantas.')->schema([
                Textarea::make('bio')->label('Ringkasan')->rows(5)->maxLength(2000),
            ]),
            Section::make('Keanggotaan HMTS')->description('Dipakai untuk ekspor alumni HMTS dan lencana anggota.')->columns(2)->schema([
                Select::make('hmts_status')->label('Status keanggotaan')->options(config('kabelota.hmts_statuses')),
                TextInput::make('hmts_position')->label('Jabatan HMTS')->maxLength(120)->helperText('Kosongkan bila bukan pengurus.'),
            ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        $filled = fn (TextEntry $e) => $e->hidden(fn ($state) => blank($state));

        return $schema->columns(2)->components([
            RecordView::header(fn (Talent $t) => [
                'image' => $t->photoUrl(), 'initials' => RecordView::initials($t->name), 'title' => $t->name, 'subtitle' => $t->headline,
                'badges' => array_values(array_filter([
                    [$t->type === 'alumni' ? 'Alumni' : 'Mahasiswa', 'gray'],
                    [$t->availability->label(), 'info'],
                    Package::has('skk_verification') || $t->certifications->isNotEmpty() ? self::skkBadge($t) : null,
                    $t->isEndorsed() ? ['Direkomendasikan', 'info'] : null,
                    $t->isListed() ? ['Tayang', 'warning'] : null,
                    $t->is_visible ? null : ['Disembunyikan dari pencarian', 'danger'],
                ])),
                'facts' => [
                    ['Domisili', $t->city], ['Konsentrasi', $t->concentration],
                    ['Pengalaman', $t->experienceYears() !== null ? $t->experienceYears().' tahun' : null],
                    ['Kelengkapan profil', $t->completeness()['percent'].'%'],
                    ['Lamaran', $t->applications()->count() ?: null],
                    ['Terdaftar', RecordView::date($t->created_at)],
                ],
            ]),
            Section::make('Profil')->description('Yang ditulis talenta untuk memperkenalkan diri.')->columnSpan(1)->columns(2)->schema([
                $filled(TextEntry::make('bio')->label('Ringkasan')->columnSpanFull()->prose()),
                $filled(TextEntry::make('skills')->label('Keahlian software')->badge()->columnSpanFull()),
                $filled(TextEntry::make('preferred_locations')->label('Lokasi kerja yang diinginkan')->badge()->columnSpanFull()),
                $filled(TextEntry::make('linkedin_url')->label('LinkedIn')->url(fn (Talent $t) => $t->linkedin_url, shouldOpenInNewTab: true)->color('primary')),
                $filled(TextEntry::make('website_url')->label('Situs')->url(fn (Talent $t) => $t->website_url, shouldOpenInNewTab: true)->color('primary')),
                TextEntry::make('documents')->label('Dokumen')->columnSpanFull()
                    ->state(fn (Talent $t) => collect([$t->cv_path ? 'CV sudah diunggah' : 'CV belum diunggah', $t->transcript_path ? 'Transkrip sudah diunggah' : null])->filter()->implode(', ')),
            ]),
            Section::make('Pendidikan')->description('Riwayat pendidikan dan data akademik.')->columnSpan(1)->columns(2)->schema([
                $filled(TextEntry::make('graduation_year')->label('Tahun lulus')),
                $filled(TextEntry::make('semester')->label('Semester')),
                $filled(TextEntry::make('gpa')->label('IPK')),
                $filled(TextEntry::make('thesis_topic')->label('Topik skripsi')->columnSpanFull()),
                TextEntry::make('educations_list')->label('Riwayat pendidikan')->columnSpanFull()->listWithLineBreaks()->placeholder('Belum mengisi riwayat pendidikan.')
                    ->state(fn (Talent $t) => $t->educations->map(fn ($e) => trim(($e->level ? $e->level.' ' : '').$e->major.', '.$e->institution.' ('.($e->graduation_year ?: 'sedang menempuh').')'))->all()),
            ]),
            Section::make('SKK dan verifikasi')->description('Status pengecekan SKK. Gambar barcode atau QR hanya terlihat di jendela Verifikasi SKK.')
                ->columnSpanFull()->visible(fn (Talent $t) => Package::has('skk_verification') || $t->certifications->isNotEmpty())->schema([
                    View::make('filament.records.rows')->viewData(fn (Talent $t) => [
                        'empty' => $t->type === 'alumni' ? 'Belum mengisi SKK. Verifikasi muncul setelah talenta menambahkan SKK di profilnya.' : 'Mahasiswa belum mengisi SKK.',
                        'items' => $t->certifications->map(fn ($c) => [
                            'title' => $c->jabatan_kerja,
                            'sub' => $c->jenjang.' · '.$c->jenjangLabel().' · berlaku sampai '.RecordView::date($c->expires_at, 'j M Y').($c->isValid() ? '' : ' (kedaluwarsa)'),
                            'badge' => self::skkBadge($t),
                        ])->all(),
                        'more' => filled($t->skk_review_note) ? 'Alasan penolakan: '.$t->skk_review_note
                            : ($t->isSkkVerified() ? 'Diverifikasi '.RecordView::date($t->skk_verified_at, 'j M Y').'.' : null),
                    ]),
                ]),
            Section::make('Keanggotaan HMTS')->columnSpan(1)->columns(2)->schema([
                TextEntry::make('hmts_status')->label('Status')->formatStateUsing(fn (Talent $t) => $t->hmtsLabel()),
                $filled(TextEntry::make('hmts_position')->label('Jabatan')),
                TextEntry::make('hmts_share_consent')->label('Data untuk HMTS')->formatStateUsing(fn ($state) => $state ? 'Setuju dibagikan' : 'Belum setuju dibagikan'),
            ]),
            Section::make('Tayang profil')->description('Kredit dan tayang berbayar.')->columnSpan(1)->columns(2)
                ->visible(fn () => Package::has('paid_listing'))->schema([
                    TextEntry::make('listing_credits')->label('Sisa kredit tayang'),
                    TextEntry::make('listing_now')->label('Tayang sekarang')->state(fn (Talent $t) => $t->isListed() ? 'Ya' : 'Tidak'),
                ]),
            RecordView::rows('Lamaran dan tawaran', 'Sepuluh lamaran terbaru. Buka lowongannya untuk melihat semua pelamar.',
                'Belum pernah melamar. Lamaran muncul di sini setelah talenta melamar sebuah lowongan.',
                function (Talent $t) {
                    $apps = $t->applications()->with('jobPosting.company')->latest('id')->limit(10)->get();
                    $total = $t->applications()->count();

                    return [
                        'items' => $apps->map(fn ($a) => [
                            'title' => $a->jobPosting?->title ?? 'Lowongan terhapus',
                            'sub' => trim(($a->jobPosting?->company?->name ?? '').' · dilamar '.$a->created_at->translatedFormat('j M Y'), ' ·'),
                            'href' => $a->jobPosting ? JobPostingResource::getUrl('view', ['record' => $a->jobPosting]) : null,
                            'badge' => [JobApplication::STATUSES[$a->status] ?? $a->status, 'gray'],
                        ]),
                        'more' => $total > 10 ? "Menampilkan 10 dari $total lamaran." : null,
                    ];
                }),
            RecordView::activity(),
        ]);
    }

    /** @return array{0: string, 1: string} */
    private static function skkBadge(Talent $t): array
    {
        return match (true) {
            $t->certifications->isEmpty() => ['SKK belum diisi', 'gray'],
            $t->isSkkVerified() => ['SKK terverifikasi', 'success'],
            (bool) $t->skk_review_note => ['SKK ditolak', 'danger'],
            $t->skkLacksBarcode() => ['Barcode belum diunggah', 'gray'],
            default => ['SKK perlu dicek', 'warning'],
        };
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('certifications', 'user'))
            ->defaultSort('created_at', 'desc')
            ->recordUrl(fn (Talent $record) => static::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('name')->label('Nama')->searchable()->extraHeaderAttributes(['class' => 'kb-col-wide'])->description(fn (Talent $r) => $r->headline),
                TextColumn::make('type')->label('Status')->badge()->formatStateUsing(fn ($state) => $state === 'alumni' ? 'Alumni' : 'Mahasiswa')
                    ->color(fn ($state) => $state === 'alumni' ? 'gray' : 'warning'),
                TextColumn::make('city')->label('Domisili')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('availability')->label('Ketersediaan')->badge()->formatStateUsing(fn ($state) => $state->label()),
                TextColumn::make('skk')->label('SKK')->badge()
                    ->state(fn (Talent $r) => match (true) {
                        $r->certifications->isEmpty() => 'Belum ada',
                        $r->isSkkVerified() => 'Terverifikasi',
                        (bool) $r->skk_review_note => 'Ditolak',
                        $r->skkLacksBarcode() => 'Barcode belum diunggah',
                        default => 'Perlu dicek',
                    })
                    ->color(fn ($state) => ['Terverifikasi' => 'success', 'Ditolak' => 'danger', 'Perlu dicek' => 'warning', 'Barcode belum diunggah' => 'gray'][$state] ?? 'gray')
                    ->tooltip(fn (Talent $r) => $r->skk_review_note)
                    ->visible(fn () => Package::has('skk_verification')),
                TextColumn::make('endorsed_at')->label('Rekomendasi')->badge()->color('info')
                    ->formatStateUsing(fn () => 'Direkomendasikan')->placeholder('-')
                    ->tooltip(fn (Talent $r) => $r->endorsed_by ? 'Oleh '.$r->endorsed_by : null)
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->visible(fn () => Package::has('endorsement')),
                TextColumn::make('hmts_status')->label('HMTS')->formatStateUsing(fn ($state) => config("kabelota.hmts_statuses.$state"))->toggleable(),
                TextColumn::make('created_at')->label('Daftar')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('type')->label('Status')->options(['alumni' => 'Alumni', 'mahasiswa' => 'Mahasiswa']),
                SelectFilter::make('hmts_status')->label('HMTS')->options(config('kabelota.hmts_statuses')),
                // Same condition as the "SKK perlu dicek" tab, stat and queue card.
                Filter::make('skk_queue')->label('SKK perlu dicek')
                    ->query(fn (Builder $query) => $query->skkQueue())
                    ->visible(fn () => Package::has('skk_verification')),
                SelectFilter::make('jenjang')->label('Jenjang SKK')->multiple()
                    ->options(collect(config('kabelota.jenjang'))->mapWithKeys(fn ($label, $level) => [$level => "$level · $label"])->all())
                    ->query(fn (Builder $query, array $data) => $query->when(
                        $data['values'] ?? null,
                        fn (Builder $q, array $values) => $q->whereHas('certifications', fn ($c) => $c->whereIn('jenjang', $values)),
                    )),
                SelectFilter::make('concentration')->label('Konsentrasi')
                    ->options(array_combine(config('kabelota.concentrations'), config('kabelota.concentrations'))),
                SelectFilter::make('availability')->label('Ketersediaan')
                    ->options(collect(Availability::cases())->mapWithKeys(fn ($a) => [$a->value => $a->label()])->all()),
                SelectFilter::make('city')->label('Domisili')
                    ->options(fn () => Talent::query()->distinct()->whereNotNull('city')->orderBy('city')->pluck('city', 'city')->all()),
                Filter::make('skk_expired')->label('SKK kedaluwarsa')
                    ->query(fn (Builder $query) => $query->whereHas('certifications', fn ($c) => $c->whereDate('expires_at', '<', today()))),
                TernaryFilter::make('endorsed')->label('Direkomendasikan')->attribute('endorsed_at')->nullable()
                    ->trueLabel('Direkomendasikan')->falseLabel('Belum direkomendasikan')
                    ->visible(fn () => Package::has('endorsement')),
                TernaryFilter::make('is_visible')->label('Profil tampil di pencarian')
                    ->trueLabel('Tampil')->falseLabel('Disembunyikan'),
                TernaryFilter::make('has_cv')->label('CV')->attribute('cv_path')->nullable()
                    ->trueLabel('Sudah unggah CV')->falseLabel('Belum unggah CV'),
            ])
            ->headerActions([
                Action::make('ekspor_hmts')->label('Ekspor alumni HMTS (CSV)')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                    ->modalHeading('Ekspor alumni HMTS (CSV)')
                    ->modalDescription('Hanya alumni yang profilnya tampil. Kolom: Nama, Tahun lulus, Konsentrasi, Status keanggotaan, Jabatan HMTS. Email dan telepon ikut hanya bila dicentang dan alumni setuju. Tanpa dokumen dan gambar barcode SKK.')
                    ->modalSubmitActionLabel('Unduh CSV')
                    ->schema([
                        Toggle::make('only_consent')->label('Hanya yang setuju dibagikan')->default(true)->live()
                            ->helperText(fn (Get $get) => $get('only_consent') ? null : 'Peringatan: alumni yang belum setuju datanya dibagikan ikut terekspor. Pastikan HMTS berhak menerimanya.'),
                        Toggle::make('only_skk')->label('Hanya SKK terverifikasi')->default(false),
                        Toggle::make('only_members')->label('Hanya anggota HMTS')->default(false),
                        Toggle::make('contacts')->label('Sertakan email dan telepon')->default(false)
                            ->helperText('Hanya untuk talenta yang setuju dibagikan.')
                            ->visible(fn () => HmtsExport::contactsAllowed()),
                    ])
                    ->action(function (array $data) {
                        $count = HmtsExport::query($data)->count();
                        AdminActivity::record('hmts_exported', auth()->user(), "{$count} alumni".(($data['contacts'] ?? false) && HmtsExport::contactsAllowed() ? ' (dengan kontak)' : '').(($data['only_consent'] ?? true) ? '' : ', termasuk yang belum setuju'));

                        return HmtsExport::download($data);
                    }),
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
            Action::make('profil')->label('Lihat profil')->icon(Heroicon::OutlinedEye)->color('gray')
                ->url(fn (Talent $r) => route('talents.show', $r), shouldOpenInNewTab: true),
            // The modal shows the decrypted number with "Salin nomor" and "Buka situs LPJK". The hidden
            // signature makes SkkReview refuse a decision on data the talent changed after the modal opened.
            Action::make('verifikasi_skk')->label('Verifikasi SKK')->icon(Heroicon::OutlinedCheckBadge)->color('success')
                ->modalHeading(fn (Talent $r) => 'Verifikasi SKK '.$r->name)
                ->modalContent(fn (Talent $r) => view('filament.skk-review', ['talent' => $r]))
                ->modalSubmitActionLabel('Ya, SKK cocok dengan LPJK')
                ->fillForm(fn (Talent $r) => ['signature' => SkkReview::signature($r)])
                ->schema([Hidden::make('signature')])
                ->visible(fn (Talent $r) => Package::has('skk_verification') && ! $r->skkLacksBarcode() && $r->certifications->isNotEmpty() && ! $r->isSkkVerified())
                ->action(fn (Talent $r, array $data) => SkkReview::verify($r, $data['signature'] ?? null)
                    ? Notification::make()->title("SKK {$r->name} terverifikasi")->success()->send()
                    : Notification::make()->title('SKK ini sudah diproses atau baru diubah talenta. Buka lagi untuk mengecek.')->warning()->send()),
            Action::make('tolak_skk')->label('Tolak SKK')->icon(Heroicon::OutlinedXCircle)->color('danger')
                ->modalHeading(fn (Talent $r) => 'Tolak SKK '.$r->name)
                ->modalContent(fn (Talent $r) => view('filament.skk-review', ['talent' => $r]))
                ->modalSubmitActionLabel('Tolak SKK')
                ->fillForm(fn (Talent $r) => ['signature' => SkkReview::signature($r)])
                ->schema([
                    Hidden::make('signature'),
                    Textarea::make('note')->label('Alasan (dikirim ke talenta)')->required()->minLength(10)->maxLength(300)->rows(3)
                        ->placeholder('mis. Barcode tidak cocok dengan data di situs LPJK atau jenjangnya berbeda.'),
                ])
                ->visible(fn (Talent $r) => Package::has('skk_verification') && ! $r->skkLacksBarcode() && $r->certifications->isNotEmpty() && ! $r->skk_review_note)
                ->action(fn (Talent $r, array $data) => SkkReview::reject($r, $data['note'], $data['signature'] ?? null)
                    ? Notification::make()->title("SKK {$r->name} ditolak")->warning()->send()
                    : Notification::make()->title('SKK ini sudah diproses atau baru diubah talenta. Buka lagi untuk mengecek.')->warning()->send()),
            Action::make('rekomendasi')->label(fn (Talent $r) => $r->endorsed_at ? 'Ubah rekomendasi' : 'Beri rekomendasi')
                ->icon(Heroicon::OutlinedHandThumbUp)->color('info')
                ->modalHeading(fn (Talent $r) => 'Rekomendasi untuk '.$r->name)
                ->modalDescription('Tampil di kartu dan profil talenta sebagai "Direkomendasikan HMTS". Kutipan terlihat publik, jangan isi data pribadi.')
                ->fillForm(fn (Talent $r) => ['endorsed_by' => $r->endorsed_by ?? 'HMTS Teknik Sipil UNTAD', 'endorsement_note' => $r->endorsement_note])
                ->schema([
                    TextInput::make('endorsed_by')->label('Direkomendasikan oleh')->required()->maxLength(120),
                    Textarea::make('endorsement_note')->label('Kutipan singkat (publik)')->required()->maxLength(300)->rows(3),
                ])
                ->visible(fn () => Package::has('endorsement'))
                ->action(function (Talent $r, array $data) {
                    $r->update(['endorsed_by' => trim($data['endorsed_by']), 'endorsement_note' => trim($data['endorsement_note']), 'endorsed_at' => now()]);
                    AdminActivity::record('talent_endorsed', $r, "{$r->name} oleh {$r->endorsed_by}");
                    Notification::make()->title("{$r->name} direkomendasikan")->success()->send();
                }),
            Action::make('cabut_rekomendasi')->label('Cabut rekomendasi')->icon(Heroicon::OutlinedXMark)->color('gray')
                ->requiresConfirmation()->modalDescription('Lencana dan kutipan rekomendasi hilang dari profil talenta.')
                ->visible(fn (Talent $r) => Package::has('endorsement') && $r->endorsed_at !== null)
                ->action(function (Talent $r) {
                    $by = $r->endorsed_by;
                    $r->update(['endorsed_by' => null, 'endorsement_note' => null, 'endorsed_at' => null]);
                    AdminActivity::record('talent_endorsement_removed', $r, $r->name.($by ? " (sebelumnya oleh {$by})" : ''));
                    Notification::make()->title('Rekomendasi dicabut')->send();
                }),
        ];
    }

    public static function getWidgets(): array
    {
        return [TalentStats::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTalent::route('/'),
            'view' => ViewTalent::route('/{record}'),
            'edit' => EditTalent::route('/{record}/edit'),
        ];
    }
}
