<?php

namespace App\Exports;

/**
 * Mapa ordenado de colunas da exportação Excel dos empreendimentos (área de administração).
 *
 * É a ÚNICA fonte do cabeçalho da planilha: uma entrada por pergunta do questionário, na ordem
 * dos 20 cards. Os textos foram copiados dos formulários (public/assets/js/forms/*-form.js e dos
 * controllers cardN-*.js, que criam os campos dinâmicos) e os nomes de campo são as chaves
 * gravadas em business_data_json pelo autosave (app-save-later.js).
 *
 * MANUTENÇÃO: mudou uma pergunta ou um campo do questionário? Atualize este mapa junto com os
 * formulários e com a lista de obrigatórios (BusinessCompletionService e resume.blade.php).
 * O teste BusinessExportColumnsTest quebra quando um campo fica sem coluna.
 *
 * Cada entrada tem: card, field, question e, opcionalmente, type (padrão "text"):
 *
 *  - text      field = chave (ou lista de chaves alternativas). "other" aponta o campo de texto
 *              livre exibido quando a resposta é "outro" (true = "{field}__other").
 *  - boolean   como text, mas mostra Sim/Não.
 *  - multi     checkboxes múltiplos gravados como lista em uma chave; aceita "other".
 *  - sequence  selects encadeados/ordenados: field é o prefixo ("valueDiff" cobre valueDiff1,
 *              valueDiff2...). "details" lista os sufixos de campos dependentes e os valores que
 *              os ativam (padrão: "__other" quando a resposta é "outro"/"outros").
 *  - flags     um checkbox por chave com prefixo comum (field = prefixo, ex.: "nf_equip_").
 *  - pairs     linhas repetíveis ano/nome: field = [prefixo do ano, prefixo do nome].
 *  - list      lista de itens {year, description} (marcos e parcerias).
 *  - relations blocos de contatos do card 5: field = prefixo das chaves ("rel" ou "relPost"),
 *              select = prefixo dos selects que escolhem as categorias.
 *
 * Na célula, itens de uma mesma pergunta são separados por "; " e itens compostos saem como
 * "rótulo: valor" (ver BusinessExportService).
 */
class BusinessExportColumns
{
    /** Valores de resposta que ativam o campo de texto livre "outro". */
    public const OTHER_VALUES = ['outro', 'outros'];

    private const SEQUENCE_DEFAULT_DETAILS = ['__other' => self::OTHER_VALUES];

    /** Sub-campos de cada contato do card 5 (rel_{categoria}_{sub}_{n}). */
    public const RELATION_PARTS = ['origem', 'tipo', 'tipoOutro', 'natureza', 'naturezaOutro'];

    /**
     * Campos gravados no JSON que NÃO são respostas e por isso não têm coluna.
     * Chave: "card.campo".
     */
    public const IGNORED_FIELDS = [
        // Rascunho do formulário "adicionar marco": o que vale é a lista "milestones"
        '19.milestoneDescription' => 'Campo de digitação do marco ainda não adicionado',
        '19.milestoneYear' => 'Campo de digitação do ano do marco ainda não adicionado',
        // Rascunho do formulário "adicionar parceria": o que vale é a lista "partnerships"
        '20.partnershipDescription' => 'Campo de digitação da parceria ainda não adicionada',
        '20.partnershipYear' => 'Campo de digitação do ano da parceria ainda não adicionada',
    ];

