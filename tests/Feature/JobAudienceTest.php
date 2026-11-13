<?php

namespace Tests\Feature;

use App\Enums\Availability;
use App\Filament\Resources\JobPostings\Pages\ListJobPostings;
use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\Talent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Who may apply: Magang = mahasiswa, Tenaga Ahli = alumni, Reguler = both unless the company turns students off. */
class JobAudienceTest extends TestCase
{
    /** Each fake transfer slip gets its own size, so it is a different file (one slip pays once, K-15). */
    private static int $slips = 0;

    use RefreshDatabase;

    protected bool $seed = true;

    private function hrd(): User
    {
        return User::where('email', 'hrd@demo.kabelota.test')->firstOrFail();
    }

    private function postJob(array $data = []): TestResponse
    {
        Storage::fake('local');

        return $this->actingAs($this->hrd())->post('/lowongan/pasang', $data + [
            'title' => 'Lowongan Audiens Uji', 'location' => 'Palu', 'duration_months' => 6,
            'description' => 'Mengawasi pekerjaan jalan dan menyusun laporan harian untuk paket uji coba.',
            'package' => 'reguler', 'payment_proof' => UploadedFile::fake()->image('bukti.jpg', 10 + self::$slips++),
        ]);
    }

    private function job(): JobPosting
    {
        return JobPosting::where('title', 'Lowongan Audiens Uji')->latest('id')->firstOrFail();
    }

    /** @return array{0: User, 1: Talent} */
    private function talent(string $type): array
    {
        $user = User::factory()->create(['role' => 'talenta']);
        $factory = Talent::factory();
        $talent = ($type === 'mahasiswa' ? $factory->student() : $factory)->create(['user_id' => $user->id, 'availability' => Availability::Tersedia]);

        return [$user, $talent];
    }

    private function openJob(string $audience, string $package = 'reguler'): JobPosting
    {
        return $this->hrd()->company->jobPostings()->create([
            'title' => 'Lowongan Tayang '.$audience, 'package' => $package, 'audience' => $audience, 'location' => 'Palu', 'duration_months' => 3,
            'description' => 'Lowongan contoh untuk menguji siapa yang boleh melamar.', 'status' => 'aktif', 'closes_at' => today()->addDays(10),
        ]);
    }

    public static function packages(): array
    {
        return [
            'magang' => ['magang', 'mahasiswa'],
            'reguler' => ['reguler', 'semua'],
            'tenaga ahli' => ['tenaga_ahli', 'alumni'],
        ];
    }

    #[DataProvider('packages')]
    public function test_server_sets_the_audience_from_the_package(string $package, string $audience): void
    {
        $this->postJob(['package' => $package])->assertSessionHasNoErrors();

        $this->assertSame($audience, $this->job()->audience);
    }

    public function test_reguler_switch_off_means_alumni_only(): void
    {
        $this->postJob(['accept_students' => '0'])->assertSessionHasNoErrors();
        $this->assertSame('alumni', $this->job()->audience);

        $this->postJob(['accept_students' => '1'])->assertSessionHasNoErrors();
        $this->assertSame('semua', $this->job()->audience);
    }

    public function test_tampered_input_is_ignored(): void
    {
        // The switch means nothing outside Reguler, and the audience itself is never taken from the form.
        $this->postJob(['package' => 'magang', 'accept_students' => '0', 'audience' => 'alumni'])->assertSessionHasNoErrors();
        $this->assertSame('mahasiswa', $this->job()->audience);

        $this->postJob(['package' => 'tenaga_ahli', 'accept_students' => '1', 'audience' => 'semua'])->assertSessionHasNoErrors();
        $this->assertSame('alumni', $this->job()->audience);

        $this->postJob(['package' => 'reguler', 'audience' => 'mahasiswa'])->assertSessionHasNoErrors();
        $this->assertSame('semua', $this->job()->audience);

        $this->postJob(['package' => 'reguler', 'accept_students' => ['x']])->assertSessionHasErrors('accept_students');
    }

    public function test_wizard_shows_the_switch_and_who_can_apply(): void
    {
        $this->actingAs($this->hrd())->get('/lowongan/pasang')->assertOk()
            ->assertSee('Terima pelamar mahasiswa')
            ->assertSee('name="accept_students"', false)
            ->assertSee('Bisa dilamar oleh')
            ->assertSee('Alumni dan mahasiswa');
    }

    public function test_server_refuses_a_talent_of_the_wrong_type(): void
    {
        [$student] = $this->talent('mahasiswa');
        [$alumnus] = $this->talent('alumni');
        $alumniOnly = $this->openJob('alumni', 'tenaga_ahli');
        $studentsOnly = $this->openJob('mahasiswa', 'magang');
        $both = $this->openJob('semua');

        $this->actingAs($student)->post(route('jobs.apply', $alumniOnly))->assertStatus(422)->assertSee('Lowongan ini khusus alumni');
        $this->actingAs($alumnus)->post(route('jobs.apply', $studentsOnly))->assertStatus(422)->assertSee('Lowongan ini khusus mahasiswa');
        $this->assertSame(0, JobApplication::whereIn('job_posting_id', [$alumniOnly->id, $studentsOnly->id])->count());

        $this->actingAs($student)->post(route('jobs.apply', $both))->assertRedirect('/lamaran');
        $this->actingAs($alumnus)->post(route('jobs.apply', $both))->assertRedirect('/lamaran');
        $this->actingAs($student)->post(route('jobs.apply', $studentsOnly))->assertRedirect('/lamaran');
        $this->assertSame(3, JobApplication::whereIn('job_posting_id', [$both->id, $studentsOnly->id])->count());
    }

