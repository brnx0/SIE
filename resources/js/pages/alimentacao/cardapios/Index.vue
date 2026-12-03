<script setup lang="ts">
import ExportMenu from '@/components/common/ExportMenu.vue';
import PerPageSelect from '@/components/common/PerPageSelect.vue';
import RefreshButton from '@/components/common/RefreshButton.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';
import { usePermissao } from '@/composables/usePermissao';
import { type BreadcrumbItem, type Paginated } from '@/types';
import type { Cardapio } from '@/types/alimentacao';
import { Head, Link, router } from '@inertiajs/vue3';
import { CalendarDays, Eye, Pencil, Plus, Search, Trash2 } from 'lucide-vue-next';
import { ref, watch } from 'vue';

const props = defineProps<{
    cardapios: Paginated<Cardapio>;
    anosLetivos: { anl_id: number; anl_ano: number }[];
    filters: { search: string; anl_id: string; escopo: string; situacao: string; per_page: number };
}>();

const search   = ref(props.filters.search ?? '');
const anlId    = ref(props.filters.anl_id ?? '');
const escopo   = ref(props.filters.escopo ?? '');
const situacao = ref(props.filters.situacao ?? '');
const perPage  = ref(props.filters.per_page ?? 10);

let timer: ReturnType<typeof setTimeout> | null = null;
const apply = (resetPage = false) => {
    const params: Record<string, string | number> = {
        search: search.value, anl_id: anlId.value, escopo: escopo.value,
        situacao: situacao.value, per_page: perPage.value,
    };
    if (!resetPage) params.page = props.cardapios.current_page;
    router.get('/alimentacao/cardapios', params, { preserveState: true, replace: true });
};
watch(search, () => { if (timer) clearTimeout(timer); timer = setTimeout(() => apply(true), 300); });
watch([anlId, escopo, situacao, perPage], () => apply(true));

const { isReadOnly, podeExcluir } = usePermissao();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Cardápio Semanal', href: '/alimentacao/cardapios' }];

const dataBr = (iso: string) => (iso ? iso.slice(0, 10).split('-').reverse().join('/') : '');

const remove = (c: Cardapio) => {
    if (!confirm(`Remover o cardápio "${c.crd_nome}"? A grade de pratos também será removida.`)) return;
    router.delete(`/alimentacao/cardapios/${c.crd_id}`, { preserveScroll: true });
};
</script>

