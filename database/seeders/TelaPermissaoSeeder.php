<?php

namespace Database\Seeders;

use App\Models\Parametro\Tela;
use App\Models\Parametro\TelaPermissao;
use App\Support\PermissaoTela;
use Illuminate\Database\Seeder;

class TelaPermissaoSeeder extends Seeder
{
    /**
     * Ordem das roles nas colunas da matriz abaixo.
     */
    private const ROLES = [
        'admin',
        'supervisao',
        'gestor_secretaria',
        'professor',
        'professor_aee',
        'coordenador',
        'diretor',
        'secretaria_escola',
        'pedagogico',
        'monitor',
        'nutricionista',
        'almoxarife',
    ];

    /**
     * Perfis que saíram do sistema (redefinição da matriz, dez/2026). As linhas
     * deles em cfg_tela_permissao são apagadas para não aparecerem na tela de
     * Permissões. A validação de Planos AEE passou do coordenador_interno para o
     * pedagógico.
     */
    private const ROLES_REMOVIDAS = [
        'coordenador_interno',
        'matricula_censo',
        'nucleo_atendimento',
    ];

    /**
     * Matriz de permissões por tela — fonte: planilha da redefinição (dez/2026).
     * [rota, nome, grupo, ordem, [níveis na ordem de self::ROLES]]
     *
     * Nível (ver PermissaoTela):
     *   0 = sem acesso
     *   1 = editar (ver, criar e alterar — sem excluir)
     *   2 = só visualizar
     *   3 = editar + excluir
     *
     * O admin também obedece a matriz (onde é 2, só consulta).
     * "Visualiza e aloca professor" (diretor/secretaria em Turmas) = nível 2 +
     * exceção de composição da turma (PermissaoTela::permiteComposicaoTurma).
     *
     * Colunas: admin, supervisao, gestor_secretaria, professor, professor_aee,
     * coordenador, diretor, secretaria_escola, pedagogico, monitor,
     * nutricionista, almoxarife
     */
    private const MATRIZ = [
        ['/dashboard', 'Painel', 'Visão geral', 1, [2, 2, 2, 2, 2, 2, 2, 2, 2, 2, 0, 0]],

        ['/alunos', 'Alunos', 'Gestão', 2, [3, 1, 1, 0, 0, 2, 1, 1, 2, 0, 0, 0]],
        ['/funcionarios', 'Funcionários', 'Gestão', 3, [3, 1, 2, 0, 0, 2, 1, 1, 2, 0, 0, 0]],
        ['/cursos-formacao-superior', 'Curso de Formação Superior', 'Gestão', 70, [3, 1, 2, 0, 0, 0, 0, 0, 0, 0, 0, 0]],
        ['/niveis-graduacao', 'Nível de Graduação Acadêmica', 'Gestão', 71, [3, 1, 1, 0, 0, 0, 0, 0, 0, 0, 0, 0]],
        ['/segmentos', 'Etapas de Ensino', 'Gestão', 4, [3, 1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0]],
        ['/series', 'Séries', 'Gestão', 5, [3, 1, 0, 0, 0, 0, 0, 0, 2, 0, 0, 0]],
        ['/disciplinas', 'Disciplinas', 'Gestão', 6, [3, 1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0]],
        ['/grade-disciplinar', 'Grade Disciplinar', 'Gestão', 7, [3, 1, 1, 0, 0, 0, 0, 0, 2, 0, 0, 0]],
        ['/escolas', 'Escolas', 'Gestão', 8, [3, 1, 1, 0, 0, 0, 2, 2, 2, 0, 0, 0]],
        ['/turmas', 'Turmas', 'Gestão', 9, [3, 1, 1, 0, 0, 2, 2, 2, 2, 0, 0, 0]],
        ['/turmas-aee', 'Turmas AEE', 'Gestão', 10, [3, 1, 1, 0, 0, 0, 2, 2, 2, 0, 0, 0]],
        ['/turmas-atividade', 'Turmas Atividades', 'Gestão', 11, [3, 1, 1, 0, 0, 2, 2, 2, 2, 0, 0, 0]],
        ['/atendimentos-aee', 'Atendimentos AEE', 'Gestão', 12, [3, 1, 0, 0, 2, 0, 0, 0, 2, 0, 0, 0]],
        ['/atividades', 'Atividades', 'Gestão', 13, [3, 1, 0, 0, 0, 2, 0, 0, 2, 0, 0, 0]],

        ['/matriculas', 'Matrículas', 'Matrículas', 14, [3, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 0]],
        ['/matriculas-aee', 'Matrículas AEE', 'Matrículas', 15, [3, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 0]],
        ['/movimentacoes', 'Movimentar Aluno', 'Matrículas', 16, [3, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 0]],
        ['/remanejamento-turmas', 'Troca entre Turmas', 'Matrículas', 17, [3, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 0]],
        ['/matriculas/segunda-via', '2ª Via Comprovante', 'Matrículas', 18, [2, 2, 1, 0, 0, 0, 2, 2, 0, 0, 0, 0]],

        ['/diario', 'Diário de Classe', 'Diário', 19, [2, 2, 2, 1, 0, 2, 0, 2, 2, 0, 0, 0]],
        ['/diario-aee', 'Diário AEE', 'Diário', 20, [2, 2, 2, 0, 3, 0, 0, 2, 2, 0, 0, 0]],
        ['/diario-atividade', 'Diário Atividade', 'Diário', 21, [2, 2, 2, 0, 0, 2, 0, 2, 2, 1, 0, 0]],

        ['/diario/instrumentos-avaliativos', 'Instrumentos Avaliativos', 'Pedagógico', 29, [3, 1, 2, 0, 0, 2, 0, 0, 3, 0, 0, 0]],

        ['/sabados-letivos', 'Sábados Letivos', 'Secretaria Escolar', 34, [3, 1, 1, 0, 0, 0, 0, 0, 0, 0, 0, 0]],

        ['/diario/termos-diagnostico', 'Termos da Avaliação Diagnóstica', 'Pedagógico', 29, [3, 1, 1, 0, 0, 0, 0, 0, 3, 0, 0, 0]],
        ['/diario/parametrizacao-avaliacoes', 'Parametrização de Avaliações', 'Pedagógico', 29, [3, 1, 1, 0, 0, 0, 0, 0, 3, 0, 0, 0]],

        ['/diario/planos', 'Planos de Aula', 'Diário', 24, [2, 2, 2, 3, 0, 2, 0, 0, 2, 0, 0, 0]],
        ['/diario/planos-aee', 'Planos de Aula AEE', 'Diário', 25, [2, 2, 2, 0, 3, 0, 0, 0, 2, 0, 0, 0]],
        ['/relatorios-diario', 'Relatórios Diário', 'Diário', 26, [2, 2, 2, 2, 2, 2, 0, 2, 2, 0, 0, 0]],
        ['/relatorios/parecer-descritivo', 'Parecer Descritivo', 'Diário', 47, [2, 2, 2, 2, 0, 2, 0, 2, 2, 0, 0, 0]],
        ['/relatorios/boletim', 'Boletim do Aluno', 'Diário', 48, [2, 2, 2, 2, 0, 2, 2, 2, 2, 0, 0, 0]],
        ['/relatorios/mapa-notas-disciplina', 'Mapa de Notas', 'Diário', 50, [2, 2, 2, 2, 0, 2, 0, 2, 2, 0, 0, 0]],
        ['/relatorios/boletim-avaliativo', 'Boletim Avaliativo', 'Diário', 51, [2, 2, 2, 2, 0, 2, 0, 2, 2, 0, 0, 0]],
        ['/relatorios/conteudo-ministrado', 'Conteúdo Ministrado', 'Diário', 52, [2, 2, 2, 2, 0, 2, 0, 2, 2, 0, 0, 0]],
        ['/relatorios/frequencia-mensal', 'Diário de Frequência Mensal', 'Diário', 53, [2, 2, 2, 2, 0, 2, 2, 2, 2, 0, 0, 0]],
        ['/relatorios/diagnostico', 'Avaliações por Diagnóstico', 'Diário', 54, [2, 2, 2, 2, 0, 2, 0, 2, 2, 0, 0, 0]],
        ['/relatorios/desempenho-aee', 'Desempenho AEE', 'Diário', 55, [2, 2, 2, 0, 2, 0, 0, 2, 2, 0, 0, 0]],

        ['/coordenador/planos', 'Validação de Planos', 'Pedagógico', 27, [2, 2, 2, 0, 0, 1, 0, 0, 1, 0, 0, 0]],
        ['/coordenador-interno/planos-aee', 'Validação de Planos AEE', 'Pedagógico', 28, [2, 2, 2, 0, 0, 0, 0, 0, 1, 0, 0, 0]],
        ['/relatorios-pedagogico', 'Relatórios Pedagógico', 'Pedagógico', 29, [2, 2, 2, 0, 0, 2, 0, 0, 2, 0, 0, 0]],

        ['/secretaria/acessos-professores', 'Acessos de Professores', 'Secretaria Escolar', 30, [3, 1, 2, 0, 0, 0, 0, 1, 0, 0, 0, 0]],
        ['/secretaria/lancamento-manual', 'Notas e Faltas', 'Secretaria Escolar', 31, [1, 1, 1, 0, 0, 0, 0, 3, 0, 0, 0, 0]],
        ['/secretaria/justificativas-falta', 'Justificativa de Falta', 'Secretaria Escolar', 32, [2, 2, 1, 0, 0, 0, 0, 3, 0, 0, 0, 0]],
        ['/secretaria/historico-escolar', 'Histórico Escolar', 'Secretaria Escolar', 56, [1, 1, 1, 0, 0, 0, 2, 3, 2, 0, 0, 0]],
        ['/secretaria/renovacao-matricula', 'Renovação de Matrícula', 'Secretaria Escolar', 33, [1, 1, 1, 0, 0, 0, 0, 1, 0, 0, 0, 0]],
        ['/secretaria/motivos-baixa-frequencia', 'Motivo Baixa Frequência', 'Secretaria Escolar', 34, [1, 1, 1, 0, 0, 0, 0, 0, 0, 0, 0, 0]],
        ['/relatorios-secretaria', 'Relatórios da Secretaria', 'Secretaria Escolar', 46, [2, 2, 2, 0, 0, 0, 2, 2, 0, 0, 0, 0]],

        ['/encerramento-turmas', 'Encerramento de Turmas', 'Ano Letivo', 35, [1, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 0]],
        ['/duplicar-turmas', 'Duplicar Turmas', 'Ano Letivo', 36, [1, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 0]],
        ['/confirmacao-renovacao', 'Confirmação de Renovação', 'Ano Letivo', 37, [1, 1, 1, 0, 0, 0, 1, 1, 0, 0, 0, 0]],

        ['/relatorios', 'Central de Relatórios', 'Relatórios', 39, [1, 1, 1, 0, 0, 0, 2, 2, 2, 0, 0, 0]],
        ['/relatorios-escola', 'Relatórios Gerais', 'Relatórios', 40, [1, 1, 1, 0, 0, 0, 0, 0, 0, 0, 0, 0]],
        ['/relatorios/indices-aprovacao', 'Índices de Aprovação e Reprovação', 'Relatórios', 40, [1, 1, 1, 0, 0, 0, 0, 0, 2, 0, 0, 0]],

        ['/relatorios-censo', 'Relatórios do Censo', 'Censo', 63, [1, 1, 1, 0, 0, 0, 2, 2, 0, 0, 0, 0]],

        ['/alimentacao/visitas', 'Visitas Técnicas', 'Alimentação Escolar', 34, [3, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 0]],
        ['/alimentacao/perguntas', 'Perguntas do Questionário', 'Alimentação Escolar', 35, [3, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 0]],
        ['/alimentacao/tipos-visita', 'Tipos de Visita Técnica', 'Alimentação Escolar', 36, [3, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 0]],
        ['/alimentacao/tipos-questionario', 'Tipos de Questionário', 'Alimentação Escolar', 37, [3, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 0]],
        ['/alimentacao/preparacoes', 'Controle Diário da Preparação', 'Alimentação Escolar', 38, [3, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 2]],
        ['/alimentacao/demandas', 'Demanda de Merenda', 'Alimentação Escolar', 39, [3, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 2]],
        ['/alimentacao/estoque', 'Consulta de Estoque', 'Alimentação Escolar', 40, [3, 0, 0, 0, 0, 0, 0, 0, 0, 0, 2, 1]],
        ['/alimentacao/recebimentos', 'Recebimento de Itens', 'Alimentação Escolar', 41, [3, 0, 0, 0, 0, 0, 0, 0, 0, 0, 2, 1]],
        ['/alimentacao/transferencias', 'Saída para Escolas', 'Alimentação Escolar', 42, [3, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1]],
        ['/alimentacao/retiradas', 'Retirada de Itens', 'Alimentação Escolar', 43, [3, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 1]],
        ['/alimentacao/contratos', 'Contratos', 'Alimentação Escolar', 47, [3, 0, 0, 0, 0, 0, 0, 0, 0, 0, 2, 1]],
        ['/alimentacao/empenhos', 'Empenhos', 'Alimentação Escolar', 48, [3, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1]],
        ['/alimentacao/ordens-fornecimento', 'Ordens de Fornecimento', 'Alimentação Escolar', 49, [3, 0, 0, 0, 0, 0, 0, 0, 0, 0, 2, 1]],
        ['/alimentacao/itens', 'Itens', 'Alimentação Escolar', 50, [3, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 1]],
        ['/alimentacao/fornecedores', 'Fornecedores', 'Alimentação Escolar', 51, [3, 0, 0, 0, 0, 0, 0, 0, 0, 0, 2, 1]],
        ['/alimentacao/pratos', 'Pratos', 'Alimentação Escolar', 52, [3, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 2]],
        ['/alimentacao/cardapios', 'Cardápio Semanal', 'Alimentação Escolar', 53, [3, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 2]],
        ['/alimentacao/unidades-medida', 'Unidades de Medida', 'Alimentação Escolar', 54, [3, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 1]],
        ['/alimentacao/categorias-alimento', 'Categorias de Alimento', 'Alimentação Escolar', 55, [3, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 2]],
        ['/alimentacao/tipos-item', 'Tipos de Item', 'Alimentação Escolar', 56, [3, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 1]],
        ['/alimentacao/marcas', 'Marcas', 'Alimentação Escolar', 57, [3, 0, 0, 0, 0, 0, 0, 0, 0, 0, 2, 1]],
        ['/alimentacao/tipos-retirada', 'Tipos de Retirada', 'Alimentação Escolar', 58, [3, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1, 1]],
        ['/relatorios-alimentacao', 'Relatórios da Alimentação', 'Alimentação Escolar', 59, [3, 0, 0, 0, 0, 0, 0, 0, 0, 0, 2, 2]],
        ['/relatorios/protocolo-distribuicao', 'Protocolo da Central de Distribuição', 'Alimentação Escolar', 60, [3, 0, 0, 0, 0, 0, 0, 0, 0, 0, 2, 2]],
        ['/relatorios/itens-vencimento', 'Itens Próximos do Vencimento', 'Alimentação Escolar', 61, [3, 0, 0, 0, 0, 0, 0, 0, 0, 0, 2, 2]],
        ['/relatorios/retirada-alimentos', 'Retirada de Alimentos', 'Alimentação Escolar', 62, [3, 0, 0, 0, 0, 0, 0, 0, 0, 0, 2, 2]],

        ['/transporte/veiculos', 'Veículos (Transporte)', 'Transporte', 60, [3, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0]],
        ['/transporte/usuarios', 'Usuários do Transporte', 'Transporte', 64, [3, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0]],
        ['/transporte/rotas', 'Rotas (Transporte)', 'Transporte', 65, [3, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0]],
        ['/transporte/diario-bordo', 'Diário de Bordo (Transporte)', 'Transporte', 66, [3, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0]],
        ['/transporte/simulador', 'Simulador de Rotas (Transporte)', 'Transporte', 67, [3, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0]],
        ['/transporte/relatorios/frota', 'Situação da Frota (Transporte)', 'Transporte', 68, [3, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0]],
        ['/transporte/relatorios/ocorrencias', 'Ocorrências (Transporte)', 'Transporte', 69, [3, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0]],

        ['/users', 'Usuários', 'Sistema', 41, [3, 1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0]],
        ['/parametros', 'Parâmetros', 'Sistema', 42, [3, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0]],
        ['/permissoes', 'Permissões de Telas', 'Sistema', 43, [3, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0]],
        ['/auditoria', 'Auditoria', 'Sistema', 44, [3, 2, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0]],
        ['/censo/importacao', 'Importar Censo', 'Sistema', 45, [3, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0]],
    ];