    public function test_badges_on_cards_detail_and_company_list(): void
    {
        $this->member();
        $alumniOnly = $this->openJob('alumni');
        $both = $this->openJob('semua');

        $this->get('/lowongan')->assertOk()
            ->assertSee('data-audience="alumni"', false)->assertSee('Untuk alumni')
            ->assertSee('data-audience="semua"', false)->assertSee('Alumni dan mahasiswa');
        $this->get(route('jobs.show', $alumniOnly))->assertOk()->assertSee('data-audience="alumni"', false);
        $this->get(route('jobs.show', $both))->assertOk()->assertSee('data-audience="semua"', false);
        $this->actingAs($this->hrd())->get(route('company.jobs'))->assertOk()
            ->assertSee('data-audience="alumni"', false)->assertSee('data-audience="semua"', false);
    }

    public function test_mismatched_talent_sees_a_disabled_lamar_button_with_the_reason(): void
    {
        [$student] = $this->talent('mahasiswa');
        $alumniOnly = $this->openJob('alumni');

        $this->actingAs($student)->get(route('jobs.show', $alumniOnly))->assertOk()
            ->assertSee('Khusus alumni')
            ->assertSee('disabled', false)
            ->assertDontSee(route('jobs.apply', $alumniOnly), false);

        $this->actingAs($student)->get(route('jobs.show', $this->openJob('semua')))->assertOk()->assertDontSee('Khusus alumni');
    }

    public function test_filter_on_lowongan_and_existing_filters_still_work(): void
    {
        $this->member();
        $alumniOnly = $this->openJob('alumni');
        $studentsOnly = $this->openJob('mahasiswa', 'magang');
        $both = $this->openJob('semua');

        $this->get('/lowongan?untuk=mahasiswa')->assertOk()
            ->assertSee($studentsOnly->title)->assertSee($both->title)->assertDontSee($alumniOnly->title);
        $this->get('/lowongan?untuk=alumni')->assertOk()
            ->assertSee($alumniOnly->title)->assertSee($both->title)->assertDontSee($studentsOnly->title);
        $this->get('/lowongan?untuk=alumni&paket=magang')->assertOk()->assertDontSee($studentsOnly->title)->assertDontSee($alumniOnly->title);
        $this->get('/lowongan?untuk=dosen')->assertSessionHasErrors('untuk');
        $this->get('/lowongan')->assertOk()->assertSee('name="untuk"', false);
    }

    public function test_existing_postings_are_backfilled_from_their_package(): void
    {
        $this->assertTrue(Schema::hasColumn('job_postings', 'audience'));
        $this->assertSame(0, JobPosting::where('package', 'magang')->where('audience', '!=', 'mahasiswa')->count());
        $this->assertSame(0, JobPosting::where('package', 'tenaga_ahli')->where('audience', '!=', 'alumni')->count());
        $this->assertSame(0, JobPosting::where('package', 'reguler')->where('audience', '!=', 'semua')->count());

        // The migration fills rows that existed before it ran.
        $migration = require database_path('migrations/2026_10_18_000007_add_audience_to_job_postings.php');
        $migration->down();
        $id = DB::table('job_postings')->insertGetId([
            'company_id' => $this->hrd()->company->id, 'title' => 'Lama', 'package' => 'magang', 'location' => 'Palu', 'duration_months' => 3,
            'description' => 'Lowongan lama', 'status' => 'aktif', 'closes_at' => today()->addDays(5), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $migration->up();
        $this->assertSame('mahasiswa', DB::table('job_postings')->where('id', $id)->value('audience'));
    }

    public function test_changing_the_package_moves_the_audience(): void
    {
        $job = $this->openJob('mahasiswa', 'magang');
        $job->update(['package' => 'tenaga_ahli']);
        $this->assertSame('alumni', $job->fresh()->audience);

        // A Reguler posting keeps the company's choice while the package stays.
        $reguler = $this->openJob('alumni');
        $reguler->update(['title' => 'Judul baru']);
        $this->assertSame('alumni', $reguler->fresh()->audience);
    }

    public function test_seeded_applications_respect_the_audience(): void
    {
        $mismatched = JobApplication::with(['jobPosting', 'talent'])->get()->reject(fn (JobApplication $a) => $a->jobPosting->acceptsTalent($a->talent));

        $this->assertCount(0, $mismatched);
    }

    public function test_admin_list_shows_the_audience(): void
    {
        $job = $this->openJob('alumni');
        $this->actingAs(User::where('role', 'admin')->firstOrFail());

        Livewire::test(ListJobPostings::class)->assertTableColumnExists('audience')
            ->assertTableColumnFormattedStateSet('audience', 'Untuk alumni', $job);
    }
}
