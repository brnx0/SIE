<script setup lang="ts">
import ExportMenu from '@/components/common/ExportMenu.vue';
import PerPageSelect from '@/components/common/PerPageSelect.vue';
import RefreshButton from '@/components/common/RefreshButton.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';
import { type BreadcrumbItem, type Paginated } from '@/types';
import type { Escola } from '@/types/escola';
import { Head, Link, router } from '@inertiajs/vue3';
import { Building2, Eye, Pencil, Plus, Search, Trash2 } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import { usePermissao } from '@/composables/usePermissao';

const { isReadOnly, hasRole } = usePermissao();
// Perfil Matrícula/Censo abre a escola p/ editar só a aba Censo.
const podeEditar = computed(() => !isReadOnly.value || hasRole('matricula_censo'));

const props = defineProps<{
    escolas: Paginated<Escola>;
    filters: { search: string; per_page: number };
}>();

const search  = ref(props.filters.search ?? '');
const perPage = ref(props.filters.per_page ?? 10);

let timer: ReturnType<typeof setTimeout> | null = null;
const apply = (resetPage = false) => {
    const params: Record<string, string | number> = { search: search.value, per_page: perPage.value };
    if (!resetPage) params.page = props.escolas.current_page;
    router.get('/escolas', params, { preserveState: true, replace: true });
};
watch(search, () => { if (timer) clearTimeout(timer); timer = setTimeout(() => apply(true), 300); });
watch(perPage, () => apply(true));

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Escolas', href: '/escolas' }];

const remove = (escola: Escola) => {
    if (!confirm(`Remover escola ${escola.esc_apelido || escola.esc_nome}?`)) return;
    router.delete(`/escolas/${escola.esc_id}`, { preserveScroll: true });
};

// O CNPJ alfanumérico (jul/2026) tem [0-9A-Z] nas 12 primeiras posições e só o
// DV numérico — casar com \d deixaria esses CNPJs sem formatação nenhuma.
const formatCnpj = (cnpj: string | null) => {
    if (!cnpj) return '—';
    return cnpj.replace(/^([0-9A-Z]{2})([0-9A-Z]{3})([0-9A-Z]{3})([0-9A-Z]{4})(\d{2})$/, '$1.$2.$3/$4-$5');
};

const situacaoLabel = (s: number) => ({ 1: 'Em atividade', 2: 'Paralisada', 3: 'Extinta' }[s] ?? '—');
const situacaoClass = (s: number) => {
    switch (s) {
        case 1: return 'bg-emerald-50 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300';
        case 2: return 'bg-amber-50 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300';
        case 3: return 'bg-rose-50 text-rose-700 dark:bg-rose-900/30 dark:text-rose-300';
        default: return 'bg-muted text-muted-foreground';
    }
};
</script>

<template>
    <Head title="Escolas" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-col gap-6 p-4 md:p-6">
            <div class="flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight text-slate-900 dark:text-slate-50">Escolas</h1>
                    <p class="text-sm text-slate-500 dark:text-slate-400">Gerencie as unidades escolares.</p>
                </div>
                <Link v-if="!isReadOnly" href="/escolas/create">
                    <Button class="bg-sky-600 text-white hover:bg-sky-700 dark:bg-sky-500 dark:hover:bg-sky-400">
                        <Plus class="mr-2 size-4" /> Nova escola
                    </Button>
                </Link>
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <div class="relative flex-1">
                    <Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input v-model="search" placeholder="Buscar por nome, apelido, INEP ou CNPJ..." class="pl-9" />
                </div>
                <div class="ml-auto flex items-center gap-3">
                    <RefreshButton />
                    <PerPageSelect v-model="perPage" />
                    <ExportMenu base-url="/escolas/export" :filters="{ search }" />
                </div>
            </div>

            <div class="overflow-hidden rounded-xl border bg-card shadow-sm">
                <table class="w-full text-sm">
                    <thead class="bg-muted/50 text-left text-xs uppercase tracking-wide text-muted-foreground">
                        <tr>
                            <th class="px-4 py-3">Escola</th>
                            <th class="px-4 py-3">INEP</th>
                            <th class="px-4 py-3">CNPJ</th>
                            <th class="px-4 py-3">Cidade / UF</th>
                            <th class="px-4 py-3">Situação</th>
                            <th class="px-4 py-3 text-right">Ações</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-if="escolas.data.length === 0">
                            <td colspan="6" class="px-4 py-12 text-center text-muted-foreground">Nenhuma escola cadastrada.</td>
                        </tr>
                        <tr v-for="esc in escolas.data" :key="esc.esc_id" class="transition-colors hover:bg-muted/30">
                            <td class="px-4 py-3 font-medium">
                                <div class="flex items-center gap-3">
                                    <div class="grid size-9 place-items-center overflow-hidden rounded-lg bg-sky-100 text-sky-700 dark:bg-sky-900/50 dark:text-sky-300">
                                        <img v-if="esc.esc_logo_url" :src="esc.esc_logo_url" :alt="esc.esc_nome" class="size-full object-cover" />
                                        <Building2 v-else class="size-4" />
                                    </div>
                                    <div class="flex flex-col">
                                        <span class="font-medium">{{ esc.esc_apelido }}</span>
                                        <span class="text-xs text-muted-foreground">{{ esc.esc_nome }}</span>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-3 tabular-nums text-muted-foreground">{{ esc.esc_cd_inep }}</td>
                            <td class="px-4 py-3 tabular-nums text-muted-foreground">{{ formatCnpj(esc.esc_cnpj) }}</td>
                            <td class="px-4 py-3 text-muted-foreground">
                                <span v-if="esc.municipio">{{ esc.municipio.mun_nome }} / {{ esc.municipio.mun_uf }}</span>
                                <span v-else>—</span>
                            </td>
                            <td class="px-4 py-3">
                                <span :class="['inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium', situacaoClass(esc.esc_situacao_func)]">
                                    {{ situacaoLabel(esc.esc_situacao_func) }}
                                </span>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex items-center justify-end gap-1">
                                    <Link :href="`/escolas/${esc.esc_id}/edit?view=1`">
                                        <Button variant="ghost" size="sm" title="Visualizar">
                                            <Eye class="size-4 text-brand-600" />
                                        </Button>
                                    </Link>
                                    <Link v-if="podeEditar" :href="`/escolas/${esc.esc_id}/edit`">
                                        <Button variant="ghost" size="sm" title="Editar">
                                            <Pencil class="size-4" />
                                        </Button>
                                    </Link>
                                    <template v-if="!isReadOnly">
                                        <Button variant="ghost" size="sm" title="Remover" class="text-rose-600 hover:bg-rose-50 hover:text-rose-700 dark:hover:bg-rose-900/30" @click="remove(esc)">
                                            <Trash2 class="size-4" />
                                        </Button>
                                    </template>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <div class="flex items-center justify-between border-t bg-muted/20 px-4 py-3 text-sm">
                    <span class="text-muted-foreground">
                        <template v-if="escolas.total > 0">{{ escolas.from }}–{{ escolas.to }} de {{ escolas.total }} registro{{ escolas.total !== 1 ? 's' : '' }}</template>
                        <template v-else>Nenhum registro</template>
                    </span>
                    <div v-if="escolas.last_page > 1" class="flex flex-wrap gap-1">
                        <Link v-for="(link, i) in escolas.links" :key="i" :href="link.url ?? '#'" v-html="link.label" :class="['rounded-md px-3 py-1 text-xs', link.active ? 'bg-sky-600 text-white' : 'border bg-background hover:bg-muted', !link.url && 'pointer-events-none opacity-40']" preserve-scroll />
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
