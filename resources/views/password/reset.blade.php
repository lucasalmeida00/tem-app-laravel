@extends('password.layout')

@section('title', 'Definir nova senha')

@section('content')
    <h1 class="auth-title">Definir nova senha</h1>
    <p class="auth-text">Escolha uma nova senha para a sua conta.</p>

    <form class="login-form" id="reset-form" method="POST" action="{{ route('password.update') }}">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <input type="hidden" name="email" value="{{ $email }}">

        <div class="form-group">
            <label for="password" class="form-label">
                Nova senha <span class="required-asterisk">*</span>
            </label>
            <div class="password-field">
                <input type="password" id="password" name="password" class="form-control" required minlength="8"
                    maxlength="255" pattern=".{8,}" title="A senha deve ter pelo menos 8 caracteres."
                    placeholder="Mínimo 8 caracteres" autocomplete="new-password" />
                <i class="fa fa-eye password-toggle" data-target="password" title="Mostrar senha"></i>
            </div>
        </div>

        <div class="form-group">
            <label for="password_confirmation" class="form-label">
                Confirmar nova senha <span class="required-asterisk">*</span>
            </label>
            <div class="password-field">
                <input type="password" id="password_confirmation" name="password_confirmation" class="form-control"
                    required minlength="8" maxlength="255" pattern=".{8,}"
                    title="Repita a mesma senha informada." placeholder="Repita a nova senha" autocomplete="new-password" />
                <i class="fa fa-eye password-toggle" data-target="password_confirmation" title="Mostrar senha"></i>
            </div>
        </div>

        <button type="submit" id="reset-submit" class="btn-submit">
            Salvar nova senha
        </button>

        @if ($errors->any())
            <div id="reset-errors" class="text-danger mt-3 text-start small">
                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        <div class="auth-footer-message">
            <a href="{{ route('login') }}">Voltar ao login</a>
        </div>
    </form>
@endsection
