<?php

namespace App\Support;

use App\Models\Certification;
use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The SKK barcode/QR image (proof next to the registration number). Re-encoded with GD when possible (drops
 * metadata), then encrypted with the app key and kept on the private disk: the file on disk is never a readable
 * image and there is no public URL. It is read only through the authorised route (SkkBarcodeController).
 *
 * Who may see it: admins, the talent herself, and a company in two cases only: (a) the SKK is admin-verified and the
 * profile is visible, or (b) the talent applied to one of that company's jobs or tender positions (any SKK state).
 * The QR usually encodes the registration number, so case (a)/(b) companies can read it; the privacy policy says so.
 */
final class SkkBarcode
{
    public const DIR = 'skk-barcodes';

    public const MAX_KB = 2048;

    public const MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    /** @return array{barcode_path: string, barcode_mime: string} */
    public static function store(UploadedFile $file): array
    {
        [$bytes, $mime] = self::reencode($file) ?? [(string) file_get_contents($file->getRealPath()), (string) $file->getMimeType()];
        $path = self::DIR.'/'.Str::random(40).'.bin';
        Storage::disk('local')->put($path, Crypt::encryptString($bytes));

        return ['barcode_path' => $path, 'barcode_mime' => in_array($mime, self::MIMES, true) ? $mime : 'image/png'];
    }

    public static function read(Certification $cert): ?string
    {
        $disk = Storage::disk('local');
        if (! $cert->hasBarcode() || ! $disk->exists($cert->barcode_path)) {
            return null;
        }

        return Crypt::decryptString((string) $disk->get($cert->barcode_path));
    }

    public static function delete(?string ...$paths): void
    {
        $paths = array_values(array_filter($paths));
        $paths && Storage::disk('local')->delete($paths);
    }

    public static function canView(?User $user, Certification $cert): bool
    {
        $talent = $cert->talent;
        if (! $user || ! $talent || ! $cert->hasBarcode()) {
            return false;
        }
        if ($user->isAdmin() || $talent->user_id === $user->id) {
            return true;
        }
        if (! $user->isCompany() || ! ($company = $user->company)) {
            return false;
        }
        if ($talent->is_visible && $talent->isSkkVerified() && $user->isVerifiedCompany()) {
            return true;
        }

        // Applied to this company's job or tender position (tender positions sit outside the STANDALONE scope).
        return JobApplication::where('talent_id', $talent->id)
            ->whereIn('job_posting_id', JobPosting::withoutGlobalScope(JobPosting::STANDALONE)->where('company_id', $company->id)->select('id'))
            ->exists();
    }

    /** PNG for lossless sources (a QR stays sharp), WebP for photos; at most 1600px. Null when GD cannot read it. */
    private static function reencode(UploadedFile $file): ?array
    {
        if (! function_exists('imagecreatefromstring') || ! ($src = @imagecreatefromstring((string) file_get_contents($file->getRealPath())))) {
            return null;
        }
        $scale = min(1, 1600 / max(imagesx($src), imagesy($src)));
        $w = max(1, (int) round(imagesx($src) * $scale));
        $h = max(1, (int) round(imagesy($src) * $scale));
        $out = imagecreatetruecolor($w, $h);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $src, 0, 0, 0, 0, $w, $h, imagesx($src), imagesy($src));

        ob_start();
        $jpeg = $file->getMimeType() === 'image/jpeg';
        $jpeg && function_exists('imagewebp') ? imagewebp($out, null, 90) : imagepng($out, null, 6);

        return [(string) ob_get_clean(), $jpeg && function_exists('imagewebp') ? 'image/webp' : 'image/png'];
    }
}
