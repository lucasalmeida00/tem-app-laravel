@extends('password.layout')

@section('title', 'Recuperar senha')

@section('content')
    <h1 class="auth-title">Esqueceu a senha?</h1>

    @if (session('status'))
        <div class="auth-alert auth-alert-success" id="forgot-status" role="status">
            {{ session('status') }}
        </div>
        <p class="auth-text">
            Confira também a caixa de spam. O link vale por 60 minutos.
        </p>
    @else
        <p class="auth-text">
            Informe o e-mail da sua conta e enviaremos um link para você definir uma nova senha.
        </p>
    @endif

    <form class="login-form" id="forgot-form" method="POST" action="{{ route('password.email') }}">
        @csrf
        <div class="form-group">
            <label for="email" class="form-label">
                E-mail <span class="required-asterisk">*</span>
            </label>
            <input type="email" id="email" name="email" class="form-control" required maxlength="255"
                pattern="^[^@\s]+@[^@\s]+\.[^@\s]+$" value="{{ old('email') }}"
                title="Informe um e-mail válido, por exemplo: nome@dominio.com" placeholder="Digite o e-mail da sua conta" />
        </div>

        <button type="submit" id="forgot-submit" class="btn-submit">
            Enviar link de redefinição
        </button>

        @if ($errors->any())
            <div id="forgot-errors" class="text-danger mt-3 text-start small">
                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        <div class="auth-footer-message">
            Lembrou a senha? <a href="{{ route('login') }}">Voltar ao login</a>
        </div>
    </form>
@endsection

@push('scripts')
    <script>
        window.recaptchaSiteKey = "{{ config('services.recaptcha.site_key') }}";
    </script>
    <script src="https://www.google.com/recaptcha/api.js?render={{ config('services.recaptcha.site_key') }}"></script>
    <script src="{{ asset('assets/js/forgot-password.js') }}"></script>
@endpush
