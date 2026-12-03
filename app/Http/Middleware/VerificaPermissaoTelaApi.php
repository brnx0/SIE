<?php

namespace App\Http\Middleware;

use App\Support\PermissaoTela;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gate das APIs (/api/*) pela matriz de telas. O middleware `tela` ignora
 * /api/*, então cada grupo de API declara a(s) tela(s) que o consomem:
 *
 *   ->middleware('tela.api:/diario,/diario/planos')
 *
 * Vale o nível mais forte do usuário entre as telas listadas:
 * - 0 em todas → 403;
 * - leitura (GET) → basta ter acesso a uma delas;
 * - escrita → precisa de Editar (1) ou Editar + excluir (3) em uma delas.
 *
 * Substitui as listas fixas `role:...` para que a matriz seja a única fonte.
 */
class VerificaPermissaoTelaApi
{
    public function handle(Request $request, Closure $next, string ...$telas): Response
    {
        $user = $request->user();
        abort_unless($user, 403);

        $nivel = PermissaoTela::SEM_ACESSO;
        foreach ($telas as $tela) {
            $nivel = PermissaoTela::maisForte($nivel, PermissaoTela::nivelParaRota($user, $tela));
        }

        if ($nivel === PermissaoTela::SEM_ACESSO) {
            abort(403, 'Acesso negado: perfil sem permissão para esta tela.');
        }

        $leitura = in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true);
        if (! $leitura && ! PermissaoTela::podeEditar($nivel)) {
            abort(403, 'Acesso somente leitura: perfil não pode alterar esta tela.');
        }

        return $next($request);
    }
}
