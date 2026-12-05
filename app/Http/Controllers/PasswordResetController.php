<?php

namespace App\Http\Controllers;

use App\Http\Requests\ForgotPasswordRequest;
use App\Http\Requests\ResetPasswordRequest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class PasswordResetController extends Controller
{
    /** Página "esqueci minha senha". */
    public function request()
    {
        return view('password.forgot');
    }

    /**
     * Pedido do link. A resposta é sempre a mesma (e-mail cadastrado, não cadastrado
     * ou limite de um pedido por minuto atingido), para não revelar a existência de conta.
     * O limite por e-mail é o `throttle` do password broker (config/auth.php).
     *
     * A busca do usuário, a criação do token e o envio acontecem depois que a resposta
     * já foi entregue (sem depender de worker de fila), para que o tempo de resposta não
     * denuncie se o e-mail existe. Falha no envio é registrada e nunca muda a resposta.
     */
    public function sendLink(ForgotPasswordRequest $request)
    {
        $credentials = $request->only('email');

        // defer(): roda uma única vez, depois da resposta, e é descartado em seguida.
        defer(function () use ($credentials) {
            try {
                Password::sendResetLink($credentials);
            } catch (\Throwable $e) {
                report($e);
            }
        });

        return redirect()
            ->route('password.request')
            ->with('status', __('passwords.sent', [], 'pt_BR'));
    }

    /** Formulário de nova senha (ou aviso de link inválido/expirado/já usado). */
    public function edit(Request $request, string $token)
    {
        $email = (string) $request->query('email', '');
        $user = $email !== '' ? User::where('email', $email)->first() : null;

        if (! $user || ! Password::tokenExists($user, $token)) {
            return $this->invalidLink();
        }

        return view('password.reset', ['token' => $token, 'email' => $email]);
    }

    /** Troca efetiva da senha. Não faz login: o usuário volta ao login com mensagem de sucesso. */
    public function update(ResetPasswordRequest $request)
    {
        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();

                // Sessões de API antigas deixam de valer junto com a senha antiga.
                $user->tokens()->delete();
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            return $this->invalidLink();
        }

        return redirect()->route('login')->with('status', __('passwords.reset', [], 'pt_BR'));
    }

    private function invalidLink()
    {
        return response()->view('password.invalid', [
            'message' => __('passwords.token', [], 'pt_BR'),
        ]);
    }
}
