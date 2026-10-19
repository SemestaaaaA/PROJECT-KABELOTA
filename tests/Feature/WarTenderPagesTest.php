<?php

namespace Tests\Feature;

use App\Models\Tender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\WarTenderHelpers;
use Tests\TestCase;

/** Tender Proyek pages: step indicator, status badges with icon and text, kelompok cards, notes, example tender. */
class WarTenderPagesTest extends TestCase
{
    use RefreshDatabase;
    use WarTenderHelpers;

    protected bool $seed = true;

    private function states(Tender $tender): array
    {
        return array_column($tender->steps(), 'state', 'key');
    }

    public function test_steps_follow_the_status(): void
    {
        $paid = ['payment_proof_path' => 'tender-proofs/b.jpg', 'submitted_at' => now()];
        $cases = [
            'draf' => [[], ['draf' => 'current', 'kirim' => 'todo', 'antrean' => 'todo', 'verifikasi' => 'todo', 'tayang' => 'todo', 'selesai' => 'todo']],
            'menunggu' => [$paid + ['queue_number' => 3], ['draf' => 'done', 'kirim' => 'done', 'antrean' => 'current', 'verifikasi' => 'todo', 'tayang' => 'todo', 'selesai' => 'todo']],
            'perlu_revisi' => [$paid, ['draf' => 'done', 'kirim' => 'done', 'antrean' => 'done', 'verifikasi' => 'warn', 'tayang' => 'todo', 'selesai' => 'todo']],
            'ditolak' => [$paid, ['draf' => 'done', 'kirim' => 'done', 'antrean' => 'done', 'verifikasi' => 'bad', 'tayang' => 'todo', 'selesai' => 'todo']],
            'aktif' => [$paid + ['approved_at' => now(), 'closes_at' => now()->addDays(30)], ['draf' => 'done', 'kirim' => 'done', 'antrean' => 'done', 'verifikasi' => 'done', 'tayang' => 'current', 'selesai' => 'todo']],
            'ditutup' => [$paid + ['closed_at' => now()], ['draf' => 'done', 'kirim' => 'done', 'antrean' => 'done', 'verifikasi' => 'done', 'tayang' => 'done', 'selesai' => 'done']],
            'kedaluwarsa' => [$paid, ['draf' => 'done', 'kirim' => 'done', 'antrean' => 'done', 'verifikasi' => 'done', 'tayang' => 'done', 'selesai' => 'done']],
        ];
        foreach ($cases as $status => [$attributes, $expected]) {
            $this->assertSame($expected, $this->states($this->makeTender(attributes: ['status' => $status] + $attributes)), $status);
        }

        $this->assertSame('off', $this->states($this->makeTender(attributes: ['status' => 'dibatalkan']))['draf']);
        $this->assertSame('off', $this->states($this->makeTender(attributes: ['status' => 'dibatalkan'] + $paid))['antrean']);
        $this->assertSame('Nomor 3', collect($this->makeTender(attributes: ['status' => 'menunggu', 'queue_number' => 3] + $paid)->steps())->firstWhere('key', 'antrean')['note']);
        $this->assertSame(['Draf', 'Kirim', 'Antrean', 'Verifikasi', 'Tayang', 'Selesai'], array_column($this->makeTender()->steps(), 'label'));
    }

    public function test_every_status_badge_has_an_icon_and_text(): void
    {
        foreach (array_keys(Tender::STATUSES) as $status) {
            $tender = $this->makeTender(attributes: ['status' => $status, 'title' => 'Tender '.$status] + ($status === 'draf' ? [] : ['payment_proof_path' => 'tender-proofs/b.jpg']));
            $response = $this->actingAs($this->hrd())->get(route('company.tenders.show', $tender))->assertOk()
                ->assertSee('data-status="'.$status.'"', false)
                ->assertSee('ph '.Tender::STATUS_ICONS[$status], false)
                ->assertSee(Tender::STATUSES[$status]);
            // A finished tender has every step done and no current one.
            in_array($status, ['ditutup', 'kedaluwarsa'], true)
                ? $response->assertDontSee('aria-current="step"', false)
                : $response->assertSee('aria-current="step"', false);
        }
    }

    public function test_the_sixteen_position_example_renders_as_the_fixed_package(): void
    {
        $tender = $this->makeTender();

        $response = $this->actingAs($this->hrd())->get(route('company.tenders.show', $tender))->assertOk();
        foreach (self::examplePositions() as $row) {
            $response->assertSee($row['title']);
        }
        $response->assertSee('16 orang dalam 12 posisi')
            ->assertSeeInOrder(['grp-ahli', '5 orang · 5 posisi', 'grp-sub_ahli', '10 orang · 6 posisi', 'grp-pendukung', '1 orang · 1 posisi'], false)
            ->assertSee('Paket Tender Proyek sampai 20 posisi')->assertSee('Rp750.000')
            ->assertSee('Tahap tender');

        $this->get(route('company.tenders.edit', $tender))->assertOk()
            ->assertSee('grp-ahli', false)->assertSee('grp-sub_ahli', false)->assertSee('grp-pendukung', false)
            ->assertSee('Tambahan posisi')->assertSee('Tambahan hari tayang');
    }

    public function test_revision_note_and_reject_reason_are_prominent(): void
    {
        $paid = ['payment_proof_path' => 'tender-proofs/b.jpg'];
        $rev = $this->makeTender(attributes: ['title' => 'Tender Revisi', 'status' => 'perlu_revisi', 'revision_note' => 'Lampirkan KAK yang ditandatangani PPK.'] + $paid);
        $rej = $this->makeTender(attributes: ['title' => 'Tender Ditolak', 'status' => 'ditolak', 'reject_reason' => 'Persyaratan Kualifikasi bukan milik perusahaan ini.'] + $paid);
        $this->actingAs($this->hrd());

        $this->get(route('company.tenders.show', $rev))->assertSee('Admin meminta revisi')->assertSee('Lampirkan KAK yang ditandatangani PPK.')->assertSee('Perbaiki tender');
        $this->get(route('company.tenders.edit', $rev))->assertSee('Lampirkan KAK yang ditandatangani PPK.');
        $this->get(route('company.tenders.index', ['tab' => 'aktif']))->assertSee('Catatan admin:')->assertSee('Lampirkan KAK yang ditandatangani PPK.');
        $this->get(route('company.tenders.show', $rej))->assertSee('Tender ditolak')->assertSee('Persyaratan Kualifikasi bukan milik perusahaan ini.');
        $this->get(route('company.tenders.index', ['tab' => 'riwayat']))->assertSee('Alasan ditolak:')->assertSee('Persyaratan Kualifikasi bukan milik perusahaan ini.');
    }

    public function test_empty_states(): void
    {
        $this->actingAs($this->hrd())->get(route('company.tenders.index'))->assertOk()
            ->assertSee('Belum ada Tender Proyek')->assertSee('Isi posisi per kelompok');

        $this->makeTender();
        $this->get(route('company.tenders.index', ['tab' => 'riwayat']))->assertSee('Tidak ada tender di tab ini');

        $only = $this->makeTender(positions: [['group' => 'ahli', 'title' => 'Tim Leader MK', 'quota' => 1]]);
        $this->get(route('company.tenders.show', $only))->assertSee('Tidak ada posisi di kelompok ini.');
    }
}
