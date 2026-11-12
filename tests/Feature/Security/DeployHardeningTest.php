<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Database\Seeders\ProductionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Deploy-time mistakes an attacker can exploit: template secrets left in place. */
class DeployHardeningTest extends TestCase
{
    use RefreshDatabase;

    /** The example values shipped in deploy/railway/*.env and the docs; a server must never run with them. */
    public static function templatePasswords(): array
    {
        return [
            'template produksi' => ['sandi-admin-minimal-12-karakter'],
            'template qa' => ['ganti-sandi-admin-minimal-12'],
            'kata umum' => ['password12345'],
            'variasi huruf besar' => ['Sandi-Admin-Minimal-12-Karakter'],
        ];
    }

    #[DataProvider('templatePasswords')]
    public function test_production_seeder_refuses_template_admin_passwords(string $password): void
    {
        config(['kabelota.admin_password' => $password, 'kabelota.admin_email' => 'admin@contoh.id']);

        try {
            (new ProductionSeeder)->run();
            $this->fail('Seeder menerima sandi contoh: '.$password);
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('KABELOTA_ADMIN_PASSWORD', $e->getMessage());
        }
        $this->assertSame(0, User::where('email', 'admin@contoh.id')->count());
    }

    public function test_production_seeder_accepts_a_real_password(): void
    {
        config(['kabelota.admin_password' => 'Kq7!vR2#pLm9xW', 'kabelota.admin_email' => 'admin@contoh.id']);

        (new ProductionSeeder)->run();

        $this->assertSame(1, User::where('email', 'admin@contoh.id')->where('role', 'admin')->count());
    }
}
