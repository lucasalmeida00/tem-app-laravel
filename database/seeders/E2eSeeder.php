<?php

namespace Database\Seeders;

use App\Models\Business;
use App\Models\User;
use App\Services\BusinessCompletionService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Massa de dados 100% FICTÍCIA para os testes E2E (Playwright) e para o ambiente local.
 *
 * Ids fixos (os specs dependem deles — acrescente dados novos sem mudar os existentes):
 *  - usuário 1: empreendedor comum, dono do empreendimento 3
 *  - usuário 2: avaliador (is_reviewer)
 *  - usuário 3: empreendedor dono dos empreendimentos 1 (completo, hash COMPLETE_HASH) e 2 (sem parcerias)
 *  - usuário 4: administradora (is_admin), não avaliadora e sem empreendimentos
 *  - usuário 5: avaliador sem tipo de avaliador (não enxerga nenhum empreendimento)
 *
 * Tipos (visibilidade do avaliador): usuário 2 é avaliador FAPERJ; empreendimento 1 é FAPERJ,
 * empreendimento 2 fica sem tipo e empreendimento 3 é de outro tipo (OUTRO).
 *
 * Uso: php artisan db:seed --class=E2eSeeder (somente APP_ENV local ou testing).
 */
class E2eSeeder extends Seeder
{
    public const COMPLETE_HASH = 'e64e527d-5d4d-42e4-8d91-8eb5002534e5';
    public const NO_PARTNERSHIPS_HASH = '0b9f6c1e-3a52-4d7e-9c41-5f2a7d8e1b02';
    public const OTHER_OWNER_HASH = '7c3d2a90-6e1f-4b85-a2d4-9e8f1c0b3a03';
    public const INACTIVE_HASH = '2f8a4c61-9b3e-4d17-8a5c-6e0d1f7b4c04';

    public function run(): void
    {
        $environment = app()->environment();

        if (! in_array($environment, ['local', 'testing'], true)) {
            throw new RuntimeException(
                "E2eSeeder só roda em ambiente local ou testing; recusado em [{$environment}]."
            );
        }

        $this->seedUser(1, 'Ana Empreendedora (fictícia)', 'empreendedor@example.test', false);
        $this->seedUser(2, 'Avaliador de Teste (fictício)', 'avaliador@example.test', true);
        $this->seedUser(3, 'Bruno Completo (fictício)', 'dono-completo@example.test', false);

        $complete = $this->completeBusinessData();

        $this->seedBusiness(1, 3, self::COMPLETE_HASH, $complete, 'Empreendimento fictício de alimentação '
            . 'saudável usado nos testes automatizados. Texto de exemplo do resumo do empreendimento.');
        $this->seedBusiness(2, 3, self::NO_PARTNERSHIPS_HASH, $this->withoutPartnershipsData($complete));
        $this->seedBusiness(3, 1, self::OTHER_OWNER_HASH, $this->otherOwnerData());

        // Ticket #8: administradora (acrescentada ao fim; não altera os registros acima).
        $this->seedUser(4, 'Administradora Teste', 'administradora@example.test', false);
        User::whereKey(4)->update(['is_admin' => true]);

        // Ticket #7: tipo de empreendimento e tipo de avaliador
        $this->seedUser(5, 'Avaliador Sem Tipo (fictício)', 'avaliador-sem-tipo@example.test', true);
        $this->seedTypes();

        // Filtro de situação da administração: empreendimento inativo (excluído pelo dono).
        $inactive = $this->otherOwnerData();
        $inactive['1']['companyNameOrTradeName'] = 'Brechó Encerrado (fictício)';
        $this->seedBusiness(4, 1, self::INACTIVE_HASH, $inactive);
        Business::findOrFail(4)->delete();
    }

    private function seedTypes(): void
    {
        User::findOrFail(2)->forceFill(['reviewer_type' => 'FAPERJ'])->save();
        User::findOrFail(5)->forceFill(['reviewer_type' => null])->save();

        Business::findOrFail(1)->forceFill(['type' => 'FAPERJ'])->save();
        Business::findOrFail(2)->forceFill(['type' => null])->save();
        Business::findOrFail(3)->forceFill(['type' => 'OUTRO'])->save();
    }

