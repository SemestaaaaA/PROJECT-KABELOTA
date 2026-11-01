<?php

namespace Tests\Feature\Security;

use App\Models\Company;
use App\Models\JobPosting;
use App\Models\Talent;
use App\Models\Tender;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Concerns\WarTenderHelpers;
use Tests\TestCase;

/** Shared setup for the pentest suite (seeded in-memory database only; nothing here touches a real server). */
abstract class SecurityTestCase extends TestCase
{
    use RefreshDatabase;
    use WarTenderHelpers;

    protected bool $seed = true;

    /** Classic injection strings: tautologies, stacked queries, UNION, time delays, quotes, backslashes, encodings. */
    public const SQLI = [
        "' OR 1=1--",
        "' OR '1'='1",
        "'; DROP TABLE users;--",
        '1; DROP TABLE talents;--',
        '1 UNION SELECT id,email,password,role,1,1,1,1 FROM users--',
        "' UNION SELECT NULL,password,NULL FROM users--",
        "1' AND SLEEP(3)--",
        "1' AND BENCHMARK(5000000,MD5(1))--",
        '1; SELECT pg_sleep(3)--',
        '" OR ""="',
        '\\',
        "\\' OR 1=1--",
        '%27 OR 1=1--',
        "') OR ('1'='1",
        "%' OR '%'='",
    ];

    /** Fragments a database error would leak into a page. */
    private const SQL_ERRORS = ['SQLSTATE', 'QueryException', 'syntax error', 'Illuminate\\Database', 'no such column', 'no such table', 'near "', 'PDOException', 'Stack trace'];

    /** @var array<string, int> */
    private array $before = [];

    protected function snapshot(): void
    {
        $this->before = $this->counts();
    }

    /** Row counts of every table, so a stacked "DROP/DELETE" would show up as a change. */
    protected function counts(): array
    {
        $counts = [];
        foreach (Schema::getTableListing() as $table) {
            $name = str_contains($table, '.') ? substr($table, strrpos($table, '.') + 1) : $table;
            $counts[$name] = DB::table($name)->count();
        }

        return $counts;
    }

    protected function assertDatabaseUntouched(): void
    {
        $this->assertSame($this->before, $this->counts(), 'Jumlah baris atau tabel berubah setelah muatan SQLi.');
        $this->assertTrue(Schema::hasTable('users') && Schema::hasTable('talents'));
    }

    /** No 5xx, no SQL text in the body. */
    protected function assertSafe(TestResponse $response, string $context): void
    {
        $this->assertLessThan(500, $response->getStatusCode(), "5xx pada {$context}");
        $body = (string) $response->getContent();
        foreach (self::SQL_ERRORS as $needle) {
            $this->assertStringNotContainsString($needle, $body, "Pesan SQL bocor pada {$context}");
        }
    }

    protected function admin(): User
    {
        return User::where('role', 'admin')->firstOrFail();
    }

    protected function talentUser(array $talent = []): User
    {
        $user = User::factory()->create(['role' => 'talenta']);
        Talent::factory()->create($talent + ['user_id' => $user->id, 'is_visible' => true]);

        return $user->fresh();
    }

    /** A verified company with its own HRD login, apart from the demo one. */
    protected function rivalCompany(): User
    {
        return $this->otherHrd();
    }

    protected function someJob(Company $company): JobPosting
    {
        return JobPosting::create([
            'company_id' => $company->id, 'title' => 'Lowongan Uji Keamanan', 'package' => 'reguler', 'status' => 'aktif',
            'description' => 'Deskripsi lowongan uji keamanan yang cukup panjang untuk lolos validasi.',
            'location' => 'Palu', 'closes_at' => today()->addDays(10), 'duration_months' => 6,
        ]);
    }

    protected function someTender(?Company $company = null, array $attrs = []): Tender
    {
        return $this->makeTender($company, $attrs + ['status' => 'aktif', 'approved_at' => now()->subDay(), 'closes_at' => today()->addDays(20)]);
    }
}
