<?php

namespace Tests\Feature;

use Illuminate\Support\Str;
use Livewire\Component;
use ReflectionClass;
use ReflectionProperty;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * A public property named after a $wire method (e.g. `on`) is shadowed in the browser: `wire:model="on"` reads the
 * function, so a checkbox shows ticked while the server holds false, and saving changes nothing. This broke the
 * "Mode gratis" switch on production.
 */
class LivewireReservedNamesTest extends TestCase
{
    private const RESERVED = ['on', 'get', 'set', 'call', 'watch', 'entangle', 'refresh', 'commit', 'dispatch', 'dispatchTo', 'dispatchSelf', 'upload', 'uploadMultiple', 'removeUpload', 'cancelUpload', 'intercept', 'hook', 'island', 'js', 'el', 'id', 'parent', 'toggle'];

    public function test_no_component_has_a_public_property_named_after_a_wire_method(): void
    {
        $offenders = [];
        foreach ((new Finder)->files()->in(array_filter([app_path('Filament'), app_path('Livewire')], 'is_dir'))->name('*.php') as $file) {
            $class = 'App\\'.str_replace(['/', '.php'], ['\\', ''], Str::after($file->getRealPath(), app_path().DIRECTORY_SEPARATOR));
            if (! class_exists($class) || ! is_subclass_of($class, Component::class)) {
                continue;
            }
            foreach ((new ReflectionClass($class))->getProperties(ReflectionProperty::IS_PUBLIC) as $prop) {
                if ($prop->getDeclaringClass()->getName() === $class && in_array($prop->getName(), self::RESERVED, true)) {
                    $offenders[] = $class.'::$'.$prop->getName();
                }
            }
        }

        $this->assertSame([], $offenders);
    }
}