    private function seedUser(int $id, string $name, string $email, bool $isReviewer): void
    {
        $user = User::find($id) ?? new User();

        $user->forceFill([
            'id' => $id,
            'name' => $name,
            'email' => $email,
            'email_verified_at' => now(),
            // Senha de teste; o E2E entra por /_test_login/{id}, sem senha.
            'password' => Hash::make('senha-de-teste'),
            'is_reviewer' => $isReviewer,
            'lgpd_accepted_at' => now(),
        ])->save();
    }

    private function seedBusiness(int $id, int $userId, string $hash, array $data, ?string $resume = null): void
    {
        $business = Business::withTrashed()->find($id) ?? new Business();

        $cnpj = preg_replace('/\D/', '', $data['1']['cnpj'] ?? '');

        $business->forceFill([
            'id' => $id,
            'id_user' => $userId,
            'url_hash' => $hash,
            'business_name' => $data['1']['companyNameOrTradeName'],
            'business_cnpj' => $cnpj !== '' ? substr($cnpj, 0, 14) : null,
            'is_complete' => BusinessCompletionService::isBusinessComplete($data),
            'business_data_json' => json_encode($data, JSON_UNESCAPED_UNICODE),
            'business_resume' => $resume,
            'deleted_at' => null,
        ])->save();
    }

