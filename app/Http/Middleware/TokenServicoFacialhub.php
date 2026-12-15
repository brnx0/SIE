<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Autentica chamadas servidor-a-servidor do FacialHub (Bearer fixo em
 * services.facialhub.token). Sem sessão/Sanctum. Token vazio = endpoint desligado.
 */
class TokenServicoFacialhub
{
    public function handle(Request $request, Closure $next): Response
    {
        $esperado = (string) config('services.facialhub.token');
        if ($esperado === '') {
            return response()->json(['message' => 'Endpoint desligado.'], 503);
        }

        $enviado = (string) $request->bearerToken();
        if ($enviado === '' || ! hash_equals($esperado, $enviado)) {
            return response()->json(['message' => 'Não autorizado.'], 401);
        }

        return $next($request);
    }
}
