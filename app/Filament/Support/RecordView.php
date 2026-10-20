<?php

namespace App\Filament\Support;

use App\Models\AdminActivity;
use Closure;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Building blocks shared by the admin View pages (Talenta, Lowongan, Perusahaan): an identity header with badges and
 * quick facts, a list of linked rows, and the admin actions logged on the record. Blank values never reach the page.
 */
final class RecordView
{
    /**
     * @param  Closure(Model): array{image?: ?string, initials?: string, title: string, subtitle?: ?string, subtitleHref?: ?string, badges?: list<array{0: string, 1: string}>, facts?: list<array{0: string, 1: mixed, 2?: ?string}>}  $data
     */
    public static function header(Closure $data): Section
    {
        return Section::make()->columnSpanFull()->schema([
            View::make('filament.records.header')->viewData(function (Model $record) use ($data): array {
                $d = $data($record);
                $d['facts'] = collect($d['facts'] ?? [])->filter(fn (array $f) => filled($f[1]))->values()->all();

                return $d;
            }),
        ]);
    }

    /**
     * A titled section with linked rows, or an honest empty message that says what fills it.
     *
     * @param  Closure(Model): array{items: iterable<array{title: string, sub?: ?string, href?: ?string, badge?: ?array{0: string, 1: string}}>, more?: ?string}  $data
     */
    public static function rows(string $heading, ?string $description, string $empty, Closure $data): Section
    {
        return Section::make($heading)->description($description)->columnSpanFull()->schema([
            View::make('filament.records.rows')->viewData(function (Model $record) use ($data, $empty): array {
                $d = $data($record);
                $d['items'] = collect($d['items'])->values()->all();
                $d['empty'] = $empty;

                return $d;
            }),
        ]);
    }

    /** What admins did to this record (verified, rejected, approved...), newest first. */
    public static function activity(): Section
    {
        return self::rows('Riwayat tindakan admin', 'Persetujuan, penolakan, dan perubahan yang tercatat untuk data ini.',
            'Belum ada tindakan admin tercatat. Setiap persetujuan atau penolakan akan muncul di sini.',
            fn (Model $record) => ['items' => self::activities($record)->map(fn (AdminActivity $a) => [
                'title' => $a->actionLabel(),
                'sub' => trim(($a->user?->name ?? 'Admin').' · '.$a->created_at->translatedFormat('j M Y H:i').($a->description ? ' · '.$a->description : '')),
            ])]);
    }

    /** @return Collection<int, AdminActivity> */
    public static function activities(Model $record, int $limit = 8): Collection
    {
        return AdminActivity::with('user')
            ->where('subject_type', $record->getMorphClass())->where('subject_id', $record->getKey())
            ->latest('id')->limit($limit)->get();
    }

    public static function initials(?string $name): string
    {
        $words = preg_split('/\s+/', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY);

        return mb_strtoupper(mb_substr($words[0] ?? '?', 0, 1).mb_substr($words[1] ?? '', 0, 1));
    }

    public static function date(mixed $value, string $format = 'j M Y'): ?string
    {
        return $value?->translatedFormat($format);
    }
}