    /**
     * Os 20 cards preenchidos, no formato gravado pelo autosave
     * (chave = número do card como string; valor = campos do formulário).
     */
    private function completeBusinessData(): array
    {
        return [
            // 1 - Identificação do empreendimento (inclui contatos)
            '1' => [
                'formalizedCompany' => 'true',
                'cnpj' => '11.222.333/0001-81',
                'corporateName' => 'Sabores da Colina Alimentos Fictícios Ltda',
                'companyNameOrTradeName' => 'Sabores da Colina',
                'yearOfEstablishment' => '2019',
                'companyNature' => 'ltda',
                'companySector' => 'servico',
                'companyLocation' => 'dentro_favela',
                'zipCode' => '00000-000',
                'street' => 'Rua das Flores Fictícias, 100',
                'complement' => 'Loja A',
                'district' => 'Morro da Colina',
                'city' => 'Rio de Janeiro',
                'state' => 'RJ',
                'reference' => 'Ao lado da quadra comunitária',
                'companyAgeYears' => '7',
                'operatingArea' => 'social',
                'partnersCount' => '2',
                'directEmployeesRange' => '5-9',
                'annualRevenueLevel' => 'de_120k_a_240k',
                'operationMode' => 'hibrido',
                'website' => 'www.saboresdacolina.example.test',
                'linkedin' => 'https://www.linkedin.com/company/saboresdacolina-ficticio',
                'instagram' => '@saboresdacolina',
                'facebook' => 'https://www.facebook.com/saboresdacolina.ficticio',
                'email' => 'contato@saboresdacolina.example.test',
                'phone' => '(21) 90000-0001',
            ],
            // 2 - Identificação do empreendedor principal
            '2' => [
                'entrepreneurFullName' => 'Bruno Completo da Silva (fictício)',
                'entrepreneurGender' => 'masculino',
                'entrepreneurBirthDate' => '15/03/1988',
                'entrepreneurNationality' => 'Brasil',
                'entrepreneurCPF' => '123.456.789-09',
                'entrepreneurEmail' => 'dono-completo@example.test',
                'entrepreneurPhone' => '(21) 90000-0002',
            ],
            // 3 - Experiência e conhecimentos do empreendedor
            '3' => [
                'entrepreneurEducation' => 'pos_graduacao',
                'entrepreneurRole' => 'socio',
                'entrepreneurFunctions' => ['administracao', 'financas', 'marketing_vendas'],
                'hasEntrepreneurExperience' => 'sim',
                'startMotivation' => 'identifiquei_problema',
                'situationWhenStarted' => 'emprego_formal',
                'firstSteps1' => 'entender_mercado_clientes',
                'firstSteps2' => 'conversei_amigos_familiares',
                'postCreationInnovation' => 'Criamos um cardápio semanal por assinatura para moradores da comunidade.',
            ],
            // 4 - Recursos financeiros e não financeiros
            '4' => [
                'nfSelect1' => 'conhecimento_territorio',
                'nfSelect2' => 'equipamentos',
                'fSelect1' => 'economias_pessoais',
                'fSelect2' => 'emprestimo_familiares',
                'renouncedSalaries' => 'sim',
                'initialDedication' => 'parcial',
                'volunteerType' => 'sob_demanda',
                'viabilityTime' => 'ano2',
                'riskInvSelect1' => 'investiu_capital_proprio',
                'invInitYear1' => '2019',
                'invInitName1' => 'Investidor Anjo Fictício',
                'invCurrYear1' => '2023',
                'invCurrName1' => 'Fundo Comunitário Fictício',
                'subsidies' => 'nao',
            ],
            // 5 - Rede de relações do empreendedor
            '5' => [
                'relSelect1' => 'familiares',
                'relSelect2' => 'amigos',
                'relPostSelect1' => 'mentores',
                'relPostSelect2' => 'colegas',
            ],
            // 6 - Processo de decisão do empreendedor
            '6' => [
                'decisionMain' => 'sim',
            ],
            // 7 - Proposta de valor
            '7' => [
                'vpProblem' => 'Falta de refeições saudáveis e baratas perto de casa',
                'valueDiff1' => 'preco_acessivel',
                'valueDiff2' => 'facilidade_acesso',
            ],
            // 8 - Segmentos de clientes
            '8' => [
                'firstClient' => 'moradores_favela',
                'segGroup1' => 'tipo_renda',
                'segGroup2' => 'pequenas_empresas',
            ],
            // 9 - Canais
            '9' => [
                'channels1' => 'redes_sociais',
                'channels2' => 'vendas_diretas_feiras_parcerias',
            ],
            // 10 - Relação com clientes
            '10' => [
                'fidelRel1' => 'atendimento_personalizado',
                'fidelRel2' => 'programas_fidelidade',
                'captaRel1' => 'redes_sociais_comunicacao',
                'captaRel2' => 'parcerias_locais',
            ],
            // 11 - Fontes de receita
            '11' => [
                'revSource1' => 'venda_direta_produtos',
                'revSource2' => 'prestacao_servicos',
                'monetModel1' => 'assinatura_recorrente',
                'monetModel2' => 'venda_unica',
            ],
            // 12 - Recursos-chave
            '12' => [
                'keyRes1' => 'mao_de_obra_local',
                'keyRes2' => 'infraestrutura',
                'keyRes3' => 'conhecimento_comunidade',
            ],
            // 13 - Atividades-chave
            '13' => [
                'actKey1' => 'producao_produtos',
                'actKey2' => 'marketing_vendas',
                'actKey3' => 'engajamento_comunitario',
            ],
            // 14 - Parcerias-chave
            '14' => [
                'partnersShares' => 'Bruno (60%) e Carla (40%), sócios fictícios',
                'mainPartners1' => 'fornecedores',
                'mainPartners2' => 'pequenos_comerciantes_locais',
            ],
            // 15 - Rede de parcerias
            '15' => [
                'partnershipsFormal' => '2',
                'partnershipsInformal' => '4',
                'reasonSeekPartners' => 'Ampliar a distribuição e reduzir o custo dos insumos',
                'howSeekPartners1' => 'conhecidos_rede_profissional',
                'partnershipsBoostSales1' => 'parcerias_outros_empreendimentos',
                'salesBoostOpportunities1' => 'boca_a_boca_indicacao',
                'receptivityPartners1' => 'aceita_colaboracoes',
            ],
            // 16 - Estrutura de custos
            '16' => [
                'costChallenging1' => 'producao',
                'costChallenging2' => 'salarios_beneficios',
                'costChallenging3' => 'investimento_logistica',
            ],
            // 17 - Inovação
            '17' => [
                'innovationDefinition' => 'Fazer diferente com o que a comunidade já tem',
                'hasPatents' => 'nao',
                'hasInnovationAward' => 'sim',
                'innovationAwardDescription' => 'Prêmio Fictício de Inovação Comunitária 2022',
                'innovationLevel' => '4',
                'newProductsLaunchedLast3Years' => 'Marmita vegana e kit de lanche escolar.',
                'newProductsRevenueShare' => 'Cerca de 30% do faturamento.',
                'interactsUniversities' => 'sim',
                'universityInteractionType' => 'consultoria_tecnica',
                'revenueGrowthLevel' => '3',
                'lossesMainAction' => ['reducao_custo', 'busca_novos_mercados'],
                'monitorTechTrends' => 'sim',
                'monitorTechLevel' => '3',
                'usesScientificKnowledge' => 'sim',
                'scientificKnowledgeSource' => 'Cursos de extensão em nutrição',
                'lastActionIncreasedProfit' => 'Compra coletiva de insumos com outros empreendimentos locais.',
            ],
            // 18 - Impactos e externalidades positivas
            '18' => [
                'mainImpact' => 'geracao_trabalho_renda',
                'impactEvaluationPerformed' => 'sim',
                'impactEvaluationType' => 'informal',
            ],
            // 19 - Trajetória do empreendimento (linha do tempo)
            '19' => [
                'milestones' => [
                    ['year' => '2019', 'description' => 'Início das vendas de marmitas na cozinha de casa.'],
                    ['year' => '2020', 'description' => 'Formalização do empreendimento e abertura do CNPJ.'],
                    ['year' => '2022', 'description' => 'Inauguração da loja física na comunidade.'],
                    ['year' => '2023', 'description' => 'Lançamento do plano de assinatura semanal de refeições.'],
                ],
            ],
            // 20 - Parcerias (anos diferentes; dois itens no mesmo ano)
            '20' => [
                'partnerships' => [
                    ['year' => '2021', 'description' => 'Parceria com a Horta Comunitária Fictícia para fornecimento de hortaliças.'],
                    ['year' => '2024', 'description' => 'Parceria com a Associação de Moradores Fictícia para entregas no bairro.'],
                    ['year' => '2024', 'description' => 'Parceria com o Instituto Exemplo para capacitação de jovens cozinheiros.'],
                ],
            ],
        ];
    }

