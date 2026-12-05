<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use App\Services\BusinessCompletionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Regra de "cadastro completo" alinhada ao questionário: o CPF do empreendedor é
 * opcional e o CNPJ só é exigido de empresa formal. Inclui o recálculo dos
 * empreendimentos já gravados com a regra antiga.
 */
class BusinessCompletionTest extends TestCase
{
    use RefreshDatabase;

    /** Respostas mínimas de um questionário completo de empresa formal. */
    private function completeData(): array
    {
        return [
            '1' => [
                'formalizedCompany' => true,
                'cnpj' => '12.345.678/0001-90',
                'companyNameOrTradeName' => 'Empreendimento Fictício',
                'companySector' => 'tecnologia',
                'companyLocation' => 'dentro_favela',
            ],
            '2' => [
                'entrepreneurFullName' => 'Pessoa Fictícia',
                'entrepreneurCPF' => '',
                'entrepreneurPhone' => '(21) 90000-0000',
            ],
            '7' => ['vpProblem' => 'Problema', 'valueDiff1' => 'Diferencial'],
            '8' => ['segGroup1' => 'Grupo', 'firstClient' => 'Cliente'],
            '11' => ['revSource1' => 'Receita'],
            '13' => ['actKey1' => 'Atividade'],
            '16' => ['costChallenging1' => 'Custo'],
            '19' => ['milestones' => [['year' => '2020', 'description' => 'Fundação']]],
        ];
    }

    private function business(array $data, bool $isComplete): Business
    {
        $business = new Business();
        $business->forceFill([
            'id_user' => User::factory()->create()->id,
            'url_hash' => (string) Str::uuid(),
            'business_name' => 'Empreendimento Fictício',
            'is_complete' => $isComplete,
            'business_data_json' => json_encode($data),
        ])->save();

        return $business;
    }

    public function test_questionario_sem_cpf_do_empreendedor_e_completo(): void
    {
        $this->assertTrue(BusinessCompletionService::isBusinessComplete($this->completeData()));
    }

    public function test_empresa_informal_sem_cnpj_e_completa(): void
    {
        foreach ([false, 'false'] as $informal) {
            $data = $this->completeData();
            $data['1']['formalizedCompany'] = $informal;
            $data['1']['cnpj'] = '';

            $this->assertTrue(BusinessCompletionService::isBusinessComplete($data));
        }
    }

    public function test_empresa_formal_sem_cnpj_continua_incompleta(): void
    {
        foreach ([true, 'true', null] as $formal) {
            $data = $this->completeData();
            $data['1']['formalizedCompany'] = $formal;
            $data['1']['cnpj'] = '';

            $this->assertFalse(BusinessCompletionService::isBusinessComplete($data));
        }
    }

    public function test_falta_de_outro_campo_obrigatorio_continua_incompleta(): void
    {
        $data = $this->completeData();
        $data['7']['vpProblem'] = '  ';

        $this->assertFalse(BusinessCompletionService::isBusinessComplete($data));
    }

    public function test_recalculo_corrige_empreendimentos_gravados_com_a_regra_antiga(): void
    {
        $semCpf = $this->business($this->completeData(), isComplete: false);

        $incompleto = $this->completeData();
        unset($incompleto['11']);
        $marcadoErrado = $this->business($incompleto, isComplete: true);

        $excluido = $this->business($this->completeData(), isComplete: false);
        $excluido->delete();

        $updatedAt = $semCpf->fresh()->updated_at;
        $this->travel(2)->days();

        $migration = require database_path('migrations/2026_12_05_000009_recalculate_business_is_complete.php');
        $migration->up();

        $this->assertTrue((bool) $semCpf->fresh()->is_complete);
        $this->assertFalse((bool) $marcadoErrado->fresh()->is_complete);
        $this->assertTrue((bool) Business::withTrashed()->find($excluido->id)->is_complete);
        // O recálculo não pode mexer na "Última atualização" do empreendimento
        $this->assertEquals($updatedAt, $semCpf->fresh()->updated_at);
    }

    public function test_resumo_mostra_botao_de_excel_so_para_administrador(): void
    {
        $owner = User::factory()->create();
        $business = new Business();
        $business->forceFill([
            'id_user' => $owner->id,
            'url_hash' => (string) Str::uuid(),
            'business_name' => 'Empreendimento Fictício',
            'is_complete' => true,
            'business_data_json' => json_encode($this->completeData()),
        ])->save();

        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();

        $this->actingAs($admin)
            ->get('/dashboard/' . $business->url_hash . '/resume')
            ->assertOk()
            ->assertSee('id="btnDownloadExcel"', false)
            ->assertSee('name="businesses[]" value="' . $business->url_hash . '"', false);

        $this->actingAs($owner)
            ->get('/dashboard/' . $business->url_hash . '/resume')
            ->assertOk()
            ->assertDontSee('btnDownloadExcel', false);
    }
}
