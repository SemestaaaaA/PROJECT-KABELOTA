<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Browse as a signed-in talent account: talent, job and tender details and full lists need an account. */
    protected function member(): static
    {
        return $this->actingAs(User::factory()->create(['role' => 'talenta']));
    }
}
