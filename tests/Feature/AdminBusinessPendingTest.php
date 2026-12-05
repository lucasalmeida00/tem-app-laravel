<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\BusinessDataBackup;
use App\Models\User;
use App\Services\BusinessCompletionService;
use App\Services\BusinessExportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Pendências cadastrais na administração: aviso com o motivo na coluna "Completo",
 * coluna "Pendências" no Excel e correção de CPF/CNPJ pela tela de edição.
 */
class AdminBusinessPendingTest extends TestCase
{
    use RefreshDatabase;

    private function completeData(): array
    {
        return [
            '1' => [
                'formalizedCompany' => true,
                'cnpj' => '12.345.678/0001-90',
                'companyNameOrTradeName' => 'Empreendimento Fictício',
                'companySector' => 'tecnologia',
                'companyLocation' => 'dentro_favela',
                'website' => 'https://exemplo.example.test/',
            ],
            '2' => [
                'entrepreneurFullName' => 'Pessoa Fictícia',
                'entrepreneurCPF' => '',
                'entrepreneurPhone' => '(21) 90000-0000',
            ],
            // Card sem resposta: objeto vazio, como o navegador grava
            '5' => new \stdClass(),
            '7' => ['vpProblem' => 'Problema', 'valueDiff1' => 'Diferencial'],
            '8' => ['segGroup1' => 'Grupo', 'firstClient' => 'Cliente'],
            '11' => ['revSource1' => 'Receita'],
            '13' => ['actKey1' => 'Atividade'],
            '16' => ['costChallenging1' => 'Custo'],
            '19' => ['milestones' => [['year' => '2020', 'description' => 'Fundação']]],
        ];
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['is_admin' => true])->save();

