<?php

namespace App\Http\Controllers\Relatorio;

use App\Http\Controllers\Controller;
use App\Models\Escola\Escola;
use App\Models\Matricula\Matricula;
use App\Models\Parametro\AnoLetivo;
use App\Models\Parametro\ParametroEntidade;
use App\Models\Turma\Turma;
use App\Support\UserAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Declaração de Conclusão — documento formal por aluno ou em lote (turma/escola).
 *
 * Só entram alunos com SITUAÇÃO FINAL preenchida (tma_tas_cod_saida não nulo):
 * a matrícula precisa ter uma situação de saída registrada (conclusão/aprovação
 * ou outra saída). Reaproveita o padrão da Declaração de Matrícula: Inertia puro,
 * sem blade/mPDF; a impressão/PDF é do navegador (window.print) sobre o
 * #print-area, uma folha por aluno.
 */
class DeclaracaoConclusaoController extends Controller
{
    // Situações de saída que caracterizam CONCLUSÃO (aprovação / progressão).
    // Códigos de edu_turma_aluno_situacao: 6 Aprovado(a), 7 Apr. Conselho,
    // 8 Aprovado pela Comissão, 22 Promovido(a), 24 Repr. c/ Progre. Parcial,
    // 25 Progressão Continuada, 33 Ap. por Relatório, 40 Aprovado(a) c/ prog. parcial.
    private const SITUACOES_APROVADO = [6, 7, 8, 22, 24, 25, 33, 40];

    public function form(): Response
    {
        $user = auth()->user();

        return Inertia::render('relatorios/DeclaracaoConclusao/Form', [
            'anosLetivos' => AnoLetivo::query()
                ->whereNull('anl_deleted_at')
                ->orderByDesc('anl_ano')
                ->get(['anl_id', 'anl_ano', 'anl_fl_em_exercicio']),
            'escolas'    => UserAccess::escolasVisiveis($user),
            'userEscola' => UserAccess::escolaDefault($user),
            'isAdmin'    => \App\Support\UserAccess::semFiltroLotacao($user),
        ]);
    }

    public function gerar(Request $request): Response
    {
        $data = $request->validate([
            'esc_id' => ['required', 'integer', 'exists:edu_escola,esc_id'],
            'anl_id' => ['required', 'integer', 'exists:cfg_ano_letivo,anl_id'],
            'tur_id' => ['nullable', 'integer', 'exists:edu_turma,tur_id'],
            'aln_id' => ['nullable', 'integer', 'exists:edu_aluno,aln_id'],
        ]);

        $anoLetivo  = AnoLetivo::findOrFail($data['anl_id']);
        $escola     = Escola::findOrFail($data['esc_id']);
        $parametros = ParametroEntidade::with('municipio:mun_id,mun_nome,mun_uf')->first();

        $matriculas = Matricula::query()
            ->with([
                'aluno:aln_id,aln_nome,aln_dt_nascimento,aln_nr_matricula,aln_filiacao_1,aln_filiacao_2,aln_mun_id_nasc',
                'aluno.municipioNascimento:mun_id,mun_nome,mun_uf',
                'turma:tur_id,tur_nome,tur_esc_id,tur_anl_id,tur_modalidade,tur_turno,tur_ser_id,tur_seg_id',
                'turma.serie:ser_id,ser_nome',
                'turma.segmento:seg_id,seg_nome_reduzido,seg_nome_completo',
                'serie:ser_id,ser_nome',
                'situacaoSaida:tas_cod,tas_descricao',
            ])
            ->semRemanejado()
            // Situação final preenchida = matrícula com saída registrada.
            ->whereNotNull('tma_tas_cod_saida')
            ->whereHas('turma', fn ($q) => $q
                ->where('tur_esc_id', $data['esc_id'])
                ->where('tur_anl_id', $anoLetivo->anl_id)
                ->where('tur_modalidade', Turma::MODALIDADE_REGULAR)
                ->when(! empty($data['tur_id']), fn ($q2) => $q2->where('tur_id', $data['tur_id'])))
            ->when(! empty($data['aln_id']), fn ($q) => $q->where('tma_aln_id', $data['aln_id']))
            ->get()
            ->sortBy(fn ($m) => $m->aluno?->aln_nome ?? '')
            ->values();

        $declaracoes = $matriculas->map(function (Matricula $m) {
            $aln   = $m->aluno;
            $turma = $m->turma;
            $serie = $m->serie_efetiva; // tma_ser_id ou, se nulo, a série da turma

            $dtConclusao = $m->tma_dt_saida ?? $m->tma_dt_encerramento;

            return [
                'aln_id'         => $aln?->aln_id,
                'nome'           => $aln?->aln_nome,
                'matricula'      => $aln?->aln_nr_matricula,
                'dt_nascimento'  => optional($aln?->aln_dt_nascimento)->format('d/m/Y'),
                'municipio_nasc' => $aln?->municipioNascimento
                    ? ($aln->municipioNascimento->mun_nome . ' - ' . $aln->municipioNascimento->mun_uf)
                    : null,
                'filiacao_1'     => $aln?->aln_filiacao_1,
                'filiacao_2'     => $aln?->aln_filiacao_2,
                'turma_nome'     => $turma?->tur_nome,
                'turma_turno'    => $turma?->tur_turno,
                'serie_nome'     => $serie?->ser_nome,
                'segmento_nome'  => $turma?->segmento?->seg_nome_completo ?: $turma?->segmento?->seg_nome_reduzido,
                'situacao_final' => $m->situacaoSaida?->tas_descricao,
                'concluiu'       => in_array((int) ($m->situacaoSaida?->tas_cod ?? 0), self::SITUACOES_APROVADO, true),
                'dt_conclusao'   => $dtConclusao ? Carbon::parse($dtConclusao)->format('d/m/Y') : null,
            ];
        });

        return Inertia::render('relatorios/DeclaracaoConclusao/Resultado', [
            'parametros' => $parametros ? [
                'nome_entidade'      => $parametros->par_nome_entidade,
                'msg_cab_secretaria' => $parametros->par_msg_cab_secretaria,
                'msg_cab_estado'     => $parametros->par_msg_cab_estado,
                'endereco'           => $parametros->par_endereco,
                'municipio'          => $parametros->municipio_label,
                'logomarca_url'      => $parametros->par_logomarca_url,
                'brasao_url'         => $parametros->par_brasao_url,
                'municipio_nome'     => $parametros->municipio?->mun_nome,
                'municipio_uf'       => $parametros->municipio?->mun_uf,
            ] : null,
            'filtros' => [
                'anl_ano'  => $anoLetivo->anl_ano,
                'esc_nome' => $escola->esc_nome,
            ],
            'declaracoes' => $declaracoes,
            'total'       => $declaracoes->count(),
            'dataEmissao' => Carbon::now()->locale('pt_BR')->translatedFormat('d \d\e F \d\e Y'),
        ]);
    }
}
