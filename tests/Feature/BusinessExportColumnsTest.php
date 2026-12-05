<?php

namespace Tests\Feature;

use App\Exports\BusinessExportColumns;
use App\Models\Business;
use Database\Seeders\E2eSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Protege o mapa de colunas da exportação Excel: campo novo no questionário sem coluna
 * correspondente (ou sem justificativa em IGNORED_FIELDS) quebra estes testes.
 */
class BusinessExportColumnsTest extends TestCase
{
    use RefreshDatabase;

    /** Arquivo de definição do formulário (public/assets/js/forms) de cada card. */
    private const FORM_FILES = [
        1 => 'identificacao-do-empreendimento-form.js',
        2 => 'identificacao-do-empreendedor-principal-form.js',
        3 => 'experiencia-e-conhecimentos-do-empreendedor-form.js',
        4 => 'recursos-financeiros-e-nao-financeiros-form.js',
        5 => 'rede-de-relacoes-do-empreendedor-form.js',
        6 => 'processo-de-decisao-do-empreendedor-form.js',
        7 => 'proposta-de-valor-form.js',
        8 => 'segmentos-de-clientes-form.js',
        9 => 'canais-form.js',
        10 => 'relacao-com-clientes-form.js',
        11 => 'fontes-de-receita-form.js',
        12 => 'recursos-chave-form.js',
        13 => 'atividades-chave-form.js',
        14 => 'parcerias-chave-form.js',
        15 => 'rede-de-parcerias-form.js',
        16 => 'estrutura-de-custos-form.js',
        17 => 'inovacao-form.js',
        18 => 'impactos-e-externalidades-positivas-form.js',
        19 => 'trajetoria-do-empreendimento-form.js',
        20 => 'parcerias-form.js',
    ];

    private function assertAllCovered(array $fieldsByCard, string $source): void
    {
        $uncovered = [];

        foreach ($fieldsByCard as $card => $fields) {
            foreach ($fields as $field) {
                if (! BusinessExportColumns::covers($card, $field) && ! BusinessExportColumns::isIgnored($card, $field)) {
                    $uncovered[] = "{$card}.{$field}";
                }
            }
        }

        $this->assertSame(
            [],
            $uncovered,
            "Campos de {$source} sem coluna em BusinessExportColumns (acrescente a coluna ou justifique em IGNORED_FIELDS)."
        );
    }

    public function test_every_field_of_the_complete_seeded_business_has_a_column(): void
    {
        $this->seed(E2eSeeder::class);

        $data = json_decode(
            Business::where('url_hash', E2eSeeder::COMPLETE_HASH)->firstOrFail()->business_data_json,
            true
        );

        $this->assertSame(array_map('strval', range(1, 20)), array_map('strval', array_keys($data)));
        $this->assertAllCovered(array_map('array_keys', $data), 'E2eSeeder');
    }

    public function test_every_field_declared_in_the_questionnaire_forms_has_a_column(): void
    {
        $fieldsByCard = [];

        foreach (self::FORM_FILES as $card => $file) {
            $source = file_get_contents(public_path("assets/js/forms/{$file}"));
            // Ignora definições comentadas (/* ... */ e // ...)
            $source = preg_replace('#/\*.*?\*/#s', '', $source);
            $source = preg_replace('#^\s*//.*$#m', '', $source);

            preg_match_all('/\bname:\s*["\']([^"\']+)["\']/', $source, $matches);
            $this->assertNotEmpty($matches[1], "Nenhum campo encontrado em {$file}.");

            $fieldsByCard[$card] = array_unique($matches[1]);
        }

        $this->assertAllCovered($fieldsByCard, 'public/assets/js/forms');
    }

