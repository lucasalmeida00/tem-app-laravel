<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <title>Administração - TEM - Territorial Effectuation Monitoring</title>
    <link rel="icon" type="image/x-icon" href="{{ asset('assets/img/favicon.ico') }}">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <link rel="stylesheet" href="{{ asset('assets/vendor/bootstrap-5.3.8/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/vendor/fontawesome-free-5.15.4/css/all.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/design-tokens.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/styles.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/app.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/admin-edit.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/responsive.css') }}">
</head>

<body>
    <!-- Start Section Header -->
    <header class="section-header">
        <div class="container">
            <div class="d-flex flex-wrap align-items-center justify-content-between">
                <a href="{{ route('dashboard') }}" class="d-flex align-items-center text-dark text-decoration-none">
                    <img class="tem-logo" src="{{ asset('assets/img/tem-logo.png') }}" alt="Logo TEM" />
                </a>
                <div class="d-flex align-items-center gap-3">
                    <ul class="nav nav-pills mb-0">
                        <li class="nav-item"><a href="{{ route('dashboard') }}" class="nav-link">Início</a></li>
                        <li class="nav-item"><a href="{{ route('admin.index') }}" class="nav-link active" aria-current="page">Administração</a></li>
                        <li class="nav-item"><a href="{{ route('logout') }}" class="nav-link text-danger">Sair</a></li>
                    </ul>
                    <div class="ms-2 d-flex align-items-center">
                        @include('partials.google-translate')
                    </div>
                </div>
            </div>
        </div>
    </header>
    <!-- End Section Header -->

    <!-- Start Section Admin -->
    <main class="tem-wrap">
        <div class="container">

            <div class="admin-heading-bar">
                <h1 class="tem-title">Administração</h1>
                <span class="admin-count" id="admin-business-count">
                    {{ $businesses->count() }} {{ $businesses->count() === 1 ? 'empreendimento' : 'empreendimentos' }}
                </span>
            </div>

            @if (session('status'))
                <div class="admin-flash" id="admin-flash" role="status">
                    <i class="fas fa-check-circle" aria-hidden="true"></i>
                    <span>{{ session('status') }}</span>
                </div>
            @endif

            {{-- O formulário envolve a tabela: as caixas de seleção alimentam as ações em lote (exportação). --}}
            <form id="admin-businesses-form" method="POST" action="{{ route('admin.export') }}">
                @csrf

                {{-- Exportação Excel dos empreendimentos marcados na tabela --}}
                @if (session('admin_export_warning'))
                    <div class="alert alert-warning" id="admin-export-warning" role="alert">
                        {{ session('admin_export_warning') }}
                    </div>
                @endif

                @unless ($businesses->isEmpty())
                    <div class="admin-export-bar">
                        <button type="submit" class="btn btn-success" id="admin-export-button">
                            <i class="fas fa-file-excel"></i> Baixar Excel dos selecionados
                        </button>
                    </div>
                @endunless

                <div class="admin-table-card">
                    @if ($businesses->isEmpty())
                        <p class="admin-empty mb-0">Nenhum empreendimento cadastrado.</p>
                    @else
                        <table class="admin-table" id="admin-businesses-table">
                            <thead>
                                <tr>
                                    <th scope="col" class="admin-col-select">
                                        <input type="checkbox" id="admin-select-all"
                                               aria-label="Selecionar todos os empreendimentos">
                                    </th>
                                    <th scope="col">Nome</th>
                                    <th scope="col">Dono</th>
                                    <th scope="col">Tipo</th>
                                    <th scope="col">Completo</th>
                                    <th scope="col" class="admin-col-actions">Ações</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($businesses as $business)
                                    @php($type = $business->type ?? null)
                                    <tr data-business-hash="{{ $business->url_hash }}">
                                        <td class="admin-col-select">
                                            <input type="checkbox" class="js-admin-select" name="businesses[]"
                                                   value="{{ $business->url_hash }}"
                                                   aria-label="Selecionar {{ $business->business_name }}">
                                        </td>
                                        <td data-col="nome">
                                            <span class="admin-business-name">{{ $business->business_name ?: 'Empreendimento sem nome' }}</span>
                                        </td>
                                        <td data-col="dono">
                                            @if ($business->user)
                                                <span class="admin-owner-name">{{ $business->user->name }}</span>
                                                <span class="admin-owner-email">{{ $business->user->email }}</span>
                                            @else
                                                <span class="admin-empty-value">—</span>
                                            @endif
                                        </td>
                                        <td data-col="tipo">
                                            @if (filled($type))
                                                <span class="admin-badge admin-badge-type">{{ $type }}</span>
                                            @else
                                                <span class="admin-empty-value">—</span>
                                            @endif
                                        </td>
                                        <td data-col="completo">
                                            @php($note = $business->completionNote())
                                            @if ($business->is_complete)
                                                <span class="admin-badge admin-badge-yes">Sim</span>
                                                {{-- Completo, mas com pendência cadastral: aviso com o motivo --}}
                                                @if ($note !== '')
                                                    <span class="admin-pending js-admin-pending" tabindex="0" role="img"
                                                          data-bs-toggle="tooltip" data-bs-placement="top"
                                                          title="{{ $note }}" aria-label="{{ $note }}">
                                                        <i class="fas fa-exclamation-triangle" aria-hidden="true"></i>
                                                    </span>
                                                @endif
                                            @else
                                                <span class="admin-badge admin-badge-no js-admin-incomplete" tabindex="0"
                                                      @if ($note !== '') data-bs-toggle="tooltip" data-bs-placement="top"
                                                      title="{{ $note }}" @endif>Não</span>
                                            @endif
                                        </td>
                                        <td class="admin-col-actions">
                                            <a href="{{ route('dashboard.business.resume', $business->url_hash) }}"
                                               class="admin-action js-admin-pdf"
                                               title="Abrir o resumo para baixar o relatório em PDF">
                                                <i class="fas fa-file-pdf"></i> PDF
                                            </a>
                                            <a href="{{ route('admin.business.edit', $business->url_hash) }}"
                                               class="admin-action js-admin-edit"
                                               title="Editar tipo, resumo, CPF e CNPJ do empreendimento">
                                                <i class="fas fa-pen"></i> Editar
                                            </a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </div>
            </form>

        </div>
    </main>
    <!-- End Section Admin -->

    <!-- Start Section Footer -->
    <footer class="footer-section bg-white border-top py-4 mt-auto">
        <div class="container d-flex flex-wrap justify-content-between align-items-center">
            <p class="col-md-4 mb-0 text-muted small">&copy; TEM - Territorial Effectuation Monitoring</p>
            <div class="col-md-4 d-flex align-items-center justify-content-center">
                <img src="{{ asset('assets/img/tem-logo.png') }}" alt="Logo TEM" style="height: 32px;" />
            </div>
            <ul class="nav col-md-4 justify-content-end">
                <li class="nav-item"><a href="{{ route('dashboard') }}" class="nav-link px-2 text-muted small">Início</a></li>
                <li class="nav-item"><a href="{{ route('logout') }}" class="nav-link px-2 text-muted small">Sair</a></li>
            </ul>
        </div>
    </footer>
    <!-- End Section Footer -->

    <script src="{{ asset('assets/vendor/bootstrap-5.3.8/js/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ asset('assets/js/admin.js') }}"></script>
</body>

</html>
