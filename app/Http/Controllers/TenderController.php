<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Tender;
use App\Support\CompanyDashboardData;
use App\Support\Invoice;
use App\Support\JobPrices;
use App\Support\ListQuery;
use App\Support\Package;
use App\Support\PaymentProof;
use App\Support\TenderClosing;
use App\Support\TenderPositions;
use App\Support\TenderReport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tender Saya (war_tender): a verified company drafts a tender with positions, sends it for verification with a
 * payment proof and the tender document, and may cancel it before approval. Admin verification is W2.
 * Every tender action checks ownership: another company's tender is a 404.
 */
class TenderController extends Controller
{
    private function company(Request $request): ?Company
    {
        return $request->user()->isVerifiedCompany() ? $request->user()->currentCompany() : null;
    }

    /** Only a verified company may use tenders; others finish their profile first (like posting a job). */
    private function notVerified(): RedirectResponse
    {
        return redirect()->route('company.profile')->with('status', 'Lengkapi profil perusahaan dan tunggu verifikasi admin sebelum memasang Tender Proyek.');
    }

    private function ensureOwner(Request $request, Tender $tender): void
    {
        abort_unless($tender->company_id === $request->user()->currentCompany()?->id, 404);
    }

    private function locked(Tender $tender): RedirectResponse
    {
        return redirect()->route('company.tenders.show', $tender)
            ->with('toast', ['message' => 'Tender berstatus '.mb_strtolower($tender->statusLabel()).' tidak bisa diubah lagi.', 'type' => 'warning']);
    }

