<?php

namespace App\Filament\Resources\JobCreditPurchases;

use App\Filament\Resources\JobCreditPurchases\Pages\ListJobCreditPurchases;
use App\Models\JobCreditPurchase;
use App\Support\Invoice;
use App\Support\JobCredits;
use App\Support\JobPrices;
use App\Support\Package;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Bundel kredit (job_bundle): check the transfer, then approve (credits are added) or reject. Read-only otherwise. */
class JobCreditPurchaseResource extends Resource
{
    protected static ?string $model = JobCreditPurchase::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTicket;

    protected static string|UnitEnum|null $navigationGroup = 'Pembayaran';

    protected static ?string $modelLabel = 'bundel kredit';

    protected static ?string $pluralModelLabel = 'Bundel kredit';

    protected static ?string $navigationLabel = 'Bundel kredit';

    protected static ?int $navigationSort = 2;

    public static function canAccess(): bool
    {
        return Package::has('job_bundle') && parent::canAccess();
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

    public static function getNavigationBadge(): ?string
    {
        $n = JobCreditPurchase::where('status', 'menunggu')->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('company'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('company.name')->label('Perusahaan')->searchable()->placeholder('Perusahaan terhapus'),
                TextColumn::make('quantity')->label('Kredit')->suffix(' kredit'),
                TextColumn::make('price')->label('Bayar')->formatStateUsing(fn ($state) => JobPrices::rupiah((int) $state))
                    ->description(fn (JobCreditPurchase $r) => $r->discount_percent ? 'diskon '.$r->discount_percent.'%' : null),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn ($state) => JobCreditPurchase::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => ['menunggu' => 'warning', 'disetujui' => 'success', 'ditolak' => 'danger'][$state] ?? 'gray'),
                TextColumn::make('created_at')->label('Dikirim')->since()->dateTimeTooltip('d M Y H:i')->sortable(),
                TextColumn::make('approved_at')->label('Disetujui')->date('j M Y')->placeholder('-')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(JobCreditPurchase::STATUSES),
            ])
            ->recordActions([
                Action::make('bukti')->label('Bukti transfer')->icon(Heroicon::OutlinedBanknotes)->color('gray')
                    ->url(fn (JobCreditPurchase $r) => route('admin.file', ['bukti-kredit', $r->id]), shouldOpenInNewTab: true)
                    ->visible(fn (JobCreditPurchase $r) => (bool) $r->proof_path),
                Action::make('invoice')->label('Invoice')->icon(Heroicon::OutlinedDocumentArrowDown)->color('gray')
                    ->visible(fn (JobCreditPurchase $r) => $r->status !== 'ditolak')
                    ->action(fn (JobCreditPurchase $r) => Invoice::forPurchase($r)->streamDownload()),
                Action::make('setujui')->label('Setujui')->icon(Heroicon::OutlinedCheckCircle)->color('success')
                    ->requiresConfirmation()
                    ->modalDescription(fn (JobCreditPurchase $r) => 'Pastikan dana '.JobPrices::rupiah($r->price).' sudah masuk. '.$r->quantity.' kredit langsung ditambahkan ke '.($r->company?->name ?? 'perusahaan').'.')
                    ->visible(fn (JobCreditPurchase $r) => $r->status === 'menunggu')
                    ->action(function (JobCreditPurchase $r) {
                        JobCredits::approve($r, auth()->user());
                        Notification::make()->title("{$r->quantity} kredit ditambahkan")->success()->send();
                    }),
                Action::make('tolak')->label('Tolak')->icon(Heroicon::OutlinedXCircle)->color('danger')
                    ->modalDescription('Gunakan kalau dana tidak masuk atau bukti tidak valid. Kredit tidak ditambahkan.')
                    ->schema([Textarea::make('reason')->label('Alasan (untuk catatan admin)')->maxLength(300)])
                    ->visible(fn (JobCreditPurchase $r) => $r->status === 'menunggu')
                    ->action(function (JobCreditPurchase $r, array $data) {
                        JobCredits::reject($r, auth()->user(), $data['reason'] ?? null);
                        Notification::make()->title('Pembelian kredit ditolak')->warning()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListJobCreditPurchases::route('/')];
    }
}
