<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use Database\Seeders\E2eSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use OpenSpout\Reader\XLSX\Reader;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;

/**
 * Exportação Excel da área de administração (ticket #10).
 * Os testes baixam o arquivo pela rota e o reabrem com o leitor do openspout.
 */
class AdminBusinessExportTest extends TestCase
{
    use RefreshDatabase;

    private const FIXED_HEADERS = ['Nome do empreendimento', 'Dono', 'Tipo', 'Completo', 'Última atualização'];

    protected function setUp(): void
    {
        parent::setUp();

        // Massa fictícia: usuário 4 é a administradora; empreendimento 1 tem os 20 cards preenchidos.
        $this->seed(E2eSeeder::class);
    }

    private function admin(): User
    {
        return User::findOrFail(4);
    }

    private function export(array $hashes, ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->admin())->post('/admin/export', ['businesses' => $hashes]);
    }

    /** Reabre o .xlsx devolvido pela rota: lista de linhas, cada uma como lista de valores. */
    private function rows(TestResponse $response): array
    {
        $response->assertOk();
        $this->assertInstanceOf(BinaryFileResponse::class, $response->baseResponse);

        $reader = new Reader();
        $reader->open($response->baseResponse->getFile()->getPathname());

        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
            break;
        }
        $reader->close();

        return $rows;
    }

    /** Valor da célula de uma linha, localizada pelo texto do cabeçalho. */
    private function cell(array $rows, int $line, string $header): mixed
    {
        $index = array_search($header, $rows[0], true);
        $this->assertNotFalse($index, "Cabeçalho não encontrado: {$header}");

        return $rows[$line][$index] ?? '';
    }

    private function business(array $data, string $hash = 'hash-extra', string $name = 'Ateliê Açaí & Cia'): Business
    {
        return Business::create([
            'id_user' => 1,
            'url_hash' => $hash,
            'business_name' => $name,
            'is_complete' => false,
            'business_data_json' => json_encode($data, JSON_UNESCAPED_UNICODE),
        ]);
    }

    public function test_admin_downloads_an_xlsx_attachment_with_the_date_in_the_file_name(): void
    {
        $this->travelTo('2026-12-04 10:30:00');

        $response = $this->export([E2eSeeder::COMPLETE_HASH]);

        $response->assertOk();
        $response->assertHeader(
            'content-type',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        );
        $disposition = $response->headers->get('content-disposition');
        $this->assertStringContainsString('attachment', $disposition);
        $this->assertStringContainsString('empreendimentos-2026-12-04.xlsx', $disposition);
    }

    public function test_sheet_has_one_row_per_selected_business_after_the_header(): void
    {
        $rows = $this->rows($this->export([E2eSeeder::COMPLETE_HASH, E2eSeeder::OTHER_OWNER_HASH]));

        $this->assertCount(3, $rows);
        $this->assertSame(
            ['Oficina Recicla Bairro', 'Sabores da Colina'],
            [$this->cell($rows, 1, 'Nome do empreendimento'), $this->cell($rows, 2, 'Nome do empreendimento')]
        );
    }

    public function test_first_columns_are_name_owner_type_complete_and_last_update(): void
    {
        Business::where('url_hash', E2eSeeder::COMPLETE_HASH)->update(['updated_at' => '2026-11-20 14:05:00']);

        $rows = $this->rows($this->export([E2eSeeder::COMPLETE_HASH, E2eSeeder::OTHER_OWNER_HASH]));

        $this->assertSame(self::FIXED_HEADERS, array_slice($rows[0], 0, 5));
        $this->assertSame(
            ['Sabores da Colina', 'Bruno Completo (fictício) <dono-completo@example.test>', 'FAPERJ', 'Sim', '20/11/2026 14:05'],
            array_slice($rows[2], 0, 5)
        );
        $this->assertSame('Não', $this->cell($rows, 1, 'Completo'));
        $this->assertSame('OUTRO', $this->cell($rows, 1, 'Tipo'));
    }

    public function test_header_carries_the_question_text_in_card_order(): void
    {
        $rows = $this->rows($this->export([E2eSeeder::COMPLETE_HASH]));
        $header = $rows[0];

        $expectedInOrder = [
            '1. CNPJ',
            '1. Nome fantasia do seu empreendimento',
            '2. CPF',
            '3. Funções que exerce no empreendimento',
            '7. Qual problema o seu empreendimento resolve? E seu principal produto?',
            '13. Quais são as atividades principais para o empreendimento funcionar? Escolha até 3 opções, sendo a primeira a mais importante.',
            '19. Informe quais são os principais marcos (anuais) do seu empreendimento desde a sua criação até os dias atuais.',
            '20. Informe quais são as principais parcerias do seu empreendimento por ano.',
        ];

        $positions = array_map(fn (string $text) => array_search($text, $header, true), $expectedInOrder);

        $this->assertNotContains(false, $positions, 'Algum cabeçalho esperado não está na planilha.');
        $sorted = $positions;
        sort($sorted);
        $this->assertSame($sorted, $positions, 'Os cabeçalhos não seguem a ordem dos cards.');
        $this->assertSame(count($header), count(array_unique($header)), 'Há cabeçalhos repetidos.');

        // Os 20 cards têm ao menos uma coluna
        foreach (range(1, 20) as $card) {
            $this->assertNotEmpty(
                array_filter($header, fn ($text) => str_starts_with((string) $text, "{$card}. ")),
                "Card {$card} sem coluna."
            );
        }
    }

    public function test_answers_lists_and_accents_of_a_complete_business(): void
    {
        $rows = $this->rows($this->export([E2eSeeder::COMPLETE_HASH]));

        $this->assertSame('Sabores da Colina Alimentos Fictícios Ltda', $this->cell($rows, 1, '1. Razão social'));
        $this->assertSame('Sim', $this->cell($rows, 1, '1. Empresa Formalizada'));
        $this->assertSame(
            'Falta de refeições saudáveis e baratas perto de casa',
            $this->cell($rows, 1, '7. Qual problema o seu empreendimento resolve? E seu principal produto?')
        );
        // Checkbox múltiplo
        $this->assertSame(
            'administracao; financas; marketing_vendas',
            $this->cell($rows, 1, '3. Funções que exerce no empreendimento')
        );
        // Ordenação (selects encadeados): uma coluna, na ordem de importância
        $this->assertSame(
            'producao_produtos; marketing_vendas; engajamento_comunitario',
            $this->cell($rows, 1, '13. Quais são as atividades principais para o empreendimento funcionar? Escolha até 3 opções, sendo a primeira a mais importante.')
        );
        // Lista repetível: itens compostos "rótulo: valor"
        $this->assertSame(
            '2019: Início das vendas de marmitas na cozinha de casa.; '
            . '2020: Formalização do empreendimento e abertura do CNPJ.; '
            . '2022: Inauguração da loja física na comunidade.; '
            . '2023: Lançamento do plano de assinatura semanal de refeições.',
            $this->cell($rows, 1, '19. Informe quais são os principais marcos (anuais) do seu empreendimento desde a sua criação até os dias atuais.')
        );
        $this->assertStringStartsWith(
            '2021: Parceria com a Horta Comunitária Fictícia para fornecimento de hortaliças.; 2024: ',
            $this->cell($rows, 1, '20. Informe quais são as principais parcerias do seu empreendimento por ano.')
        );
        // Investidores: ano e nome na mesma célula
        $this->assertSame(
            '2019: Investidor Anjo Fictício',
            $this->cell($rows, 1, '4. Além de você, quem mais investiu no empreendimento na fase inicial (até 5 anos), detalhando ano/investimento?')
        );
    }

    public function test_unanswered_questions_are_empty_cells(): void
    {
        $rows = $this->rows($this->export([E2eSeeder::OTHER_OWNER_HASH]));

        $this->assertSame('Oficina Recicla Bairro', $this->cell($rows, 1, '1. Nome fantasia do seu empreendimento'));
        $this->assertSame('Não', $this->cell($rows, 1, '1. Empresa Formalizada'));
        $this->assertSame('', $this->cell($rows, 1, '1. CNPJ'));
        $this->assertSame('', $this->cell($rows, 1, '2. CPF'));
        $this->assertSame('', $this->cell($rows, 1, '3. Funções que exerce no empreendimento'));
        $this->assertSame('', $this->cell($rows, 1, '20. Informe quais são as principais parcerias do seu empreendimento por ano.'));
    }

    public function test_cpf_cnpj_phone_and_numeric_answers_stay_as_text(): void
    {
        $this->business([
            '1' => [
                'companyNameOrTradeName' => 'Ateliê Açaí & Cia',
                'cnpj' => '00123456000199',
                'zipCode' => '01234567',
                'yearOfEstablishment' => '2020',
                'phone' => '021900000009',
                'corporateName' => '=SOMA(1;2)',
            ],
            '2' => ['entrepreneurCPF' => '00987654321'],
        ]);

        $rows = $this->rows($this->export(['hash-extra']));

        $this->assertSame('00123456000199', $this->cell($rows, 1, '1. CNPJ'));
        $this->assertSame('01234567', $this->cell($rows, 1, '1. Endereço completo — CEP'));
        $this->assertSame('2020', $this->cell($rows, 1, '1. Ano de criação (formal e/ou informal)'));
        $this->assertSame('021900000009', $this->cell($rows, 1, '1. Redes sociais — Telefone'));
        $this->assertSame('00987654321', $this->cell($rows, 1, '2. CPF'));
        // Texto que começa com "=" não vira fórmula
        $this->assertSame('=SOMA(1;2)', $this->cell($rows, 1, '1. Razão social'));
        $this->assertSame('Ateliê Açaí & Cia', $this->cell($rows, 1, 'Nome do empreendimento'));
    }

    public function test_dynamic_fields_share_the_cell_of_their_question(): void
    {
        $this->business([
            '1' => ['companyNameOrTradeName' => 'Ateliê Açaí & Cia', 'companySector' => 'outro', 'companySector__other' => 'Economia criativa'],
            '3' => [
                'entrepreneurFunctions' => ['financas', 'outro'],
                'entrepreneurFunctions__other' => 'Curadoria',
                'firstSteps1' => 'outro',
                'firstSteps1__other' => 'Feira de bairro',
                'firstSteps2' => 'impulso',
                'firstSteps2__other' => 'texto antigo que não vale',
                'firstSteps3' => '',
            ],
            '4' => [
                'nfSelect1' => 'equipamentos',
                'nfSelect1__other' => '',
                'nfSelect2' => '',
                'nf_equip_comprados' => ['comprados'],
                'nf_equip_doados' => [],
                'nf_equip_outro' => 'Máquina emprestada',
                'fSelect1' => 'investimento_terceiros',
                'fSelect1__inv_terceiros' => 'Aporte de um vizinho',
                'invInitYear1' => '2020', 'invInitName1' => 'Tia Fictícia',
                'invInitYear2' => '2021', 'invInitName2' => 'Cooperativa Exemplo',
            ],
            '5' => [
                'relSelect1' => 'familiares',
                'relSelect2' => '',
                'rel_familiares_origem_1' => 'Irmão',
                'rel_familiares_tipo_1' => 'sócio',
                'rel_familiares_natureza_1[]' => ['apoio_financeiro', 'outro'],
                'rel_familiares_naturezaOutro_1' => 'Empréstimo do carro',
                // Bloco de categoria que não está mais selecionada: fica fora
                'rel_amigos_origem_1' => 'Resto de seleção anterior',
            ],
            '8' => ['firstClient' => 'outro', 'firstClientOther' => 'Vizinha da rua'],
            '9' => [
                'channels1' => 'redes_sociais',
                'channels1__socials[]' => ['instagram', 'whatsapp'],
                'channels3' => 'outro',
                'channels3__other' => 'Rádio comunitária',
                'channels4' => '',
            ],
        ]);

        $rows = $this->rows($this->export(['hash-extra']));

        $this->assertSame('outro: Economia criativa', $this->cell($rows, 1, '1. Setor'));
        $this->assertSame('financas; outro: Curadoria', $this->cell($rows, 1, '3. Funções que exerce no empreendimento'));
        $this->assertSame(
            'outro: Feira de bairro; impulso',
            $this->cell($rows, 1, '3. Primeiros passos (escolha as 3 opções principais)')
        );
        $this->assertSame(
            'comprados; outro: Máquina emprestada',
            $this->cell($rows, 1, '4. Quais recursos NÃO FINANCEIROS você investiu ao criar seu empreendimento? (Selecione 5 opções principais) — Especifique o equipamento')
        );
        $this->assertSame(
            'investimento_terceiros: Aporte de um vizinho',
            $this->cell($rows, 1, '4. Quais recursos FINANCEIROS você investiu na fase de criação? (Marque até 3 opções)')
        );
        $this->assertSame(
            '2020: Tia Fictícia; 2021: Cooperativa Exemplo',
            $this->cell($rows, 1, '4. Além de você, quem mais investiu no empreendimento na fase inicial (até 5 anos), detalhando ano/investimento?')
        );

        $relations = array_values(array_filter($rows[0], fn ($h) => str_starts_with((string) $h, '5. ') && str_contains((string) $h, 'Detalhe dos contatos')));
        $this->assertCount(2, $relations);
        $this->assertSame(
            'familiares 1: Origem: Irmão | Tipo de Colaboração: sócio | Natureza de Recursos: apoio_financeiro, outro (Empréstimo do carro)',
            $this->cell($rows, 1, $relations[0])
        );
        $this->assertSame('', $this->cell($rows, 1, $relations[1]));

        $this->assertSame('outro: Vizinha da rua', $this->cell($rows, 1, '8. Quem foi o seu primeiro cliente?'));
        $this->assertSame(
            'redes_sociais: instagram, whatsapp; outro: Rádio comunitária',
            $this->cell($rows, 1, '9. Quais são os principais canais de vendas e comunicação? Escolha todas as opções que utilizar, sendo a primeira a mais importante.')
        );
    }

    public function test_unknown_and_deleted_hashes_are_ignored(): void
    {
        Business::where('url_hash', E2eSeeder::NO_PARTNERSHIPS_HASH)->firstOrFail()->delete();

        $rows = $this->rows($this->export([
            E2eSeeder::COMPLETE_HASH,
            E2eSeeder::NO_PARTNERSHIPS_HASH,
            'hash-que-nao-existe',
        ]));

        $this->assertCount(2, $rows);
        $this->assertSame('Sabores da Colina', $this->cell($rows, 1, 'Nome do empreendimento'));
    }

    public function test_empty_selection_goes_back_to_the_admin_page_with_a_warning_and_no_file(): void
    {
        $response = $this->actingAs($this->admin())->from('/admin')->post('/admin/export', []);

        $response->assertRedirect('/admin');
        $response->assertSessionHas('admin_export_warning');

        $this->actingAs($this->admin())->get('/admin')
            ->assertOk()
            ->assertSee('Selecione ao menos um empreendimento para baixar o Excel.');
    }

    public function test_selection_with_only_unknown_hashes_is_treated_as_empty(): void
    {
        $this->export(['hash-que-nao-existe'])
            ->assertRedirect('/admin')
            ->assertSessionHas('admin_export_warning');
    }

    public function test_entrepreneur_is_forbidden(): void
    {
        $this->export([E2eSeeder::OTHER_OWNER_HASH], User::findOrFail(1))->assertForbidden();
    }

    public function test_reviewer_is_forbidden(): void
    {
        $this->export([E2eSeeder::COMPLETE_HASH], User::findOrFail(2))->assertForbidden();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->post('/admin/export', ['businesses' => [E2eSeeder::COMPLETE_HASH]])->assertRedirect('/login');
    }

    public function test_admin_page_offers_the_download_button_posting_to_the_export_route(): void
    {
        $this->actingAs($this->admin())->get('/admin')
            ->assertOk()
            ->assertSee('action="' . url('/admin/export') . '"', false)
            ->assertSee('Baixar Excel dos selecionados');
    }
}
