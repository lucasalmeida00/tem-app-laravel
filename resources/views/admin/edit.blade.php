<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <title>Editar empreendimento - Administração - TEM - Territorial Effectuation Monitoring</title>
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

    <!-- Start Section Admin Edit -->
    <main class="tem-wrap">
        <div class="container">

            <div class="admin-heading-bar">
                <h1 class="tem-title">Editar empreendimento</h1>
            </div>

            <div class="admin-edit-card">
                <h2 class="h5 mb-0" id="admin-edit-business-name">{{ $business->business_name ?: 'Empreendimento sem nome' }}</h2>
                <p class="admin-edit-subtitle">
                    @if ($business->user)
                        Dono: {{ $business->user->name }} ({{ $business->user->email }})
                    @else
                        Dono não identificado
                    @endif
                </p>

                <form id="admin-edit-form" method="POST"
                      action="{{ route('admin.business.update', $business->url_hash) }}">
                    @csrf
                    @method('PUT')

                    <div class="admin-edit-field">
                        <label for="admin-edit-type">Tipo do empreendimento</label>
                        <input type="text" class="form-control @error('type') is-invalid @enderror"
                               id="admin-edit-type" name="type" maxlength="50" autocomplete="off"
                               list="admin-edit-type-options"
                               value="{{ old('type', $business->type) }}"
                               aria-describedby="admin-edit-type-hint">
                        <datalist id="admin-edit-type-options">
                            @foreach ($types as $type)
                                <option value="{{ $type }}">
                            @endforeach
                        </datalist>
                        @error('type')
                            <div class="admin-edit-error">{{ $message }}</div>
                        @enderror
                        <div class="admin-edit-hint" id="admin-edit-type-hint">
                            Avaliadores só enxergam empreendimentos do mesmo tipo. Deixe em branco para remover o tipo.
                        </div>
                    </div>

                    <div class="admin-edit-field">
                        <label for="admin-edit-resume">Resumo do empreendimento</label>
                        <textarea class="form-control @error('business_resume') is-invalid @enderror"
                                  id="admin-edit-resume" name="business_resume" rows="10"
                                  maxlength="{{ $resumeMaxLength }}"
                                  aria-describedby="admin-edit-resume-hint">{{ old('business_resume', $business->business_resume) }}</textarea>
                        @error('business_resume')
                            <div class="admin-edit-error">{{ $message }}</div>
                        @enderror
                        <div class="admin-edit-hint" id="admin-edit-resume-hint">
                            Texto simples, até {{ number_format($resumeMaxLength, 0, ',', '.') }} caracteres. Aparece na página de resumo
                            para administradores e avaliadores com acesso; o dono do empreendimento não vê.
                            Deixe em branco para não exibir.
                        </div>
                    </div>

                    <h3 class="admin-edit-section" id="admin-edit-answers-title">Dados cadastrais do questionário</h3>
                    @if (filled($completionNote))
                        <div class="admin-edit-pending" id="admin-edit-pending" role="status">
                            <i class="fas fa-exclamation-triangle" aria-hidden="true"></i> {{ $completionNote }}
                        </div>
                    @endif

                    <div class="admin-edit-field">
                        <label for="admin-edit-cpf">CPF do empreendedor</label>
                        <input type="text" class="form-control @error('entrepreneur_cpf') is-invalid @enderror"
                               id="admin-edit-cpf" name="entrepreneur_cpf" maxlength="14" autocomplete="off"
                               inputmode="numeric" placeholder="000.000.000-00"
                               value="{{ old('entrepreneur_cpf', $entrepreneurCpf) }}">
                        @error('entrepreneur_cpf')
                            <div class="admin-edit-error">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="admin-edit-field">
                        <label for="admin-edit-cnpj">CNPJ</label>
                        <input type="text" class="form-control @error('cnpj') is-invalid @enderror"
                               id="admin-edit-cnpj" name="cnpj" maxlength="18" autocomplete="off"
                               inputmode="numeric" placeholder="00.000.000/0001-00"
                               aria-describedby="admin-edit-answers-hint"
                               value="{{ old('cnpj', $cnpj) }}">
                        @error('cnpj')
                            <div class="admin-edit-error">{{ $message }}</div>
                        @enderror
                        <div class="admin-edit-hint" id="admin-edit-answers-hint">
                            CPF e CNPJ são gravados nas respostas do questionário (perguntas 2.5 e 1.2) e a versão
                            anterior fica no histórico de versões do empreendimento. O CNPJ só é exigido de empresa formal.
                        </div>
                    </div>

                    <div class="admin-edit-actions">
                        <button type="submit" class="btn-tem" id="admin-edit-save">
                            <i class="fas fa-save"></i> Salvar
                        </button>
                        <a href="{{ route('admin.index') }}" class="admin-edit-cancel">Cancelar</a>
                    </div>
                </form>
            </div>

        </div>
    </main>
    <!-- End Section Admin Edit -->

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
    <script src="{{ asset('assets/js/admin-edit.js') }}"></script>
</body>

</html>
