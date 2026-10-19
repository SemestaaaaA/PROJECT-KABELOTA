<?php

namespace Tests\Feature;

use App\Filament\Resources\Talent\Pages\ListTalent;
use App\Models\AdminActivity;
use App\Models\Talent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Endorsement: admins mark a talent "Direkomendasikan HMTS" with a short quote; filterable in search. */
class EndorsementTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public static function packages(): array
    {
        return ['basic' => ['basic', false], 'standard' => ['standard', true], 'pro' => ['pro', true]];
    }

    private function admin(): User
    {
        return User::where('role', 'admin')->firstOrFail();
    }

    private function talents(): array
    {
        $endorsed = Talent::factory()->create(['name' => 'Talenta Rekom Uji', 'is_visible' => true,
            'endorsed_by' => 'Pengurus HMTS 2026', 'endorsement_note' => 'Teliti di lapangan & rapi menyusun laporan <b>harian</b>.', 'endorsed_at' => now()]);
        $plain = Talent::factory()->create(['name' => 'Talenta Biasa Uji', 'is_visible' => true]);

        return [$endorsed, $plain];
    }

    #[DataProvider('packages')]
    public function test_public_badge_quote_and_filter_follow_the_package(string $package, bool $on): void
    {
        $this->member();
        [$endorsed] = $this->talents();
        config(['kabelota.package' => $package]);

        $index = $this->get(route('talents.index', ['q' => 'Uji']))->assertOk()->assertSee('Talenta Rekom Uji');
        $show = $this->get(route('talents.show', $endorsed))->assertOk();
        foreach ([[$index, 'Direkomendasikan HMTS'], [$index, 'name="direkomendasikan"'], [$show, 'Direkomendasikan HMTS'], [$show, 'Pengurus HMTS 2026']] as [$response, $text]) {
            $on ? $response->assertSee($text, false) : $response->assertDontSee($text, false);
        }
        // The quote is escaped, never rendered as HTML.
        $on ? $show->assertSee('rapi menyusun laporan &lt;b&gt;harian&lt;/b&gt;.', false) : $show->assertDontSee('rapi menyusun laporan');
        $show->assertDontSee('<b>harian</b>', false);

        $filtered = $this->get(route('talents.index', ['q' => 'Uji', 'direkomendasikan' => 1]))->assertOk()->assertSee('Talenta Rekom Uji');
        $on ? $filtered->assertDontSee('Talenta Biasa Uji') : $filtered->assertSee('Talenta Biasa Uji');
    }

    #[DataProvider('packages')]
    public function test_admin_actions_and_filter_follow_the_package(string $package, bool $on): void
    {
        [$endorsed, $plain] = $this->talents();
        config(['kabelota.package' => $package]);
        $this->actingAs($this->admin());

        // All talents: the list opens on the "SKK perlu dicek" tab while the seeded queue has items.
        $list = Livewire::test(ListTalent::class)->set('activeTab', 'semua');
        if ($on) {
            $list->assertTableActionVisible('rekomendasi', $plain)->assertTableActionHidden('cabut_rekomendasi', $plain)
                ->assertTableActionVisible('cabut_rekomendasi', $endorsed)
                ->assertTableColumnVisible('endorsed_at')
                ->filterTable('endorsed', true)
                ->assertCanSeeTableRecords([$endorsed])->assertCanNotSeeTableRecords([$plain]);
        } else {
            $list->assertTableActionHidden('rekomendasi', $plain)->assertTableActionHidden('cabut_rekomendasi', $endorsed)
                ->assertTableColumnHidden('endorsed_at')->assertTableFilterHidden('endorsed');
        }
    }

    public function test_admin_endorses_and_removes_with_activity_log(): void
    {
        [, $plain] = $this->talents();
        $admin = $this->admin();
        $this->actingAs($admin);

        Livewire::test(ListTalent::class)
            ->callTableAction('rekomendasi', $plain, data: ['endorsed_by' => 'Ketua HMTS', 'endorsement_note' => 'Aktif di kepanitiaan dan tepat waktu.'])
            ->assertHasNoTableActionErrors();

        $plain->refresh();
        $this->assertSame('Ketua HMTS', $plain->endorsed_by);
        $this->assertSame('Aktif di kepanitiaan dan tepat waktu.', $plain->endorsement_note);
        $this->assertNotNull($plain->endorsed_at);
        $this->assertTrue($plain->isEndorsed());
        $activity = AdminActivity::where('action', 'talent_endorsed')->sole();
        $this->assertTrue($activity->subject->is($plain));
        $this->assertSame('Talenta direkomendasikan', $activity->actionLabel());
        $this->assertStringContainsString('Ketua HMTS', $activity->description);

        Livewire::test(ListTalent::class)->callTableAction('cabut_rekomendasi', $plain);
        $plain->refresh();
        $this->assertNull($plain->endorsed_at);
        $this->assertNull($plain->endorsed_by);
        $this->assertNull($plain->endorsement_note);
        $this->assertSame(1, AdminActivity::where('action', 'talent_endorsement_removed')->count());
    }

    public function test_endorsement_form_is_validated(): void
    {
        [, $plain] = $this->talents();
        $this->actingAs($this->admin());

        Livewire::test(ListTalent::class)
            ->callTableAction('rekomendasi', $plain, data: ['endorsed_by' => '', 'endorsement_note' => str_repeat('a', 301)])
            ->assertHasTableActionErrors(['endorsed_by' => 'required', 'endorsement_note' => 'max']);
        Livewire::test(ListTalent::class)
            ->callTableAction('rekomendasi', $plain, data: ['endorsed_by' => str_repeat('b', 121), 'endorsement_note' => 'Oke.'])
            ->assertHasTableActionErrors(['endorsed_by' => 'max']);

        $this->assertNull($plain->fresh()->endorsed_at);
        $this->assertSame(0, AdminActivity::where('action', 'talent_endorsed')->count());
    }

    public function test_endorsement_is_kept_when_the_package_is_downgraded(): void
    {
        [$endorsed] = $this->talents();
        config(['kabelota.package' => 'basic']);

        $this->assertFalse($endorsed->isEndorsed());
        $this->assertNotNull($endorsed->fresh()->endorsed_at);
    }
}
