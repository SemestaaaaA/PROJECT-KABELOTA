<?php

namespace App\Support;

use App\Models\AdminActivity;
use App\Models\AppSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Where payers send money: a manual bank transfer (one or two accounts), an optional static QRIS image and a short
 * note. Single source of truth for the payment pages, the invoices and the admin page. Values live in app_settings
 * 'payment_info' (the admin's override); without a saved row they come from config kabelota.bank (env), so nothing
 * changes until the admin saves. Every save keeps the version it replaced so it can be restored.
 * This is not a payment gateway: nothing here moves money or confirms a payment.
 */
class PaymentInfo
{
    public const SETTING = 'payment_info';

    public const FIELDS = ['bank_name', 'bank_number', 'bank_holder', 'bank2_name', 'bank2_number', 'bank2_holder', 'qris', 'note'];

    public const LABELS = [
        'bank_name' => 'Bank', 'bank_number' => 'Nomor rekening', 'bank_holder' => 'Atas nama',
        'bank2_name' => 'Bank kedua', 'bank2_number' => 'Nomor rekening kedua', 'bank2_holder' => 'Atas nama kedua',
        'qris' => 'QRIS', 'note' => 'Catatan pembayaran',
    ];

    public const QRIS_DIR = 'payment';

    private const MEMO = 'kabelota.payment-info';

    /** @return array<string, ?string> */
    public static function defaults(): array
    {
        return [
            'bank_name' => config('kabelota.bank.name'), 'bank_number' => config('kabelota.bank.number'), 'bank_holder' => config('kabelota.bank.holder'),
            'bank2_name' => null, 'bank2_number' => null, 'bank2_holder' => null, 'qris' => null, 'note' => null,
        ];
    }

    private static function row(): ?AppSetting
    {
        return AppSetting::where('key', self::SETTING)->first();
    }

    /** Values payers see: the saved row, or the config defaults when nothing was saved yet. */
    public static function all(): array
    {
        $app = app();
        if (! $app->bound(self::MEMO)) {
            $stored = self::row()?->value;
            $app->instance(self::MEMO, self::clean(is_array($stored) ? $stored : self::defaults()));
        }

        return $app->make(self::MEMO);
    }

    public static function flush(): void
    {
        app()->forgetInstance(self::MEMO);
    }

    /** @return array<string, ?string> only FIELDS, trimmed, empty strings as null */
    private static function clean(array $values): array
    {
        $out = [];
        foreach (self::FIELDS as $f) {
            $v = isset($values[$f]) ? trim((string) $values[$f]) : '';
            $out[$f] = $v === '' ? null : $v;
        }

        return $out;
    }

    /** True once the admin has saved their own details. */
    public static function isSaved(): bool
    {
        return self::row() !== null;
    }

    /** The version a save replaced, or null when there is nothing to restore. */
    public static function previous(): ?array
    {
        $prev = self::row()?->value['previous'] ?? null;

        return is_array($prev) ? self::clean($prev) : null;
    }

    /** @return list<array{name: ?string, number: string, holder: ?string}> accounts that have a number */
    public static function accounts(): array
    {
        $v = self::all();
        $list = [];
        foreach (['bank' => 'bank', 'bank2' => 'bank2'] as $p) {
            if ($v[$p.'_number']) {
                $list[] = ['name' => $v[$p.'_name'], 'number' => $v[$p.'_number'], 'holder' => $v[$p.'_holder']];
            }
        }

        return $list;
    }

    public static function note(): ?string
    {
        return self::all()['note'];
    }

    /** Public URL of the QRIS image, only when the file is really there (never a broken image). */
    public static function qrisUrl(): ?string
    {
        $path = self::all()['qris'];

        return $path && Storage::disk('public')->exists($path) ? Storage::disk('public')->url($path) : null;
    }

    /** QRIS as a PNG data URI for dompdf (it cannot draw webp). */
    public static function qrisDataUri(): ?string
    {
        $path = self::all()['qris'];
        if (! $path || ! Storage::disk('public')->exists($path)) {
            return null;
        }
        $img = @imagecreatefromstring(Storage::disk('public')->get($path));
        if (! $img) {
            return null;
        }
        imagealphablending($img, true);
        ob_start();
        imagepng($img);
        $png = (string) ob_get_clean();
        imagedestroy($img);

        return 'data:image/png;base64,'.base64_encode($png);
    }

    /** Payers have something to pay to: at least one account number or a QRIS image. */
    public static function configured(): bool
    {
        return self::accounts() !== [] || self::qrisUrl() !== null;
    }

    /** The admin still has to act: nothing to show payers, or only the old placeholder values (the built-in defaults are the real account). */
    public static function needsSetup(): bool
    {
        if (! self::configured()) {
            return true;
        }

        return ! self::isSaved() && (str_contains((string) config('kabelota.bank.holder'), 'placeholder') || str_starts_with((string) config('kabelota.bank.number'), '000-00'));
    }

    /** "1234567890" -> "•••••••890": the log and the notification never carry the whole number. */
    public static function mask(?string $number): string
    {
        $digits = preg_replace('/\D+/', '', (string) $number);
        if ($digits === '') {
            return 'kosong';
        }

        return str_repeat('•', max(0, strlen($digits) - 3)).substr($digits, -3);
    }

    public static function rules(): array
    {
        $number = ['nullable', 'string', 'max:30', 'regex:/^[0-9][0-9 \-]*$/'];

        return [
            'bank_name' => ['nullable', 'string', 'max:60'], 'bank_number' => $number, 'bank_holder' => ['nullable', 'string', 'max:100'],
            'bank2_name' => ['nullable', 'string', 'max:60'], 'bank2_number' => $number, 'bank2_holder' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:240'],
        ];
    }

    public static function messages(): array
    {
        return [
            'regex' => 'Nomor rekening hanya boleh angka, spasi, dan tanda hubung.',
            'max' => 'Terlalu panjang. Persingkat isiannya.',
        ];
    }

    /**
     * Save the details (validated here too). $qris: stored path of a new image, null to keep the current one,
     * false to remove it. The replaced version is kept for restore(); only files that belong to neither the new
     * current nor the previous version are deleted, after the commit. Returns the changed labels.
     *
     * @return list<string>
     */
    public static function save(array $values, User $user, string|false|null $qris = null): array
    {
        $data = self::clean(validator($values, self::rules(), self::messages())->validate() + $values);
        foreach (['', '2'] as $n) {
            if ($data["bank{$n}_number"] && ! $data["bank{$n}_name"]) {
                throw ValidationException::withMessages(["bank{$n}_name" => 'Isi nama bank untuk nomor rekening ini.']);
            }
        }

        $row = self::row();
        $old = self::all();
        $data['qris'] = $qris === null ? $old['qris'] : ($qris === false ? null : $qris);
        $changed = self::diff($old, $data);
        if ($changed === []) {
            return [];
        }

        $stale = [];
        DB::transaction(function () use ($row, $data, $old, $user, $changed, &$stale) {
            $row ??= new AppSetting(['key' => self::SETTING]);
            $oldPrevious = is_array($row->value['previous'] ?? null) ? $row->value['previous'] : null;
            $row->fill(['value' => $data + ['previous' => $old], 'updated_by' => $user->id])->save();
            $stale = array_diff([$oldPrevious['qris'] ?? null], [$data['qris'], $old['qris']]);
            AdminActivity::record('payment_info_changed', $row, self::describe($old, $data, $changed), $user->id);
        });
        self::flush();
        self::deleteFiles($stale);

        return $changed;
    }

    /** Swap the saved version with the one it replaced. Both stay stored, so restoring twice goes forward again. */
    public static function restore(User $user): bool
    {
        $row = self::row();
        $prev = self::previous();
        if (! $row || ! $prev) {
            return false;
        }
        $current = self::all();
        $changed = self::diff($current, $prev);
        DB::transaction(function () use ($row, $prev, $current, $user, $changed) {
            $row->fill(['value' => $prev + ['previous' => $current], 'updated_by' => $user->id])->save();
            AdminActivity::record('payment_info_changed', $row, 'Versi sebelumnya dipulihkan. '.self::describe($current, $prev, $changed), $user->id);
        });
        self::flush();

        return true;
    }

    /** @return list<string> labels of fields that differ */
    private static function diff(array $a, array $b): array
    {
        return array_values(array_map(fn (string $f) => self::LABELS[$f], array_filter(self::FIELDS, fn (string $f) => ($a[$f] ?? null) !== ($b[$f] ?? null))));
    }

    /** "Nomor rekening: •••890 → •••321; Bank: BCA → Mandiri". QRIS and note are named, not quoted. */
    private static function describe(array $old, array $new, array $changed): string
    {
        $parts = [];
        foreach (self::FIELDS as $f) {
            if (($old[$f] ?? null) === ($new[$f] ?? null)) {
                continue;
            }
            $parts[] = match (true) {
                str_ends_with($f, '_number') => self::LABELS[$f].': '.self::mask($old[$f]).' → '.self::mask($new[$f]),
                $f === 'qris' => 'QRIS: '.($new[$f] ? ($old[$f] ? 'gambar diganti' : 'gambar diunggah') : 'gambar dihapus'),
                $f === 'note' => 'Catatan pembayaran diubah',
                default => self::LABELS[$f].': '.($old[$f] ?? 'kosong').' → '.($new[$f] ?? 'kosong'),
            };
        }

        return implode('; ', $parts) ?: implode(', ', $changed);
    }

    private static function deleteFiles(array $paths): void
    {
        foreach (array_filter($paths) as $p) {
            Storage::disk('public')->delete($p);
        }
    }
}
