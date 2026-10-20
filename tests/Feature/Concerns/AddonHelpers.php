<?php

namespace Tests\Feature\Concerns;

use App\Models\Company;
use App\Models\Talent;
use App\Models\User;

/** Shared setup for the add-on tests (seeded demo data: hrd@demo.kabelota.test owns a verified company). */
trait AddonHelpers
{
    protected function hrd(): User
    {
        return User::where('email', 'hrd@demo.kabelota.test')->firstOrFail();
    }

    protected function otherHrd(string $email = 'hrd.lain@uji.test'): User
    {
        $user = User::forceCreate(['name' => 'HRD Lain', 'email' => $email, 'role' => 'perusahaan', 'password' => 'password', 'email_verified_at' => now()]);
        Company::create(['user_id' => $user->id, 'name' => 'PT Lain '.$user->id, 'type' => 'kontraktor', 'city' => 'Palu', 'status' => 'terverifikasi', 'verified_at' => now()]);

        return $user->fresh();
    }

    /** An accepted team member of $company (account without its own company). */
    protected function teamMember(Company $company, string $email = 'anggota@uji.test'): User
    {
        $user = User::forceCreate(['name' => 'Anggota Tim', 'email' => $email, 'role' => 'perusahaan', 'password' => 'password', 'email_verified_at' => now()]);
        $company->members()->create(['user_id' => $user->id, 'email' => $email, 'role' => 'anggota', 'invited_at' => now(), 'accepted_at' => now()]);

        return $user->fresh();
    }

    protected function visibleTalent(array $attrs = []): Talent
    {
        return Talent::factory()->create($attrs + ['is_visible' => true, 'type' => 'alumni']);
    }

    protected function addons(array $keys): void
    {
        config(['kabelota.addons' => $keys]);
    }
}
