<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAreaTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $name, bool $isAdmin = false, bool $isReviewer = false): User
    {
        $user = User::factory()->create(['name' => $name]);
        $user->forceFill(['is_admin' => $isAdmin, 'is_reviewer' => $isReviewer])->save();

        return $user;
    }

    private function business(User $owner, string $name, string $hash, bool $complete = false): Business
    {
        return Business::create([
            'id_user' => $owner->id,
            'url_hash' => $hash,
            'business_name' => $name,
            'is_complete' => $complete,
            'business_data_json' => json_encode(['1' => ['companyNameOrTradeName' => $name]]),
        ]);
    }

    public function test_new_users_are_not_admins_by_default(): void
    {
        $user = User::factory()->create();

        $this->assertFalse($user->fresh()->is_admin);
    }

    public function test_admin_sees_every_non_deleted_business_with_name_owner_type_and_completeness(): void
    {
        $admin = $this->user('Administradora Fictícia', isAdmin: true);
        $ana = $this->user('Ana Dona Fictícia');
        $bruno = $this->user('Bruno Dono Fictício');

        $this->business($ana, 'Padaria Aurora', 'hash-aurora', complete: true);
        $this->business($bruno, 'Oficina Boreal', 'hash-boreal');
        $this->business($bruno, 'Loja Excluída', 'hash-excluida')->delete();

        $response = $this->actingAs($admin)->get('/admin');

        $response->assertOk()
            ->assertSeeInOrder(['Nome', 'Dono', 'Tipo', 'Completo'])
            ->assertSeeInOrder(['Oficina Boreal', 'Bruno Dono Fictício', '—', 'Não'])
            ->assertSeeInOrder(['Padaria Aurora', 'Ana Dona Fictícia', '—', 'Sim'])
            ->assertDontSee('Loja Excluída');
    }

    public function test_each_row_has_a_pdf_shortcut_to_the_resume_and_a_selection_checkbox(): void
    {
        $admin = $this->user('Administradora Fictícia', isAdmin: true);
        $this->business($this->user('Ana Dona Fictícia'), 'Padaria Aurora', 'hash-aurora');

        $this->actingAs($admin)->get('/admin')
            ->assertOk()
            ->assertSee('href="' . url('/dashboard/hash-aurora/resume') . '"', false)
            ->assertSee('name="businesses[]"', false)
            ->assertSee('value="hash-aurora"', false);
    }

    public function test_admin_without_businesses_in_the_base_sees_an_empty_state(): void
    {
        $this->actingAs($this->user('Administradora Fictícia', isAdmin: true))
            ->get('/admin')
            ->assertOk()
            ->assertSee('Nenhum empreendimento cadastrado');
    }

    public function test_entrepreneur_is_forbidden(): void
    {
        $this->actingAs($this->user('Ana Dona Fictícia'))->get('/admin')->assertForbidden();
    }

    public function test_reviewer_is_forbidden(): void
    {
        $this->actingAs($this->user('Avaliador Fictício', isReviewer: true))->get('/admin')->assertForbidden();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/admin')->assertRedirect('/login');
    }

    public function test_admin_sees_the_administration_link_on_the_regular_dashboard_with_only_own_businesses(): void
    {
        $admin = $this->user('Administradora Fictícia', isAdmin: true);
        $this->business($admin, 'Empreendimento da Admin', 'hash-admin');
        $this->business($this->user('Ana Dona Fictícia'), 'Padaria Aurora', 'hash-aurora');

        $this->actingAs($admin)->get('/dashboard')
            ->assertOk()
            ->assertSee('href="' . url('/admin') . '"', false)
            ->assertSee('Administração')
            ->assertSee('Seus Empreendimentos')
            ->assertSee('Empreendimento da Admin')
            ->assertDontSee('Padaria Aurora');
    }

    public function test_entrepreneur_and_reviewer_do_not_see_the_administration_link(): void
    {
        $this->actingAs($this->user('Ana Dona Fictícia'))->get('/dashboard')
            ->assertOk()
            ->assertDontSee('Administração');

        $this->actingAs($this->user('Avaliador Fictício', isReviewer: true))->get('/dashboard')
            ->assertOk()
            ->assertDontSee('Administração');
    }

    public function test_admin_opens_the_resume_of_a_business_owned_by_someone_else(): void
    {
        $admin = $this->user('Administradora Fictícia', isAdmin: true);
        $this->business($this->user('Ana Dona Fictícia'), 'Padaria Aurora', 'hash-aurora');

        $this->actingAs($admin)->get('/dashboard/hash-aurora/resume')
            ->assertOk()
            ->assertSee('Padaria Aurora');
    }

    public function test_entrepreneur_still_cannot_open_the_resume_of_a_business_owned_by_someone_else(): void
    {
        $this->business($this->user('Ana Dona Fictícia'), 'Padaria Aurora', 'hash-aurora');

        $this->actingAs($this->user('Bruno Dono Fictício'))->get('/dashboard/hash-aurora/resume')
            ->assertRedirect('/dashboard');
    }

    public function test_admin_who_is_also_a_reviewer_sees_the_administration_link_on_the_reviewer_dashboard(): void
    {
        $adminReviewer = $this->user('Administradora Avaliadora Fictícia', isAdmin: true, isReviewer: true);

        $this->actingAs($adminReviewer)->get('/dashboard')
            ->assertOk()
            ->assertSee('href="' . url('/admin') . '"', false)
            ->assertSee('Administração');
    }
}
