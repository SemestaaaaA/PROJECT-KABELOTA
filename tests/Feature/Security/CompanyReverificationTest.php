<?php

namespace Tests\Feature\Security;

use App\Models\Company;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/**
 * K-07: the "terverifikasi" badge belongs to the identity the admin checked. Changing the name, NIB or legal document
 * sends a verified company back to the queue; other edits (about, contact, logo) keep the badge.
 */
class CompanyReverificationTest extends SecurityTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        Notification::fake();
    }

    private function payload(Company $c, array $override = []): array
    {
        return $override + [
            'name' => $c->name, 'type' => $c->type, 'city' => $c->city, 'nib' => $c->nib, 'website' => $c->website,
            'about' => $c->about, 'contact_name' => $c->contact_name, 'contact_phone' => $c->contact_phone,
        ];
    }

    private function verifiedCompany(): array
    {
        $hrd = $this->hrd();
        $company = $hrd->company;
        $company->forceFill(['status' => 'terverifikasi', 'verified_at' => now(), 'nib' => '1234567890123', 'legal_doc_path' => 'legal-docs/lama.pdf'])->save();

        return [$hrd, $company->fresh()];
    }

    public function test_identity_changes_send_a_verified_company_back_to_the_queue(): void
    {
        foreach ([
            'nama' => fn (Company $c) => ['name' => 'PT Identitas Lain Sejahtera'],
            'NIB' => fn (Company $c) => ['nib' => '9999999999999'],
            'dokumen' => fn (Company $c) => ['legal_doc' => UploadedFile::fake()->create('nib-baru.pdf', 20, 'application/pdf')],
        ] as $label => $change) {
            [$hrd, $company] = $this->verifiedCompany();
            $this->actingAs($hrd)->post(route('company.profile.update'), $this->payload($company, $change($company)))->assertSessionHasNoErrors();

            $fresh = $company->fresh();
            $this->assertSame('menunggu', $fresh->status, "Ganti $label tetap terverifikasi.");
            $this->assertNull($fresh->verified_at);
        }
    }

    public function test_other_edits_keep_the_badge(): void
    {
        [$hrd, $company] = $this->verifiedCompany();
        $this->actingAs($hrd)->post(route('company.profile.update'), $this->payload($company, [
            'about' => 'Profil baru yang lebih lengkap.', 'contact_phone' => '081200000000', 'name' => '  '.$company->name.' ', 'nib' => ' '.$company->nib,
        ]))->assertSessionHasNoErrors();

        $this->assertSame('terverifikasi', $company->fresh()->status);
    }
}
