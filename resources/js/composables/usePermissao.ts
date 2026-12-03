import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import type { SharedData } from '@/types';
import { resolveNivel, nivelDaRota, NIVEL_VISUALIZAR, NIVEL_EDITAR_EXCLUIR } from '@/lib/permissoes';

/**
 * Permissão por tela no frontend.
 *
 * - `nivelAtual` / `isReadOnly`: nível da TELA da página atual (read-only = 2).
 * - `podeExcluir`: a tela permite excluir o registro principal (nível 3).
 *   Nível 1 edita mas não exclui — esconder o botão de excluir do registro.
 * - `podeExcluirEm(rota)`: idem, para a rota de outra tela.
 * - `nivelDe` / `podeVer`: lookup por rota exata — usado pelo menu (sidebar).
 */
export function usePermissao() {
    const page = usePage<SharedData>();
    const mapa = computed(() => page.props.permissoes ?? {});
    const roles = computed(() => page.props.auth?.user?.roles ?? []);
    // Se o sistema de permissão não está configurado (sem telas), fail-open:
    // não esconde menu nem trava telas. Default true p/ não quebrar se ausente.
    const ativo = computed(() => page.props.permissoesAtivas !== false);

    const nivelAtual = computed(() => resolveNivel(page.url, mapa.value));
    const isReadOnly = computed(() => ativo.value && nivelAtual.value === NIVEL_VISUALIZAR);

    const podeExcluir = computed(() => !ativo.value || nivelAtual.value === NIVEL_EDITAR_EXCLUIR);

    const nivelDe = (rota: string) => nivelDaRota(rota, mapa.value);
    const podeExcluirEm = (rota: string) => !ativo.value || resolveNivel(rota, mapa.value) === NIVEL_EDITAR_EXCLUIR;
    const podeVer = (rota: string) => !ativo.value || nivelDe(rota) > 0;
    const hasRole = (role: string) => roles.value.includes(role);

    return { mapa, roles, ativo, nivelAtual, isReadOnly, podeExcluir, podeExcluirEm, nivelDe, podeVer, hasRole };
}
