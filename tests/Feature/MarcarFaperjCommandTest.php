<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Comando de marcação FAPERJ (ticket #11): marca empreendimentos, avaliador e
 * administradores informados por opção, conferindo antes o nome de cada
 * empreendimento contra a lista do edital. Qualquer divergência interrompe o
 * comando sem gravar nada.
 */
class MarcarFaperjCommandTest extends TestCase
{
    use RefreshDatabase;

    private function user(bool $isReviewer = false): User
    {
        $user = User::factory()->create();
        $user->forceFill(['is_reviewer' => $isReviewer])->save();

        return $user;
    }

    private function business(string $name, ?string $type = null): Business
    {
        $owner = User::factory()->create();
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

    private function ids(Business ...$businesses): string
    {
        return implode(',', array_map(fn (Business $b) => $b->id, $businesses));
    }

    public function test_marks_businesses_reviewer_and_admins(): void
    {
        $mawon = $this->business('Mawon');
        $horta = $this->business('Horta na Favela');
        $fora = $this->business('Padaria Fora do Edital');
        $reviewer = $this->user(true);
        $admin1 = $this->user();
        $admin2 = $this->user();
        $comum = $this->user();

        $this->artisan('tem:marcar-faperj', [
            '--empreendimentos' => $this->ids($mawon, $horta),
            '--avaliador' => $reviewer->id,
            '--admins' => $admin1->id . ',' . $admin2->id,
        ])->assertExitCode(0);

        $this->assertSame('FAPERJ', $mawon->fresh()->type);
        $this->assertSame('FAPERJ', $horta->fresh()->type);
        $this->assertNull($fora->fresh()->type);
        $this->assertSame('FAPERJ', $reviewer->fresh()->reviewer_type);
        $this->assertTrue($reviewer->fresh()->is_reviewer == true);
        $this->assertFalse($reviewer->fresh()->is_admin);
        $this->assertTrue($admin1->fresh()->is_admin);
        $this->assertTrue($admin2->fresh()->is_admin);
        $this->assertFalse($comum->fresh()->is_admin);
        $this->assertNull($comum->fresh()->reviewer_type);
    }

    public function test_accepts_id_ranges(): void
    {
        $a = $this->business('Carteiro Amigo');
        $b = $this->business('Favela INC');
        $c = $this->business('FazGame');
        $this->assertSame($a->id + 2, $c->id);

        $this->artisan('tem:marcar-faperj', ['--empreendimentos' => $a->id . '-' . $c->id])
            ->assertExitCode(0);

        foreach ([$a, $b, $c] as $business) {
            $this->assertSame('FAPERJ', $business->fresh()->type);
        }
    }

    public function test_each_option_works_on_its_own(): void
    {
        $admin = $this->user();
        $this->artisan('tem:marcar-faperj', ['--admins' => (string) $admin->id])->assertExitCode(0);
        $this->assertTrue($admin->fresh()->is_admin);

        $reviewer = $this->user(true);
        $this->artisan('tem:marcar-faperj', ['--avaliador' => (string) $reviewer->id])->assertExitCode(0);
        $this->assertSame('FAPERJ', $reviewer->fresh()->reviewer_type);
    }

    public function test_running_twice_is_idempotent(): void
    {
        $mawon = $this->business('Mawon');
        $reviewer = $this->user(true);
        $admin = $this->user();
        $args = [
            '--empreendimentos' => (string) $mawon->id,
            '--avaliador' => (string) $reviewer->id,
            '--admins' => (string) $admin->id,
        ];

        $this->artisan('tem:marcar-faperj', $args)->assertExitCode(0);
        $this->artisan('tem:marcar-faperj', $args)
            ->expectsOutputToContain('já estava')
            ->assertExitCode(0);

        $this->assertSame('FAPERJ', $mawon->fresh()->type);
        $this->assertSame('FAPERJ', $reviewer->fresh()->reviewer_type);
        $this->assertTrue($admin->fresh()->is_admin);
    }

    public function test_name_mismatch_aborts_without_changing_anything(): void
    {
        $mawon = $this->business('Mawon');
        $errado = $this->business('Padaria Fora do Edital');
        $reviewer = $this->user(true);
        $admin = $this->user();

        $this->artisan('tem:marcar-faperj', [
            '--empreendimentos' => $this->ids($mawon, $errado),
            '--avaliador' => (string) $reviewer->id,
            '--admins' => (string) $admin->id,
        ])
            ->expectsOutputToContain('Padaria Fora do Edital')
            ->assertExitCode(1);

        $this->assertNull($mawon->fresh()->type);
        $this->assertNull($errado->fresh()->type);
        $this->assertNull($reviewer->fresh()->reviewer_type);
        $this->assertFalse($admin->fresh()->is_admin);
    }

    public function test_clearly_different_names_are_rejected(): void
    {
        foreach (['Rocinha', 'Torre Azul - Vidigal', 'Carteiro Inimigo', 'Favela', 'Maon Lab'] as $name) {
            $business = $this->business($name);

            $this->artisan('tem:marcar-faperj', ['--empreendimentos' => (string) $business->id])
                ->assertExitCode(1);

            $this->assertNull($business->fresh()->type, $name);
        }
    }

    public function test_spelling_variations_are_accepted(): void
    {
        $variations = [
            'BECO INCUBADORA CRIATIVA - ROCINHA', // caixa e pontuação
            'nos do croche',                      // sem acentos
            'Oleo  no   Ponto',                   // espaços
            'Carteiro Ammigo',                    // letra duplicada
            'Faz Game',                           // espaço a mais
            'Torre Verde – Rocinha',              // travessão
            'Floritech',
        ];
        $businesses = array_map(fn (string $name) => $this->business($name), $variations);

        $this->artisan('tem:marcar-faperj', ['--empreendimentos' => $this->ids(...$businesses)])
            ->assertExitCode(0);

        foreach ($businesses as $business) {
            $this->assertSame('FAPERJ', $business->fresh()->type, $business->business_name);
        }
    }

    public function test_nonexistent_business_aborts_without_changing_anything(): void
    {
        $mawon = $this->business('Mawon');
        $missing = $mawon->id + 1000;

        $this->artisan('tem:marcar-faperj', ['--empreendimentos' => $mawon->id . ',' . $missing])
            ->expectsOutputToContain('não existe')
            ->assertExitCode(1);

        $this->assertNull($mawon->fresh()->type);
    }

    public function test_soft_deleted_business_aborts_without_changing_anything(): void
    {
        $mawon = $this->business('Mawon');
        $excluido = $this->business('Rocinha Solar');
        $excluido->delete();

        $this->artisan('tem:marcar-faperj', ['--empreendimentos' => $this->ids($mawon, $excluido)])
            ->expectsOutputToContain('excluído')
            ->assertExitCode(1);

        $this->assertNull($mawon->fresh()->type);
        $this->assertNull(Business::withTrashed()->find($excluido->id)->type);
    }

    public function test_two_businesses_matching_the_same_expected_name_abort(): void
    {
        $a = $this->business('Mawon');
        $b = $this->business('MAWON');

        $this->artisan('tem:marcar-faperj', ['--empreendimentos' => $this->ids($a, $b)])
            ->expectsOutputToContain('mesmo nome esperado')
            ->assertExitCode(1);

        $this->assertNull($a->fresh()->type);
        $this->assertNull($b->fresh()->type);
    }

    public function test_warns_about_expected_names_without_a_business_but_succeeds(): void
    {
        $mawon = $this->business('Mawon');

        $this->artisan('tem:marcar-faperj', ['--empreendimentos' => (string) $mawon->id])
            ->expectsOutputToContain('Rocinha Solar')
            ->assertExitCode(0);

        $this->assertSame('FAPERJ', $mawon->fresh()->type);
    }

    public function test_dry_run_shows_the_plan_and_changes_nothing(): void
    {
        $mawon = $this->business('Mawon');
        $reviewer = $this->user(true);
        $admin = $this->user();

        $this->artisan('tem:marcar-faperj', [
            '--empreendimentos' => (string) $mawon->id,
            '--avaliador' => (string) $reviewer->id,
            '--admins' => (string) $admin->id,
            '--dry-run' => true,
        ])
            ->expectsOutputToContain('Simulação')
            ->assertExitCode(0);

        $this->assertNull($mawon->fresh()->type);
        $this->assertNull($reviewer->fresh()->reviewer_type);
        $this->assertFalse($admin->fresh()->is_admin);
    }

    public function test_reviewer_that_is_not_a_reviewer_aborts_without_changing_anything(): void
    {
        $mawon = $this->business('Mawon');
        $naoAvaliador = $this->user(false);
        $admin = $this->user();

        $this->artisan('tem:marcar-faperj', [
            '--empreendimentos' => (string) $mawon->id,
            '--avaliador' => (string) $naoAvaliador->id,
            '--admins' => (string) $admin->id,
        ])
            ->expectsOutputToContain('não é avaliador')
            ->assertExitCode(1);

        $this->assertNull($mawon->fresh()->type);
        $this->assertNull($naoAvaliador->fresh()->reviewer_type);
        $this->assertFalse($admin->fresh()->is_admin);
    }

    public function test_nonexistent_user_aborts_without_changing_anything(): void
    {
        $mawon = $this->business('Mawon');
        $admin = $this->user();
        $missing = User::max('id') + 1000;

        $this->artisan('tem:marcar-faperj', [
            '--empreendimentos' => (string) $mawon->id,
            '--admins' => $admin->id . ',' . $missing,
        ])
            ->expectsOutputToContain('não existe')
            ->assertExitCode(1);

        $this->assertNull($mawon->fresh()->type);
        $this->assertFalse($admin->fresh()->is_admin);
    }

    public function test_invalid_id_list_is_an_error(): void
    {
        $mawon = $this->business('Mawon');

        $this->artisan('tem:marcar-faperj', ['--empreendimentos' => $mawon->id . ',abc'])
            ->assertExitCode(1);

        $this->assertNull($mawon->fresh()->type);
    }

    public function test_running_without_options_is_an_error_with_usage(): void
    {
        $this->artisan('tem:marcar-faperj')
            ->expectsOutputToContain('--empreendimentos')
            ->assertExitCode(1);
    }

    public function test_does_not_touch_other_columns(): void
    {
        $mawon = $this->business('Mawon');
        $before = Business::find($mawon->id)->getAttributes();

        $this->artisan('tem:marcar-faperj', ['--empreendimentos' => (string) $mawon->id])
            ->assertExitCode(0);

        $after = Business::find($mawon->id)->getAttributes();
        $this->assertSame('FAPERJ', $after['type']);
        unset($before['type'], $after['type']);
        $this->assertSame($before, $after);
    }
}
