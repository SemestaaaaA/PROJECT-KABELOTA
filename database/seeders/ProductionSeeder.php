<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

/** Production: one admin account, nothing else. Safe to run more than once. */
class ProductionSeeder extends Seeder
{
    public function run(): void
    {
        $password = config('kabelota.admin_password');

        if (blank($password) || strlen($password) < 12) {
            throw new \RuntimeException('Isi KABELOTA_ADMIN_PASSWORD (minimal 12 karakter) di .env sebelum seeding produksi.');
        }

        // The deploy templates in the repo carry example passwords; anyone who reads the repo knows them.
        if (self::looksLikeTemplate($password)) {
            throw new \RuntimeException('KABELOTA_ADMIN_PASSWORD masih berisi contoh dari templat. Buat sandi baru yang acak.');
        }

        User::firstOrCreate(
            ['email' => config('kabelota.admin_email')],
            ['name' => 'Admin Kabelota', 'role' => 'admin', 'password' => $password, 'email_verified_at' => now()],
        );
    }

    /** Example values from deploy/railway/*.env, the docs and common defaults. */
    public static function looksLikeTemplate(string $password): bool
    {
        $p = strtolower($password);

        return str_contains($p, 'minimal-12')
            || str_contains($p, 'sandi-admin')
            || str_starts_with($p, 'password')
            || str_contains($p, 'changeme')
            || str_contains($p, 'kabelota123');
    }
}