    public function index(Request $request): View|RedirectResponse
    {
        if (! $company = $this->company($request)) {
            return $this->notVerified();
        }

        $list = new ListQuery($request);
        $base = fn () => $company->tenders()
            ->when($list->search(), fn (Builder $q, string $term) => $q->where(fn (Builder $w) => ListQuery::whereContains($w, 'title', $term)
                ->orWhere(fn (Builder $o) => ListQuery::whereContains($o, 'project_name', $term))));
        $counts = collect(Tender::TABS)->map(fn ($statuses, string $key) => $base()->inTab($key)->count());
        // Without a chosen tab, open the first one that has tenders.
        $tab = $list->choice('tab', Tender::TABS) ?? ($counts->filter()->keys()->first() ?? 'aktif');
        $filters = ['status' => $list->choice('status', Tender::TABS[$tab]), 'q' => $list->search()];

        $tenders = $base()->inTab($tab)
            ->when($filters['status'], fn (Builder $q, string $status) => $q->where('status', $status))
            ->withSum('positions as headcount', 'quota')
            ->withSum('positions as filled', 'filled_count')
            ->withCount('positions')
            // Riwayat: the summary per kelompok and the talents hired, with contact (they took the job offer).
            ->when($tab === 'riwayat', fn (Builder $q) => $q->with(['positions.applications' => self::hiredApplications()]))
            ->latest('updated_at')->orderByDesc('id')
            ->paginate(config('kabelota.per_page'))->withQueryString();

        return view('company.tenders.index', [
            'tenders' => $tenders,
            'tab' => $tab,
            'tabs' => $counts->map(fn (int $count, string $key) => [
                'label' => Tender::TAB_LABELS[$key],
                'count' => $count,
                'url' => route('company.tenders.index', ['tab' => $key] + array_filter(['q' => $filters['q']])),
            ]),
            'filters' => $filters,
            'filtered' => collect($filters)->filter()->isNotEmpty(),
            'hasAny' => $company->tenders()->exists(),
            // "Perlu tindakan" per tender, shown on its card (tenders without actions get nothing).
            'todo' => (new CompanyDashboardData($company))->tenderTodo(),
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        if (! $company = $this->company($request)) {
            return $this->notVerified();
        }

        return view('company.tenders.form', ['company' => $company, 'tender' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        if (! $company = $this->company($request)) {
            return $this->notVerified();
        }

        [$fields, $rows, $quote] = $this->validated($request);
        $tender = DB::transaction(function () use ($company, $fields, $rows, $quote) {
            // A draft holds the current estimate; the price is fixed again when it is sent.
            $tender = $company->tenders()->create($fields + ['status' => 'draf', 'price' => $quote['total'], 'days' => $quote['days']]);
            TenderPositions::sync($tender, $rows);

            return $tender;
        });

        return redirect()->route('company.tenders.show', $tender)
            ->with('toast', 'Draf tender disimpan. Periksa lagi, lalu kirim untuk verifikasi.');
    }

    public function show(Request $request, Tender $tender): View|RedirectResponse
    {
        if (! $company = $this->company($request)) {
            return $this->notVerified();
        }
        $this->ensureOwner($request, $tender);
        $tender->load(['positions' => fn ($q) => $q->withCount(['applications', 'applications as new_applications_count' => fn ($a) => $a->where('status', 'baru')]),
            'positions.applications' => self::hiredApplications()]);
        $tender->setRelation('company', $company);

        return view('company.tenders.show', [
            'tender' => $tender,
            // Not paid yet: today's price for the current positions. Paid: the view shows the stored price instead.
            'quote' => $tender->isPaid() ? null : JobPrices::tenderQuote($tender->headcount(), $tender->days),
            // Price lines as on the invoice: stored price once sent, today's quote for a draft.
            'invoice' => Invoice::forTender($tender),
        ]);
    }

    public function edit(Request $request, Tender $tender): View|RedirectResponse
    {
        if (! $company = $this->company($request)) {
            return $this->notVerified();
        }
        $this->ensureOwner($request, $tender);
        if (! $tender->isEditable()) {
            return $this->locked($tender);
        }

        return view('company.tenders.form', ['company' => $company, 'tender' => $tender->load('positions')]);
    }

    public function update(Request $request, Tender $tender): RedirectResponse
    {
        if (! $this->company($request)) {
            return $this->notVerified();
        }
        $this->ensureOwner($request, $tender);
        if (! $tender->isEditable()) {
            return $this->locked($tender);
        }

        [$fields, $rows, $quote] = $this->validated($request, $tender);
        DB::transaction(function () use ($tender, $fields, $rows, $quote) {
            $row = Tender::whereKey($tender->id)->lockForUpdate()->firstOrFail();
            abort_unless($row->isEditable(), 409);
            // A revision keeps the price and days it was paid with; a draft follows today's estimate.
            $row->update($fields + ($row->isPaid() ? [] : ['price' => $quote['total'], 'days' => $quote['days']]));
            TenderPositions::sync($row, $rows);
        });

        return redirect()->route('company.tenders.show', $tender)->with('toast', 'Perubahan tender disimpan.');
    }

    /**
     * Kirim untuk verifikasi: payment proof and tender document, then status menunggu with a queue number. A
     * revision (perlu_revisi) goes back on its original payment: no new proof, same price and days, a new queue
     * number at the end of the queue, and the document may be replaced.
     */
    public function submit(Request $request, Tender $tender): RedirectResponse
    {
        if (! $this->company($request)) {
            return $this->notVerified();
        }
        $this->ensureOwner($request, $tender);
        if (! $tender->isEditable()) {
            return $this->locked($tender);
        }

        $paid = $tender->isPaid();
        $request->validate([
            'payment_proof' => $paid ? ['exclude'] : ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:2048'],
            'document' => [$tender->document_path ? 'nullable' : 'required', 'file', 'mimes:pdf', 'max:5120'],
        ], [
            'payment_proof.required' => 'Unggah bukti transfer supaya admin bisa memverifikasi.',
            'payment_proof.mimes' => 'Bukti transfer berupa JPG, PNG, atau PDF.',
            'payment_proof.max' => 'Bukti transfer maksimal 2 MB.',
            'document.required' => 'Unggah persyaratan kualifikasi (KAK, undangan, atau dokumen pemilihan) dalam PDF.',
            'document.mimes' => 'Persyaratan Kualifikasi harus PDF.',
            'document.max' => 'Persyaratan Kualifikasi maksimal 5 MB.',
        ], ['payment_proof' => 'bukti transfer', 'document' => 'persyaratan kualifikasi']);

        $proofHash = $paid ? null : PaymentProof::hash($request->file('payment_proof'));
        if ($proofHash && ! PaymentProof::claim($proofHash)) {
            throw ValidationException::withMessages(['payment_proof' => PaymentProof::USED]);
        }
        $proof = $paid ? null : $request->file('payment_proof')->store('tender-proofs', 'local');
        $document = $request->file('document')?->store('tender-documents', 'local');
        $oldDocument = $tender->document_path;

        // Headcount and price come from the positions as they are under the lock: a PUT that lands between
        // reading and sending cannot leave a price for fewer people than the tender asks for. Retried on deadlock
        // (two companies taking the next queue number at once, see Tender::nextQueueNumber).
        // The unique payment_proof_hash index settles two uploads of the same slip at once.
        try {
            $sent = DB::transaction(function () use ($tender, $paid, $proof, $proofHash, $document) {
                $row = Tender::whereKey($tender->id)->lockForUpdate()->firstOrFail();
                if (! $row->isEditable() || $row->isPaid() !== $paid) {
                    return null;
                }

                $headcount = (int) $row->positions()->reorder()->lockForUpdate()->get(['id', 'quota'])->sum('quota');
                if ($headcount < 1) {
                    return 'Tambahkan minimal satu posisi sebelum mengirim.';
                }
                if ($paid && $row->paid_positions && $headcount > $row->paid_positions) {
                    return "Pembayaran tender ini mencakup {$row->paid_positions} posisi. Kurangi posisi atau hubungi admin.";
                }

                $fields = ['status' => 'menunggu', 'queue_number' => Tender::nextQueueNumber(), 'submitted_at' => now()];
                if (! $paid) {
                    // The price is computed here from the stored price list, never taken from the form.
                    $quote = JobPrices::tenderQuote($headcount, $row->days);
                    $fields += ['price' => $quote['total'], 'days' => $quote['days'], 'paid_positions' => $quote['covered'], 'payment_proof_path' => $proof, 'payment_proof_hash' => $proofHash];
                    $row->positions()->update(['days' => $quote['days']]);
                }
                if ($document) {
                    $fields['document_path'] = $document;
                }
                $row->update($fields);

                return $row;
            }, 3);
        } catch (UniqueConstraintViolationException $e) {
            throw_unless(PaymentProof::isDuplicate($e), $e);
            $sent = PaymentProof::USED;
        }

        if (! $sent instanceof Tender) {
            Storage::disk('local')->delete(array_filter([$proof, $document]));
            if ($sent === PaymentProof::USED) {
                throw ValidationException::withMessages(['payment_proof' => $sent]);
            }
            if (is_string($sent)) {
                throw ValidationException::withMessages(['positions' => $sent]);
            }

            return $this->locked($tender->fresh());
        }
        if ($document && $oldDocument) {
            Storage::disk('local')->delete($oldDocument);
        }

        return redirect()->route('company.tenders.show', $tender)->with('toast', $paid
            ? "Revisi tender dikirim tanpa biaya baru. Nomor antrean Anda {$sent->queue_number}."
            : "Tender dikirim untuk verifikasi. Nomor antrean Anda {$sent->queue_number}.");
    }

    /** Batalkan: only before approval (draf, perlu_revisi, menunggu). */
    public function cancel(Request $request, Tender $tender): RedirectResponse
    {
        if (! $this->company($request)) {
            return $this->notVerified();
        }
        $this->ensureOwner($request, $tender);

        $cancelled = DB::transaction(function () use ($tender) {
            $row = Tender::whereKey($tender->id)->lockForUpdate()->firstOrFail();
            if (! $row->isCancellable()) {
                return null;
            }
            $row->update(['status' => 'dibatalkan', 'queue_number' => null, 'closed_at' => now()]);

            return $row;
        });

        if (! $cancelled) {
            return redirect()->route('company.tenders.show', $tender)
                ->with('toast', ['message' => 'Tender yang sudah diverifikasi tidak bisa dibatalkan.', 'type' => 'warning']);
        }

        return redirect()->route('company.tenders.show', $tender)->with('toast', $cancelled->isPaid()
            ? 'Tender dibatalkan. Hubungi admin Kabelota untuk pengembalian dana.'
            : 'Tender dibatalkan.');
    }

    /**
     * Tutup tender: a live tender stops taking applications now. Open applications are closed politely and their
     * talents told; hired talents and the invoice stay in Riwayat.
     */
    public function close(Request $request, Tender $tender): RedirectResponse
    {
        if (! $this->company($request)) {
            return $this->notVerified();
        }
        $this->ensureOwner($request, $tender);

        if (! TenderClosing::close($tender, 'ditutup', TenderClosing::MANUAL_NOTE)) {
            return redirect()->route('company.tenders.show', $tender)
                ->with('toast', ['message' => 'Hanya tender yang sedang tayang yang bisa ditutup.', 'type' => 'warning']);
        }

        return redirect()->route('company.tenders.show', $tender)
            ->with('toast', 'Tender ditutup. Pelamar yang belum diproses sudah diberi tahu, talenta yang direkrut ada di Riwayat.');
    }

    /** Laporan penutupan (PDF), generated on demand for the company's own closed tender. */
    public function report(Request $request, Tender $tender): Response
    {
        $this->ensureOwner($request, $tender);
        abort_unless(in_array($tender->status, TenderReport::CLOSED, true), 404);

        return TenderReport::download($tender);
    }

    /** Only the hires (diambil) of each position, with the talent, oldest first. */
    private static function hiredApplications(): \Closure
    {
        return fn ($q) => $q->where('status', 'diambil')->with('talent')->orderBy('status_changed_at')->orderBy('id');
    }

    /** The company's own tender document (private disk). */
    public function document(Request $request, Tender $tender): Response
    {
        $this->ensureOwner($request, $tender);
        $disk = Storage::disk('local');
        abort_unless($tender->document_path && $disk->exists($tender->document_path), 404);

        $headers = ['X-Robots-Tag' => 'noindex, nofollow', 'Cache-Control' => 'private, no-store'];

        // Not a public response: BinaryFileResponse would otherwise mark it cacheable.
        return $disk->mimeType($tender->document_path) === 'application/pdf'
            ? new BinaryFileResponse($disk->path($tender->document_path), 200, $headers + ['Content-Type' => 'application/pdf'], public: false)
            : $disk->download($tender->document_path, basename($tender->document_path), $headers);
    }

    /**
     * Validated tender fields, position rows, and the server quote for them. A revision keeps its paid days and
     * may not ask for more people than its payment covers.
     *
     * @return array{0: array<string, string>, 1: list<array<string, mixed>>, 2: array<string, int>}
     */
    private function validated(Request $request, ?Tender $tender = null): array
    {
        $revision = $tender?->isPaid() ?? false;
        $custom = Package::has('custom_duration') && ! $revision;

        // Free texts of "Lainnya (isi sendiri)" are cleaned first, so text that is only control characters is empty.
        if ($request->has('positions')) {
            $request->merge(['positions' => TenderPositions::clean($request->input('positions'))]);
        }

        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'project_name' => ['required', 'string', 'max:200'],
            'location' => ['required', 'string', Rule::in(config('kabelota.locations'))],
            'description' => ['required', 'string', 'min:30', 'max:5000'],
            'days' => $custom ? ['nullable', 'integer', 'between:'.JobPrices::tenderDays().','.max(JobPrices::tenderDays(), JobPrices::maxDays())] : ['exclude'],
        ] + TenderPositions::rules(), TenderPositions::messages() + [
            'description.min' => 'Deskripsi minimal 30 karakter: lingkup pekerjaan, lokasi, dan masa pelaksanaan.',
            'days.between' => 'Lama tayang tender antara '.JobPrices::tenderDays().' dan '.JobPrices::maxDays().' hari.',
            'days.integer' => 'Isi lama tayang dengan angka hari.',
        ], [
            'title' => 'judul tender', 'project_name' => 'nama proyek', 'location' => 'lokasi', 'description' => 'deskripsi', 'days' => 'lama tayang',
        ]);

        $rows = TenderPositions::resolve($data['positions']);
        $headcount = TenderPositions::headcount($rows);
        $limit = $revision && $tender->paid_positions ? min(Tender::MAX_POSITIONS, $tender->paid_positions) : Tender::MAX_POSITIONS;
        if ($headcount > $limit) {
            throw ValidationException::withMessages(['positions' => $revision
                ? "Pembayaran tender ini mencakup {$limit} posisi. Total kuota sekarang {$headcount}; kurangi posisi atau hubungi admin."
                : "Satu tender paling banyak {$limit} posisi (jumlah kuota). Total kuota sekarang {$headcount}."]);
        }

        $quote = JobPrices::tenderQuote($headcount, $revision ? $tender->days : (isset($data['days']) ? (int) $data['days'] : null));
        $fields = collect($data)->only(['title', 'project_name', 'location', 'description'])->map(fn ($v) => trim((string) $v))->all();

        return [$fields, $rows, $quote];
    }
}