    /** @return array<int, array<string, mixed>> */
    public static function all(): array
    {
        return [
            // ───────── Card 1 — Identificação do Empreendimento ─────────
            ['card' => 1, 'field' => 'formalizedCompany', 'type' => 'boolean', 'question' => 'Empresa Formalizada'],
            ['card' => 1, 'field' => 'cnpj', 'question' => 'CNPJ'],
            ['card' => 1, 'field' => 'corporateName', 'question' => 'Razão social'],
            ['card' => 1, 'field' => 'companyNameOrTradeName', 'question' => 'Nome fantasia do seu empreendimento'],
            ['card' => 1, 'field' => 'yearOfEstablishment', 'question' => 'Ano de criação (formal e/ou informal)'],
            ['card' => 1, 'field' => 'companyNature', 'other' => true, 'question' => 'Natureza'],
            ['card' => 1, 'field' => 'companySector', 'other' => true, 'question' => 'Setor'],
            ['card' => 1, 'field' => 'companyLocation', 'other' => true, 'question' => 'Localização do empreendimento'],
            ['card' => 1, 'field' => 'zipCode', 'question' => 'Endereço completo — CEP'],
            ['card' => 1, 'field' => 'street', 'question' => 'Endereço completo — Endereço'],
            ['card' => 1, 'field' => 'complement', 'question' => 'Endereço completo — Complemento'],
            ['card' => 1, 'field' => 'district', 'question' => 'Endereço completo — Bairro'],
            ['card' => 1, 'field' => 'city', 'question' => 'Endereço completo — Cidade'],
            ['card' => 1, 'field' => 'state', 'question' => 'Endereço completo — UF'],
            // "Ponto de referência" está desativado no formulário atual, mas existe em respostas antigas
            ['card' => 1, 'field' => 'reference', 'question' => 'Endereço completo — Ponto de referência'],
            ['card' => 1, 'field' => 'companyAgeYears', 'question' => 'Idade do empreendimento (em anos)'],
            ['card' => 1, 'field' => 'operatingArea', 'other' => true, 'question' => 'Área de atuação'],
            ['card' => 1, 'field' => 'partnersCount', 'question' => 'Número de sócios'],
            ['card' => 1, 'field' => 'directEmployeesRange', 'question' => 'Número de funcionários diretos'],
            ['card' => 1, 'field' => 'annualRevenueLevel', 'question' => 'Qual é o faturamento anual aproximado do empreendimento?'],
            ['card' => 1, 'field' => 'operationMode', 'question' => 'O empreendimento é de natureza online, presencial ou híbrido?'],
            ['card' => 1, 'field' => 'website', 'question' => 'Redes sociais — Site'],
            ['card' => 1, 'field' => 'linkedin', 'question' => 'Redes sociais — Linkedin'],
            ['card' => 1, 'field' => 'instagram', 'question' => 'Redes sociais — Instagram'],
            ['card' => 1, 'field' => 'facebook', 'question' => 'Redes sociais — Facebook'],
            ['card' => 1, 'field' => 'email', 'question' => 'Redes sociais — E-mail'],
            ['card' => 1, 'field' => 'phone', 'question' => 'Redes sociais — Telefone'],

            // ───────── Card 2 — Identificação do Empreendedor Principal ─────────
            ['card' => 2, 'field' => 'entrepreneurFullName', 'question' => 'Nome'],
            ['card' => 2, 'field' => 'entrepreneurGender', 'question' => 'Gênero'],
            ['card' => 2, 'field' => 'entrepreneurBirthDate', 'question' => 'Data de nascimento'],
            ['card' => 2, 'field' => 'entrepreneurNationality', 'question' => 'Nacionalidade'],
            ['card' => 2, 'field' => 'entrepreneurNationality__naturalidade', 'question' => 'Nacionalidade — Naturalidade'],
            ['card' => 2, 'field' => 'entrepreneurCPF', 'question' => 'CPF'],
            ['card' => 2, 'field' => 'entrepreneurEmail', 'question' => 'E-mail'],
            ['card' => 2, 'field' => 'entrepreneurPhone', 'question' => 'Celular/WhatsApp'],

            // ───────── Card 3 — Experiência e Conhecimentos do Empreendedor ─────────
            ['card' => 3, 'field' => 'entrepreneurEducation', 'question' => 'Formação'],
            ['card' => 3, 'field' => 'entrepreneurRole', 'other' => true, 'question' => 'Cargo no empreendimento'],
            ['card' => 3, 'field' => 'entrepreneurFunctions', 'type' => 'multi', 'other' => true, 'question' => 'Funções que exerce no empreendimento'],
            ['card' => 3, 'field' => 'hasEntrepreneurExperience', 'question' => 'Você já tinha experiência como empreendedor?'],
            // O comentário tem um campo para a resposta "sim" e outro para "não"; só um deles existe por vez
            ['card' => 3, 'field' => ['experienceCommentSim', 'experienceCommentNao'], 'question' => 'Você já tinha experiência como empreendedor? — Comentário adicional'],
            ['card' => 3, 'field' => 'experienceTimes', 'question' => 'Quantas vezes já empreendeu?'],
            ['card' => 3, 'field' => 'experienceSector', 'question' => 'Em que área/setor?'],
            ['card' => 3, 'field' => 'hasClosedBusinesses', 'question' => 'Você já ENCERROU empreendimentos?'],
            ['card' => 3, 'field' => 'closedBusinessesCount', 'question' => 'Quantos empreendimentos encerrou?'],
            ['card' => 3, 'field' => 'hasSoldBusinesses', 'question' => 'Você já vendeu empreendimentos?'],
            ['card' => 3, 'field' => 'soldBusinessesCount', 'question' => 'Quantos empreendimentos vendeu?'],
            ['card' => 3, 'field' => 'soldBusinessesSector', 'question' => 'Em que área/setor vendeu?'],
            ['card' => 3, 'field' => 'startMotivation', 'question' => 'O que motivou você a começar a empreender?'],
            ['card' => 3, 'field' => 'startMotivationJustification', 'question' => 'O que motivou você a começar a empreender? — Justifique sua resposta'],
            ['card' => 3, 'field' => 'situationWhenStarted', 'other' => true, 'question' => 'Qual era a sua situação quando decidiu empreender?'],
            ['card' => 3, 'field' => 'firstSteps', 'type' => 'sequence', 'question' => 'Primeiros passos (escolha as 3 opções principais)'],
            ['card' => 3, 'field' => 'postCreationInnovation', 'question' => 'Após a criação do empreendimento, conte como você resolveu de forma inovadora um problema da empresa.'],

            // ───────── Card 4 — Recursos Financeiros e Não Financeiros ─────────
            ['card' => 4, 'field' => 'nfSelect', 'type' => 'sequence', 'question' => 'Quais recursos NÃO FINANCEIROS você investiu ao criar seu empreendimento? (Selecione 5 opções principais)'],
            ['card' => 4, 'field' => 'nf_equip_', 'type' => 'flags', 'question' => 'Quais recursos NÃO FINANCEIROS você investiu ao criar seu empreendimento? (Selecione 5 opções principais) — Especifique o equipamento'],
            ['card' => 4, 'field' => 'nf_rede_', 'type' => 'flags', 'question' => 'Quais recursos NÃO FINANCEIROS você investiu ao criar seu empreendimento? (Selecione 5 opções principais) — Especifique a rede de contatos'],
            ['card' => 4, 'field' => 'nf_infra_', 'type' => 'flags', 'question' => 'Quais recursos NÃO FINANCEIROS você investiu ao criar seu empreendimento? (Selecione 5 opções principais) — Especifique a infraestrutura'],
            [
                'card' => 4, 'field' => 'fSelect', 'type' => 'sequence',
                'details' => ['__other' => self::OTHER_VALUES, '__inv_terceiros' => ['investimento_terceiros']],
                'question' => 'Quais recursos FINANCEIROS você investiu na fase de criação? (Marque até 3 opções)',
            ],
            ['card' => 4, 'field' => 'renouncedSalaries', 'question' => 'Para iniciar o empreendimento/projeto, você renunciou a salários ou empregos remunerados?'],
            ['card' => 4, 'field' => 'initialDedication', 'question' => 'Qual a sua dedicação ao empreendimento em fase inicial (até 5 anos)?'],
            ['card' => 4, 'field' => 'initialDedicationHow', 'question' => 'Qual a sua dedicação ao empreendimento em fase inicial (até 5 anos)? — Como?'],
            ['card' => 4, 'field' => 'currentDedication', 'question' => 'E atualmente, qual a sua dedicação ao empreendimento?'],
            ['card' => 4, 'field' => 'currentDedicationHow', 'question' => 'E atualmente, qual a sua dedicação ao empreendimento? — Como?'],
            ['card' => 4, 'field' => 'volunteerType', 'question' => 'Você tem pessoas trabalhando de forma voluntária no seu empreendimento?'],
            ['card' => 4, 'field' => 'volunteersQty', 'question' => 'Você tem pessoas trabalhando de forma voluntária no seu empreendimento? — Quantas?'],
            ['card' => 4, 'field' => 'volunteersComment', 'question' => 'Você tem pessoas trabalhando de forma voluntária no seu empreendimento? — Comente sua resposta'],
            ['card' => 4, 'field' => 'viabilityTime', 'other' => 'viabilityOther', 'question' => 'Em quanto tempo o seu empreendimento se tornou viável economicamente?'],
            ['card' => 4, 'field' => 'riskInvSelect', 'type' => 'sequence', 'question' => 'Selecione 3 decisões que foram tomadas sobre riscos e investimentos financeiros na fase inicial (até 5 anos) do empreendimento.'],
            ['card' => 4, 'field' => ['invInitYear', 'invInitName'], 'type' => 'pairs', 'question' => 'Além de você, quem mais investiu no empreendimento na fase inicial (até 5 anos), detalhando ano/investimento?'],
            ['card' => 4, 'field' => ['invCurrYear', 'invCurrName'], 'type' => 'pairs', 'question' => 'Além de você, quem mais investiu no empreendimento na fase atual (após 5 anos), detalhando ano/investimento?'],
            ['card' => 4, 'field' => 'subsidies', 'question' => 'Você conseguiu subsídios de instituições e/ou participou de bancas de planos de negócios?'],
            ['card' => 4, 'field' => 'subsidiesDetail', 'question' => 'Você conseguiu subsídios de instituições e/ou participou de bancas de planos de negócios? — Especifique'],

            // ───────── Card 5 — Rede de Relações do Empreendedor ─────────
            ['card' => 5, 'field' => 'relSelect', 'type' => 'sequence', 'details' => [], 'question' => 'Quem você conhece que se tornou parceiro, colaborador ou sócio do empreendimento na fase inicial do empreendimento? A seguir, detalhe a natureza dos contatos. Escolher 3 principais opções na fase inicial (até 5 anos)'],
            ['card' => 5, 'field' => 'rel', 'select' => 'relSelect', 'type' => 'relations', 'question' => 'Quem você conhece que se tornou parceiro, colaborador ou sócio do empreendimento na fase inicial do empreendimento? — Detalhe dos contatos (Origem, Tipo de Colaboração, Natureza de Recursos)'],
            ['card' => 5, 'field' => 'relPostSelect', 'type' => 'sequence', 'details' => [], 'question' => 'Quem você conhece que se tornou parceiro, colaborador ou sócio do empreendimento na fase pós inicial do empreendimento? A seguir, detalhe a natureza dos contatos. Escolher 3 principais opções na fase pós inicial (após 5 anos)'],
            ['card' => 5, 'field' => 'relPost', 'select' => 'relPostSelect', 'type' => 'relations', 'question' => 'Quem você conhece que se tornou parceiro, colaborador ou sócio do empreendimento na fase pós inicial do empreendimento? — Detalhe dos contatos (Origem, Tipo de Colaboração, Natureza de Recursos)'],

            // ───────── Card 6 — Processo de Decisão do Empreendedor ─────────
            ['card' => 6, 'field' => 'decisionMain', 'question' => 'Você é o principal tomador de decisões no seu empreendimento?'],
            // Os selects exibidos quando a resposta é "não" não têm rótulo próprio na tela
            ['card' => 6, 'field' => 'decisionWho', 'type' => 'sequence', 'question' => 'Você é o principal tomador de decisões no seu empreendimento? — Com quem decide (quando a resposta é não)'],

            // ───────── Card 7 — Proposta de Valor ─────────
            ['card' => 7, 'field' => 'vpProblem', 'question' => 'Qual problema o seu empreendimento resolve? E seu principal produto?'],
            ['card' => 7, 'field' => 'valueDiff', 'type' => 'sequence', 'question' => 'Como o seu produto/serviço se diferencia das soluções existentes? Escolha até 3 opções, sendo a primeira a mais importante.'],

            // ───────── Card 8 — Segmentos de Clientes ─────────
            ['card' => 8, 'field' => 'firstClient', 'other' => 'firstClientOther', 'question' => 'Quem foi o seu primeiro cliente?'],
            ['card' => 8, 'field' => 'segGroup', 'type' => 'sequence', 'question' => 'Identifique grupos específicos que atualmente consomem seu produto/serviço? Escolha até 3 opções, sendo a primeira a mais importante.'],

            // ───────── Card 9 — Canais ─────────
            [
                'card' => 9, 'field' => 'channels', 'type' => 'sequence',
                'details' => ['__other' => self::OTHER_VALUES, '__socials[]' => ['redes_sociais']],
                'question' => 'Quais são os principais canais de vendas e comunicação? Escolha todas as opções que utilizar, sendo a primeira a mais importante.',
            ],

            // ───────── Card 10 — Relação com Clientes ─────────
            ['card' => 10, 'field' => 'fidelRel', 'type' => 'sequence', 'question' => 'Como fidelizar e fortalecer a relação com os clientes? Escolha todas as opções que utilizar, sendo a primeira a mais importante.'],
            ['card' => 10, 'field' => 'captaRel', 'type' => 'sequence', 'question' => 'Como você capta novos clientes e mantém a carteira de clientes atual? Escolha todas as opções que utilizar, sendo a primeira a mais importante.'],

            // ───────── Card 11 — Fontes de Receita ─────────
            ['card' => 11, 'field' => 'revSource', 'type' => 'sequence', 'question' => 'De que forma o seu empreendimento gera receita e qual é o modelo de monetização mais importante atualmente? Escolha todas as fontes utilizadas, sendo a primeira a mais importante.'],
            ['card' => 11, 'field' => 'monetModel', 'type' => 'sequence', 'question' => 'Qual é o modelo de monetização do seu produto/serviço? Escolha todas as fontes utilizadas, sendo a primeira a mais importante.'],

            // ───────── Card 12 — Recursos-Chave ─────────
            ['card' => 12, 'field' => 'keyRes', 'type' => 'sequence', 'question' => 'Quais são os principais recursos-chave necessários para que empreendimento funcione? Escolha as opções, sendo a primeira a mais importante.'],

            // ───────── Card 13 — Atividades-Chave ─────────
            ['card' => 13, 'field' => 'actKey', 'type' => 'sequence', 'question' => 'Quais são as atividades principais para o empreendimento funcionar? Escolha até 3 opções, sendo a primeira a mais importante.'],

            // ───────── Card 14 — Parcerias-Chave ─────────
            ['card' => 14, 'field' => 'partnersShares', 'question' => 'Atualmente, qual é o número de sócios e percentual de participação de cada sócio no capital do empreendimento?'],
            ['card' => 14, 'field' => 'mainPartners', 'type' => 'sequence', 'question' => 'Quem são seus principais parceiros para que seu empreendimento funcione? Escolha até 3 em ordem de importância, sendo a primeira a mais importante.'],

            // ───────── Card 15 — Rede de Parcerias ─────────
            ['card' => 15, 'field' => 'partnershipsFormal', 'question' => 'Quantas parcerias o empreendimento tem atualmente? — Parcerias Formais'],
            ['card' => 15, 'field' => 'partnershipsInformal', 'question' => 'Quantas parcerias o empreendimento tem atualmente? — Parcerias Informais'],
            ['card' => 15, 'field' => 'reasonSeekPartners', 'question' => 'Por que você busca parceiros para o empreendimento?'],
            ['card' => 15, 'field' => 'howSeekPartners', 'type' => 'sequence', 'question' => 'Como você busca parceiros para o empreendimento?'],
            ['card' => 15, 'field' => 'partnershipsBoostSales', 'type' => 'sequence', 'question' => 'O que você faz para impulsionar novas oportunidades de vendas do seu produto/serviço? — Parcerias para impulsionar vendas (escolha até 5 em ordem de importância, sendo a primeira a mais importante)'],
            ['card' => 15, 'field' => 'salesBoostOpportunities', 'type' => 'sequence', 'question' => 'O que você faz para impulsionar novas oportunidades de vendas do seu produto/serviço? — Vendas para impulsionar oportunidades (escolha até 5 em ordem de importância, sendo a primeira a mais importante)'],
            ['card' => 15, 'field' => 'receptivityPartners', 'type' => 'sequence', 'question' => 'Como costuma ser a sua receptividade para potenciais parceiros? Escolha até 3 opções, sendo a primeira a mais importante.'],

            // ───────── Card 16 — Estrutura de Custos ─────────
            ['card' => 16, 'field' => 'costChallenging', 'type' => 'sequence', 'question' => 'Quais custos você considera mais desafiadores ou mais altos em seu empreendimento? Escolha até 3 opções, sendo a primeira a mais importante.'],

            // ───────── Card 17 — Inovação ─────────
            ['card' => 17, 'field' => 'innovationDefinition', 'question' => 'Defina em uma frase curta o que é inovação para você.'],
            ['card' => 17, 'field' => 'hasPatents', 'question' => 'O empreendimento tem patentes registradas?'],
            ['card' => 17, 'field' => 'patentsCount', 'question' => 'O empreendimento tem patentes registradas? — Quantas'],
            ['card' => 17, 'field' => 'hasInnovationAward', 'question' => 'O empreendimento recebeu algum prêmio de inovação nos últimos três anos?'],
            ['card' => 17, 'field' => 'innovationAwardDescription', 'question' => 'O empreendimento recebeu algum prêmio de inovação nos últimos três anos? — Qual?'],
            ['card' => 17, 'field' => 'innovationLevel', 'question' => 'Considerando que todo empreendimento inova de alguma forma, sendo 1 pouco e 5 muito, quão inovadora é o seu empreendimento?'],
            ['card' => 17, 'field' => 'newProductsLaunchedLast3Years', 'question' => 'Quantos novos produtos o empreendimento lançou nos últimos três anos?'],
            ['card' => 17, 'field' => 'newProductsRevenueShare', 'question' => 'Qual é o percentual do faturamento decorrente de novos produtos lançados nos últimos três anos?'],
            ['card' => 17, 'field' => 'interactsUniversities', 'question' => 'Na maioria das vezes, o seu empreendimento interage com universidades e centros / institutos tecnológicos?'],
            ['card' => 17, 'field' => 'universityInteractionType', 'other' => 'universityInteractionOther', 'question' => 'Na maioria das vezes, o seu empreendimento interage com universidades e centros / institutos tecnológicos? — Como?'],
            ['card' => 17, 'field' => 'revenueGrowthLevel', 'question' => 'Qual o nível de crescimento do faturamento do empreendimento nos últimos três anos?'],
            ['card' => 17, 'field' => 'lossesMainAction', 'type' => 'multi', 'other' => 'lossesMainActionOther', 'question' => 'Quais as principais ações que são tomadas para superar prejuízos?'],
            ['card' => 17, 'field' => 'monitorTechTrends', 'question' => 'É realizado monitoramento das últimas tendências tecnológicas do setor?'],
            ['card' => 17, 'field' => 'monitorTechLevel', 'question' => 'É realizado monitoramento das últimas tendências tecnológicas do setor? — O quanto é monitorado?'],
            ['card' => 17, 'field' => 'usesScientificKnowledge', 'question' => 'É utilizado conhecimento científico no desenvolvimento de seus produtos?'],
            ['card' => 17, 'field' => 'scientificKnowledgeSource', 'question' => 'É utilizado conhecimento científico no desenvolvimento de seus produtos? — Qual a fonte principal?'],
            ['card' => 17, 'field' => 'lastActionIncreasedProfit', 'question' => 'Qual foi a última ação tomada pelo empreendimento que resultou em aumento do lucro?'],

            // ───────── Card 18 — Impactos e Externalidades Positivas ─────────
            ['card' => 18, 'field' => 'mainImpact', 'other' => 'mainImpactOther', 'question' => 'Escolha o principal impacto ou externalidade positiva gerada pelo empreendimento.'],
            ['card' => 18, 'field' => 'impactEvaluationPerformed', 'question' => 'Para casos de empreendimentos de impacto socioambiental, é realizada alguma avaliação de impactos do empreendimento?'],
            ['card' => 18, 'field' => 'impactEvaluationType', 'question' => 'Para casos de empreendimentos de impacto socioambiental, é realizada alguma avaliação de impactos do empreendimento? — Qual o tipo da avaliação?'],

            // ───────── Card 19 — Trajetória do Empreendimento ─────────
            ['card' => 19, 'field' => 'milestones', 'type' => 'list', 'question' => 'Informe quais são os principais marcos (anuais) do seu empreendimento desde a sua criação até os dias atuais.'],

            // ───────── Card 20 — Parcerias ─────────
            ['card' => 20, 'field' => 'partnerships', 'type' => 'list', 'question' => 'Informe quais são as principais parcerias do seu empreendimento por ano.'],
        ];
    }

