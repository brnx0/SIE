<?php

namespace App\Support;

use App\Models\Parametro\Tela;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class PermissaoTela
{
    private const CACHE_KEY = 'permissao_tela_matriz';

    /**
     * Nível: 0 = sem acesso, 1 = editar (ver, criar e alterar — sem excluir),
     * 2 = só visualizar, 3 = editar + excluir.
     *
     * Os números NÃO são ordenados por poder (2 < 1 em poder): para combinar
     * perfis use self::maisForte(), nunca max().
     */
    public const SEM_ACESSO = 0;
    public const EDITAR = 1;
    public const VISUALIZAR = 2;
    public const EDITAR_EXCLUIR = 3;

    /** Poder de cada nível, do menor para o maior. */
    private const PODER = [
        self::SEM_ACESSO     => 0,
        self::VISUALIZAR     => 1,
        self::EDITAR         => 2,
        self::EDITAR_EXCLUIR => 3,
    ];

    /** Níveis aceitos na matriz. */
    public const NIVEIS = [self::SEM_ACESSO, self::EDITAR, self::VISUALIZAR, self::EDITAR_EXCLUIR];

    /**
     * Tela que o admin nunca perde (edita a própria matriz): evita que uma
     * gravação errada na tela de Permissões tranque o sistema.
     */
    private const TELA_PERMISSOES = '/permissoes';

    /** O mais forte entre dois níveis (por poder, não pelo número). */
    public static function maisForte(int $a, int $b): int
    {
        return (self::PODER[$a] ?? 0) >= (self::PODER[$b] ?? 0) ? $a : $b;
    }

    /** Nível permite criar/alterar (1 ou 3). */
    public static function podeEditar(int $nivel): bool
    {
        return $nivel === self::EDITAR || $nivel === self::EDITAR_EXCLUIR;
    }

    /**
     * Matriz completa em cache: [ rota => [ role => nivel ] ].
     */
    public static function matriz(): array
    {
        return Cache::remember(self::CACHE_KEY, 3600, function () {
            $matriz = [];
            foreach (Tela::with('permissoes')->get() as $tela) {
                $linha = [];
                foreach ($tela->permissoes as $p) {
                    $linha[$p->tlp_role] = (int) $p->tlp_nivel;
                }
                $matriz[$tela->tla_rota] = $linha;
            }
            return $matriz;
        });
    }

    public static function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Sistema de permissão por tela está configurado (há telas cadastradas)?
     * Se vazio (ex.: ambiente sem seed), o gate fica "fail-open" — nada é
     * escondido/bloqueado — evitando travar o menu por falta de configuração.
     */
    public static function ativo(): bool
    {
        return ! empty(self::matriz());
    }

    /**
     * Rotas de tela registradas (chaves da matriz).
     */
    public static function rotasRegistradas(): array
    {
        return array_keys(self::matriz());
    }

    /**
     * Nível efetivo do usuário para uma rota de tela (já resolvida).
     * O admin também obedece a matriz (exceto na tela de Permissões, que ele
     * nunca perde). Tela não registrada → 3 (não gateada).
     */
    public static function nivelParaRota(?User $user, string $rota): int
    {
        $matriz = self::matriz();
        if (! array_key_exists($rota, $matriz)) return self::EDITAR_EXCLUIR;
        if (! $user) return self::SEM_ACESSO;

        return self::nivelDaLinha($user, $rota, $matriz[$rota]);
    }

    /** Combina os níveis de todos os perfis do usuário numa linha da matriz. */
    private static function nivelDaLinha(User $user, string $rota, array $linha): int
    {
        if ($rota === self::TELA_PERMISSOES && $user->isAdmin()) return self::EDITAR_EXCLUIR;

        $nivel = self::SEM_ACESSO;
        foreach ($user->roles as $role) {
            $nivel = self::maisForte($nivel, $linha[$role] ?? self::SEM_ACESSO);
        }
        return $nivel;
    }

    /**
     * Resolve o path de uma request para a tela "dona" via longest-prefix
     * por fronteira de segmento. Ex.: /turmas/5/edit → /turmas.
     */
    public static function resolverTela(string $path): ?string
    {
        $path = '/' . trim(self::soPath($path), '/');

        $melhor = null;
        foreach (self::rotasRegistradas() as $rota) {
            if ($path === $rota || str_starts_with($path, rtrim($rota, '/') . '/')) {
                if ($melhor === null || strlen($rota) > strlen($melhor)) {
                    $melhor = $rota;
                }
            }
        }
        return $melhor;
    }

    /**
     * Nível efetivo do usuário para a request atual (resolve a tela).
     * Path não mapeado → 3 (liberado).
     */
    public static function nivelDaRequest(?User $user, Request $request): int
    {
        $rota = self::resolverTela($request->path());
        if ($rota === null) return self::EDITAR_EXCLUIR;
        return self::nivelParaRota($user, $rota);
    }

    /**
     * True quando a request EXCLUI o registro principal da tela: DELETE em
     * `tela/{id}` (um segmento abaixo da rota da tela). Exclusões em
     * sub-recursos (`turmas/5/professores/9`) são parte da edição do registro
     * e não entram — quem tem nível 1 continua podendo tirar um professor da
     * turma, mas não apagar a turma.
     */
    public static function ehExclusaoDoRegistro(Request $request): bool
    {
        if ($request->method() !== 'DELETE') return false;

        $path = trim(self::soPath($request->path()), '/');
        $tela = self::resolverTela($path);
        if ($tela === null) return false;

        $resto = trim(substr($path, strlen(trim($tela, '/'))), '/');
        return $resto !== '' && ! str_contains($resto, '/');
    }

    /**
     * Telas de turma onde a Secretaria Escolar pode editar as abas de COMPOSIÇÃO
     * (professores, horários, alunos, atendimentos, itens) mesmo tendo nível 2 na
     * tela — apenas a aba "Dados Gerais" (recurso base) permanece somente-leitura.
     */
    public const TELAS_COMPOSICAO_TURMA = ['/turmas', '/turmas-aee', '/turmas-atividade'];

    /**
     * Roles que podem editar as abas de composição da turma (mas não Dados Gerais).
     */
    public const ROLES_COMPOSICAO_TURMA = ['secretaria_escola', 'diretor'];

    /**
     * True quando a request é uma escrita em SUB-recurso de turma e o usuário é
     * uma das roles de composição. Sub-recurso = caminho mais profundo que
     * `recurso/{id}` (≥ 3 segmentos: ex. `turmas/5/professores`). O recurso base
     * (`turmas/{id}`, POST `turmas`) NÃO entra — Dados Gerais segue bloqueado.
     */
    public static function permiteComposicaoTurma(?User $user, Request $request): bool
    {
        if (! $user || ! $user->hasAnyRole(self::ROLES_COMPOSICAO_TURMA)) return false;

        $tela = self::resolverTela($request->path());
        if (! in_array($tela, self::TELAS_COMPOSICAO_TURMA, true)) return false;

        $segs = array_values(array_filter(explode('/', $request->path()), fn ($s) => $s !== ''));
        return count($segs) >= 3;
    }

    /**
     * Mapa { rota => nivelEfetivo } das telas com algum acesso (consumo frontend/sidebar).
     */
    public static function mapaParaUsuario(?User $user): array
    {
        if (! $user) return [];

        $mapa = [];
        foreach (self::matriz() as $rota => $linha) {
            $nivel = self::nivelDaLinha($user, $rota, $linha);
            if ($nivel !== self::SEM_ACESSO) {
                $mapa[$rota] = $nivel;
            }
        }
        return $mapa;
    }

    private static function soPath(string $url): string
    {
        $p = parse_url($url, PHP_URL_PATH);
        return $p === false || $p === null ? $url : $p;
    }
}
