<?php

namespace Tests\Feature\Security;

use App\Models\Talent;
use App\Support\HmtsExport;
use App\Support\Invoice;
use App\Support\ProfilePdf;
use App\Support\TenderReport;

/**
 * Generated files are a second way in: HTML smuggled into a PDF can make dompdf read local files (.env) or call the
 * network, and a CSV cell starting with "=" runs as a formula when the admin opens the export in Excel.
 */
class FileOutputTest extends SecurityTestCase
{
    /** Markup that would make dompdf fetch a local file or a cloud metadata URL if it were rendered as HTML. */
    private const PDF_PAYLOADS = [
        '<img src="file:///etc/passwd">',
        '<img src="../../.env">',
        '<link rel="stylesheet" href="/.env">',
        '<img src="http://169.254.169.254/latest/meta-data/">',
        '<iframe src="file:///etc/hosts"></iframe>',
        '<script>app.alert(1)</script>',
    ];

    public function test_profile_pdf_prints_user_text_as_text(): void
    {
        $talent = Talent::factory()->create(['is_visible' => true, 'name' => 'Uji PDF '.self::PDF_PAYLOADS[0], 'headline' => self::PDF_PAYLOADS[3], 'bio' => implode(' ', self::PDF_PAYLOADS)]);

        $this->assertNoLiveMarkup(ProfilePdf::html($talent), 'profil PDF');
        $this->assertStringStartsWith('%PDF', (string) ProfilePdf::download($talent)->getContent());
    }

    public function test_tender_report_and_invoice_print_user_text_as_text(): void
    {
        $company = $this->hrd()->company;
        $company->forceFill(['name' => 'PT '.self::PDF_PAYLOADS[1]])->save();
        $tender = $this->someTender($company, ['title' => 'Tender '.self::PDF_PAYLOADS[4], 'description' => implode(' ', self::PDF_PAYLOADS), 'status' => 'ditutup']);
        $job = $this->someJob($company);
        $job->forceFill(['title' => 'Lowongan '.self::PDF_PAYLOADS[2]])->save();

        $this->assertNoLiveMarkup(TenderReport::html($tender->fresh()), 'laporan tender');
        $this->assertNoLiveMarkup(Invoice::forTender($tender->fresh())->html(), 'invoice tender');
        $this->assertNoLiveMarkup(Invoice::forJob($job->fresh())->html(), 'invoice lowongan');
    }

    public function test_pdf_engine_cannot_reach_files_or_the_network(): void
    {
        $this->assertSame(realpath(base_path()), realpath((string) config('dompdf.options.chroot')));
        foreach (['ProfilePdf', 'TenderReport', 'Invoice'] as $class) {
            $source = (string) file_get_contents(app_path("Support/$class.php"));
            $this->assertStringContainsString("'isRemoteEnabled' => false", $source, "$class menyalakan akses jaringan dompdf");
            $this->assertStringContainsString("'isJavascriptEnabled' => false", $source, "$class menyalakan JavaScript dompdf");
        }
        $raw = array_values(array_filter(glob(resource_path('views/pdf/*.blade.php')) ?: [], fn ($f) => str_contains((string) file_get_contents($f), '{!!')));
        $this->assertSame([], $raw, 'Template PDF mencetak teks mentah dengan {!! !!}.');
    }

    public function test_csv_export_neutralises_formulas(): void
    {
        foreach (['=HYPERLINK("http://evil.example","klik")', '=cmd|\' /C calc\'!A0', '+62 812', '-2+3', '@SUM(1+1)', "\t=1", "\r=1"] as $cell) {
            $this->assertStringStartsWith("'", HmtsExport::safe($cell), 'Sel CSV tetap dijalankan sebagai formula: '.json_encode($cell));
        }
        $this->assertSame('Budi, S.T.', HmtsExport::safe('Budi, S.T.'));

        $talent = Talent::factory()->create(['type' => 'alumni', 'is_visible' => true, 'hmts_share_consent' => true, 'name' => '=HYPERLINK("http://evil.example")']);
        ob_start();
        HmtsExport::download(['only_consent' => true])->sendContent();
        $csv = (string) ob_get_clean();

        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertDoesNotMatchRegularExpression('/(^|,|\n)"?=HYPERLINK/', $csv, 'Nama talenta diekspor sebagai formula.');
        $this->assertNotNull($talent);
    }

    private function assertNoLiveMarkup(string $html, string $context): void
    {
        foreach (['<img src="file:', '<img src="../', '<img src="http://169', '<link rel="stylesheet" href="/.env', '<iframe', '<script>app.alert'] as $live) {
            $this->assertStringNotContainsString($live, $html, "Markup pengguna dirender hidup di $context: $live");
        }
        $this->assertStringContainsString('&lt;', $html, "Teks uji tidak muncul di $context, jadi tes ini tidak membuktikan apa-apa.");
    }
}
