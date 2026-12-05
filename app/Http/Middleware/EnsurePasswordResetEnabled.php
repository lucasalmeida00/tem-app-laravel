<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Trava de publicação da recuperação de senha: com config('tem.password_reset_enabled')
 * desligada, as rotas do recurso respondem 404, como se não existissem.
 */
class EnsurePasswordResetEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless((bool) config('tem.password_reset_enabled'), 404);

        return $next($request);
    }
}
