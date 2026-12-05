@extends('password.layout')

@section('title', 'Link inválido')

@section('content')
    <h1 class="auth-title">Link inválido ou expirado</h1>

    <div class="auth-alert auth-alert-danger" id="reset-invalid" role="alert">
        {{ $message }}
    </div>
    <p class="auth-text">
        O link vale por 60 minutos e só pode ser usado uma vez. Peça um novo para continuar.
    </p>

    <a href="{{ route('password.request') }}" class="btn-submit d-block text-decoration-none" id="request-new-link">
        Pedir um novo link
    </a>

    <div class="auth-footer-message">
        <a href="{{ route('login') }}">Voltar ao login</a>
    </div>
@endsection