    /** Chave do campo de texto livre "outro" de uma coluna text/multi (ou null). */
    public static function otherKey(array $column): ?string
    {
        $other = $column['other'] ?? null;

        if ($other === true) {
            return ((array) $column['field'])[0] . '__other';
        }

        return is_string($other) ? $other : null;
    }

    /** Sufixos de campos dependentes de uma coluna sequence => valores que os ativam. */
    public static function sequenceDetails(array $column): array
    {
        return $column['details'] ?? self::SEQUENCE_DEFAULT_DETAILS;
    }

    /** Expressão regular com todas as chaves do JSON cobertas pela coluna. */
    public static function pattern(array $column): string
    {
        $quote = fn (string $text) => preg_quote($text, '/');
        $fields = array_map($quote, (array) $column['field']);

        switch ($column['type'] ?? 'text') {
            case 'sequence':
                $suffixes = array_map($quote, array_keys(self::sequenceDetails($column)));
                $tail = $suffixes ? '(' . implode('|', $suffixes) . ')?' : '';

                return '/^' . $fields[0] . '\d+' . $tail . '$/';

            case 'flags':
                return '/^' . $fields[0] . '[A-Za-z0-9_]+$/';

            case 'pairs':
                return '/^(' . implode('|', $fields) . ')\d+$/';

            case 'relations':
                return '/^' . $fields[0] . '_[A-Za-z]+_(' . implode('|', self::RELATION_PARTS) . ')_\d+(\[\])?$/';

            default:
                $other = self::otherKey($column);
                if ($other !== null) {
                    $fields[] = $quote($other);
                }

                return '/^(' . implode('|', $fields) . ')$/';
        }
    }

    /** Diz se a chave gravada no card informado é exibida por alguma coluna do mapa. */
    public static function covers(int|string $card, string $key): bool
    {
        foreach (self::all() as $column) {
            if ((string) $column['card'] === (string) $card && preg_match(self::pattern($column), $key) === 1) {
                return true;
            }
        }

        return false;
    }

    public static function isIgnored(int|string $card, string $key): bool
    {
        return array_key_exists("{$card}.{$key}", self::IGNORED_FIELDS);
    }
}
