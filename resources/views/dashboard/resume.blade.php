<!DOCTYPE html>
<html>

<head>
    <title>TEM - Territorial Effectuation Monitoring</title>
    <link rel="icon" type="image/x-icon" href="{{ asset('assets/img/favicon.ico') }}">
    <meta charset="UTF-8">
    <link rel="stylesheet" href="{{ asset('assets/vendor/bootstrap-5.3.8/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/vendor/fontawesome-free-5.15.4/css/all.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/styles.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/app.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/responsive.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/resume.css') }}">
</head>

<body>
    <!-- Start Section Header -->
    <header class="section-header">
        <div class="container">
            <div class="d-flex flex-wrap align-items-center justify-content-between">
                <a href="/dashboard" class="d-flex align-items-center text-dark text-decoration-none">
                    <img class="tem-logo" src="{{ asset('assets/img/tem-logo.png') }}" alt="Logo TEM" />
                </a>
                <div class="d-flex align-items-center gap-3">
                    <ul class="nav nav-pills mb-0">
                        <li class="nav-item"><a href="/dashboard" class="nav-link">Início</a></li>
                        <li class="nav-item"><a href="/logout" class="nav-link text-danger">Sair</a></li>
                    </ul>
                    <div class="ms-2 d-flex align-items-center">
                        @include('partials.google-translate')
                    </div>
                </div>
            </div>
        </div>
    </header>
    <!-- End Section Header -->

    <!-- Main Resume Page -->
    <main class="tem-resume-page">
        <div class="container d-flex flex-column gap-5">

            <!-- Hero Section -->
            <div class="resume-hero-card">
                <h1 class="tem-title">{{ $business->business_name }}</h1>

                @php
                $card1 = $businessData['1'] ?? [];
                @endphp

                <div class="resume-hero-meta">
                    {{-- Website --}}
                    @if (!empty($card1['website']))
                    @php
                    $website = $card1['website'];
                    $websiteUrl = \Illuminate\Support\Str::startsWith($website, ['http://', 'https://'])
                    ? $website
                    : 'https://' . $website;
                    @endphp
                    <a target="_blank" href="{{ $websiteUrl }}">
                        <i class="fas fa-globe fa-lg"></i>
                        <span>{{ $website }}</span>
                    </a>
                    @endif

                    {{-- Instagram --}}
                    @if (!empty($card1['instagram']))
                    @php
                    $instagram = $card1['instagram'];
                    $instagramHandle = ltrim($instagram, '@');
                    $instagramUrl = \Illuminate\Support\Str::startsWith($instagram, ['http://', 'https://'])
                    ? $instagram
                    : 'https://www.instagram.com/' . $instagramHandle;
                    @endphp
                    <a target="_blank" href="{{ $instagramUrl }}">
                        <i class="fab fa-instagram fa-lg"></i>
                        <span>{{ $instagram }}</span>
                    </a>
                    @endif
                </div>

                <div class="tem-actions mt-2">
                    <button class="btn-tem" id="btnDownloadReport">
                        <i class="fas fa-file-pdf"></i>
                        Baixar Relatório
                    </button>
                    {{-- Excel com as respostas do questionário: traz dados pessoais, só administrador --}}
                    @if (auth()->user()->is_admin)
                        <form method="POST" action="{{ route('admin.export') }}" class="d-inline-block ms-2 mb-0">
                            @csrf
                            <input type="hidden" name="businesses[]" value="{{ $business->url_hash }}">
                            <button type="submit" class="btn-tem" id="btnDownloadExcel">
                                <i class="fas fa-file-excel"></i>
                                Baixar Excel
                            </button>
                        </form>
                    @endif
                </div>
            </div>

            <!-- Resumo do empreendimento (texto da coordenação): só administrador ou avaliador com acesso -->
            @if (!empty($canSeeBusinessResume) && filled($businessResume))
            <div class="summary-section">
                <h2 class="resume-section-title">Descrição do Empreendimento</h2>
                <p class="summary-text summary-text-multiline">{{ $businessResume }}</p>
            </div>
            @endif

            <!-- Timeline Section -->
            <section class="resume-section">
                <h2 class="resume-section-title">Linha do tempo</h2>

                @php
                $milestones = $businessData['19']['milestones'] ?? [];

                // remove entradas sem ano ou descrição
                $milestones = array_filter($milestones, function ($item) {
                    return !empty($item['year']) && !empty($item['description']);
                });

                // ordenar do ano menor para o maior (anos menores primeiro)
                usort($milestones, function ($a, $b) {
                    return intval($a['year']) <=> intval($b['year']);
                });
                @endphp

                <div class="timeline-wrapper">
                    <div class="timeline-scroll">
                        <div class="timeline-track">
                            <div class="timeline-line"></div>

                            @php
                            $timelineColors = ['#0D9488', '#7C3AED', '#16A34A', '#2563EB', '#DB2777', '#0284C7', '#EA580C', '#D97706'];
                            @endphp

                            @foreach ($milestones as $index => $milestone)
                            @php
                            $year = $milestone['year'] ?? '';
                            $fullDesc = $milestone['description'] ?? '';
                            $shortDesc = \Illuminate\Support\Str::limit($fullDesc, 60, '...');
                            $isBottom = $index % 2 === 1;
                            $itemColor = $timelineColors[$index % count($timelineColors)];
                            @endphp

                            <div class="timeline-item {{ $isBottom ? 'timeline-item--bottom' : '' }}"
                                data-descbig="{{ e($fullDesc) }}"
                                data-full-text="{{ e($fullDesc) }}"
                                data-modal-title="Linha do tempo - {{ $year }}">
                                <div class="timeline-card" style="background-color: {{ $itemColor }};">
                                    <span>{{ $year }}</span>
                                    <i class="fas fa-book-open timeline-card-icon" style="color: {{ $itemColor }}; border-color: {{ $itemColor }};" aria-hidden="true"></i>
                                </div>
                                <p class="timeline-text">
                                    {{ $shortDesc }}
                                </p>
                            </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </section>

            <!-- Business Model Canvas Section -->
            <section class="resume-section">
                <h2 class="resume-section-title">Modelo de Negócios</h2>

                @php
                $card1 = $businessData['1'] ?? [];
                $card7 = $businessData['7'] ?? [];
                $card8 = $businessData['8'] ?? [];
                $card9 = $businessData['9'] ?? [];
                $card10 = $businessData['10'] ?? [];
                $card11 = $businessData['11'] ?? [];
                $card12 = $businessData['12'] ?? [];
                $card13 = $businessData['13'] ?? [];
                $card14 = $businessData['14'] ?? [];
                $card16 = $businessData['16'] ?? [];

                // Mapeamento de códigos -> labels legíveis
                $labels = [
                    // 14.x - Parcerias-chave
                    'centros_pesquisa_pdu' => 'Centros de pesquisa e desenvolvimento (P&D) ou universidades',
                    'distribuidores_revendedores' => 'Distribuidores e revendedores',
                    'entrada_novos_investidores' => 'Entrada de novos investidores',
                    'entrada_socios' => 'Entrada de sócios',
                    'fornecedores' => 'Fornecedores',
                    'instituicoes_financeiras' => 'Instituições financeiras',
                    'investidores_privados' => 'Investidores privados',
                    'investidores_publicos' => 'Investidores públicos',
                    'logistica' => 'Logística',
                    'mkt_publicidade' => 'Empreendimentos de marketing e publicidade',
                    'ongs_nao_governamentais' => 'Organizações não governamentais (ONGs)',
                    'lideres_influenciadores' => 'Líderes ou influenciadores comunitários',
                    'parceiros_tecnologia' => 'Parceiros de tecnologia (infraestrutura tecnológica, aplicativos ou plataformas online)',
                    'pequenos_comerciantes_locais' => 'Pequenos comerciantes locais',

                    // 13.x - Atividades-chave
                    'acoes_vendas_locais' => 'Ações de vendas locais',
                    'capacitacao_treinamento_moradores' => 'Capacitação ou treinamento de moradores de favela/comunidade',
                    'desenvolvimento_novos_produtos_servicos' => 'Desenvolvimento de novos produtos ou serviços',
                    'engajamento_comunitario' => 'Engajamento comunitário',
                    'eventos_parcerias_locais' => 'Eventos e parcerias locais',
                    'logistica_distribuicao' => 'Logistica e distribuição',
                    'marketing_vendas' => 'Marketing e Vendas',
                    'prestacao_servicos' => 'Prestação de Serviços',
                    'servicos_educacao_saude' => 'Prestação de serviços como educação ou saúde',
                    'producao_fornecimento_produtos_essenciais' => 'Produção ou fornecimento de produtos essenciais',
                    'producao_produtos' => 'Produção de produtos',

                    // 7.x — Proposta de Valor (valueDiff)
                    'qualidade_superior' => 'Qualidade Superior',
                    'facilidade_uso' => 'Facilidade de Uso',
                    'eficiencia_rapidez' => 'Maior eficiência ou rapidez',
                    'nicho_especifico' => 'Atende a um nicho específico',
                    'preco_acessivel' => 'Preço mais acessível',
                    'facilidade_acesso' => 'Facilidade de acesso (presença local, sem necessidade de deslocamento)',
                    'nao_ofertado_favela' => 'Produto não ofertado na favela',
                    'melhor_qualidade' => 'Produto/Serviço de melhor qualidade',
                    'solucao_mais_rapida' => 'Solução mais rápida ou eficiente',

                    // 10.x - Relacionamento com clientes
                    'atendimento_personalizado' => 'Atendimento personalizado',
                    'programas_fidelidade' => 'Programas de fidelidade',
                    'suporte_24_7' => 'Suporte disponível 24 horas por dia, 7 dias por semana.',
                    'boca_a_boca' => 'Incentivando o boca a boca e indicações',
                    'comunidades_grupos' => 'Comunidades ou grupos online',
                    'automacao_autoatendimento' => 'Automação e autoatendimento',
                    'publicidade_marketing_digital' => 'Através de publicidade e marketing digital',
                    'redes_sociais_comunicacao' => 'Através de redes sociais e comunicação digital',
                    'parcerias_locais' => 'Parcerias com outros empreendimentos locais',
                    'parcerias_indicacoes' => 'Parcerias e indicações',
                    'por_meio_atendimento' => 'Por meio de atendimento',
                    'promocoes_descontos' => 'Oferecendo promoções e descontos',
                    'promocoes_novos_clientes' => 'Promoções e descontos para novos clientes',

                    // 8.x - Segmento de clientes
                    'amigo_familiar' => 'Amigo ou familiar',
                    'moradores_favela' => 'Moradores da favela (pessoas físicas)',
                    'mercado_local' => 'Cliente de mercado local',
                    'empreendimentos_locais' => 'Empreendimentos locais (comércio, pequenos empreendimentos)',
                    'ongs' => 'ONGs ou organizações comunitárias',
                    'pessoas_fisicas' => 'Pessoas físicas',
                    'pessoas_juridicas' => 'Pessoas jurídicas',
                    'publico_fora_favela' => 'Público fora da favela que se beneficia dos produtos/serviços',
                    'faixa_etaria' => 'Consumidor final na faixa etária (jovens, adultos, idosos)',
                    'tipo_renda' => 'Consumidor final por tipo de renda (baixa, média, alta)',
                    'ocupacao' => 'Consumidor final por ocupação (trabalhadores informais, pequenos empresários, etc.)',
                    'pequenas_empresas' => 'Pequenas Empresas',
                    'grandes_empresas' => 'Grandes Empresas',

                    // 12.x - Recursos-chave
                    'capital_financeiro' => 'Capital financeiro (próprio ou de investidores)',
                    'conhecimento_comunidade' => 'Conhecimento sobre a comunidade e seus desafios',
                    'doadores' => 'Doadores',
                    'financiamento_coletivo' => 'Financiamento coletivo',
                    'infraestrutura' => 'Infraestrutura (prédio, lojas, espaço físico, equipamentos)',
                    'mao_de_obra_local' => 'Mão de obra local (moradores da favela/comunidade)',
                    'parcerias_comercios_organizacoes' => 'Parcerias com comércios ou organizações locais',
                    'patrocinadores_diretos' => 'Patrocinadores diretos',
                    'patrocinadores_lei_incentivo' => 'Patrocinadores via lei de incentivo',
                    'pessoas_assalariadas' => 'Pessoas assalariadas (equipe, expertise)',
                    'pessoas_equipe' => 'Pessoas (Equipe, expertise)',
                    'propriedade_intelectual' => 'Propriedade intelectual (patentes, marcas)',
                    'tecnologia' => 'Tecnologia (aplicativos, sites)',
                    'voluntarios' => 'Voluntários',

                    // 9.1 - Canais
                    'internet' => 'Internet',
                    'anuncios' => 'Anúncios',
                    'lojas_franquias_marketing' => 'Lojas físicas, franquias ou por meio de canais de marketing como redes sociais',
                    'redes_sociais' => 'Redes sociais',
                    'vendas_diretas_feiras_parcerias' => 'Vendas diretas de porta em porta, feiras locais ou parcerias com lideranças comunitárias',

                    // 16.x — Estrutura de Custos (costChallenging1/2/3)
                    'producao' => 'Produção',
                    'marketing_publicidade' => 'Marketing e Publicidade',
                    'tecnologia_infraestrutura' => 'Tecnologia e Infraestrutura',
                    'salarios_beneficios' => 'Salários e Benefícios',
                    'manutencao_precos_acessiveis' => 'Manutenção de preços acessíveis',
                    'investimento_logistica' => 'Investimento em Logística (entrega, transporte)',
                    'contratacao_retencao_colaboradores' => 'Contratação e retenção de colaboradores qualificados',
                    'custos_regulamentacoes_burocracia' => 'Custos com regulamentações e burocracia',

                    // 11.x - Fontes de receita
                    'venda_direta_produtos' => 'Venda direta de produtos',
                    'prestacao_servicos' => 'Prestação de serviços',
                    'assinatura_adesao' => 'Modelos de assinatura ou adesão',
                    'taxas_transacao_comissoes' => 'Taxas de transação ou comissões',
                    'publicidade' => 'Publicidade',
                    'licenciamento' => 'Licenciamento',
                    'patrocinio_direto' => 'Patrocínio direto',
                    'patrocinio_lei_incentivo' => 'Patrocínio via lei de incentivo',
                    'doacao' => 'Doação',
                    'venda_unica' => 'Venda única',
                    'assinatura_recorrente'=> 'Assinatura recorrente',
                    'freemium' => 'Modelo Freemium (gratuito com opções pagas)',
                    'taxa_transacao_uso' => 'Taxa por transação de uso',
                ];

                // Helper genérico para mapear opção (considerando "Outro/Outros")
                $resolveOption = function (array $card, string $key, ?string $value) use ($labels) {
                    if (!$value) {
                        return null;
                    }

                    $raw = (string) $value;

                    // Se for "outro" / "outros", tenta achar o campo de texto associado
                    if (in_array(mb_strtolower($raw), ['outro', 'outros'], true)) {
                        $candidates = [
                            $key . '__other',
                            $key . '_other',
                            $key . 'Other',
                            preg_replace('/\d+$/', '__other', $key),
                            preg_replace('/\d+$/', '_other', $key),
                            preg_replace('/\d+$/', 'Other', $key),
                        ];

                        foreach ($candidates as $ck) {
                            if (!empty($card[$ck])) {
                                return $card[$ck];
                            }
                        }
                    }

                    return $labels[$raw] ?? $raw;
                };

                // Helper para montar lista a partir de prefixo + índice sequencial
                $collectSeq = function (array $card, string $prefix, int $max = 10) use ($resolveOption) {
                    $items = [];
                    for ($i = 1; $i <= $max; $i++) {
                        $key = $prefix . $i;
                        if (!isset($card[$key]) || $card[$key] === null || $card[$key] === '') {
                            continue;
                        }
                        $items[] = $resolveOption($card, $key, $card[$key]);
                    }
                    return array_values(array_filter($items));
                };

                // 1) Parcerias-chave (14.1 e 14.2)
                $socios = [];
                if (!empty($card14['partnersShares'])) {
                    $socios[] = $card14['partnersShares'];
                }
                $principaisParceiros = $collectSeq($card14, 'mainPartners', 10);

                // 2) Atividades-chave (13.1)
                $atividadesChave = $collectSeq($card13, 'actKey', 10);

                // 3) Proposta de valor (7.1 e 7.2)
                $vpProblem = $card7['vpProblem'] ?? null;
                $valueDiffs = $collectSeq($card7, 'valueDiff', 10);

                // 4) Relacionamento com clientes (10.2 = captação, 10.1 = fidelização)
                $captacao = $collectSeq($card10, 'captaRel', 10);
                $fidelizacao = $collectSeq($card10, 'fidelRel', 10);

                // 5) Segmento de clientes (8.1 e 8.2)
                $primeiroCliente = [];
                if (!empty($card8['firstClient'])) {
                    $primeiroCliente[] = $resolveOption($card8, 'firstClient', $card8['firstClient']);
                }
                $segmentosClientes = $collectSeq($card8, 'segGroup', 10);

                // 6) Recursos-chave (12.1)
                $recursosChave = $collectSeq($card12, 'keyRes', 10);

                // 7) Canais (9.1)
                $channels = [];
                for ($i = 1; $i <= 10; $i++) {
                    $key = 'channels' . $i;
                    if (empty($card9[$key])) {
                        continue;
                    }

                    $raw = $card9[$key];
                    $label = $resolveOption($card9, $key, $raw);

                    if ($raw === 'redes_sociais') {
                        $socials = [];
                        if (!empty($card1['facebook'])) { $socials[] = 'Facebook'; }
                        if (!empty($card1['instagram'])) { $socials[] = 'Instagram'; }
                        if (!empty($card1['linkedin'])) { $socials[] = 'LinkedIn'; }
                        if (!empty($card1['phone'])) { $socials[] = 'WhatsApp'; }

                        if ($socials) {
                            $label .= ' (' . implode(', ', $socials) . ')';
                        }
                    }

                    $channels[] = $label;
                }

                // 8) Estrutura de custos (16.1)
                $estruturaCustos = $collectSeq($card16, 'costChallenging', 10);

                // 9) Fontes de receita (11.1 e 11.2)
                $fontesReceitaParte1 = $collectSeq($card11, 'revSource', 10);
                $fontesReceitaParte2 = $collectSeq($card11, 'monetModel', 10);
                @endphp

                <div class="bmodel-board">
                    <!-- PARTE DE CIMA (canvas principal) -->
                    <div class="bmodel-top">

                        <!-- Parcerias-chave -->
                        <div class="bmodel-cell">
                            <div class="bmodel-header bmodel-header-partners">
                                <span>Parcerias-chave</span>
                                <i class="fas fa-handshake"></i>
                            </div>
                            <div class="bmodel-body">
                                <h4 class="bmodel-subtitle">Sócios:</h4>
                                @if (!empty($socios))
                                <ul>
                                    @foreach ($socios as $item)
                                    <li>{{ $item }}</li>
                                    @endforeach
                                </ul>
                                @else
                                <p class="text-muted mb-2">Não informado.</p>
                                @endif

                                <hr class="bmodel-divider">

                                <h4 class="bmodel-subtitle">Principais parceiros:</h4>
                                @if (!empty($principaisParceiros))
                                <ul>
                                    @foreach ($principaisParceiros as $item)
                                    <li>{{ $item }}</li>
                                    @endforeach
                                </ul>
                                @else
                                <p class="text-muted mb-0">Não informado.</p>
                                @endif
                            </div>
                        </div>

                        <!-- Atividades-chave / Recursos-chave -->
                        <div class="bmodel-cell bmodel-cell-split border-start">

                            <!-- Atividades-chave -->
                            <div class="bmodel-cell-half">
                                <div class="bmodel-header bmodel-header-activities">
                                    <span>Atividades-chave</span>
                                    <i class="fas fa-briefcase"></i>
                                </div>
                                <div class="bmodel-body">
                                    @if (!empty($atividadesChave))
                                    <ul>
                                        @foreach ($atividadesChave as $item)
                                        <li>{{ $item }}</li>
                                        @endforeach
                                    </ul>
                                    @else
                                    <p class="text-muted mb-0">Não informado.</p>
                                    @endif
                                </div>
                            </div>

                            <!-- Recursos-chave -->
                            <div class="bmodel-cell-half border-top">
                                <div class="bmodel-header bmodel-header-resources">
                                    <span>Recursos-chave</span>
                                    <i class="fas fa-box"></i>
                                </div>
                                <div class="bmodel-body">
                                    @if (!empty($recursosChave))
                                    <ul>
                                        @foreach ($recursosChave as $item)
                                        <li>{{ $item }}</li>
                                        @endforeach
                                    </ul>
                                    @else
                                    <p class="text-muted mb-0">Não informado.</p>
                                    @endif
                                </div>
                            </div>

                        </div>

                        <!-- Proposta de valor -->
                        <div class="bmodel-cell border-start">
                            <div class="bmodel-header bmodel-header-value">
                                <span>Proposta de valor</span>
                                <i class="fas fa-star"></i>
                            </div>
                            <div class="bmodel-body">
                                @if (!empty($vpProblem))
                                <p>{!! nl2br(e($vpProblem)) !!}</p>
                                @else
                                <p class="text-muted">Não informado.</p>
                                @endif

                                <hr class="bmodel-divider">

                                @if (!empty($valueDiffs))
                                <ul>
                                    @foreach ($valueDiffs as $item)
                                    <li>{{ $item }}</li>
                                    @endforeach
                                </ul>
                                @else
                                <p class="text-muted mb-0">Sem diferenciais cadastrados.</p>
                                @endif
                            </div>
                        </div>

                        <!-- Relação com clientes / Canais -->
                        <div class="bmodel-cell bmodel-cell-split border-start">

                            <!-- Relação com clientes -->
                            <div class="bmodel-cell-half">
                                <div class="bmodel-header bmodel-header-relationship">
                                    <span>Relação com clientes</span>
                                    <i class="fas fa-heart"></i>
                                </div>
                                <div class="bmodel-body">
                                    <h4 class="bmodel-subtitle">Captação:</h4>
                                    @if (!empty($captacao))
                                    <ul>
                                        @foreach ($captacao as $item)
                                        <li>{{ $item }}</li>
                                        @endforeach
                                    </ul>
                                    @else
                                    <p class="text-muted mb-2">Não informado.</p>
                                    @endif

                                    <hr class="bmodel-divider">

                                    <h4 class="bmodel-subtitle">Fidelização:</h4>
                                    @if (!empty($fidelizacao))
                                    <ul>
                                        @foreach ($fidelizacao as $item)
                                        <li>{{ $item }}</li>
                                        @endforeach
                                    </ul>
                                    @else
                                    <p class="text-muted mb-0">Não informado.</p>
                                    @endif
                                </div>
                            </div>

                            <!-- Canais -->
                            <div class="bmodel-cell-half border-top">
                                <div class="bmodel-header bmodel-header-channels">
                                    <span>Canais</span>
                                    <i class="fas fa-paper-plane"></i>
                                </div>
                                <div class="bmodel-body">
                                    @if (!empty($channels))
                                    <ul>
                                        @foreach ($channels as $item)
                                        <li>{{ $item }}</li>
                                        @endforeach
                                    </ul>
                                    @else
                                    <p class="text-muted mb-0">Não informado.</p>
                                    @endif
                                </div>
                            </div>

                        </div>

                        <!-- Segmento de clientes -->
                        <div class="bmodel-cell border-start">
                            <div class="bmodel-header bmodel-header-segments">
                                <span>Segmento de clientes</span>
                                <i class="fas fa-users"></i>
                            </div>
                            <div class="bmodel-body">
                                <h4 class="bmodel-subtitle">Primeiro cliente:</h4>
                                @if (!empty($primeiroCliente))
                                <ul>
                                    @foreach ($primeiroCliente as $item)
                                    <li>{{ $item }}</li>
                                    @endforeach
                                </ul>
                                @else
                                <p class="text-muted mb-2">Não informado.</p>
                                @endif

                                <hr class="bmodel-divider">

                                @if (!empty($segmentosClientes))
                                <ul>
                                    @foreach ($segmentosClientes as $item)
                                    <li>{{ $item }}</li>
                                    @endforeach
                                </ul>
                                @else
                                <p class="text-muted mb-0">Sem segmentos adicionais cadastrados.</p>
                                @endif
                            </div>
                        </div>

                    </div>

                    <!-- PARTE DE BAIXO (estrutura de custos / fontes de receita) -->
                    <div class="bmodel-bottom border-top">

                        <!-- Estrutura de custos -->
                        <div class="bmodel-cell">
                            <div class="bmodel-header bmodel-header-costs">
                                <span>Estrutura de custos</span>
                                <i class="fas fa-clipboard-list"></i>
                            </div>
                            <div class="bmodel-body">
                                @if (!empty($estruturaCustos))
                                <ul>
                                    @foreach ($estruturaCustos as $item)
                                    <li>{{ $item }}</li>
                                    @endforeach
                                </ul>
                                @else
                                <p class="text-muted mb-0">Não informado.</p>
                                @endif
                            </div>
                        </div>

                        <!-- Fontes de receita -->
                        <div class="bmodel-cell border-start">
                            <div class="bmodel-header bmodel-header-revenue">
                                <span>Fontes de receita</span>
                                <i class="fas fa-dollar-sign"></i>
                            </div>
                            <div class="bmodel-body">
                                @if (!empty($fontesReceitaParte1))
                                <ul>
                                    @foreach ($fontesReceitaParte1 as $item)
                                    <li>{{ $item }}</li>
                                    @endforeach
                                </ul>
                                @else
                                <p class="text-muted mb-2">Não informado.</p>
                                @endif

                                <hr class="bmodel-divider">

                                @if (!empty($fontesReceitaParte2))
                                <ul>
                                    @foreach ($fontesReceitaParte2 as $item)
                                    <li>{{ $item }}</li>
                                    @endforeach
                                </ul>
                                @else
                                <p class="text-muted mb-0">Sem modelos de monetização adicionais.</p>
                                @endif
                            </div>
                        </div>

                    </div>
                </div>
            </section>

            <!-- Partnerships Section -->
            <section class="resume-section">
                <h2 class="resume-section-title">Parcerias</h2>

                @php
                $partnerships = $businessData['20']['partnerships'] ?? [];

                // remove entradas sem ano ou descrição
                $partnerships = array_filter($partnerships, function ($item) {
                    return !empty($item['year']) && !empty($item['description']);
                });

                // ordenar do ano menor para o maior
                usort($partnerships, function ($a, $b) {
                    return intval($a['year']) <=> intval($b['year']);
                });

                $partnershipCount = count($partnerships);
                @endphp

                <div class="partnership-wrapper">
                    <div class="partnership-scroll">
                        <div class="partnership-track">

                            @foreach ($partnerships as $index => $partnership)
                            @php
                            $year = $partnership['year'] ?? '';
                            $fullDesc = $partnership['description'] ?? '';
                            $shortDesc = \Illuminate\Support\Str::limit($fullDesc, 60, '...');
                            $isLast = ($index === $partnershipCount - 1);
                            @endphp

                            <div class="partnership-item"
                                data-descbig="{{ e($fullDesc) }}"
                                data-full-text="{{ e($fullDesc) }}"
                                data-modal-title="Parcerias - {{ $year }}">
                                <div class="partnership-year">
                                    <span>{{ $year }}</span>
                                    <i class="fas fa-book-open partnership-year-icon" aria-hidden="true"></i>
                                </div>
                                <p class="partnership-text">
                                    {{ $shortDesc }}
                                </p>
                            </div>

                            @if (! $isLast)
                            <div class="partnership-separator">
                                <i class="fas fa-chevron-right"></i>
                            </div>
                            @endif
                            @endforeach

                        </div>
                    </div>
                </div>
            </section>

        </div>
    </main>
    <!-- End Main Resume Page -->

    <!-- Start Section Footer -->
    <section class="footer-section">
        <div class="container">
            <footer class="d-flex flex-wrap justify-content-between align-items-center py-3 my-4 border-top">
                <div class="col-12 d-flex align-items-center justify-content-center">
                    <span class="mb-3 mb-md-0 text-body-secondary">© 2025 TEM - Versão 1.0.0</span>
                </div>
            </footer>
        </div>
    </section>
    <!-- End Section Footer -->

</body>

<!-- JS Scripts -->
<script src="{{ asset('assets/js/index.js') }}"></script>
<script src="{{ asset('assets/vendor/bootstrap-5.3.8/js/bootstrap.bundle.min.js') }}"></script>
<script src="{{ asset('assets/js/resume-print.js') }}"></script>
<script src="{{ asset('assets/js/resume-modal-click.js') }}"></script>

</html>
