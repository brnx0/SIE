<?php

namespace App\Http\Controllers\Diario;

use App\Http\Controllers\Controller;
use App\Models\Diario\DiarioAula;
use App\Models\Diario\DiarioConteudo;
use App\Models\Diario\DiarioFalta;
use App\Models\Diario\DiarioPlanoAula;
use App\Models\Matricula\Matricula;
use App\Models\Parametro\DiaNaoLetivo;
use App\Models\Parametro\ParametroEntidade;
use App\Models\Turma\Turma;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Lançamento de frequência (faltas/presenças) no Diário de Classe.
 * Por tempo do quadro de horário: o professor marca apenas os tempos onde está
 * lotado (edu_turma_horario.trh_fun_id). Unidocente fica em todos os tempos.
 * Sem seleção de disciplina (vem do slot).
 */
class FaltaController extends Controller
{
    public function contexto(Request $request): JsonResponse
    {
        $this->abortIfNaoPodeVerDiario();

        $turId = (int) $request->input('tur_id');
        $uniId = (int) $request->input('uni_id');

        if (! $turId || ! $uniId) {
            return response()->json(['tempos' => [], 'alunos' => [], 'presencas' => [], 'periodo' => null, 'periodo_aberto' => false, 'turma_aberta' => false]);
        }

        $user  = $request->user();
        $funId = (int) $user->fun_id;
        // Supervisão (secretaria/coordenação) consulta tudo e não edita nada — nem os
        // tempos do funcionário ligado ao seu usuário, quando esse funcionário é professor.
        $soConsulta = $this->soConsultaDiario();

        // TODOS os tempos da turma; o professor edita só os seus (pode_editar).
        $tempos = DB::table('edu_turma_horario as trh')
            ->leftJoin('edu_disciplina as d', 'd.dis_id', '=', 'trh.trh_dis_id')
            ->leftJoin('edu_funcionario as f', 'f.fun_id', '=', 'trh.trh_fun_id')
            ->where('trh.trh_tur_id', $turId)
            ->whereNull('trh.trh_deleted_at')
            ->orderBy('trh.trh_dia')
            ->orderBy('trh.trh_tempo')
            ->get(['trh.trh_id', 'trh.trh_dia', 'trh.trh_tempo', 'trh.trh_hora', 'trh.trh_dis_id', 'd.dis_nome', 'trh.trh_fun_id', 'f.fun_nome'])
            ->map(fn ($t) => [
                'trh_id'      => (int) $t->trh_id,
                'trh_dia'     => $t->trh_dia,
                'trh_tempo'   => (int) $t->trh_tempo,
                'trh_hora'    => $t->trh_hora,
                'trh_dis_id'  => $t->trh_dis_id,
                'dis_nome'    => $t->dis_nome,
                'fun_nome'    => $t->fun_nome,
                'pode_editar' => ! $soConsulta && ($user->isAdmin() || (int) $t->trh_fun_id === $funId),
            ]);

        // Janela do período (inclui extensão) para a lista de datas no frontend.
        $uni = DB::table('cfg_unidade')->where('uni_id', $uniId)->first(['uni_dt_inicio', 'uni_dt_fim', 'uni_dias_extensao']);
        $periodo = $uni && $uni->uni_dt_inicio && $uni->uni_dt_fim ? [
            'dt_inicio' => Carbon::parse($uni->uni_dt_inicio)->toDateString(),
            'dt_fim'    => Carbon::parse($uni->uni_dt_fim)->addDays((int) $uni->uni_dias_extensao)->toDateString(),
        ] : null;

        // Sábados letivos do período que valem para a escola desta turma (fora os em exceção).
        // Cada um espelha um dia útil (1=Seg..5=Sex) → frontend usa os tempos daquele dia.
        $turmaInfo = DB::table('edu_turma')->where('tur_id', $turId)->first(['tur_esc_id', 'tur_anl_id']);
        $sabadosLetivos = [];
        if ($periodo && $turmaInfo) {
            $diaRef = [1 => 'seg', 2 => 'ter', 3 => 'qua', 4 => 'qui', 5 => 'sex'];
            $sabadosLetivos = DB::table('cfg_sabado_letivo as s')
                ->where('s.sbl_anl_id', $turmaInfo->tur_anl_id)
                ->whereBetween('s.sbl_dt_sabado', [$periodo['dt_inicio'], $periodo['dt_fim']])
                ->whereNotExists(function ($q) use ($turmaInfo) {
                    $q->select(DB::raw(1))
                      ->from('cfg_sabado_letivo_excecao as e')
                      ->whereColumn('e.sle_sbl_id', 's.sbl_id')
                      ->where('e.sle_esc_id', $turmaInfo->tur_esc_id);
                })
                ->orderBy('s.sbl_dt_sabado')
                ->get(['s.sbl_dt_sabado', 's.sbl_dia_semana'])
                ->map(fn ($r) => [
                    'dt'      => Carbon::parse($r->sbl_dt_sabado)->toDateString(),
                    'dia_ref' => $diaRef[(int) $r->sbl_dia_semana] ?? null,
                ])
                ->filter(fn ($x) => $x['dia_ref'] !== null)
                ->values();
        }

        // Ativos + alunos que saíram (tma_tas_cod_saida) — estes aparecem para
        // lançar o que é anterior à saída; o frontend bloqueia após tma_dt_saida.
        $alunos = Matricula::query()
            ->where('tma_tur_id', $turId)
            ->where(function ($q) {
                $q->where('tma_situacao', Matricula::SITUACAO_ATIVA)
                  ->orWhere(fn ($s) => $s->whereNotNull('tma_tas_cod_saida')->where('tma_tas_cod_saida', '!=', Matricula::TAS_REMANEJADO));
            })
            ->whereNull('tma_deleted_at')
            ->with([
                'aluno:aln_id,aln_nome,aln_nr_matricula',
                // Motivo real da saída (Transferido, Evadido, Desistente...) — o
                // diário mostra isso no lugar do rótulo genérico "Saiu".
                'situacaoSaida:tas_cod,tas_descricao',
            ])
            ->get()
            ->filter(fn ($m) => $m->aluno)
            ->unique(fn ($m) => $m->aluno->aln_id)
            ->sortBy(fn ($m) => Str::ascii(mb_strtolower((string) $m->aluno->aln_nome)))
            ->values()
            ->map(fn ($m) => [
                'aln_id'           => $m->aluno->aln_id,
                'aln_nome'         => $m->aluno->aln_nome,
                'aln_nr_matricula' => $m->aluno->aln_nr_matricula,
                'dt_saida'         => $m->tma_dt_saida?->toDateString(),
                'motivo_saida'     => $m->situacaoSaida?->tas_descricao,
            ]);

        // Presenças já lançadas no período, p/ os tempos visíveis.
        $presencas = [];
        if ($tempos->isNotEmpty()) {
            $presencas = DB::table('edu_diario_aula as a')
                ->join('edu_diario_falta as f', 'f.fal_aul_id', '=', 'a.aul_id')
                ->where('a.aul_tur_id', $turId)
                ->where('a.aul_uni_id', $uniId)
                ->whereIn('a.aul_trh_id', $tempos->pluck('trh_id'))
                ->whereNull('a.aul_deleted_at')
                ->whereNull('f.fal_deleted_at')
                ->get(['a.aul_trh_id', 'a.aul_dt', 'f.fal_aln_id', 'f.fal_fl_presente'])
                ->map(fn ($r) => [
                    'trh_id'   => (int) $r->aul_trh_id,
                    'dt'       => Carbon::parse($r->aul_dt)->toDateString(),
                    'aln_id'   => (int) $r->fal_aln_id,
                    'presente' => (bool) $r->fal_fl_presente,
                ]);
        }

        // Justificativas de falta (intervalo por aluno) da turma — sinaliza no diário
        // que a falta foi justificada, com o motivo e se ele abona a falta.
        $justificativas = DB::table('edu_justificativa_falta as j')
            ->leftJoin('cfg_motivo_baixa_frequencia as m', 'm.mbf_id', '=', 'j.jfa_mbf_id')
            ->where('j.jfa_tur_id', $turId)
            ->whereNull('j.jfa_deleted_at')
            ->get(['j.jfa_aln_id', 'j.jfa_dt_inicio', 'j.jfa_dt_fim', 'm.mbf_descricao', 'm.mbf_fl_abona'])
            ->map(fn ($r) => [
                'aln_id'    => (int) $r->jfa_aln_id,
                'dt_inicio' => Carbon::parse($r->jfa_dt_inicio)->toDateString(),
                'dt_fim'    => Carbon::parse($r->jfa_dt_fim)->toDateString(),
                'motivo'    => $r->mbf_descricao,
                'abona'     => (bool) $r->mbf_fl_abona,
            ]);

        // Conteúdo/metodologia por (data, disciplina).
        $conteudos = DB::table('edu_diario_conteudo')
            ->where('dco_tur_id', $turId)
            ->where('dco_uni_id', $uniId)
            ->whereNull('dco_deleted_at')
            ->get(['dco_dt', 'dco_dis_id', 'dco_conteudo', 'dco_metodologia', 'dco_fl_plano_executado', 'dco_dpa_id'])
            ->map(fn ($r) => [
                'dt'              => Carbon::parse($r->dco_dt)->toDateString(),
                'dis_id'          => $r->dco_dis_id !== null ? (int) $r->dco_dis_id : null,
                'conteudo'        => $r->dco_conteudo,
                'metodologia'     => $r->dco_metodologia,
                'plano_executado' => (bool) $r->dco_fl_plano_executado,
                'dpa_id'          => $r->dco_dpa_id !== null ? (int) $r->dco_dpa_id : null,
            ]);

        // Planos de aula elegíveis (pendente/aprovado) da SÉRIE da turma — base do "planejamento executado".
        // Frontend casa por disciplina + data dentro do período do plano.
        $serId = (int) DB::table('edu_turma')->where('tur_id', $turId)->value('tur_ser_id');
        $planosQ = DB::table('edu_diario_plano_aula')
            ->where('dpa_ser_id', $serId)
            // Turma multi: o plano pode ser de UMA turma (dpa_tur_id) ou valer para
            // todas (null). Só entram os desta turma ou os sem turma definida.
            ->where(fn ($q) => $q->whereNull('dpa_tur_id')->orWhere('dpa_tur_id', $turId))
            ->whereIn('dpa_status', [DiarioPlanoAula::STATUS_PENDENTE, DiarioPlanoAula::STATUS_APROVADO])
            ->whereNull('dpa_deleted_at');
        if (! $user->isAdmin() && ! $this->soConsultaDiario()) {
            $planosQ->where('dpa_user_id', (int) $user->id);
        }
        $planos = $planosQ
            ->orderBy('dpa_dt_inicio')
            ->get(['dpa_id', 'dpa_dis_id', 'dpa_dt_inicio', 'dpa_dt_fim', 'dpa_objeto_conhecimento', 'dpa_estrategias'])
            ->map(fn ($p) => [
                'dpa_id'      => (int) $p->dpa_id,
                'dis_id'      => (int) $p->dpa_dis_id,
                'dt_inicio'   => Carbon::parse($p->dpa_dt_inicio)->toDateString(),
                'dt_fim'      => Carbon::parse($p->dpa_dt_fim)->toDateString(),
                'conteudo'    => $p->dpa_objeto_conhecimento,
                'metodologia' => $p->dpa_estrategias,
            ]);

        // Aulas marcadas como NÃO executadas (por tempo + data) — não contam falta/presença.
        $aulasNaoExecutadas = [];
        if ($tempos->isNotEmpty()) {
            $aulasNaoExecutadas = DB::table('edu_diario_aula')
                ->where('aul_tur_id', $turId)
                ->where('aul_uni_id', $uniId)
                ->where('aul_fl_nao_executada', true)
                ->whereIn('aul_trh_id', $tempos->pluck('trh_id'))
                ->whereNull('aul_deleted_at')
                ->get(['aul_trh_id', 'aul_dt'])
                ->map(fn ($r) => ['trh_id' => (int) $r->aul_trh_id, 'dt' => Carbon::parse($r->aul_dt)->toDateString()])
                ->values();
        }

        return response()->json([
            'tempos'         => $tempos,
            'alunos'         => $alunos,
            'periodo'        => $periodo,
            'periodo_aberto' => $this->periodoAberto($uniId),
            'turma_aberta'   => $this->turmaAberta($turId),
            'presencas'      => $presencas,
            'conteudos'      => $conteudos,
            'planos'         => $planos,
            'sabados_letivos' => $sabadosLetivos,
            'justificativas' => $justificativas,
            'aulas_nao_executadas' => $aulasNaoExecutadas,
        ]);
    }

