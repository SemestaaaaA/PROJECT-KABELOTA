<?php

namespace App\Http\Controllers;

use App\Filament\Resources\JobPostings\JobPostingResource;
use App\Models\Company;
use App\Models\JobPosting;
use App\Support\AdminAlerts;
use App\Support\FreeMode;
use App\Support\JobCredits;
use App\Support\JobPrices;
use App\Support\Package;
use App\Support\PaymentProof;
use App\Support\ProfileChoices;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Demo of the paid job-posting flow: details -> package -> transfer proof ->
 * waiting for admin (approved in Filament) -> live.
 */
class JobPostingFlowController extends Controller
{
    /** Only a verified company may post; others are sent to finish their profile first. */
    private function ensureCompany(Request $request): ?RedirectResponse
    {
        return $request->user()->isVerifiedCompany()
            ? null
            : redirect()->route('company.profile')->with('status', 'Lengkapi profil perusahaan dan tunggu verifikasi admin sebelum memasang lowongan.');
    }

    private function company(Request $request): Company
    {
        return $request->user()->currentCompany();
    }

    public function create(Request $request): View|RedirectResponse
    {
        return $this->ensureCompany($request) ?? view('jobs.create', ['company' => $this->company($request)]);
    }

    public function store(Request $request): RedirectResponse
    {
        if ($redirect = $this->ensureCompany($request)) {
            return $redirect;
        }

        // A crafted array must fail validation like any other wrong value, never reach a string cast.
        $package = is_string($request->input('package')) ? $request->input('package') : '';
        $custom = Package::has('custom_duration') && array_key_exists($package, JobPrices::packages());
        $featurable = Package::has('featured_listing');
        // job_bundle: one prepaid credit replaces the transfer proof. Outside the package the request is ignored.
        $useCredit = Package::has('job_bundle') && $request->boolean('use_credit');
        // Mode gratis: no transfer and no credit spent; the admin still checks the posting.
        $free = ! $useCredit && FreeMode::active();
        $data = $request->validate([
            'title' => ['required', 'string', 'max:140'],
            'concentration' => ['nullable', Rule::in([...config('kabelota.concentrations'), ProfileChoices::OTHER])],
            'concentration_other' => ['exclude_unless:concentration,'.ProfileChoices::OTHER, 'required', 'string', 'max:60'],
            'min_jenjang' => ['nullable', Rule::in(array_keys(config('kabelota.jenjang')))],
            'min_experience' => ['nullable', 'integer', 'between:0,40'],
            'duration_months' => ['required', 'integer', 'between:1,36'],
            'location' => ['required', Rule::in(config('kabelota.locations'))],
            'description' => ['required', 'string', 'min:30', 'max:3000'],
            'package' => ['required', Rule::in(array_keys(JobPrices::packages()))],
            'payment_proof' => $useCredit || $free ? ['exclude'] : ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:2048'],
            'use_credit' => ['exclude'],
            // custom_duration: from the base days of the package up to max_days. Outside the package it is ignored.
            'days' => $custom ? ['nullable', 'integer', 'between:'.JobPrices::days($package).','.JobPrices::maxDays()] : ['exclude'],
            // featured_listing: an extra fee on the same transfer. Outside the package it is ignored.
            'featured' => $featurable ? ['nullable', 'boolean'] : ['exclude'],
            // "Terima pelamar mahasiswa": only Reguler offers the choice; for other packages it is ignored.
            'accept_students' => $package === 'reguler' ? ['nullable', 'boolean'] : ['exclude'],
        ], [
            'payment_proof.required' => 'Unggah bukti transfer supaya admin bisa memverifikasi.',
            'days.integer' => 'Isi lama tayang dengan angka hari.',
            'featured.boolean' => 'Pilihan Disorot tidak valid.',
            'accept_students.boolean' => 'Pilihan pelamar mahasiswa tidak valid.',
        ] + ($custom ? ['days.between' => 'Lama tayang paket '.JobPrices::label($package).' antara '.JobPrices::days($package).' dan '.JobPrices::maxDays().' hari.'] : []), [
            'days' => 'lama tayang',
            'title' => 'judul posisi', 'concentration_other' => 'konsentrasi lain', 'duration_months' => 'durasi', 'location' => 'lokasi',
            'description' => 'deskripsi', 'package' => 'paket', 'payment_proof' => 'bukti transfer',
        ]);

        // The price is computed here from the stored price list, never taken from the form.
        $featured = (bool) ($data['featured'] ?? false);
        $quote = JobPrices::quote($data['package'], isset($data['days']) ? (int) $data['days'] : null, $featured);
        // "Lainnya": the typed concentration is stored as the concentration itself.
        $data['concentration'] = ProfileChoices::resolve($data['concentration'] ?? null, isset($data['concentration_other']) ? trim($data['concentration_other']) : null);
        $fields = collect($data)->except(['payment_proof', 'days', 'featured', 'accept_students', 'concentration_other'])->all() + [
            // The checkbox decides, not the fee: a Disorot price of Rp0 still features the posting.
            'is_featured' => $featured && $featurable,
            // Decided here from the package; the switch is on unless Reguler sends it off.
            'audience' => JobPosting::audienceFor($data['package'], (bool) ($data['accept_students'] ?? true)),
            'status' => 'menunggu_verifikasi',
            'days' => $quote['days'],
            'closes_at' => today()->addDays($quote['days']),
        ];
        $company = $this->company($request);
        $proofHash = $useCredit || $free ? null : PaymentProof::hash($request->file('payment_proof'));
        if ($proofHash && ! PaymentProof::claim($proofHash)) {
            throw ValidationException::withMessages(['payment_proof' => PaymentProof::USED]);
        }

        if ($free) {
            $job = $company->jobPostings()->create($fields + ['price' => 0, 'free_trial' => true]);
        } elseif ($useCredit) {
            // A credit covers a plain Reguler or Magang posting: no extra days, no Disorot (those need a transfer).
            if (! in_array($data['package'], JobCredits::PACKAGES, true) || $quote['total'] !== $quote['package']) {
                throw ValidationException::withMessages(['use_credit' => 'Kredit hanya untuk paket Reguler atau Magang dengan masa tayang dasar dan tanpa Disorot.']);
            }
            // Spend and create together: if creating fails, the credit is not lost.
            $job = DB::transaction(function () use ($company, $fields) {
                if (! JobCredits::spend($company)) {
                    throw ValidationException::withMessages(['use_credit' => 'Kredit lowongan Anda habis. Beli bundel baru atau unggah bukti transfer.']);
                }

                return $company->jobPostings()->create($fields + ['price' => 0, 'paid_with_credit' => true]);
            });
        } else {
            // The unique payment_proof_hash index settles two uploads of the same slip at once.
            $stored = $request->file('payment_proof')->store('payment-proofs', 'local');
            try {
                $job = $company->jobPostings()->create($fields + [
                    'payment_proof_path' => $stored,
                    'payment_proof_hash' => $proofHash,
                    'price' => $quote['total'],
                ]);
            } catch (UniqueConstraintViolationException $e) {
                Storage::disk('local')->delete($stored);
                throw_unless(PaymentProof::isDuplicate($e), $e);
                throw ValidationException::withMessages(['payment_proof' => PaymentProof::USED]);
            }
        }

        $package = JobPrices::label($job->package);
        AdminAlerts::send('payment_proof', match (true) {
            $free => 'Lowongan baru (gratis, masa coba)', $useCredit => 'Lowongan baru dibayar dengan kredit', default => 'Bukti bayar lowongan masuk'
        }, "{$company->name}: {$job->title} ({$package}).", JobPostingResource::getUrl('index'));

        return redirect()->route('jobs.posting.status', $job);
    }

