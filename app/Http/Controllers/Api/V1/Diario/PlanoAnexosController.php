<?php

namespace App\Http\Controllers\Api\V1\Diario;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Diario\PlanoAulaAnexoController;
use App\Models\Diario\DiarioPlanoAnexo;
use App\Models\Diario\DiarioPlanoAula;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Anexos (material de apoio) do plano de aula — API v1 (app do professor).
 *
 * Espelha App\Http\Controllers\Diario\PlanoAulaAnexoController, com o escopo
 * ESTRITO da v1: só o AUTOR do plano enxerga e mexe (sem bypass de admin).
 * Formatos, tamanho e quantidade vêm das constantes do model — as mesmas do web.
 *
 * Plano aprovado responde 422 (não 403): no app, 403 derruba a sessão, e aqui
 * o professor continua com acesso — só não pode mais alterar os anexos.
 */
class PlanoAnexosController extends Controller
{
    /** Envia um ou mais arquivos (multipart, campo `anexos[]`). Devolve a lista atualizada. */
    public function store(Request $request, DiarioPlanoAula $plano): JsonResponse
    {
        $this->assertPodeAlterar($request, $plano);

        $request->validate([
            'anexos'   => ['required', 'array', 'min:1'],
            'anexos.*' => ['file', 'mimes:' . implode(',', DiarioPlanoAnexo::EXTENSOES), 'max:' . DiarioPlanoAnexo::MAX_KB],
        ], [
            'anexos.required' => 'Selecione ao menos um arquivo.',
            'anexos.*.mimes'  => 'Formato não permitido. Envie PDF, imagem (JPG, PNG, WEBP) ou documento do Office (DOC, DOCX, XLS, XLSX, PPT, PPTX).',
            'anexos.*.max'    => 'Cada arquivo pode ter no máximo 10 MB.',
            'anexos.*.file'   => 'Envio de arquivo inválido.',
        ]);

        $arquivos = $request->file('anexos');
        $total = $plano->anexos()->count() + count($arquivos);
        if ($total > DiarioPlanoAnexo::MAX_POR_PLANO) {
            throw ValidationException::withMessages([
                'anexos' => 'O plano pode ter no máximo ' . DiarioPlanoAnexo::MAX_POR_PLANO . ' anexos.',
            ]);
        }

        foreach ($arquivos as $arquivo) {
            // Metadados ANTES de mover: store() esvazia o arquivo temporário.
            $nome    = mb_substr($arquivo->getClientOriginalName(), 0, 180);
            $mime    = $arquivo->getMimeType() ?? $arquivo->getClientMimeType();
            $tamanho = $arquivo->getSize();

            $caminho = $arquivo->store("planos-aula/{$plano->dpa_id}", DiarioPlanoAnexo::DISCO);

            $plano->anexos()->create([
                'dax_nome'    => $nome,
                'dax_caminho' => $caminho,
                'dax_mime'    => $mime,
                'dax_tamanho' => $tamanho,
                'dax_user_id' => $request->user()->id,
            ]);
        }

        return response()->json(['ok' => true, 'anexos' => self::lista($plano)], 201);
    }

    /** Entrega o arquivo (o app baixa com o token e abre no visualizador do aparelho). */
    public function show(Request $request, DiarioPlanoAula $plano, DiarioPlanoAnexo $anexo): BinaryFileResponse
    {
        $this->assertDono($request, $plano);

        return PlanoAulaAnexoController::entregar($plano, $anexo);
    }

    public function destroy(Request $request, DiarioPlanoAula $plano, DiarioPlanoAnexo $anexo): JsonResponse
    {
        $this->assertPodeAlterar($request, $plano);
        abort_unless((int) $anexo->dax_dpa_id === (int) $plano->dpa_id, 404);

        $anexo->delete(); // o model apaga o arquivo do disco

        return response()->json(['ok' => true, 'anexos' => self::lista($plano)]);
    }

    /** Anexos do plano no formato do app — usado também no detalhe do plano. */
    public static function lista(DiarioPlanoAula $plano): array
    {
        return $plano->anexos()->with('usuario:id,name')->orderBy('dax_created_at')->orderBy('dax_id')->get()
            ->map(fn (DiarioPlanoAnexo $a) => $a->resumo("/api/v1/diario/planos/{$plano->dpa_id}/anexos"))
            ->values()
            ->all();
    }

    /** Limites para o app avisar ANTES de enviar — a validação que vale é a do servidor. */
    public static function regras(DiarioPlanoAula $plano): array
    {
        return [
            // Plano aprovado: anexos só para consulta.
            'pode_alterar'  => $plano->dpa_status !== DiarioPlanoAula::STATUS_APROVADO,
            'extensoes'     => DiarioPlanoAnexo::EXTENSOES,
            'max_kb'        => DiarioPlanoAnexo::MAX_KB,
            'max_por_plano' => DiarioPlanoAnexo::MAX_POR_PLANO,
        ];
    }

    private function assertDono(Request $request, DiarioPlanoAula $plano): void
    {
        abort_unless(
            (int) $plano->dpa_user_id === (int) $request->user()->id,
            403,
            'Você só pode acessar planos de aula que você mesmo criou.',
        );
    }

    private function assertPodeAlterar(Request $request, DiarioPlanoAula $plano): void
    {
        $this->assertDono($request, $plano);
        abort_if(
            $plano->dpa_status === DiarioPlanoAula::STATUS_APROVADO,
            422,
            'Plano aprovado: os anexos ficam apenas para consulta.',
        );
    }
}