    /** Segundo empreendimento do usuário 3: completo, mas sem nenhuma parceria no card 20. */
    private function withoutPartnershipsData(array $complete): array
    {
        $data = $complete;

        $data['1'] = array_merge($data['1'], [
            'cnpj' => '22.333.444/0001-81',
            'corporateName' => 'Costura Viva Ateliê Fictício Ltda',
            'companyNameOrTradeName' => 'Costura Viva Ateliê',
            'yearOfEstablishment' => '2021',
            'website' => 'www.costuraviva.example.test',
            'instagram' => '@costuraviva.ficticio',
            'linkedin' => '',
            'facebook' => '',
            'email' => 'contato@costuraviva.example.test',
            'phone' => '(21) 90000-0003',
        ]);
        $data['7']['vpProblem'] = 'Falta de conserto de roupas acessível na comunidade';
        $data['19'] = [
            'milestones' => [
                ['year' => '2021', 'description' => 'Primeiras encomendas de ajustes e consertos.'],
                ['year' => '2023', 'description' => 'Compra de duas máquinas de costura industriais.'],
            ],
        ];
        $data['20'] = ['partnerships' => []];

        return $data;
    }

    /** Empreendimento do usuário 1: preenchimento parcial (questionário em andamento). */
    private function otherOwnerData(): array
    {
        return [
            '1' => [
                'formalizedCompany' => 'false',
                'companyNameOrTradeName' => 'Oficina Recicla Bairro',
                'yearOfEstablishment' => '2024',
                'companySector' => 'servico',
                'companyLocation' => 'fora_favela',
                'email' => 'contato@reciclabairro.example.test',
            ],
            '2' => [
                'entrepreneurFullName' => 'Ana Empreendedora (fictícia)',
                'entrepreneurEmail' => 'empreendedor@example.test',
            ],
            '19' => [
                'milestones' => [
                    ['year' => '2024', 'description' => 'Primeiro mutirão de coleta de recicláveis.'],
                ],
            ],
        ];
    }
}