    /**
     * Salva conteúdo/metodologia por (turma + data + disciplina).
     * Se "planejamento executado", espelha (snapshot) o conteúdo do plano de aula
     * elegível (pendente/aprovado) que cobre a data — campos travados no cliente.
     */
    public function salvarConteudo(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tur_id'          => ['required', 'integer', 'exists:edu_turma,tur_id'],
            'uni_id'          => ['required', 'integer', 'exists:cfg_unidade,uni_id'],
            'dis_id'          => ['required', 'integer', 'exists:edu_disciplina,dis_id'],
            'dt'              => ['required', 'date'],
            'conteudo'        => ['nullable', 'string', 'max:5000'],
            'metodologia'     => ['nullable', 'string', 'max:5000'],
            'plano_executado' => ['boolean'],
            'dpa_id'          => ['nullable', 'integer'],
        ]);

        $this->abortIfNotProfessor();
        $this->assertLotadoNaTurma($request, (int) $data['tur_id']);
        $this->assertDisciplinaDoProfessor($request, (int) $data['tur_id'], (int) $data['dis_id']);
        $this->assertTurmaAberta((int) $data['tur_id']);
        $this->assertPeriodoAberto((int) $data['uni_id']);
        $this->assertDataNoPeriodo((int) $data['uni_id'], $data['dt']);

        $executado   = (bool) ($data['plano_executado'] ?? false);
        $conteudo    = $data['conteudo'] ?? null;
        $metodologia = $data['metodologia'] ?? null;
        $dpaId       = null;

        if ($executado) {
            // Travado: conteúdo/metodologia vêm do plano (snapshot), não do cliente.
            $plano       = $this->planoExecutavel($request, (int) $data['tur_id'], (int) $data['dis_id'], $data['dt'], $data['dpa_id'] ?? null);
            $dpaId       = (int) $plano->dpa_id;
            $conteudo    = $plano->dpa_objeto_conhecimento;
            $metodologia = $plano->dpa_estrategias;
        }

        DiarioConteudo::updateOrCreate(
            ['dco_tur_id' => $data['tur_id'], 'dco_dt' => $data['dt'], 'dco_dis_id' => $data['dis_id']],
            [
                'dco_user_id'            => (int) $request->user()->id,
                'dco_uni_id'             => $data['uni_id'],
                'dco_conteudo'           => $conteudo,
                'dco_metodologia'        => $metodologia,
                'dco_fl_plano_executado' => $executado,
                'dco_dpa_id'             => $dpaId,
            ],
        );

        return response()->json([
            'ok'              => true,
            'plano_executado' => $executado,
            'dpa_id'          => $dpaId,
            'conteudo'        => $conteudo,
            'metodologia'     => $metodologia,
        ]);
    }

    // ===================== Replicação do "realizado no dia" =====================

    /**
     * Turmas que podem receber a réplica do conteúdo de (turma, disciplina, data).
     *
     * Candidata = turma REGULAR e ABERTA, do mesmo ano letivo (inclusive de OUTRA
     * escola), em que o professor leciona a MESMA disciplina e cujo ANO ESCOLAR
     * cruza com o da origem. O dia da semana não filtra: para cada candidata o
     * servidor escolhe a data em que ELA tem aula da disciplina.
     */
    public function destinosReplicacao(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tur_id' => ['required', 'integer', 'exists:edu_turma,tur_id'],
            'uni_id' => ['required', 'integer', 'exists:cfg_unidade,uni_id'],
            'dis_id' => ['required', 'integer', 'exists:edu_disciplina,dis_id'],
            'dt'     => ['required', 'date'],
        ]);

        $this->abortIfNotProfessor();
        $this->assertReplicacaoHabilitada();
        $this->assertLotadoNaTurma($request, (int) $data['tur_id']);
        $this->assertDisciplinaDoProfessor($request, (int) $data['tur_id'], (int) $data['dis_id']);

        $turId = (int) $data['tur_id'];
        $disId = (int) $data['dis_id'];
        $uniId = (int) $data['uni_id'];
        $dt    = Carbon::parse($data['dt'])->toDateString();

        $origem = DB::table('edu_turma')->where('tur_id', $turId)->first(['tur_anl_id']);
        abort_unless($origem, 404);
        $this->assertUnidadeDoAnoLetivo($uniId, (int) $origem->tur_anl_id);

        $anosOrigem = $this->anosEscolaresDaTurma($turId);
        if (empty($anosOrigem)) {
            return response()->json(['turmas' => []]);
        }

        // Admin não tem lotação: a data é escolhida sem amarrar a um professor.
        $funId = $request->user()->isAdmin() ? null : (int) $request->user()->fun_id;

        // Turmas do professor (por horário — é também a fonte dos dias de aula).
        $candidatas = DB::table('edu_turma as t')
            ->join('edu_turma_horario as h', 'h.trh_tur_id', '=', 't.tur_id')
            ->join('edu_escola as e', 'e.esc_id', '=', 't.tur_esc_id')
            ->where('h.trh_dis_id', $disId)
            ->when($funId !== null, fn ($q) => $q->where('h.trh_fun_id', $funId))
            ->where('t.tur_anl_id', $origem->tur_anl_id)
            ->where('t.tur_id', '!=', $turId)
            ->where('t.tur_modalidade', Turma::MODALIDADE_REGULAR)
            ->where('t.tur_situacao', 'ABERTA')
            ->whereNull('t.tur_deleted_at')
            ->whereNull('h.trh_deleted_at')
            ->distinct()
            ->orderBy('e.esc_nome')->orderBy('t.tur_nome')
            ->get(['t.tur_id', 't.tur_nome', 't.tur_esc_id', 'e.esc_nome']);

        $periodo = $this->periodoDaUnidade($uniId);

        $out = [];
        foreach ($candidatas as $c) {
            // Ano escolar precisa cruzar (cobre turma multi nos dois sentidos).
            if (! array_intersect($anosOrigem, $this->anosEscolaresDaTurma((int) $c->tur_id))) {
                continue;
            }

            $dtDestino = $this->dataComAulaMaisProxima((int) $c->tur_id, $disId, $funId, $dt, $periodo);

            $jaTem = $dtDestino ? DB::table('edu_diario_conteudo as dc')
                ->leftJoin('users as u', 'u.id', '=', 'dc.dco_user_id')
                ->where('dc.dco_tur_id', $c->tur_id)
                ->where('dc.dco_dis_id', $disId)
                ->whereDate('dc.dco_dt', $dtDestino)
                ->whereNull('dc.dco_deleted_at')
                ->first(['u.name as autor']) : null;

            $out[] = [
                'tur_id'     => (int) $c->tur_id,
                'tur_nome'   => $c->tur_nome,
                'esc_nome'   => $c->esc_nome,
                'dt'         => $dtDestino,
                'sem_aula'   => $dtDestino === null,
                'ja_tem'     => (bool) $jaTem,
                'autor'      => $jaTem->autor ?? null,
            ];
        }

        return response()->json(['turmas' => $out]);
    }

    /**
     * Replica o conteúdo do dia para as turmas escolhidas.
     *
     * A réplica é um SNAPSHOT: alterar a origem depois NÃO propaga. Cada turma
     * repassa por todas as travas do lançamento normal e o plano de aula é
     * RE-RESOLVIDO no destino (nunca se copia o vínculo da origem).
     */
    public function replicarConteudo(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tur_id'      => ['required', 'integer', 'exists:edu_turma,tur_id'],
            'uni_id'      => ['required', 'integer', 'exists:cfg_unidade,uni_id'],
            'dis_id'      => ['required', 'integer', 'exists:edu_disciplina,dis_id'],
            'dt'          => ['required', 'date'],
            'destinos'    => ['required', 'array', 'min:1', 'max:60'],
            'destinos.*'  => ['integer', 'exists:edu_turma,tur_id'],
            'sobrescrever' => ['boolean'],
        ]);

        $this->abortIfNotProfessor();
        $this->assertReplicacaoHabilitada();
        $this->assertLotadoNaTurma($request, (int) $data['tur_id']);
        $this->assertDisciplinaDoProfessor($request, (int) $data['tur_id'], (int) $data['dis_id']);

        $turId        = (int) $data['tur_id'];
        $disId        = (int) $data['dis_id'];
        $uniId        = (int) $data['uni_id'];
        $dt           = Carbon::parse($data['dt'])->toDateString();
        $sobrescrever = (bool) ($data['sobrescrever'] ?? false);
        $funId        = $request->user()->isAdmin() ? null : (int) $request->user()->fun_id;

        $origem = DB::table('edu_turma')->where('tur_id', $turId)->first(['tur_anl_id']);
        abort_unless($origem, 404);
        $this->assertUnidadeDoAnoLetivo($uniId, (int) $origem->tur_anl_id);
        // Origem também passa pelas travas: turma encerrada / período fechado não
        // pode virar fonte de gravação em lote.
        $this->assertTurmaAberta($turId);
        $this->assertPeriodoAberto($uniId);

        $fonte = DB::table('edu_diario_conteudo')
            ->where('dco_tur_id', $data['tur_id'])
            ->where('dco_dis_id', $disId)
            ->whereDate('dco_dt', $dt)
            ->whereNull('dco_deleted_at')
            ->first(['dco_conteudo', 'dco_metodologia', 'dco_fl_plano_executado']);

        abort_unless($fonte, 422, 'Não há conteúdo lançado neste dia para replicar.');

        $periodo    = $this->periodoDaUnidade($uniId);
        $anosOrigem = $this->anosEscolaresDaTurma($turId);
        $resultado  = [];

        foreach (array_unique($data['destinos']) as $destinoId) {
            $destinoId = (int) $destinoId;
            $turma     = null;

            try {
                abort_if($destinoId === $turId, 422, 'A turma de origem não pode ser destino.');

                // Os MESMOS filtros estruturais de destinosReplicacao(): o endpoint de
                // escrita não confia no que o de leitura listou. Só depois de passar
                // aqui o nome da turma entra no resultado (senão o retorno viraria um
                // enumerador de turmas do banco).
                $turma = DB::table('edu_turma')
                    ->where('tur_id', $destinoId)
                    ->where('tur_anl_id', $origem->tur_anl_id)
                    ->where('tur_modalidade', Turma::MODALIDADE_REGULAR)
                    ->whereNull('tur_deleted_at')
                    ->first(['tur_id', 'tur_nome']);

                if (! $turma) {
                    throw new \RuntimeException('Turma indisponível para replicação.');
                }

                if (! array_intersect($anosOrigem, $this->anosEscolaresDaTurma($destinoId))) {
                    throw new \RuntimeException('Turma não é do mesmo ano escolar.');
                }

                $dtDestino = $this->dataComAulaMaisProxima($destinoId, $disId, $funId, $dt, $periodo);
                if (! $dtDestino) {
                    throw new \RuntimeException('Sem aula desta disciplina no período.');
                }

                // Travas idênticas às do lançamento normal, por turma.
                $this->assertLotadoNaTurma($request, $destinoId);
                $this->assertDisciplinaDoProfessor($request, $destinoId, $disId);
                $this->assertTurmaAberta($destinoId);
                $this->assertPeriodoAberto($uniId);
                $this->assertDataNoPeriodo($uniId, $dtDestino);

                $existente = DiarioConteudo::where('dco_tur_id', $destinoId)
                    ->where('dco_dis_id', $disId)
                    ->whereDate('dco_dt', $dtDestino)
                    ->first();

                if ($existente && ! $sobrescrever) {
                    $resultado[] = ['tur_id' => $destinoId, 'tur_nome' => $turma->tur_nome ?? '', 'status' => 'pulada', 'motivo' => 'Já tinha conteúdo lançado neste dia.'];
                    continue;
                }

                // Plano é RE-RESOLVIDO no destino; nunca se copia o vínculo da origem.
                $conteudo    = $fonte->dco_conteudo;
                $metodologia = $fonte->dco_metodologia;
                $dpaId       = null;
                $executado   = false;
                $aviso       = null;

                if ($fonte->dco_fl_plano_executado) {
                    $plano = $this->planoParaTurma($request, $destinoId, $disId, $dtDestino);
                    if ($plano) {
                        $executado   = true;
                        $dpaId       = (int) $plano->dpa_id;
                        $conteudo    = $plano->dpa_objeto_conhecimento;
                        $metodologia = $plano->dpa_estrategias;
                    } else {
                        $aviso = 'Sem plano válido nesta turma — replicado apenas o texto.';
                    }
                }

                DiarioConteudo::updateOrCreate(
                    ['dco_tur_id' => $destinoId, 'dco_dt' => $dtDestino, 'dco_dis_id' => $disId],
                    [
                        'dco_user_id'            => (int) $request->user()->id,
                        'dco_uni_id'             => $uniId,
                        'dco_conteudo'           => $conteudo,
                        'dco_metodologia'        => $metodologia,
                        'dco_fl_plano_executado' => $executado,
                        'dco_dpa_id'             => $dpaId,
                    ],
                );

                $resultado[] = [
                    'tur_id'   => $destinoId,
                    'tur_nome' => $turma->tur_nome ?? '',
                    'status'   => $existente ? 'substituida' : 'replicada',
                    'dt'       => $dtDestino,
                    'motivo'   => $aviso,
                ];
            } catch (\Throwable $e) {
                // Falha numa turma não derruba as demais — o resultado é por turma.
                // Só mensagem NOSSA volta ao cliente: erro de infra (QueryException etc.)
                // vazaria SQL/schema na tela.
                $nossa = $e instanceof \RuntimeException
                    || $e instanceof HttpExceptionInterface
                    || $e instanceof ValidationException;

                if (! $nossa) {
                    report($e);
                }

                $resultado[] = [
                    'tur_id'   => $destinoId,
                    'tur_nome' => $turma->tur_nome ?? '',
                    'status'   => 'falhou',
                    'motivo'   => $nossa && $e->getMessage() !== ''
                        ? $e->getMessage()
                        : 'Não foi possível replicar para esta turma.',
                ];
            }
        }

        return response()->json(['resultado' => $resultado]);
    }

    /** Bloqueia a feature quando o município não a utiliza. */
    private function assertReplicacaoHabilitada(): void
    {
        abort_unless(
            (bool) (ParametroEntidade::current()->par_fl_replicar_conteudo_diario ?? false),
            403,
            'A replicação de conteúdo não está habilitada.',
        );
    }

    /**
     * Anos escolares REAIS de uma turma. Em turma multi a série da turma é a
     * pseudo-série "MULTI", então o ano vem dos alunos (tma_ser_id).
     *
     * @return array<int,int>
     */
    private function anosEscolaresDaTurma(int $turId): array
    {
        $turma = DB::table('edu_turma as t')
            ->join('edu_serie as s', 's.ser_id', '=', 't.tur_ser_id')
            ->where('t.tur_id', $turId)
            ->first(['t.tur_ser_id', 's.ser_fl_multi']);

        if (! $turma) {
            return [];
        }

        if (! $turma->ser_fl_multi) {
            return [(int) $turma->tur_ser_id];
        }

        $anos = DB::table('edu_turma_aluno as tma')
            ->join('edu_serie as s', 's.ser_id', '=', 'tma.tma_ser_id')
            ->where('tma.tma_tur_id', $turId)
            ->where('tma.tma_situacao', Matricula::SITUACAO_ATIVA)
            ->whereNull('tma.tma_deleted_at')
            ->where('s.ser_fl_multi', false)
            ->distinct()
            ->pluck('tma.tma_ser_id')
            ->map(fn ($v) => (int) $v)
            ->all();

        // Nenhum aluno com ano escolar REAL (matrícula antiga ou migrada, que grava
        // tma_ser_id = a própria pseudo-série): cai na série da turma, para a turma
        // não sumir silenciosamente da replicação. Nesse caso ela só cruza com outra
        // turma da mesma pseudo-série.
        return $anos ?: [(int) $turma->tur_ser_id];
    }

    /** Unidade precisa ser do ano letivo da turma — senão o período viria de outro ano. */
    private function assertUnidadeDoAnoLetivo(int $uniId, int $anlId): void
    {
        abort_unless(
            DB::table('cfg_unidade')->where('uni_id', $uniId)->where('uni_anl_id', $anlId)->exists(),
            422,
            'A unidade selecionada não pertence ao ano letivo da turma.',
        );
    }

    /** Janela da unidade JÁ com os dias de extensão — a mesma que assertDataNoPeriodo aceita. */
    private function periodoDaUnidade(int $uniId): ?object
    {
        $uni = DB::table('cfg_unidade')->where('uni_id', $uniId)
            ->first(['uni_dt_inicio', 'uni_dt_fim', 'uni_dias_extensao']);

        if (! $uni || ! $uni->uni_dt_inicio || ! $uni->uni_dt_fim) {
            return null;
        }

        return (object) [
            'inicio' => Carbon::parse($uni->uni_dt_inicio)->startOfDay(),
            'fim'    => Carbon::parse($uni->uni_dt_fim)->addDays((int) $uni->uni_dias_extensao)->startOfDay(),
        ];
    }

    /**
     * Data, dentro do período, em que a turma tem aula da disciplina COM ESTE
     * professor e que fica mais próxima da data de origem.
     *
     * Feriados/recessos (cfg_dia_nao_letivo) são descartados. Empate → a anterior,
     * e datas já ocorridas ganham das futuras: replicar para uma aula que ainda
     * não aconteceu registraria conteúdo de um dia que não existiu.
     */
    private function dataComAulaMaisProxima(int $turId, int $disId, ?int $funId, string $dtRef, ?object $periodo): ?string
    {
        if (! $periodo) {
            return null;
        }

        $dias = DB::table('edu_turma_horario')
            ->where('trh_tur_id', $turId)
            ->where('trh_dis_id', $disId)
            ->when($funId !== null, fn ($q) => $q->where('trh_fun_id', $funId))
            ->whereNull('trh_deleted_at')
            ->distinct()
            ->pluck('trh_dia')
            ->all();

        if (empty($dias)) {
            return null;
        }

        $map  = ['dom' => 0, 'seg' => 1, 'ter' => 2, 'qua' => 3, 'qui' => 4, 'sex' => 5, 'sab' => 6];
        $dows = array_values(array_filter(array_map(fn ($d) => $map[$d] ?? null, $dias), fn ($v) => $v !== null));

        $anlId = (int) DB::table('edu_turma')->where('tur_id', $turId)->value('tur_anl_id');
        $naoLetivos = $anlId
            ? array_flip(DiaNaoLetivo::datasNoPeriodo(
                $anlId,
                $periodo->inicio->toDateString(),
                $periodo->fim->toDateString(),
            ))
            : [];

        $ref     = Carbon::parse($dtRef)->startOfDay();
        $hoje    = Carbon::today()->startOfDay();
        $melhor  = null;
        $melhorD = null;
        $melhorF = null;

        for ($d = $periodo->inicio->copy(); $d->lte($periodo->fim); $d->addDay()) {
            $iso = $d->toDateString();

            if (! in_array($d->dayOfWeek, $dows, true) || isset($naoLetivos[$iso])) {
                continue;
            }

            $futura = $d->gt($hoje);
            $dist   = abs($d->diffInDays($ref));

            // Data passada sempre vence data futura, mesmo estando mais longe.
            // Dentro do mesmo grupo, '<' mantém a PRIMEIRA ocorrência: como varremos
            // do início do período, a anterior vence a posterior no empate.
            $melhorQue = $melhorD === null
                || ($melhorF && ! $futura)
                || ($melhorF === $futura && $dist < $melhorD);

            if ($melhorQue) {
                $melhorD = $dist;
                $melhorF = $futura;
                $melhor  = $iso;
            }
        }

        return $melhor;
    }

    /** Plano elegível para a turma/disciplina/data do DESTINO (mesma regra do lançamento). */
    private function planoParaTurma(Request $request, int $turId, int $disId, string $dt): ?object
    {
        $user  = $request->user();
        $turma = DB::table('edu_turma')->where('tur_id', $turId)->first(['tur_ser_id', 'tur_esc_id', 'tur_anl_id']);
        if (! $turma) {
            return null;
        }

        return DB::table('edu_diario_plano_aula')
            ->where('dpa_ser_id', $turma->tur_ser_id)
            ->where(fn ($q) => $q->whereNull('dpa_tur_id')->orWhere('dpa_tur_id', $turId))
            ->where('dpa_dis_id', $disId)
            // Aprovação é escola-escopada: não importar plano de outra escola.
            ->where('dpa_esc_id', $turma->tur_esc_id)
            ->where('dpa_anl_id', $turma->tur_anl_id)
            ->whereIn('dpa_status', [DiarioPlanoAula::STATUS_PENDENTE, DiarioPlanoAula::STATUS_APROVADO])
            ->whereDate('dpa_dt_inicio', '<=', $dt)
            ->whereDate('dpa_dt_fim', '>=', $dt)
            ->whereNull('dpa_deleted_at')
            ->when(! $user->isAdmin(), fn ($q) => $q->where('dpa_user_id', (int) $user->id))
            ->orderBy('dpa_dt_inicio')
            ->first(['dpa_id', 'dpa_objeto_conhecimento', 'dpa_estrategias']);
    }

    /** Marca presença/ausência de 1 aluno em 1 tempo/data (autosave). */
    public function salvarPresenca(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tur_id'   => ['required', 'integer', 'exists:edu_turma,tur_id'],
            'uni_id'   => ['required', 'integer', 'exists:cfg_unidade,uni_id'],
            'trh_id'   => ['required', 'integer', 'exists:edu_turma_horario,trh_id'],
            'aln_id'   => ['required', 'integer', 'exists:edu_aluno,aln_id'],
            'dt'       => ['required', 'date'],
            'presente' => ['required', 'boolean'],
        ]);

        $this->abortIfNotProfessor();
        $slot = $this->slotDoProfessor($request, (int) $data['tur_id'], (int) $data['trh_id']);
        $this->assertTurmaAberta((int) $data['tur_id']);
        $this->assertPeriodoAberto((int) $data['uni_id']);
        $this->assertDataNoPeriodo((int) $data['uni_id'], $data['dt']);
        $this->assertSemSaidaNaData((int) $data['tur_id'], (int) $data['aln_id'], $data['dt']);

        $aula = $this->resolverAula($request, $data, $slot);

        DiarioFalta::updateOrCreate(
            ['fal_aul_id' => $aula->aul_id, 'fal_aln_id' => $data['aln_id']],
            ['fal_fl_presente' => (bool) $data['presente']],
        );

        return response()->json(['ok' => true]);
    }

    /** Marca todos os alunos ativos da turma em 1 tempo/data (presença em lote). */
    public function salvarLote(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tur_id'   => ['required', 'integer', 'exists:edu_turma,tur_id'],
            'uni_id'   => ['required', 'integer', 'exists:cfg_unidade,uni_id'],
            'trh_id'   => ['required', 'integer', 'exists:edu_turma_horario,trh_id'],
            'dt'       => ['required', 'date'],
            'presente' => ['required', 'boolean'],
        ]);

        $this->abortIfNotProfessor();
        $slot = $this->slotDoProfessor($request, (int) $data['tur_id'], (int) $data['trh_id']);
        $this->assertTurmaAberta((int) $data['tur_id']);
        $this->assertPeriodoAberto((int) $data['uni_id']);
        $this->assertDataNoPeriodo((int) $data['uni_id'], $data['dt']);

        $aula = $this->resolverAula($request, $data, $slot);

        // Ativos + alunos que ainda não tinham saído na data do lote.
        $alnIds = Matricula::query()
            ->where('tma_tur_id', $data['tur_id'])
            ->whereNull('tma_deleted_at')
            ->where(function ($q) use ($data) {
                $q->where('tma_situacao', Matricula::SITUACAO_ATIVA)
                  ->orWhere(function ($w) use ($data) {
                      $w->whereNotNull('tma_tas_cod_saida')
                        ->whereDate('tma_dt_saida', '>=', $data['dt']);
                  });
            })
            ->pluck('tma_aln_id');

        DB::transaction(function () use ($alnIds, $aula, $data) {
            foreach ($alnIds as $alnId) {
                DiarioFalta::updateOrCreate(
                    ['fal_aul_id' => $aula->aul_id, 'fal_aln_id' => $alnId],
                    ['fal_fl_presente' => (bool) $data['presente']],
                );
            }
        });

        return response()->json(['ok' => true]);
    }

    /**
     * Marca/desmarca a AULA do professor (tempo + data) como NÃO executada.
     * É por tempo: marcar a sua não anula a dos outros professores. A aula marcada
     * não conta falta nem presença e sai dos relatórios de frequência.
     */
    public function salvarAulaNaoExecutada(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tur_id'        => ['required', 'integer', 'exists:edu_turma,tur_id'],
            'uni_id'        => ['required', 'integer', 'exists:cfg_unidade,uni_id'],
            'trh_id'        => ['required', 'integer', 'exists:edu_turma_horario,trh_id'],
            'dt'            => ['required', 'date'],
            'nao_executado' => ['required', 'boolean'],
        ]);

        $this->abortIfNotProfessor();
        $slot = $this->slotDoProfessor($request, (int) $data['tur_id'], (int) $data['trh_id']);
        $this->assertTurmaAberta((int) $data['tur_id']);
        $this->assertPeriodoAberto((int) $data['uni_id']);
        $this->assertDataNoPeriodo((int) $data['uni_id'], $data['dt']);

        $naoExec = (bool) $data['nao_executado'];

        if (! $naoExec) {
            // Desmarca: se a aula não tem nenhuma frequência lançada, remove; senão só limpa a flag.
            $aula = DiarioAula::where('aul_tur_id', $data['tur_id'])
                ->where('aul_trh_id', $data['trh_id'])
                ->whereDate('aul_dt', Carbon::parse($data['dt'])->toDateString())
                ->first();

            if ($aula) {
                $temFalta = DB::table('edu_diario_falta')->where('fal_aul_id', $aula->aul_id)->whereNull('fal_deleted_at')->exists();
                if ($temFalta) {
                    $aula->update(['aul_fl_nao_executada' => false]);
                } else {
                    $aula->delete();
                }
            }

            return response()->json(['ok' => true, 'nao_executado' => false]);
        }

        // Marca: cria/recupera a aula do tempo e seta a flag.
        $aula = $this->resolverAula($request, $data, $slot);
        $aula->update(['aul_fl_nao_executada' => true]);

        return response()->json(['ok' => true, 'nao_executado' => true]);
    }

    // ============ Helpers ============

    /** Cria/recupera a aula (turma, tempo, data). */
    private function resolverAula(Request $request, array $data, object $slot): DiarioAula
    {
        $turma = DB::table('edu_turma')->where('tur_id', $data['tur_id'])->first(['tur_esc_id', 'tur_anl_id']);

        $aula = DiarioAula::updateOrCreate(
            [
                'aul_tur_id' => $data['tur_id'],
                'aul_trh_id' => $data['trh_id'],
                'aul_dt'     => $data['dt'],
            ],
            [
                'aul_user_id' => (int) $request->user()->id,
                'aul_esc_id'  => $turma->tur_esc_id,
                'aul_anl_id'  => $turma->tur_anl_id,
                'aul_uni_id'  => $data['uni_id'],
                'aul_dis_id'  => $slot->trh_dis_id,
            ],
        );

        // Autoria só no primeiro lançamento: se o professor da grade mudar depois, a aula
        // continua atribuída a quem a deu.
        if ($aula->aul_fun_id === null) {
            $aula->update(['aul_fun_id' => $slot->trh_fun_id]);
        }

        return $aula;
    }

    /** Garante que o professor está lotado em algum tempo da turma (ou admin). */
    private function assertLotadoNaTurma(Request $request, int $turId): void
    {
        $user = $request->user();
        if ($user->isAdmin()) {
            return;
        }
        $funId = (int) $user->fun_id;
        $tem = $funId && DB::table('edu_turma_horario')
            ->where('trh_tur_id', $turId)
            ->where('trh_fun_id', $funId)
            ->whereNull('trh_deleted_at')
            ->exists();
        abort_unless($tem, 403, 'Você não está lotado nesta turma.');
    }

    /** Garante que o professor leciona a disciplina nesta turma (tem slot) — admin passa. */
    private function assertDisciplinaDoProfessor(Request $request, int $turId, int $disId): void
    {
        $user = $request->user();
        if ($user->isAdmin()) {
            return;
        }
        $funId = (int) $user->fun_id;
        $tem = $funId && DB::table('edu_turma_horario')
            ->where('trh_tur_id', $turId)
            ->where('trh_dis_id', $disId)
            ->where('trh_fun_id', $funId)
            ->whereNull('trh_deleted_at')
            ->exists();
        abort_unless($tem, 403, 'Você não leciona esta disciplina nesta turma.');
    }

    /** Localiza/valida o plano elegível (pendente/aprovado) que cobre a data p/ a disciplina. */
    private function planoExecutavel(Request $request, int $turId, int $disId, string $dt, ?int $dpaId): object
    {
        $user = $request->user();
        $d = Carbon::parse($dt)->toDateString();
        $serId = (int) DB::table('edu_turma')->where('tur_id', $turId)->value('tur_ser_id');

        $plano = DB::table('edu_diario_plano_aula')
            ->where('dpa_ser_id', $serId)
            // Mesma regra da listagem: plano desta turma ou sem turma definida.
            ->where(fn ($q) => $q->whereNull('dpa_tur_id')->orWhere('dpa_tur_id', $turId))
            ->where('dpa_dis_id', $disId)
            ->whereIn('dpa_status', [DiarioPlanoAula::STATUS_PENDENTE, DiarioPlanoAula::STATUS_APROVADO])
            ->whereDate('dpa_dt_inicio', '<=', $d)
            ->whereDate('dpa_dt_fim', '>=', $d)
            ->whereNull('dpa_deleted_at')
            ->when(! $user->isAdmin(), fn ($q) => $q->where('dpa_user_id', (int) $user->id))
            ->when($dpaId, fn ($q) => $q->where('dpa_id', $dpaId))
            ->orderBy('dpa_dt_inicio')
            ->first(['dpa_id', 'dpa_objeto_conhecimento', 'dpa_estrategias']);

        abort_unless($plano, 422, 'Não há planejamento (pendente/aprovado) para esta disciplina nesta data.');

        return $plano;
    }

    /** Garante que o tempo pertence ao professor (ou admin) e à turma. */
    private function slotDoProfessor(Request $request, int $turId, int $trhId): object
    {
        $slot = DB::table('edu_turma_horario')
            ->where('trh_id', $trhId)
            ->where('trh_tur_id', $turId)
            ->whereNull('trh_deleted_at')
            ->first(['trh_id', 'trh_fun_id', 'trh_dis_id', 'trh_dia', 'trh_tempo']);

        abort_unless($slot, 404, 'Tempo não encontrado nesta turma.');

        $user = $request->user();
        if (! $user->isAdmin()) {
            $funId = (int) $user->fun_id;
            abort_unless($funId && (int) $slot->trh_fun_id === $funId, 403, 'Você não está lotado neste tempo.');
        }

        return $slot;
    }

    private function abortIfNotProfessor(): void
    {
        $user = request()->user();
        abort_unless($user, 403, 'Acesso restrito a professores.');
        if ($user->isAdmin()) {
            return;
        }
        abort_unless($user->hasRole('professor'), 403, 'Acesso restrito a professores.');
    }

    private function turmaAberta(int $turId): bool
    {
        return DB::table('edu_turma')->where('tur_id', $turId)->value('tur_situacao') === 'ABERTA';
    }

    private function assertTurmaAberta(int $turId): void
    {
        abort_unless($this->turmaAberta($turId), 422, 'A turma não está aberta. O lançamento só é permitido com a turma aberta.');
    }

    private function periodoAberto(int $uniId): bool
    {
        $uni = DB::table('cfg_unidade')->where('uni_id', $uniId)->first(['uni_dt_inicio', 'uni_dt_fim', 'uni_dias_extensao']);
        if (! $uni || ! $uni->uni_dt_inicio || ! $uni->uni_dt_fim) {
            return false;
        }
        $hoje = now()->startOfDay();
        $inicio = Carbon::parse($uni->uni_dt_inicio)->startOfDay();
        $fim = Carbon::parse($uni->uni_dt_fim)->startOfDay()->addDays((int) $uni->uni_dias_extensao);

        return $hoje->gte($inicio) && $hoje->lte($fim);
    }

    private function assertPeriodoAberto(int $uniId): void
    {
        abort_unless($this->periodoAberto($uniId), 422, 'Fora do período de lançamento. A edição só é permitida dentro do período selecionado (incluindo a extensão).');
    }

    /** A data lançada deve estar dentro do período (incluindo extensão). */
    private function assertDataNoPeriodo(int $uniId, string $dt): void
    {
        $uni = DB::table('cfg_unidade')->where('uni_id', $uniId)->first(['uni_dt_inicio', 'uni_dt_fim', 'uni_dias_extensao']);
        abort_unless($uni && $uni->uni_dt_inicio && $uni->uni_dt_fim, 422, 'Período inválido.');

        $d = Carbon::parse($dt)->toDateString();
        $inicio = Carbon::parse($uni->uni_dt_inicio)->toDateString();
        $fim = Carbon::parse($uni->uni_dt_fim)->addDays((int) $uni->uni_dias_extensao)->toDateString();

        abort_unless($d >= $inicio && $d <= $fim, 422, 'A data está fora do período selecionado.');
    }
}
