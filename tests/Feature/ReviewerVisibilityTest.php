<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Tipo de empreendimento e visibilidade do avaliador (ticket #7):
 * o avaliador só lista e só abre o resumo de empreendimentos cujo tipo é igual
 * ao seu tipo de avaliador, ambos preenchidos.
 */
class ReviewerVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private function user(bool $isReviewer = false, ?string $reviewerType = null): User
    {
        $user = User::factory()->create();
        $user->forceFill(['is_reviewer' => $isReviewer, 'reviewer_type' => $reviewerType])->save();

        return $user;
    }

    private function business(User $owner, string $name, ?string $type): Business
    {
        $business = new Business();
        $business->forceFill([
            'id_user' => $owner->id,
            'url_hash' => (string) Str::uuid(),
            'business_name' => $name,
            'is_complete' => false,
            'business_data_json' => json_encode(['1' => ['companyNameOrTradeName' => $name]]),
            'type' => $type,
        ])->save();

        return $business;
    }

    private function resumeUrl(Business $business): string
    {
        return '/dashboard/' . $business->url_hash . '/resume';
    }

    public function test_reviewer_lists_only_businesses_of_the_same_type(): void
    {
        $owner = $this->user();
        $this->business($owner, 'Padaria Tipo Igual', 'FAPERJ');
        $this->business($owner, 'Oficina Tipo Diferente', 'OUTRO');
        $this->business($owner, 'Ateliê Sem Tipo', null);

        $this->actingAs($this->user(true, 'FAPERJ'))->get('/dashboard')
            ->assertOk()
            ->assertSee('Padaria Tipo Igual')
            ->assertDontSee('Oficina Tipo Diferente')
            ->assertDontSee('Ateliê Sem Tipo');
    }

    public function test_reviewer_without_type_sees_an_empty_list(): void
    {
        $owner = $this->user();
        $this->business($owner, 'Padaria Tipo Igual', 'FAPERJ');
        $this->business($owner, 'Ateliê Sem Tipo', null);
        $this->business($owner, 'Loja Tipo Vazio', '');

        foreach ([null, ''] as $reviewerType) {
            $this->actingAs($this->user(true, $reviewerType))->get('/dashboard')
                ->assertOk()
                ->assertSee('Nenhum empreendimento encontrado para avaliação.')
                ->assertDontSee('Padaria Tipo Igual')
                ->assertDontSee('Ateliê Sem Tipo')
                ->assertDontSee('Loja Tipo Vazio');
        }
    }

    public function test_reviewer_opens_the_resume_of_a_business_of_the_same_type(): void
    {
        $business = $this->business($this->user(), 'Padaria Tipo Igual', 'FAPERJ');

        $this->actingAs($this->user(true, 'FAPERJ'))->get($this->resumeUrl($business))
            ->assertOk()
            ->assertSee('Padaria Tipo Igual');
    }

    public function test_reviewer_is_blocked_from_the_resume_of_a_business_of_another_type(): void
    {
        $business = $this->business($this->user(), 'Oficina Tipo Diferente', 'OUTRO');

        $this->actingAs($this->user(true, 'FAPERJ'))->get($this->resumeUrl($business))
            ->assertRedirect('/dashboard');
    }

    public function test_reviewer_is_blocked_from_the_resume_of_a_business_without_type(): void
    {
        $business = $this->business($this->user(), 'Ateliê Sem Tipo', null);

        $this->actingAs($this->user(true, 'FAPERJ'))->get($this->resumeUrl($business))
            ->assertRedirect('/dashboard');
    }

    public function test_reviewer_without_type_is_blocked_from_every_resume(): void
    {
        $owner = $this->user();
        $reviewer = $this->user(true, null);

        foreach (['FAPERJ', null] as $type) {
            $business = $this->business($owner, 'Empreendimento Qualquer', $type);

            $this->actingAs($reviewer)->get($this->resumeUrl($business))
                ->assertRedirect('/dashboard');
        }
    }

    public function test_blocked_reviewer_gets_the_same_response_as_for_a_nonexistent_business(): void
    {
        $business = $this->business($this->user(), 'Oficina Tipo Diferente', 'OUTRO');
        $reviewer = $this->user(true, 'FAPERJ');

        $blocked = $this->actingAs($reviewer)->get($this->resumeUrl($business));
        $missing = $this->actingAs($reviewer)->get('/dashboard/' . Str::uuid() . '/resume');

        $this->assertSame($missing->getStatusCode(), $blocked->getStatusCode());
        $this->assertSame($missing->headers->get('Location'), $blocked->headers->get('Location'));
    }

    public function test_non_reviewer_does_not_gain_access_through_reviewer_type(): void
    {
        $business = $this->business($this->user(), 'Padaria Tipo Igual', 'FAPERJ');

        $this->actingAs($this->user(false, 'FAPERJ'))->get($this->resumeUrl($business))
            ->assertRedirect('/dashboard');
    }

    public function test_joint_analysis_card_is_shown_only_to_faperj_reviewers(): void
    {
        $this->actingAs($this->user(true, 'FAPERJ'))->get('/dashboard')
            ->assertOk()
            ->assertSee('Análise Conjunta');

        $this->actingAs($this->user(true, 'OUTRO'))->get('/dashboard')
            ->assertOk()
            ->assertDontSee('Análise Conjunta');

        $this->actingAs($this->user(true, null))->get('/dashboard')
            ->assertOk()
            ->assertDontSee('Análise Conjunta');
    }

    public function test_owner_still_lists_and_opens_own_businesses_regardless_of_type(): void
    {
        $owner = $this->user();
        $typed = $this->business($owner, 'Padaria Com Tipo', 'FAPERJ');
        $untyped = $this->business($owner, 'Ateliê Sem Tipo', null);

        $this->actingAs($owner)->get('/dashboard')
            ->assertOk()
            ->assertSee('Padaria Com Tipo')
            ->assertSee('Ateliê Sem Tipo');

        foreach ([$typed, $untyped] as $business) {
            $this->actingAs($owner)->get($this->resumeUrl($business))->assertOk();
            $this->actingAs($owner)->get('/dashboard/' . $business->url_hash)->assertOk();
        }
    }

    public function test_new_business_is_created_without_type_even_if_one_is_sent(): void
    {
        $owner = $this->user();

        $this->actingAs($owner)
            ->postJson('/dashboard/business', ['business_name' => 'Novo Negócio', 'type' => 'FAPERJ'])
            ->assertCreated();

        $business = Business::where('id_user', $owner->id)->firstOrFail();
        $this->assertNull($business->type);

        $this->actingAs($this->user(true, 'FAPERJ'))->get('/dashboard')
            ->assertOk()
            ->assertDontSee('Novo Negócio');
    }

    public function test_autosave_does_not_change_the_business_type(): void
    {
        $owner = $this->user();
        $typed = $this->business($owner, 'Padaria Com Tipo', 'FAPERJ');
        $untyped = $this->business($owner, 'Ateliê Sem Tipo', null);

        foreach ([$typed, $untyped] as $business) {
            $this->actingAs($owner)
                ->postJson('/dashboard/' . $business->url_hash . '/autosave', [
                    'type' => 'OUTRO',
                    'data' => [
                        'type' => 'OUTRO',
                        '1' => ['companyNameOrTradeName' => 'Nome Atualizado', 'type' => 'OUTRO'],
                    ],
                ])
                ->assertOk();
        }

        $this->assertSame('FAPERJ', $typed->fresh()->type);
        $this->assertSame('Nome Atualizado', $typed->fresh()->business_name);
        $this->assertNull($untyped->fresh()->type);

        // O tipo preservado continua valendo para o avaliador.
        $this->actingAs($this->user(true, 'FAPERJ'))->get($this->resumeUrl($typed))->assertOk();
    }

    /* ---------- Tipo: comparação insensível a caixa e a espaços nas pontas ---------- */

    public function test_type_match_ignores_case_and_surrounding_spaces_on_list_and_resume(): void
    {
        $owner = $this->user();
        $mixedCase = $this->business($owner, 'Padaria Caixa Mista', 'Faperj');
        $padded = $this->business($owner, 'Oficina Com Espaços', ' FAPERJ ');
        $other = $this->business($owner, 'Ateliê Outro Tipo', 'FAPERJ 2');

        foreach (['FAPERJ', 'faperj', '  FaPeRj '] as $reviewerType) {
            $reviewer = $this->user(true, $reviewerType);

            $this->actingAs($reviewer)->get('/dashboard')
                ->assertOk()
                ->assertSee('Padaria Caixa Mista')
                ->assertSee('Oficina Com Espaços')
                ->assertDontSee('Ateliê Outro Tipo');

            $this->actingAs($reviewer)->get($this->resumeUrl($mixedCase))->assertOk()->assertSee('Padaria Caixa Mista');
            $this->actingAs($reviewer)->get($this->resumeUrl($padded))->assertOk();
            $this->actingAs($reviewer)->get($this->resumeUrl($other))->assertRedirect(route('dashboard'));
        }
    }

    public function test_reviewer_with_blank_type_sees_nothing_even_if_a_business_has_blank_type(): void
    {
        $this->business($this->user(), 'Padaria Tipo Em Branco', '  ');

        $this->actingAs($this->user(true, '   '))->get('/dashboard')
            ->assertOk()
            ->assertDontSee('Padaria Tipo Em Branco');
    }

    public function test_joint_analysis_card_ignores_case_and_surrounding_spaces(): void
    {
        foreach (['Faperj', 'faperj', ' FAPERJ '] as $reviewerType) {
            $this->actingAs($this->user(true, $reviewerType))->get('/dashboard')
                ->assertOk()
                ->assertSee('Análise Conjunta');
        }

        $this->actingAs($this->user(true, 'FAPERJ 2'))->get('/dashboard')
            ->assertOk()
            ->assertDontSee('Análise Conjunta');
    }
}