    public function status(Request $request, JobPosting $job): View|RedirectResponse
    {
        if ($redirect = $this->ensureCompany($request)) {
            return $redirect;
        }
        abort_unless($job->company_id === $this->company($request)->id, 403);

        return view('jobs.status', ['job' => $job->load('company')]);
    }

    /** "Perbaiki lowongan": the form for a posting the admin sent back with a revision note. */
    public function revise(Request $request, JobPosting $job): View|RedirectResponse
    {
        if ($redirect = $this->ensureCompany($request)) {
            return $redirect;
        }
        abort_unless($job->company_id === $this->company($request)->id, 403);
        if ($job->status !== 'perlu_revisi') {
            return redirect()->route('jobs.posting.status', $job);
        }

        return view('jobs.revise', ['job' => $job]);
    }

    /** Sends the fixed posting back to the admin queue. The package and payment stay as they were. */
    public function resubmit(Request $request, JobPosting $job): RedirectResponse
    {
        if ($redirect = $this->ensureCompany($request)) {
            return $redirect;
        }
        $company = $this->company($request);
        abort_unless($job->company_id === $company->id, 403);
        abort_unless($job->status === 'perlu_revisi', 409, 'Lowongan ini tidak sedang menunggu revisi.');

        $data = $request->validate([
            'title' => ['required', 'string', 'max:140'],
            'concentration' => ['nullable', Rule::in([...config('kabelota.concentrations'), ProfileChoices::OTHER])],
            'concentration_other' => ['exclude_unless:concentration,'.ProfileChoices::OTHER, 'required', 'string', 'max:60'],
            'min_jenjang' => ['nullable', Rule::in(array_keys(config('kabelota.jenjang')))],
            'min_experience' => ['nullable', 'integer', 'between:0,40'],
            'duration_months' => ['required', 'integer', 'between:1,36'],
            'location' => ['required', Rule::in(config('kabelota.locations'))],
            'description' => ['required', 'string', 'min:30', 'max:3000'],
        ], [], [
            'title' => 'judul posisi', 'concentration_other' => 'konsentrasi lain', 'duration_months' => 'durasi',
            'location' => 'lokasi', 'description' => 'deskripsi',
        ]);
        $data['concentration'] = ProfileChoices::resolve($data['concentration'] ?? null, isset($data['concentration_other']) ? trim($data['concentration_other']) : null);
        unset($data['concentration_other']);

        $job->update($data + ['status' => 'menunggu_verifikasi']);
        AdminAlerts::send('payment_proof', 'Lowongan selesai direvisi', "{$company->name}: {$job->title}. Cek lagi perbaikannya.", JobPostingResource::getUrl('view', ['record' => $job]));

        return redirect()->route('jobs.posting.status', $job)->with('status', 'Perbaikan terkirim. Admin mengecek lagi lowongan Anda.');
    }
}
