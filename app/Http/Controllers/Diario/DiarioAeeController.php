<?php

namespace App\Http\Controllers\Diario;

use App\Http\Controllers\Controller;
use App\Models\Parametro\AnoLetivo;
use App\Models\Parametro\Unidade;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Diário AEE — seletor de contexto (escola/turma AEE) do professor de AEE.
 * Visível para administrador e professor AEE. Turmas AEE (tur_modalidade='AEE',
 * sem disciplina) vinculadas ao professor via edu_turma_professor (tup_dis_id NULL).
 * Admin vê todas as escolas/turmas AEE.
 */
class DiarioAeeController extends Controller
{
    public function index(Request $request): Response
    {
        $this->abortIfNotProfessorAee();

        return Inertia::render('diario-aee/Index', [
            'professor'   => $this->resumoProfessor($request->user()),
            'anosLetivos' => $this->anosLetivosAtivos(),
        ]);
    }

    // ============ Endpoints lookup ============

    public function lookupEscolas(Request $request): JsonResponse
    {
        $this->abortIfNotProfessorAee();

        $user  = $request->user();
        $funId = (int) $user->fun_id;
        $anlId = (int) $request->input('anl_id');

        if ($this->veTudoNoDiario($user, '/diario-aee') || ! $funId) {
            return response()->json(
                DB::table('edu_turma as t')
                    ->join('edu_escola as e', 'e.esc_id', '=', 't.tur_esc_id')
                    ->whereNull('t.tur_deleted_at')
                    ->where('t.tur_modalidade', 'AEE')
                    ->when($anlId, fn ($q) => $q->where('t.tur_anl_id', $anlId))
                    ->when(is_array($ids = $this->escolasDoDiario($user)), fn ($q) => $q->whereIn('t.tur_esc_id', $ids))
                    ->select('e.esc_id', 'e.esc_nome')
                    ->distinct()
                    ->orderBy('e.esc_nome')
                    ->get()
            );
        }

        return response()->json(
            DB::table('edu_turma_professor as tp')
                ->join('edu_turma as t', 't.tur_id', '=', 'tp.tup_tur_id')
                ->join('edu_escola as e', 'e.esc_id', '=', 't.tur_esc_id')
                ->where('tp.tup_fun_id', $funId)
                ->whereNull('tp.tup_dis_id')
                ->whereNull('tp.tup_deleted_at')
                ->whereNull('t.tur_deleted_at')
                ->where('t.tur_modalidade', 'AEE')
                ->when($anlId, fn ($q) => $q->where('t.tur_anl_id', $anlId))
                ->select('e.esc_id', 'e.esc_nome')
                ->distinct()
                ->orderBy('e.esc_nome')
                ->get()
        );
    }

    public function lookupTurmas(Request $request): JsonResponse
    {
        $this->abortIfNotProfessorAee();

        $user  = $request->user();
        $funId = (int) $user->fun_id;
        $anlId = (int) $request->input('anl_id');
        $escId = (int) $request->input('esc_id');

        $veTudo = $this->veTudoNoDiario($user, '/diario-aee');
        $base = ($funId && ! $veTudo)
            ? DB::table('edu_turma_professor as tp')
                ->join('edu_turma as t', 't.tur_id', '=', 'tp.tup_tur_id')
                ->where('tp.tup_fun_id', $funId)
                ->whereNull('tp.tup_dis_id')
                ->whereNull('tp.tup_deleted_at')
            : DB::table('edu_turma as t');
        if ($veTudo && is_array($ids = $this->escolasDoDiario($user))) {
            $base->whereIn('t.tur_esc_id', $ids);
        }

        $turmas = $base
            ->join('edu_escola as e', 'e.esc_id', '=', 't.tur_esc_id')
            ->whereNull('t.tur_deleted_at')
            ->where('t.tur_modalidade', 'AEE')
            ->when($anlId, fn ($q) => $q->where('t.tur_anl_id', $anlId))
            ->when($escId, fn ($q) => $q->where('t.tur_esc_id', $escId))
            ->select(
                't.tur_id', 't.tur_nome', 't.tur_esc_id', 't.tur_anl_id', 'e.esc_nome',
                't.tur_hora_inicio', 't.tur_hora_fim', 't.tur_aee_sala',
                DB::raw('t.tur_dias_funcionamento::text as tur_dias_funcionamento'),
            )
            ->distinct()
            ->orderBy('t.tur_nome')
            ->get()
            ->map(function ($t) {
                $d = json_decode((string) $t->tur_dias_funcionamento, true);
                $t->tur_dias_funcionamento = is_array($d) ? $d : [];
                $t->tur_hora_inicio = $t->tur_hora_inicio ? substr((string) $t->tur_hora_inicio, 0, 5) : null;
                $t->tur_hora_fim = $t->tur_hora_fim ? substr((string) $t->tur_hora_fim, 0, 5) : null;

                return $t;
            });

        return response()->json($turmas);
    }

    public function lookupUnidades(Request $request): JsonResponse
    {
        $this->abortIfNotProfessorAee();

        $anlId = (int) $request->input('anl_id');
        if (! $anlId) {
            return response()->json([]);
        }

        return response()->json(
            Unidade::query()
                ->where('uni_anl_id', $anlId)
                ->orderBy('uni_numero')
                ->get(['uni_id', 'uni_tipo', 'uni_numero', 'uni_dt_inicio', 'uni_dt_fim', 'uni_dias_extensao'])
        );
    }

    /** Atendimentos ofertados pela turma AEE (somente leitura no diário). */
    public function lookupAtendimentos(Request $request): JsonResponse
    {
        $this->abortIfNotProfessorAee();

        $turId = (int) $request->input('tur_id');
        if (! $turId) {
            return response()->json([]);
        }

        return response()->json(
            DB::table('edu_turma_atendimento_aee as tat')
                ->join('cfg_atendimento_aee as a', 'a.ate_id', '=', 'tat.tat_ate_id')
                ->where('tat.tat_tur_id', $turId)
                ->orderBy('a.ate_descricao')
                ->get(['tat.tat_id', 'a.ate_id', 'a.ate_descricao'])
        );
    }

    // ============ Helpers ============

    private function abortIfNotProfessorAee(): void
    {
        abort_unless(request()->user(), 403);
    }

    private function resumoProfessor($user): array
    {
        if (! $user->fun_id) {
            return ['fun_id' => null, 'fun_nome' => $user->name];
        }
        $fun = DB::table('edu_funcionario')->where('fun_id', $user->fun_id)->first(['fun_id', 'fun_nome']);

        return [
            'fun_id'   => $fun?->fun_id,
            'fun_nome' => $fun?->fun_nome ?? $user->name,
        ];
    }

    /** Anos letivos em exercício (atual). Se houver mais de um ativo, todos aparecem. */
    private function anosLetivosAtivos(): array
    {
        return AnoLetivo::query()
            ->whereNull('anl_deleted_at')
            ->where('anl_fl_em_exercicio', true)
            ->orderByDesc('anl_ano')
            ->get(['anl_id', 'anl_ano', 'anl_fl_em_exercicio'])
            ->toArray();
    }
}
