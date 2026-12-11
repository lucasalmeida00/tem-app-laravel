<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use Database\Seeders\E2eSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class E2eSeederTest extends TestCase
{
    use RefreshDatabase;

    private const COMPLETE_HASH = 'e64e527d-5d4d-42e4-8d91-8eb5002534e5';

    public function test_complete_business_resume_shows_every_section_to_its_owner(): void
    {
        $this->seed(E2eSeeder::class);

        $response = $this->actingAs(User::findOrFail(3))
            ->get('/dashboard/' . self::COMPLETE_HASH . '/resume');

        $response->assertOk()
            ->assertSee('Sabores da Colina')
            // contatos
            ->assertSee('www.saboresdacolina.example.test')
            ->assertSee('@saboresdacolina')
            // linha do tempo
            ->assertSee('Linha do tempo - 2019')
            ->assertSee('Linha do tempo - 2023')
            // modelo de negócios
            ->assertSee('Preço mais acessível')
            ->assertSee('Venda direta de produtos')
            ->assertDontSee('Não informado.')
            // parcerias em anos diferentes
            ->assertSee('Parcerias - 2021')
            ->assertSee('Parcerias - 2024');
    }

    public function test_complete_business_is_marked_complete_and_second_one_has_no_partnerships(): void
    {
        $this->seed(E2eSeeder::class);

        $owner = User::findOrFail(3);
        $businesses = Business::where('id_user', 3)->orderBy('id')->get();

        $this->assertCount(2, $businesses);
        $this->assertTrue($businesses[0]->is_complete);
        $this->assertSame(self::COMPLETE_HASH, $businesses[0]->url_hash);

        $this->actingAs($owner)
            ->get('/dashboard/' . $businesses[1]->url_hash . '/resume')
            ->assertOk()
            ->assertSee('Linha do tempo - ', false)
            ->assertDontSee('Parcerias - ', false);
    }

    public function test_each_profile_sees_the_expected_businesses_on_the_dashboard(): void
    {
        $this->seed(E2eSeeder::class);

        $entrepreneur = User::findOrFail(1);
        $reviewer = User::findOrFail(2);

        $this->assertFalse((bool) $entrepreneur->is_reviewer);
        $this->assertTrue((bool) $reviewer->is_reviewer);

        $this->actingAs($entrepreneur)->get('/dashboard')
            ->assertOk()
            ->assertSee('Oficina Recicla Bairro')
            ->assertDontSee('Sabores da Colina');

        // Avaliador FAPERJ (usuário 2) só vê o empreendimento FAPERJ (id 1)
        $this->assertSame('FAPERJ', $reviewer->reviewer_type);
        $this->actingAs($reviewer)->get('/dashboard')
            ->assertOk()
            ->assertSee('Sabores da Colina')
            ->assertSee('Análise Conjunta')
            ->assertDontSee('Oficina Recicla Bairro')
            ->assertDontSee('Costura Viva Ateliê');

        // Avaliador sem tipo (usuário 5) não vê nenhum
        $untypedReviewer = User::findOrFail(5);
        $this->assertTrue((bool) $untypedReviewer->is_reviewer);
        $this->assertNull($untypedReviewer->reviewer_type);
        $this->actingAs($untypedReviewer)->get('/dashboard')
            ->assertOk()
            ->assertSee('Nenhum empreendimento encontrado para avaliação.')
            ->assertDontSee('Sabores da Colina')
            ->assertDontSee('Análise Conjunta');

        $this->assertSame(['FAPERJ', null, 'OUTRO'], Business::orderBy('id')->pluck('type')->all());
    }

    public function test_admin_user_reaches_the_administration_page_listing_every_business(): void
    {
        $this->seed(E2eSeeder::class);

        $admin = User::findOrFail(4);

        $this->assertSame('Administradora Teste', $admin->name);
        $this->assertTrue($admin->is_admin);
        $this->assertFalse((bool) $admin->is_reviewer);

        $this->actingAs($admin)->get('/admin')
            ->assertOk()
            ->assertSee('Sabores da Colina')
            ->assertSee('Costura Viva Ateliê')
            ->assertSee('Oficina Recicla Bairro');
    }

    public function test_running_twice_keeps_the_same_records(): void
    {
        $this->seed(E2eSeeder::class);
        $this->seed(E2eSeeder::class);

        $this->assertSame(5, User::count());
        // 3 ativos + 1 inativo (filtro de situação da administração)
        $this->assertSame(3, Business::count());
        $this->assertSame(4, Business::withTrashed()->count());
        $this->assertTrue(Business::withTrashed()->findOrFail(4)->trashed());
    }

    public function test_refuses_to_run_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        try {
            // Chamada direta: `db:seed` em produção pediria confirmação (ou --force) antes de chegar aqui.
            $this->app->make(E2eSeeder::class)->run();
            $this->fail('O E2eSeeder deveria recusar o ambiente de produção.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('production', $e->getMessage());
        }

        $this->assertSame(0, User::count());
    }
}
