<?php

namespace Tests\Feature;

use Tests\TestCase;

/** Every message Laravel can show must exist in Indonesian, so nothing falls back to English. */
class TranslationCoverageTest extends TestCase
{
    public function test_indonesian_files_cover_every_framework_key(): void
    {
        $base = base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/');
        foreach (['validation', 'auth', 'passwords', 'pagination'] as $file) {
            $en = require $base.$file.'.php';
            $id = require lang_path("id/{$file}.php");
            $this->assertSame([], array_values(array_diff(array_keys($en), array_keys($id))), "lang/id/{$file}.php kurang kunci.");
        }
    }

    public function test_locale_defaults_to_indonesian(): void
    {
        $this->assertSame('id', config('app.locale'));
        $this->assertSame('id', config('app.fallback_locale'));
    }

    public function test_upload_and_confirmation_errors_are_indonesian(): void
    {
        foreach (['image', 'mimes', 'unique', 'confirmed', 'uploaded', 'exists'] as $rule) {
            $this->assertDoesNotMatchRegularExpression('/\b(The|field|must|has already)\b/', __("validation.$rule"), "validation.$rule masih berbahasa Inggris.");
        }
    }
}
