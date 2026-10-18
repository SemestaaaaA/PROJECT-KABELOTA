<?php

namespace Tests\Feature\Concerns;

use App\Models\Company;
use App\Models\JobPosting;
use App\Models\Tender;
use App\Models\User;
use App\Support\TenderPositions;

/** Shared setup for the WarTender*Test files (seeded demo data: hrd@demo.kabelota.test owns a verified company). */
trait WarTenderHelpers
{
    protected function hrd(): User
    {
        return User::where('email', 'hrd@demo.kabelota.test')->firstOrFail();
    }

    protected function company(): Company
    {
        return $this->hrd()->company;
    }

    protected function admin(): User
    {
        return User::where('role', 'admin')->firstOrFail();
    }

    /** Another verified company with its own HRD account. */
    protected function otherHrd(): User
    {
        $user = User::forceCreate(['name' => 'HRD Lain', 'email' => 'hrd.lain@uji.test', 'role' => 'perusahaan', 'password' => 'password', 'email_verified_at' => now()]);
        Company::create(['user_id' => $user->id, 'name' => 'PT Tender Lain', 'type' => 'kontraktor', 'city' => 'Palu', 'status' => 'terverifikasi', 'verified_at' => now()]);

        return $user->fresh();
    }

    /**
     * The example from the client: 16 people in 12 rows (Quality Engineer x5, Inspector Engineer 1 to 3).
     *
     * @return list<array<string, mixed>>
     */
    protected static function examplePositions(): array
    {
        $row = fn (string $group, string $title, string $education, ?string $field, ?int $level, ?int $years, int $quota = 1) => [
            'group' => $group, 'title' => $title, 'education' => $education, 'skk_field' => $field,
            'skk_level' => $level, 'experience_years' => $years, 'quota' => $quota,
        ];

        return [
            $row('ahli', 'Tim Leader MK', 'S1 Teknik Sipil', 'Ahli Manajemen Konstruksi', 8, 10),
            $row('ahli', 'Ahli Arsitek Bangunan Gedung', 'S1 Arsitektur', 'Ahli Arsitek', 7, 5),
            $row('ahli', 'Ahli Struktur', 'S1 Teknik Sipil', 'Ahli Teknik Bangunan Gedung', 7, 5),
            $row('ahli', 'Ahli Geoteknik', 'S1 Teknik Sipil', 'Ahli Geoteknik', 7, 5),
            $row('ahli', 'Ahli MEP', 'S1 Teknik Mesin', 'Ahli Teknik Mekanikal', 7, 5),
            $row('sub_ahli', 'Quality Engineer', 'S1 Teknik Sipil', null, null, 3, 5),
            $row('sub_ahli', 'Quantity Engineer', 'S1 Teknik Sipil', null, null, 3),
            $row('sub_ahli', 'HSE', 'S1 Teknik Sipil', 'Ahli K3 Konstruksi', 7, 3),
            $row('sub_ahli', 'Inspector Engineer 1', 'D3 Teknik Sipil', null, null, 2),
            $row('sub_ahli', 'Inspector Engineer 2', 'D3 Teknik Sipil', null, null, 2),
            $row('sub_ahli', 'Inspector Engineer 3', 'D3 Teknik Sipil', null, null, 2),
            $row('pendukung', 'Operator Komputer', 'SMK', null, null, 1),
        ];
    }

    /**
     * Form post for a tender. Position rows are given as stored values and converted to what the form posts
     * (a known option, or Lainnya plus the text in {field}_other) unless $raw. Malformed rows pass through as is.
     *
     * @return array<string, mixed>
     */
    protected function tenderPayload(array $overrides = [], bool $raw = false): array
    {
        $payload = $overrides + [
            'title' => 'Konsultan MK Gedung Rawat Inap RSUD Undata',
            'project_name' => 'Pembangunan Gedung Rawat Inap RSUD Undata Tahap II',
            'location' => 'Palu',
            'description' => 'Kebutuhan tenaga ahli dan pendukung untuk paket manajemen konstruksi gedung rawat inap selama masa pelaksanaan.',
            'positions' => self::examplePositions(),
        ];
        if (! $raw && is_array($payload['positions'])) {
            $payload['positions'] = array_map(fn ($row) => is_array($row) ? self::formRow($row) : $row, $payload['positions']);
        }

        return $payload;
    }

    /** A stored-shape row as the form posts it. Non-string values (tampering tests) are left untouched. */
    protected static function formRow(array $row): array
    {
        foreach (array_keys(TenderPositions::CHOICES) as $field) {
            $value = $row[$field] ?? null;
            if ($value === null || $value === '' || ! is_scalar($value)) {
                continue;
            }
            $form = TenderPositions::toForm([$field => $value]);
            $row[$field] = $form[$field];
            if ($form[$field.'_other'] !== '') {
                $row[$field.'_other'] = $form[$field.'_other'];
            }
        }

        return $row;
    }

    /** A tender made straight in the database (bypassing the form), with the example positions. */
    protected function makeTender(?Company $company = null, array $attributes = [], ?array $positions = null): Tender
    {
        $company ??= $this->company();
        $tender = $company->tenders()->create($attributes + [
            'title' => 'Tender Uji', 'project_name' => 'Proyek Uji', 'location' => 'Palu',
            'description' => 'Deskripsi tender uji yang cukup panjang untuk lolos validasi formulir.',
            'status' => 'draf', 'price' => 750000, 'days' => 30,
        ]);
        TenderPositions::sync($tender, $positions ?? self::examplePositions());

        return $tender->fresh();
    }

    /** Position rows of a tender, also when the STANDALONE scope would hide them. */
    protected function positionsOf(Tender $tender)
    {
        return JobPosting::withoutGlobalScope(JobPosting::STANDALONE)->where('tender_id', $tender->id)->orderBy('sort_order')->get();
    }
}