<template>
    <Head title="Cardápio Semanal" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-col gap-6 p-4 md:p-6">
            <div class="flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight text-slate-900 dark:text-slate-50">Cardápio Semanal</h1>
                    <p class="text-sm text-slate-500 dark:text-slate-400">
                        Cardápio por unidade escolar ou padrão da rede, com os pratos de cada dia, turno e refeição.
                    </p>
                </div>
                <Link v-if="!isReadOnly" href="/alimentacao/cardapios/create">
                    <Button class="bg-brand-600 text-white hover:bg-brand-700 dark:bg-brand-500 dark:hover:bg-brand-400">
                        <Plus class="mr-2 size-4" /> Novo cardápio
                    </Button>
                </Link>
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <div class="relative flex-1 max-w-sm">
                    <Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input v-model="search" placeholder="Buscar por nome..." class="pl-9" />
                </div>
                <select v-model="anlId" class="h-10 rounded-md border border-input bg-background px-3 text-sm shadow-sm focus:outline-none focus:ring-2 focus:ring-brand-500 dark:bg-background dark:text-foreground">
                    <option value="">Todos os anos</option>
                    <option v-for="a in anosLetivos" :key="a.anl_id" :value="String(a.anl_id)">{{ a.anl_ano }}</option>
                </select>
                <select v-model="escopo" class="h-10 rounded-md border border-input bg-background px-3 text-sm shadow-sm focus:outline-none focus:ring-2 focus:ring-brand-500 dark:bg-background dark:text-foreground">
                    <option value="">Rede e escolas</option>
                    <option value="rede">Somente padrão da rede</option>
                    <option value="escola">Somente de escola</option>
                </select>
                <select v-model="situacao" class="h-10 rounded-md border border-input bg-background px-3 text-sm shadow-sm focus:outline-none focus:ring-2 focus:ring-brand-500 dark:bg-background dark:text-foreground">
                    <option value="">Todas as situações</option>
                    <option value="ativo">Ativos</option>
                    <option value="inativo">Inativos</option>
                </select>
                <div class="ml-auto flex items-center gap-3">
                    <RefreshButton />
                    <PerPageSelect v-model="perPage" />
                    <ExportMenu base-url="/alimentacao/cardapios/export" :filters="{ search, anl_id: anlId, escopo, situacao }" />
                </div>
            </div>

            <div class="overflow-hidden rounded-xl border bg-card shadow-sm">
                <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-muted/50 text-left text-xs uppercase tracking-wide text-muted-foreground">
                        <tr>
                            <th class="px-4 py-3">Cardápio</th>
                            <th class="px-4 py-3">Aplica-se a</th>
                            <th class="px-4 py-3 text-center">Ano</th>
                            <th class="px-4 py-3">Vigência</th>
                            <th class="px-4 py-3 text-center">Grade</th>
                            <th class="px-4 py-3 text-center">Situação</th>
                            <th class="px-4 py-3 text-right">Ações</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-if="cardapios.data.length === 0">
                            <td colspan="7" class="px-4 py-12 text-center text-muted-foreground">Nenhum cardápio cadastrado.</td>
                        </tr>
                        <tr v-for="c in cardapios.data" :key="c.crd_id" class="transition-colors hover:bg-muted/30">
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-3">
                                    <div class="grid size-9 place-items-center rounded-lg bg-brand-100 text-brand-700 dark:bg-brand-900/50 dark:text-brand-300">
                                        <CalendarDays class="size-4" />
                                    </div>
                                    <span class="font-medium">{{ c.crd_nome }}</span>
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                <span
                                    v-if="!c.crd_esc_id"
                                    class="inline-flex rounded-full bg-brand-50 px-2.5 py-0.5 text-xs font-medium text-brand-700 dark:bg-brand-900/30 dark:text-brand-300"
                                    title="Vale para toda escola que não tem cardápio próprio"
                                >
                                    Padrão da rede
                                </span>
                                <span v-else class="text-muted-foreground">{{ c.escola?.esc_nome }}</span>
                            </td>
                            <td class="px-4 py-3 text-center text-muted-foreground">{{ c.anoLetivo?.anl_ano ?? '—' }}</td>
                            <td class="px-4 py-3 tabular-nums text-muted-foreground">
                                {{ dataBr(c.crd_dt_inicio) }} – {{ dataBr(c.crd_dt_fim) }}
                            </td>
                            <td class="px-4 py-3 text-center">
                                <span
                                    v-if="c.dias_count"
                                    class="inline-flex rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-300"
                                >
                                    {{ c.dias_count }} {{ c.dias_count === 1 ? 'prato' : 'pratos' }}
                                </span>
                                <span
                                    v-else
                                    class="inline-flex rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-medium text-amber-700 dark:bg-amber-900/30 dark:text-amber-300"
                                >
                                    Não montada
                                </span>
                            </td>
                            <td class="px-4 py-3 text-center">
                                <span :class="['inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium', c.crd_fl_ativo ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300' : 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400']">
                                    {{ c.crd_fl_ativo ? 'Ativo' : 'Inativo' }}
                                </span>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex items-center justify-end gap-1">
                                    <Link :href="`/alimentacao/cardapios/${c.crd_id}/edit?view=1`">
                                        <Button variant="ghost" size="sm" title="Visualizar"><Eye class="size-4 text-brand-600" /></Button>
                                    </Link>
                                    <template v-if="!isReadOnly">
                                        <Link :href="`/alimentacao/cardapios/${c.crd_id}/edit`">
                                            <Button variant="ghost" size="sm" title="Editar"><Pencil class="size-4" /></Button>
                                        </Link>
                                        <Button v-if="podeExcluir" variant="ghost" size="sm" title="Remover" class="text-rose-600 hover:bg-rose-50 hover:text-rose-700 dark:hover:bg-rose-900/30" @click="remove(c)">
                                            <Trash2 class="size-4" />
                                        </Button>
                                    </template>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
                </div>
                <div class="flex items-center justify-between border-t bg-muted/20 px-4 py-3 text-sm">
                    <span class="text-muted-foreground">
                        <template v-if="cardapios.total > 0">{{ cardapios.from }}–{{ cardapios.to }} de {{ cardapios.total }} registro{{ cardapios.total !== 1 ? 's' : '' }}</template>
                        <template v-else>Nenhum registro</template>
                    </span>
                    <div v-if="cardapios.last_page > 1" class="flex flex-wrap gap-1">
                        <Link v-for="(link, i) in cardapios.links" :key="i" :href="link.url ?? '#'" v-html="link.label" :class="['rounded-md px-3 py-1 text-xs', link.active ? 'bg-brand-600 text-white' : 'border bg-background hover:bg-muted', !link.url && 'pointer-events-none opacity-40']" preserve-scroll />
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
