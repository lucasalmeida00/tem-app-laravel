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

    public function test_status_filter_defaults_to_active_and_marks_the_current_option(): void
    {
        $admin = $this->user('Administradora Fictícia', isAdmin: true);
        $ana = $this->user('Ana Dona Fictícia');

        $this->business($ana, 'Padaria Aurora', 'hash-aurora');
        $this->business($ana, 'Oficina Boreal', 'hash-boreal');
        $this->business($ana, 'Loja Excluída', 'hash-excluida')->delete();

        $response = $this->actingAs($admin)->get('/admin');

        $response->assertOk()
            ->assertViewHas('status', 'ativos')
            ->assertViewHas('statusCounts', ['ativos' => 2, 'inativos' => 1, 'todos' => 3])
            ->assertSeeInOrder(['Ativos', 'Inativos', 'Todos'])
            ->assertSee('href="' . url('/admin') . '?status=inativos"', false)
            ->assertSee('href="' . url('/admin') . '?status=todos"', false)
            ->assertSee('2 empreendimentos')
            ->assertDontSee('Situação')
            ->assertDontSee('Loja Excluída');
    }

    public function test_inactive_filter_lists_only_deleted_businesses_without_actions_or_selection(): void
    {
        $admin = $this->user('Administradora Fictícia', isAdmin: true);
        $ana = $this->user('Ana Dona Fictícia');

        $this->business($ana, 'Padaria Aurora', 'hash-aurora');
        $deleted = $this->business($ana, 'Loja Excluída', 'hash-excluida');
        $deleted->delete();

        $response = $this->actingAs($admin)->get('/admin?status=inativos');

        $response->assertOk()
            ->assertViewHas('status', 'inativos')
            ->assertSee('1 empreendimento')
            ->assertSeeInOrder(['Situação', 'Loja Excluída', 'Ana Dona Fictícia', 'Inativo',
                'Excluído em ' . $deleted->fresh()->deleted_at->format('d/m/Y')])
            ->assertDontSee('Padaria Aurora')
            ->assertDontSee('name="businesses[]"', false)
            ->assertDontSee('admin-select-all', false)
            ->assertDontSee('admin-export-button', false)
            ->assertDontSee(url('/dashboard/hash-excluida/resume'), false)
            ->assertDontSee(url('/admin/empreendimentos/hash-excluida/editar'), false);
    }

    public function test_all_filter_lists_active_and_inactive_and_only_active_rows_are_selectable(): void
    {
        $admin = $this->user('Administradora Fictícia', isAdmin: true);
        $ana = $this->user('Ana Dona Fictícia');

        $this->business($ana, 'Padaria Aurora', 'hash-aurora');
        $this->business($ana, 'Loja Excluída', 'hash-excluida')->delete();

        $response = $this->actingAs($admin)->get('/admin?status=todos');

        $response->assertOk()
            ->assertViewHas('status', 'todos')
            ->assertSee('2 empreendimentos')
            ->assertSeeInOrder(['Loja Excluída', 'Inativo', 'Padaria Aurora', 'Ativo'])
            ->assertSee('value="hash-aurora"', false)
            ->assertDontSee('value="hash-excluida"', false)
            ->assertSee(url('/dashboard/hash-aurora/resume'), false)
            ->assertDontSee(url('/dashboard/hash-excluida/resume'), false);
    }

    public function test_unknown_status_filter_falls_back_to_active(): void
    {
        $admin = $this->user('Administradora Fictícia', isAdmin: true);
        $ana = $this->user('Ana Dona Fictícia');

        $this->business($ana, 'Padaria Aurora', 'hash-aurora');
        $this->business($ana, 'Loja Excluída', 'hash-excluida')->delete();

        foreach (['/admin?status=qualquer', '/admin?status[]=inativos'] as $url) {
            $this->actingAs($admin)->get($url)
                ->assertOk()
                ->assertViewHas('status', 'ativos')
                ->assertSee('Padaria Aurora')
                ->assertDontSee('Loja Excluída');
        }
    }

    public function test_inactive_filter_without_deleted_businesses_shows_its_own_empty_state(): void
    {
        $admin = $this->user('Administradora Fictícia', isAdmin: true);
        $this->business($this->user('Ana Dona Fictícia'), 'Padaria Aurora', 'hash-aurora');

        $this->actingAs($admin)->get('/admin?status=inativos')
            ->assertOk()
            ->assertSee('Nenhum empreendimento inativo.')
            ->assertDontSee('Padaria Aurora');
    }

    public function test_deleted_business_stays_out_of_the_owner_dashboard(): void
    {
        $ana = $this->user('Ana Dona Fictícia');

        $this->business($ana, 'Padaria Aurora', 'hash-aurora');
        $this->business($ana, 'Loja Excluída', 'hash-excluida')->delete();

        $this->actingAs($ana)->get('/dashboard')
            ->assertOk()
            ->assertSee('Padaria Aurora')
            ->assertDontSee('Loja Excluída');
    }

    public function test_status_filter_is_forbidden_to_non_admins(): void
    {
        $this->actingAs($this->user('Ana Dona Fictícia'))->get('/admin?status=inativos')->assertForbidden();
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
