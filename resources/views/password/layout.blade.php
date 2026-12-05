<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <title>@yield('title') - TEM (Territorial Effectuation Monitoring)</title>
    <link rel="icon" type="image/x-icon" href="{{ asset('assets/img/favicon.ico') }}">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="referrer" content="no-referrer">

    <link rel="stylesheet" href="{{ asset('assets/vendor/bootstrap-5.3.8/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/vendor/fontawesome-free-5.15.4/css/all.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/design-tokens.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/styles.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/login.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/responsive.css') }}">
</head>

<body>

    <div class="auth-page">
        <div class="w-100 d-flex justify-content-end pe-3">
            @include('partials.google-translate')
        </div>

        <div class="auth-card text-center">
            <a href="/" class="d-inline-block text-decoration-none">
                <img class="tem-logo" src="{{ asset('assets/img/tem-logo.png') }}" alt="TEM Logo" />
            </a>

            @yield('content')
        </div>

        <div class="auth-footer-partners">
            <img src="{{ asset('assets/img/logo-coppe-ufrj.webp') }}" alt="COPPE UFRJ" />
            <img src="{{ asset('assets/img/logo-pep.png') }}" alt="PEP" />
            <img src="{{ asset('assets/img/logo-ltds.webp') }}" alt="LTDS" />
            <img src="{{ asset('assets/img/logo-faperj.webp') }}" alt="FAPERJ" />
        </div>
    </div>

    <script src="{{ asset('assets/js/index.js') }}"></script>
    <script src="{{ asset('assets/vendor/bootstrap-5.3.8/js/bootstrap.bundle.min.js') }}"></script>
    @stack('scripts')

</body>

</html>