        return $user;
    }

    private function business(array $data, string $name = 'Empreendimento Fictício'): Business
    {
        $business = new Business();
        $business->forceFill([
            'id_user' => User::factory()->create()->id,
            'url_hash' => (string) Str::uuid(),
            'business_name' => $name,
            'is_complete' => BusinessCompletionService::isBusinessComplete(json_decode(json_encode($data), true)),
            'business_data_json' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ])->save();

        return $business;
    }

    private function updateUrl(Business $business): string
    {
        return '/admin/empreendimentos/' . $business->url_hash;
    }

    public function test_servico_lista_pendencias_e_campos_obrigatorios_faltando(): void
    {
        $data = json_decode(json_encode($this->completeData()), true);

        $this->assertSame([], BusinessCompletionService::missingRequired($data));
        $this->assertSame(['CPF do empreendedor em branco'], BusinessCompletionService::pendingItems($data));

        $data['2']['entrepreneurCPF'] = '123.456.789-09';
        $this->assertSame([], BusinessCompletionService::pendingItems($data));

        $data['1']['cnpj'] = '';
        unset($data['11']);
        $this->assertSame(
            ['CNPJ (empresa formal)', 'Fonte de receita (card 11)'],
            BusinessCompletionService::missingRequired($data)
        );
    }

    public function test_lista_mostra_aviso_com_motivo_ao_lado_de_completo_sim(): void
    {
        $business = $this->business($this->completeData());

        $this->actingAs($this->admin())
            ->get('/admin')
            ->assertOk()
            ->assertSee('admin-badge-yes', false)
            ->assertSee('class="admin-pending js-admin-pending"', false)
            ->assertSee('Pendência: CPF do empreendedor em branco');

        $this->assertTrue((bool) $business->fresh()->is_complete);
    }

    public function test_lista_sem_pendencia_nao_mostra_aviso(): void
    {
        $data = $this->completeData();
        $data['2']['entrepreneurCPF'] = '123.456.789-09';
        $this->business($data);

        $this->actingAs($this->admin())
            ->get('/admin')
            ->assertOk()
            ->assertDontSee('js-admin-pending', false);
    }

    public function test_lista_explica_por_que_esta_incompleto(): void
    {
        $data = $this->completeData();
        unset($data['11']);
        $this->business($data);

        $this->actingAs($this->admin())
            ->get('/admin')
            ->assertOk()
            ->assertSee('admin-badge-no', false)
            ->assertSee('Falta: Fonte de receita (card 11)');
    }

    public function test_excel_tem_coluna_de_pendencias(): void
    {
        $business = $this->business($this->completeData())->load('user');
        $exporter = new BusinessExportService();

        $headers = $exporter->headers();
        $row = $exporter->rowFor($business);

        $this->assertContains('Pendências', BusinessExportService::FIXED_HEADERS);
        $this->assertSame('Sim', $row[array_search('Completo', $headers, true)]);
        $this->assertSame('Pendência: CPF do empreendedor em branco', $row[array_search('Pendências', $headers, true)]);
    }

    public function test_tela_de_edicao_mostra_cpf_e_cnpj_atuais(): void
    {
        $business = $this->business($this->completeData());

        $this->actingAs($this->admin())
            ->get($this->updateUrl($business) . '/editar')
            ->assertOk()
            ->assertSee('name="entrepreneur_cpf"', false)
            ->assertSee('name="cnpj"', false)
            ->assertSee('value="12.345.678/0001-90"', false);
    }

    public function test_administrador_preenche_cpf_e_a_pendencia_some(): void
    {
        $business = $this->business($this->completeData());

        $this->actingAs($this->admin())
            ->put($this->updateUrl($business), [
                'type' => 'FAPERJ',
                'business_resume' => '',
                'entrepreneur_cpf' => '12345678909',
                'cnpj' => '12.345.678/0001-90',
            ])
            ->assertRedirect('/admin');

        $business = $business->fresh();
        $data = json_decode($business->business_data_json, true);

        $this->assertSame('123.456.789-09', $data['2']['entrepreneurCPF']);
        $this->assertSame('12.345.678/0001-90', $data['1']['cnpj']);
        $this->assertSame([], BusinessCompletionService::pendingItems($data));
        $this->assertSame('FAPERJ', $business->type);

        // O restante das respostas fica intacto, inclusive o formato do JSON
        $this->assertSame('Pessoa Fictícia', $data['2']['entrepreneurFullName']);
        $this->assertStringContainsString('"5":{}', $business->business_data_json);
        $this->assertStringContainsString('https://exemplo.example.test/', $business->business_data_json);
        $this->assertStringContainsString('Fictício', $business->business_data_json);

        // Versão anterior e versão nova ficam no histórico de backups
        $backups = BusinessDataBackup::where('business_id', $business->id)->orderBy('id')->get();
        $this->assertCount(2, $backups);
        $this->assertSame('', json_decode($backups[0]->business_data_json, true)['2']['entrepreneurCPF']);
        $this->assertSame($business->business_data_json, $backups[1]->business_data_json);
    }

    public function test_preencher_cnpj_de_empresa_formal_torna_o_cadastro_completo(): void
    {
        $data = $this->completeData();
        $data['1']['cnpj'] = '';
        $business = $this->business($data);
        $this->assertFalse((bool) $business->is_complete);

        $this->actingAs($this->admin())
            ->put($this->updateUrl($business), ['cnpj' => '98765432000110', 'entrepreneur_cpf' => ''])
            ->assertRedirect('/admin');

        $business = $business->fresh();
        $this->assertTrue((bool) $business->is_complete);
        $this->assertSame('98.765.432/0001-10', json_decode($business->business_data_json, true)['1']['cnpj']);
        $this->assertSame('98765432000110', $business->business_cnpj);
    }

    public function test_salvar_sem_mudar_cpf_nem_cnpj_nao_mexe_no_questionario(): void
    {
        $business = $this->business($this->completeData());
        $json = $business->business_data_json;

        $this->actingAs($this->admin())
            ->put($this->updateUrl($business), [
                'type' => 'FAPERJ',
                'entrepreneur_cpf' => '',
                'cnpj' => '12.345.678/0001-90',
            ])
            ->assertRedirect('/admin');

        $this->assertSame($json, $business->fresh()->business_data_json);
        $this->assertSame(0, BusinessDataBackup::where('business_id', $business->id)->count());
    }

    public function test_requisicao_sem_os_campos_de_cpf_e_cnpj_nao_apaga_as_respostas(): void
    {
        $business = $this->business($this->completeData());
        $json = $business->business_data_json;

        $this->actingAs($this->admin())
            ->put($this->updateUrl($business), ['type' => 'FAPERJ'])
            ->assertRedirect('/admin');

        $this->assertSame($json, $business->fresh()->business_data_json);
    }

    public function test_cpf_ou_cnpj_com_quantidade_errada_de_digitos_e_recusado(): void
    {
        $business = $this->business($this->completeData());
        $json = $business->business_data_json;

        $this->actingAs($this->admin())
            ->from($this->updateUrl($business) . '/editar')
            ->put($this->updateUrl($business), ['entrepreneur_cpf' => '123', 'cnpj' => '12.345'])
            ->assertRedirect($this->updateUrl($business) . '/editar')
            ->assertSessionHasErrors(['entrepreneur_cpf', 'cnpj']);

        $this->assertSame($json, $business->fresh()->business_data_json);
    }

    public function test_quem_nao_e_administrador_nao_altera_cpf(): void
    {
        $business = $this->business($this->completeData());
        $json = $business->business_data_json;

        $this->actingAs(User::factory()->create())
            ->put($this->updateUrl($business), ['entrepreneur_cpf' => '12345678909'])
            ->assertForbidden();

        $this->assertSame($json, $business->fresh()->business_data_json);
    }
}
