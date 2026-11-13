<?php

namespace App\Http\Controllers;

use App\Filament\Resources\Companies\CompanyResource;
use App\Support\AdminAlerts;
use App\Support\ImageStore;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Company profile + legal documents. Saving a rejected profile sends it back to the admin queue. */
class CompanyProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('company.profile', ['company' => $request->user()->company]);
    }

    public function update(Request $request): RedirectResponse
    {
        $company = $request->user()->company;

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(['konsultan', 'kontraktor', 'pemilik_proyek', 'lainnya'])],
            'city' => ['required', Rule::in(config('kabelota.locations'))],
            'nib' => ['required', 'string', 'max:30'],
            'website' => ['nullable', 'url', 'max:120'],
            'about' => ['nullable', 'string', 'max:800'],
            'contact_name' => ['required', 'string', 'max:80'],
            'contact_phone' => ['required', 'string', 'max:20'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.config('kabelota.upload.photo_kb')],
            'legal_doc' => [$company->legal_doc_path ? 'nullable' : 'required', 'file', 'mimes:pdf', 'max:'.config('kabelota.upload.document_kb')],
        ], ['legal_doc.required' => 'Unggah NIB atau SBU (PDF) supaya admin bisa memverifikasi.'], [
            'name' => 'nama perusahaan', 'type' => 'jenis', 'city' => 'kota', 'nib' => 'NIB',
            'about' => 'profil singkat', 'contact_name' => 'nama penanggung jawab', 'contact_phone' => 'nomor HP',
            'logo' => 'logo', 'legal_doc' => 'dokumen legalitas',
        ]);

        // K-07: the badge belongs to the identity the admin checked. Replacing the name, NIB or legal document it was
        // checked against sends the company back to the queue; filling in a value that was empty does not.
        $identityChanged = $company->isVerified() && (
            self::normalName($data['name']) !== self::normalName((string) $company->name)
            || (filled($company->nib) && preg_replace('/\D/', '', $data['nib']) !== preg_replace('/\D/', '', (string) $company->nib))
            || ($request->hasFile('legal_doc') && filled($company->legal_doc_path))
        );

        if ($request->hasFile('logo')) {
            $company->logo_path && Storage::disk('public')->delete($company->logo_path);
            $company->logo_path = ImageStore::fit($request->file('logo'), 'logos')
                ?? throw ValidationException::withMessages(['logo' => 'Logo tidak bisa diproses. Coba file JPG atau PNG lain.']);
        }
        if ($request->hasFile('legal_doc')) {
            $company->legal_doc_path && Storage::disk('local')->delete($company->legal_doc_path);
            $company->legal_doc_path = $request->file('legal_doc')->store('legal-docs', 'local');
        }

        $company->fill(collect($data)->except(['logo', 'legal_doc'])->all());
        $resubmitted = $company->status === 'ditolak';
        if ($resubmitted) {
            $company->status = 'menunggu';
            $company->rejection_reason = null;
        }
        if ($identityChanged) {
            $company->status = 'menunggu';
            $company->verified_at = null;
        }
        $company->save();

        if ($identityChanged) {
            AdminAlerts::send('company_verification', 'Perusahaan perlu verifikasi ulang', "{$company->name} mengubah nama, NIB, atau dokumen legalitas.", CompanyResource::getUrl('index'));
        } elseif (! $company->isVerified() && ($request->hasFile('legal_doc') || $resubmitted)) {
            AdminAlerts::send('company_verification', 'Perusahaan menunggu verifikasi', "{$company->name} mengunggah dokumen legalitas.", CompanyResource::getUrl('index'));
        }

        return redirect()->route('company.profile')->with('status', match (true) {
            $identityChanged => 'Profil tersimpan. Karena nama, NIB, atau dokumen berubah, admin akan memverifikasi ulang perusahaan Anda.',
            $company->isVerified() => 'Profil perusahaan tersimpan.',
            default => 'Profil tersimpan dan masuk antrean verifikasi admin.',
        });
    }

    private static function normalName(string $name): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($name)));
    }
}
