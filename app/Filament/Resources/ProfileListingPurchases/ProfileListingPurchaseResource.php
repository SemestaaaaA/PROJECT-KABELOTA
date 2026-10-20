<?php

namespace App\Filament\Resources\ProfileListingPurchases;

use App\Filament\Resources\ProfileListingPurchases\Pages\ListProfileListingPurchases;
use App\Models\ProfileListingPurchase;
use App\Support\Invoice;
use App\Support\JobPrices;
use App\Support\Package;
use App\Support\PaidListing;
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

/**
 * Pembelian tayang (paid_listing): check the transfer, then approve (credits are added) or reject with a reason.
 * Shown while sales are on, and afterwards as long as purchases exist (so a waiting one can still be processed).
 */
class ProfileListingPurchaseResource extends Resource
{
    protected static ?string $model = ProfileListingPurchase::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static string|UnitEnum|null $navigationGroup = 'Pembayaran';

    protected static ?string $modelLabel = 'pembelian tayang';

    protected static ?string $pluralModelLabel = 'Pembelian tayang';

    protected static ?string $navigationLabel = 'Pembelian tayang';

    protected static ?string $slug = 'pembelian-tayang';

    protected static ?int $navigationSort = 3;

    public static function canAccess(): bool
    {
        return Package::has('paid_listing') && (PaidListing::enabled() || ProfileListingPurchase::exists()) && parent::canAccess();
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
        $n = ProfileListingPurchase::where('status', 'menunggu')->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('talent.user'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('talent.name')->label('Talenta')->searchable()->placeholder('Talenta terhapus'),
                TextColumn::make('quantity')->label('Kredit')->suffix(' kredit'),
                TextColumn::make('price')->label('Bayar')->formatStateUsing(fn ($state) => JobPrices::rupiah((int) $state)),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn ($state) => ProfileListingPurchase::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => ['menunggu' => 'warning', 'disetujui' => 'success', 'ditolak' => 'danger'][$state] ?? 'gray')
                    ->description(fn (ProfileListingPurchase $r) => $r->status === 'ditolak' ? $r->reject_reason : null),
                TextColumn::make('created_at')->label('Dikirim')->since()->dateTimeTooltip('d M Y H:i')->sortable(),
                TextColumn::make('approved_at')->label('Disetujui')->date('j M Y')->placeholder('-')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(ProfileListingPurchase::STATUSES),
            ])
            ->recordActions([
                Action::make('bukti')->label('Bukti transfer')->icon(Heroicon::OutlinedBanknotes)->color('gray')
                    ->url(fn (ProfileListingPurchase $r) => route('admin.file', ['bukti-tayang', $r->id]), shouldOpenInNewTab: true)
                    ->visible(fn (ProfileListingPurchase $r) => (bool) $r->proof_path),
                Action::make('invoice')->label('Invoice')->icon(Heroicon::OutlinedDocumentArrowDown)->color('gray')
                    ->visible(fn (ProfileListingPurchase $r) => $r->status !== 'ditolak')
                    ->action(fn (ProfileListingPurchase $r) => Invoice::forListingPurchase($r)->streamDownload()),
                Action::make('setujui')->label('Setujui')->icon(Heroicon::OutlinedCheckCircle)->color('success')
                    ->requiresConfirmation()
                    ->modalDescription(fn (ProfileListingPurchase $r) => 'Pastikan dana '.JobPrices::rupiah($r->price).' sudah masuk. '.$r->quantity.' kredit tayang langsung ditambahkan ke '.($r->talent?->name ?? 'talenta').'.')
                    ->visible(fn (ProfileListingPurchase $r) => $r->status === 'menunggu')
                    ->action(function (ProfileListingPurchase $r) {
                        PaidListing::approve($r, auth()->user());
                        Notification::make()->title("{$r->quantity} kredit tayang ditambahkan")->success()->send();
                    }),
                Action::make('tolak')->label('Tolak')->icon(Heroicon::OutlinedXCircle)->color('danger')
                    ->modalDescription('Gunakan kalau dana tidak masuk atau bukti tidak valid. Talenta menerima alasan ini lewat email.')
                    ->schema([Textarea::make('reason')->label('Alasan')->required()->maxLength(300)])
                    ->visible(fn (ProfileListingPurchase $r) => $r->status === 'menunggu')
                    ->action(function (ProfileListingPurchase $r, array $data) {
                        PaidListing::reject($r, auth()->user(), $data['reason'] ?? null);
                        Notification::make()->title('Pembelian tayang ditolak')->warning()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListProfileListingPurchases::route('/')];
    }
}
