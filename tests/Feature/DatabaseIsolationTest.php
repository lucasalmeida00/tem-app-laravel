<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabaseIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_suite_uses_in_memory_sqlite_regardless_of_local_environment(): void
    {
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
    }

    public function test_entrepreneur_creates_a_business_and_sees_it_on_the_dashboard(): void
    {
        $user = User::factory()->create(['email' => 'empreendedor@example.test']);

        $this->actingAs($user)
            ->postJson('/dashboard/business', ['business_name' => 'Padaria Fictícia da Esquina'])
            ->assertCreated();

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Padaria Fictícia da Esquina');
    }

    public function test_another_user_does_not_see_the_business(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($owner)
            ->postJson('/dashboard/business', ['business_name' => 'Ateliê Fictício'])
            ->assertCreated();

        $this->actingAs($other)
            ->get('/dashboard')
            ->assertOk()
            ->assertDontSee('Ateliê Fictício');
    }
}