    /**
     * Telas que saíram do sistema. Como o seeder só faz updateOrCreate, sem isso
     * a linha continuaria em cfg_tela e apareceria na tela de Permissão apontando
     * para uma rota que não existe mais. Lista explícita (não um prune de tudo que
     * não está na MATRIZ) para não apagar tela que só não foi mapeada ainda.
     */
    private const ROTAS_REMOVIDAS = [
        '/relatorios-encerramento',
        '/transporte/instituicoes', // instituições de ensino passaram a usar edu_escola
        '/relatorios/notas-por-unidade', // relatório removido na redefinição da matriz (dez/2026)
    ];

    public function run(): void
    {
        Tela::query()->whereIn('tla_rota', self::ROTAS_REMOVIDAS)->delete();
        TelaPermissao::query()->whereIn('tlp_role', self::ROLES_REMOVIDAS)->delete();

        foreach (self::MATRIZ as [$rota, $nome, $grupo, $ordem, $niveis]) {
            // Metadados da tela são sempre atualizados (nome/grupo/ordem).
            $tela = Tela::updateOrCreate(
                ['tla_rota' => $rota],
                ['tla_nome' => $nome, 'tla_grupo' => $grupo, 'tla_ordem' => $ordem],
            );

            // A MATRIZ é a fonte de verdade: sincroniza (sobrescreve) os níveis.
            foreach (self::ROLES as $i => $role) {
                TelaPermissao::updateOrCreate(
                    ['tlp_tla_id' => $tela->tla_id, 'tlp_role' => $role],
                    ['tlp_nivel' => $niveis[$i] ?? 0],
                );
            }
        }

        PermissaoTela::clearCache();
    }
}