    public function test_dynamic_fields_created_by_the_card_scripts_have_a_column(): void
    {
        // Amostra das chaves que os scripts cardN-*.js criam em tempo de execução
        $this->assertAllCovered([
            1 => ['companyNature__other', 'companySector__other', 'companyLocation__other', 'operatingArea__other'],
            2 => ['entrepreneurNationality__naturalidade'],
            3 => ['entrepreneurRole__other', 'entrepreneurFunctions__other', 'experienceCommentSim', 'experienceCommentNao',
                'experienceTimes', 'experienceSector', 'hasClosedBusinesses', 'closedBusinessesCount', 'hasSoldBusinesses',
                'soldBusinessesCount', 'soldBusinessesSector', 'startMotivationJustification', 'situationWhenStarted__other',
                'firstSteps3', 'firstSteps2__other'],
            4 => ['nfSelect5', 'nfSelect3__other', 'nf_equip_comprados', 'nf_equip_outro', 'nf_rede_amigos', 'nf_rede_outro',
                'nf_infra_espaco_alugado', 'nf_infra_outro', 'fSelect3', 'fSelect2__other', 'fSelect2__inv_terceiros',
                'initialDedicationHow', 'currentDedication', 'currentDedicationHow', 'volunteersQty', 'volunteersComment',
                'viabilityOther', 'riskInvSelect3', 'riskInvSelect2__other', 'invInitYear5', 'invInitName5', 'invCurrYear3',
                'invCurrName3', 'subsidiesDetail'],
            5 => ['relSelect3', 'relPostSelect3', 'rel_familiares_origem_1', 'rel_familiares_tipo_2', 'rel_amigos_tipoOutro_3',
                'rel_outrasRelacoes_natureza_1[]', 'rel_nenhumPrevio_naturezaOutro_1', 'relPost_parceirosFornecedores_origem_1',
                'relPost_colegas_natureza_2[]'],
            6 => ['decisionWho1', 'decisionWho3', 'decisionWho2__other'],
            7 => ['valueDiff3', 'valueDiff2__other'],
            8 => ['firstClientOther', 'segGroup3', 'segGroup1__other'],
            9 => ['channels7', 'channels7__other', 'channels5__socials[]'],
            10 => ['fidelRel8', 'fidelRel2__other', 'captaRel9', 'captaRel3__other'],
            11 => ['revSource11', 'revSource4__other', 'monetModel6', 'monetModel2__other'],
            12 => ['keyRes17', 'keyRes9__other'],
            13 => ['actKey3', 'actKey2__other'],
            14 => ['mainPartners3', 'mainPartners1__other'],
            15 => ['howSeekPartners5', 'howSeekPartners2__other', 'partnershipsBoostSales5__other',
                'salesBoostOpportunities5__other', 'receptivityPartners3', 'receptivityPartners1__other'],
            16 => ['costChallenging3', 'costChallenging1__other'],
            19 => ['milestones'],
            20 => ['partnerships'],
        ], 'scripts dos cards');
    }

    public function test_map_covers_the_20_cards_in_order_without_repeated_columns(): void
    {
        $columns = BusinessExportColumns::all();

        $cards = array_column($columns, 'card');
        $sorted = $cards;
        sort($sorted);
        $this->assertSame($sorted, $cards, 'As colunas devem estar na ordem dos cards.');
        $this->assertSame(range(1, 20), array_values(array_unique($cards)));

        $headers = array_map(fn (array $column) => $column['card'] . '. ' . $column['question'], $columns);
        $this->assertSame($headers, array_values(array_unique($headers)), 'Há perguntas repetidas no mapa.');

        foreach ($columns as $column) {
            $this->assertNotSame('', trim($column['question']));
            $this->assertSame(strip_tags($column['question']), $column['question'], 'Pergunta não pode conter HTML.');
        }
    }

    public function test_ignored_fields_are_not_also_mapped(): void
    {
        foreach (array_keys(BusinessExportColumns::IGNORED_FIELDS) as $path) {
            [$card, $field] = explode('.', $path, 2);

            $this->assertFalse(BusinessExportColumns::covers($card, $field), "{$path} está ignorado e mapeado ao mesmo tempo.");
        }
    }
}
