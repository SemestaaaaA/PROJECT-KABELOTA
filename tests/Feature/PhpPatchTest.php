<?php

namespace Tests\Feature;

use App\Support\PhpPatch;
use Tests\TestCase;

class PhpPatchTest extends TestCase
{
    public function test_patched_releases_pass_per_branch(): void
    {
        foreach (['8.5.12', '8.4.27', '8.3.36', '8.2.35', '8.4.30'] as $v) {
            $this->assertTrue(PhpPatch::status($v)['ok'], $v);
        }
    }

    public function test_vulnerable_and_unsupported_releases_fail(): void
    {
        foreach (['8.5.11', '8.4.26', '8.4.6', '8.3.35', '8.2.34', '8.1.30', '7.4.33'] as $v) {
            $r = PhpPatch::status($v);
            $this->assertFalse($r['ok'], $v);
            $this->assertStringContainsString($v, $r['message']);
        }
    }

    public function test_the_runtime_check_reports_the_running_version(): void
    {
        $this->assertStringContainsString(PHP_VERSION, PhpPatch::status()['message']);
    }
}
