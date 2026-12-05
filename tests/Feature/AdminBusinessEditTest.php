<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Edição de tipo e resumo do empreendimento na área de administração e
 * exibição do resumo do empreendimento na página de resumo (ticket #9).
 */
class AdminBusinessEditTest extends TestCase
{
    use RefreshDatabase;

    private function user(bool $isAdmin = false, bool $isReviewer = false, ?string $reviewerType = null): User
    {
        $user = User::factory()->create();
        $user->forceFill([
            'is_admin' => $isAdmin,
            'is_reviewer' => $isReviewer,
            'reviewer_type' => $reviewerType,
        ])->save();

        return $user;
    }

    private function admin(): User
    {
        return $this->user(isAdmin: true);
    }

    private function business(User $owner, string $name, ?string $type = null, ?string $resume = null): Business
    {
        $business = new Business();
        $business->forceFill([
            'id_user' => $owner->id,
            'url_hash' => (string) Str::uuid(),
            'business_name' => $name,
            'is_complete' => false,
            'business_data_json' => json_encode(['1' => ['companyNameOrTradeName' => $name]]),
            'type' => $type,
            'business_resume' => $resume,
        ])->save();

        return $business;
    }

    private function editUrl(Business $business): string
    {
        return '/admin/empreendimentos/' . $business->url_hash . '/editar';
    }

    private function updateUrl(Business $business): string
    {
        return '/admin/empreendimentos/' . $business->url_hash;
    }

    private function resumeUrl(Business $business): string
    {
        return '/dashboard/' . $business->url_hash . '/resume';
    }

    /* ---------- Página de edição ---------- */

    public function test_admin_table_links_each_row_to_its_edit_page_by_hash(): void
    {
        $business = $this->business($this->user(), 'Padaria Aurora');

        $this->actingAs($this->admin())->get('/admin')
            ->assertOk()
            ->assertSee('href="' . url($this->editUrl($business)) . '"', false)
            ->assertSee('Editar');
    }

    public function test_edit_page_shows_current_values_and_suggests_existing_types(): void
    {
        $owner = $this->user();
        $business = $this->business($owner, 'Padaria Aurora', 'FAPERJ', 'Síntese atual da coordenação.');
        $this->business($owner, 'Oficina Boreal', 'OUTRO');
        $this->business($owner, 'Ateliê Cedro', 'FAPERJ');
        $this->business($owner, 'Loja Sem Tipo');

        $response = $this->actingAs($this->admin())->get($this->editUrl($business));

        $response->assertOk()
            ->assertSee('Padaria Aurora')
            ->assertSee('value="FAPERJ"', false)
            ->assertSee('Síntese atual da coordenação.')
            ->assertSee('<datalist', false)
            ->assertSee('<option value="FAPERJ">', false)
            ->assertSee('<option value="OUTRO">', false);

        // Cada tipo é sugerido uma única vez
        $this->assertSame(1, substr_count($response->getContent(), '<option value="FAPERJ">'));
    }

    public function test_edit_page_is_not_addressable_by_numeric_id(): void
    {
        $business = $this->business($this->user(), 'Padaria Aurora');

        $this->actingAs($this->admin())
            ->get('/admin/empreendimentos/' . $business->id . '/editar')
            ->assertNotFound();
    }

    /* ---------- Gravação ---------- */

    public function test_admin_sets_the_type_and_resume_and_sees_a_confirmation(): void
    {
        $admin = $this->admin();
        $business = $this->business($this->user(), 'Padaria Aurora');

        $this->actingAs($admin)
            ->put($this->updateUrl($business), [
                'type' => '  FAPERJ  ',
                'business_resume' => "Primeira linha da síntese.\nSegunda linha.",
            ])
            ->assertRedirect('/admin')
            ->assertSessionHas('status');

        $business->refresh();
        $this->assertSame('FAPERJ', $business->type);
        $this->assertSame("Primeira linha da síntese.\nSegunda linha.", $business->business_resume);

        $this->actingAs($admin)->get('/admin')
            ->assertOk()
            ->assertSee('Padaria Aurora')
            ->assertSee('foram salvos');
    }

    public function test_admin_changes_the_type(): void
    {
        $business = $this->business($this->user(), 'Padaria Aurora', 'FAPERJ');

        $this->actingAs($this->admin())
            ->put($this->updateUrl($business), ['type' => 'OUTRO', 'business_resume' => ''])
            ->assertRedirect('/admin');

        $this->assertSame('OUTRO', $business->fresh()->type);
    }

    public function test_empty_or_blank_type_removes_the_type(): void
    {
        $admin = $this->admin();
        $business = $this->business($this->user(), 'Padaria Aurora', 'FAPERJ');

        $this->actingAs($admin)
            ->put($this->updateUrl($business), ['type' => '   ', 'business_resume' => 'Síntese.'])
            ->assertRedirect('/admin');

        $this->assertNull($business->fresh()->type);
        $this->assertSame('Síntese.', $business->fresh()->business_resume);
    }

    public function test_empty_resume_is_stored_as_null(): void
    {
        $business = $this->business($this->user(), 'Padaria Aurora', 'FAPERJ', 'Síntese antiga.');

        $this->actingAs($this->admin())
            ->put($this->updateUrl($business), ['type' => 'FAPERJ', 'business_resume' => "  \n "])
            ->assertRedirect('/admin');

        $this->assertNull($business->fresh()->business_resume);
        $this->assertSame('FAPERJ', $business->fresh()->type);
    }

    public function test_type_longer_than_50_characters_is_rejected_and_nothing_changes(): void
    {
        $business = $this->business($this->user(), 'Padaria Aurora', 'FAPERJ', 'Síntese antiga.');

        $this->actingAs($this->admin())
            ->from($this->editUrl($business))
            ->put($this->updateUrl($business), [
                'type' => str_repeat('A', 51),
                'business_resume' => 'Síntese nova.',
            ])
            ->assertRedirect($this->editUrl($business))
            ->assertSessionHasErrors('type');

        $this->assertSame('FAPERJ', $business->fresh()->type);
        $this->assertSame('Síntese antiga.', $business->fresh()->business_resume);
    }

    public function test_type_with_exactly_50_characters_is_accepted(): void
    {
        $business = $this->business($this->user(), 'Padaria Aurora');

        $this->actingAs($this->admin())
            ->put($this->updateUrl($business), ['type' => str_repeat('Á', 50)])
            ->assertRedirect('/admin')
            ->assertSessionHasNoErrors();

        $this->assertSame(str_repeat('Á', 50), $business->fresh()->type);
    }

    public function test_resume_longer_than_the_limit_is_rejected(): void
    {
        $business = $this->business($this->user(), 'Padaria Aurora');

        $this->actingAs($this->admin())
            ->put($this->updateUrl($business), ['business_resume' => str_repeat('a', 5001)])
            ->assertSessionHasErrors('business_resume');

        $this->assertNull($business->fresh()->business_resume);
    }

    public function test_update_route_is_protected_by_csrf(): void
    {
        $route = app('router')->getRoutes()->getByName('admin.business.update');

        $this->assertNotNull($route);
        $this->assertContains('web', $route->gatherMiddleware());
    }

    /* ---------- Reflexo na lista do avaliador ---------- */

    public function test_type_change_reflects_immediately_on_the_reviewer_list(): void
    {
        $admin = $this->admin();
        $reviewer = $this->user(isReviewer: true, reviewerType: 'FAPERJ');
        $business = $this->business($this->user(), 'Padaria Aurora');

        $this->actingAs($reviewer)->get('/dashboard')->assertOk()->assertDontSee('Padaria Aurora');

        $this->actingAs($admin)->put($this->updateUrl($business), ['type' => 'FAPERJ']);
        $this->actingAs($reviewer)->get('/dashboard')->assertOk()->assertSee('Padaria Aurora');

        $this->actingAs($admin)->put($this->updateUrl($business), ['type' => '']);
        $this->actingAs($reviewer)->get('/dashboard')->assertOk()->assertDontSee('Padaria Aurora');
    }

    /* ---------- Permissões ---------- */

    public function test_entrepreneur_cannot_open_or_submit_the_edit_page_even_for_own_business(): void
    {
        $owner = $this->user();
        $business = $this->business($owner, 'Padaria Aurora', 'FAPERJ', 'Síntese.');

        $this->actingAs($owner)->get($this->editUrl($business))->assertForbidden();
        $this->actingAs($owner)
            ->put($this->updateUrl($business), ['type' => 'OUTRO', 'business_resume' => 'Invadido'])
            ->assertForbidden();

        $this->assertSame('FAPERJ', $business->fresh()->type);
        $this->assertSame('Síntese.', $business->fresh()->business_resume);
    }

    public function test_reviewer_cannot_open_or_submit_the_edit_page(): void
    {
        $reviewer = $this->user(isReviewer: true, reviewerType: 'FAPERJ');
        $business = $this->business($this->user(), 'Padaria Aurora', 'FAPERJ', 'Síntese.');

        $this->actingAs($reviewer)->get($this->editUrl($business))->assertForbidden();
        $this->actingAs($reviewer)
            ->put($this->updateUrl($business), ['type' => '', 'business_resume' => ''])
            ->assertForbidden();

        $this->assertSame('FAPERJ', $business->fresh()->type);
        $this->assertSame('Síntese.', $business->fresh()->business_resume);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $business = $this->business($this->user(), 'Padaria Aurora', 'FAPERJ');

        $this->get($this->editUrl($business))->assertRedirect('/login');
        $this->put($this->updateUrl($business), ['type' => ''])->assertRedirect('/login');

        $this->assertSame('FAPERJ', $business->fresh()->type);
    }

    public function test_unknown_or_deleted_business_is_not_found(): void
    {
        $admin = $this->admin();
        $deleted = $this->business($this->user(), 'Loja Excluída');
        $deleted->delete();

        $this->actingAs($admin)->get('/admin/empreendimentos/hash-inexistente/editar')->assertNotFound();
        $this->actingAs($admin)->get($this->editUrl($deleted))->assertNotFound();
        $this->actingAs($admin)->put($this->updateUrl($deleted), ['type' => 'FAPERJ'])->assertNotFound();
    }

    /* ---------- Visibilidade do resumo do empreendimento ---------- */

    public function test_reviewer_with_access_reads_the_business_resume(): void
    {
        $reviewer = $this->user(isReviewer: true, reviewerType: 'FAPERJ');
        $business = $this->business($this->user(), 'Padaria Aurora', 'FAPERJ', 'Síntese preparada pela coordenação.');

        $this->actingAs($reviewer)->get($this->resumeUrl($business))
            ->assertOk()
            ->assertSee('Descrição do Empreendimento')
            ->assertSee('Síntese preparada pela coordenação.');
    }

    public function test_admin_reads_the_business_resume_of_any_business(): void
    {
        $business = $this->business($this->user(), 'Padaria Aurora', null, 'Síntese preparada pela coordenação.');

        $this->actingAs($this->admin())->get($this->resumeUrl($business))
            ->assertOk()
            ->assertSee('Descrição do Empreendimento')
            ->assertSee('Síntese preparada pela coordenação.');
    }

    public function test_owner_never_sees_the_business_resume(): void
    {
        $owner = $this->user();
        $business = $this->business($owner, 'Padaria Aurora', 'FAPERJ', 'Síntese preparada pela coordenação.');

        $this->actingAs($owner)->get($this->resumeUrl($business))
            ->assertOk()
            ->assertSee('Padaria Aurora')
            ->assertDontSee('Descrição do Empreendimento')
            ->assertDontSee('Síntese preparada pela coordenação.');
    }

    public function test_owner_who_reviews_another_type_does_not_see_the_business_resume(): void
    {
        $ownerReviewer = $this->user(isReviewer: true, reviewerType: 'OUTRO');
        $business = $this->business($ownerReviewer, 'Padaria Aurora', 'FAPERJ', 'Síntese preparada pela coordenação.');

        $this->actingAs($ownerReviewer)->get($this->resumeUrl($business))
            ->assertOk()
            ->assertSee('Padaria Aurora')
            ->assertDontSee('Descrição do Empreendimento')
            ->assertDontSee('Síntese preparada pela coordenação.');
    }

    public function test_owner_who_is_a_reviewer_without_type_does_not_see_the_business_resume(): void
    {
        $ownerReviewer = $this->user(isReviewer: true);
        $business = $this->business($ownerReviewer, 'Padaria Aurora', null, 'Síntese preparada pela coordenação.');

        $this->actingAs($ownerReviewer)->get($this->resumeUrl($business))
            ->assertOk()
            ->assertDontSee('Descrição do Empreendimento');
    }

    public function test_owner_who_is_admin_sees_the_business_resume(): void
    {
        $ownerAdmin = $this->admin();
        $business = $this->business($ownerAdmin, 'Padaria Aurora', null, 'Síntese preparada pela coordenação.');

        $this->actingAs($ownerAdmin)->get($this->resumeUrl($business))
            ->assertOk()
            ->assertSee('Síntese preparada pela coordenação.');
    }

    public function test_section_is_absent_when_the_resume_is_empty(): void
    {
        $reviewer = $this->user(isReviewer: true, reviewerType: 'FAPERJ');
        $owner = $this->user();
        $withoutResume = $this->business($owner, 'Padaria Aurora', 'FAPERJ');
        $blankResume = $this->business($owner, 'Oficina Boreal', 'FAPERJ', "  \n ");

        $this->actingAs($reviewer)->get($this->resumeUrl($withoutResume))
            ->assertOk()->assertDontSee('Descrição do Empreendimento');
        $this->actingAs($reviewer)->get($this->resumeUrl($blankResume))
            ->assertOk()->assertDontSee('Descrição do Empreendimento');
        $this->actingAs($this->admin())->get($this->resumeUrl($withoutResume))
            ->assertOk()->assertDontSee('Descrição do Empreendimento');
    }

    public function test_business_resume_is_escaped_and_keeps_line_breaks(): void
    {
        $business = $this->business(
            $this->user(),
            'Padaria Aurora',
            null,
            "Linha um <script>alert('x')</script>\nLinha dois"
        );

        $response = $this->actingAs($this->admin())->get($this->resumeUrl($business));

        $response->assertOk()
            ->assertDontSee("<script>alert('x')</script>", false)
            ->assertSee('&lt;script&gt;', false)
            ->assertSee("\nLinha dois", false)
            ->assertSee('summary-text-multiline', false);
    }

    /* ---------- Autosave ---------- */

    public function test_questionnaire_autosave_does_not_erase_type_nor_resume(): void
    {
        $owner = $this->user();
        $business = $this->business($owner, 'Padaria Aurora', 'FAPERJ', 'Síntese preparada pela coordenação.');

        $this->actingAs($owner)
            ->postJson('/dashboard/' . $business->url_hash . '/autosave', [
                'data' => [
                    '1' => ['companyNameOrTradeName' => 'Padaria Aurora Renovada'],
                    // Tentativa de sobrescrever pelas chaves do payload não deve surtir efeito
                    'type' => 'OUTRO',
                    'business_resume' => 'Sobrescrito',
                ],
                'type' => 'OUTRO',
                'business_resume' => 'Sobrescrito',
            ])
            ->assertSuccessful();

        $business->refresh();
        $this->assertSame('Padaria Aurora Renovada', $business->business_name);
        $this->assertSame('FAPERJ', $business->type);
        $this->assertSame('Síntese preparada pela coordenação.', $business->business_resume);
    }

    /* ---------- Tipo: grafia única, ignorando caixa ---------- */

    public function test_type_equal_to_an_existing_one_ignoring_case_is_stored_with_the_existing_spelling(): void
    {
        $owner = $this->user();
        $this->business($owner, 'Oficina Boreal', 'FAPERJ');
        $business = $this->business($owner, 'Padaria Aurora');

        $this->actingAs($this->admin())->put($this->updateUrl($business), ['type' => ' faperj '])
            ->assertRedirect(route('admin.index'));

        $this->assertSame('FAPERJ', $business->fresh()->type);
        $this->assertSame(['FAPERJ'], Business::query()->distinct()->orderBy('type')->pluck('type')->all());
    }

    public function test_spelling_of_a_type_used_only_by_the_edited_business_can_be_changed(): void
    {
        $business = $this->business($this->user(), 'Padaria Aurora', 'faperj');

        $this->actingAs($this->admin())->put($this->updateUrl($business), ['type' => 'FAPERJ']);

        $this->assertSame('FAPERJ', $business->fresh()->type);
    }

    public function test_new_type_is_stored_as_typed(): void
    {
        $owner = $this->user();
        $this->business($owner, 'Oficina Boreal', 'FAPERJ');
        $business = $this->business($owner, 'Padaria Aurora');

        $this->actingAs($this->admin())->put($this->updateUrl($business), ['type' => 'Sebrae']);

        $this->assertSame('Sebrae', $business->fresh()->type);
    }

    /* ---------- Dono que também avalia o mesmo tipo ---------- */

    public function test_owner_who_reviews_the_same_type_does_not_see_the_business_resume(): void
    {
        $ownerReviewer = $this->user(isReviewer: true, reviewerType: 'FAPERJ');
        $business = $this->business($ownerReviewer, 'Padaria Aurora', 'FAPERJ', 'Síntese preparada pela coordenação.');

        $this->actingAs($ownerReviewer)->get($this->resumeUrl($business))
            ->assertOk()
            ->assertSee('Padaria Aurora')
            ->assertDontSee('Descrição do Empreendimento')
            ->assertDontSee('Síntese preparada pela coordenação.');
    }

    public function test_owner_who_is_admin_and_reviews_the_same_type_sees_the_business_resume(): void
    {
        $ownerAdmin = $this->user(isAdmin: true, isReviewer: true, reviewerType: 'FAPERJ');
        $business = $this->business($ownerAdmin, 'Padaria Aurora', 'FAPERJ', 'Síntese preparada pela coordenação.');

        $this->actingAs($ownerAdmin)->get($this->resumeUrl($business))
            ->assertOk()
            ->assertSee('Síntese preparada pela coordenação.');
    }
}
