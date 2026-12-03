<script setup lang="ts">
import ExportMenu from '@/components/common/ExportMenu.vue';
import PerPageSelect from '@/components/common/PerPageSelect.vue';
import RefreshButton from '@/components/common/RefreshButton.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';
import { usePermissao } from '@/composables/usePermissao';
import { type BreadcrumbItem, type Paginated } from '@/types';
import type { AnoLetivo } from '@/types/parametro';
import type { Rota } from '@/types/transporte';
import { Head, Link, router } from '@inertiajs/vue3';
import { Eye, MapPinned, Pencil, Plus, Route as RouteIcon, Search, Trash2, Users } from 'lucide-vue-next';
import { ref, watch } from 'vue';

const props = defineProps<{
    rotas: Paginated<Rota>;
    anosLetivos: AnoLetivo[];
    turnos: Record<string, string>;
    filters: { search: string; anl_id: number | string | null; turno: string; per_page: number };
}>();

const search  = ref(props.filters.search ?? '');
const anlId   = ref<number | string | null>(props.filters.anl_id ?? '');
const turno   = ref(props.filters.turno ?? '');
const perPage = ref(props.filters.per_page ?? 10);

let timer: ReturnType<typeof setTimeout> | null = null;
const apply = (resetPage = false) => {
    const params: Record<string, string | number> = {
        search: search.value,
        anl_id: anlId.value ?? '',
        turno: turno.value,
        per_page: perPage.value,
    };
    if (!resetPage) params.page = props.rotas.current_page;
    router.get('/transporte/rotas', params, { preserveState: true, replace: true });
};
watch(search, () => { if (timer) clearTimeout(timer); timer = setTimeout(() => apply(true), 300); });
watch([anlId, turno, perPage], () => apply(true));

const { isReadOnly, podeExcluir } = usePermissao();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Rotas', href: '/transporte/rotas' }];

const remove = (rota: Rota) => {
    if (!confirm(`Remover a rota "${rota.rot_nome}"?`)) return;
    router.delete(`/transporte/rotas/${rota.rot_id}`, { preserveScroll: true });
};

const ocupacaoClass = (rota: Rota) => {
    const cap = rota.veiculo?.vei_capacidade ?? 0;
    const n = rota.passageiros_count ?? 0;
    if (cap > 0 && n > cap) return 'bg-rose-50 text-rose-700 dark:bg-rose-900/30 dark:text-rose-300';
    return 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300';
};
</script>

<template>
    <Head title="Rotas" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-col gap-6 p-4 md:p-6">
            <div class="flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight text-slate-900 dark:text-slate-50">Rotas</h1>
                    <p class="text-sm text-slate-500 dark:text-slate-400">Rotas do transporte escolar — pontos de parada e passageiros.</p>
                </div>
                <Link v-if="!isReadOnly" href="/transporte/rotas/create">
                    <Button class="bg-brand-600 text-white hover:bg-brand-700 dark:bg-brand-500 dark:hover:bg-brand-400">
                        <Plus class="mr-2 size-4" /> Nova rota
                    </Button>
                </Link>
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <div class="relative flex-1 max-w-sm">
                    <Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input v-model="search" placeholder="Buscar por nome da rota..." class="pl-9" />
                </div>
                <select v-model="anlId" class="h-10 rounded-md border border-input bg-background px-3 text-sm shadow-sm focus:outline-none focus:ring-2 focus:ring-brand-500 dark:bg-background dark:text-foreground">
                    <option value="all">Todos os anos</option>
                    <option v-for="anl in anosLetivos" :key="anl.anl_id" :value="anl.anl_id">{{ anl.anl_ano }}</option>
                </select>
                <select v-model="turno" class="h-10 rounded-md border border-input bg-background px-3 text-sm shadow-sm focus:outline-none focus:ring-2 focus:ring-brand-500 dark:bg-background dark:text-foreground">
                    <option value="">Todos os turnos</option>
                    <option v-for="(label, key) in turnos" :key="key" :value="key">{{ label }}</option>
                </select>
                <div class="ml-auto flex items-center gap-3">
                    <RefreshButton />
                    <PerPageSelect v-model="perPage" />
                    <ExportMenu base-url="/transporte/rotas/export" :filters="{ search, anl_id: anlId, turno }" />
                </div>
            </div>

            <div class="overflow-hidden rounded-xl border bg-card shadow-sm">
                <table class="w-full text-sm">
                    <thead class="bg-muted/50 text-left text-xs uppercase tracking-wide text-muted-foreground">
                        <tr>
                            <th class="px-4 py-3">Rota</th>
                            <th class="px-4 py-3">Turno</th>
                            <th class="px-4 py-3">Veículo</th>
                            <th class="px-4 py-3">Motorista</th>
                            <th class="px-4 py-3 text-center">Passageiros</th>
                            <th class="px-4 py-3 text-center">Situação</th>
                            <th class="px-4 py-3 text-right">Ações</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-if="rotas.data.length === 0">
                            <td colspan="7" class="px-4 py-12 text-center text-muted-foreground">Nenhuma rota cadastrada.</td>
                        </tr>
                        <tr v-for="rota in rotas.data" :key="rota.rot_id" class="transition-colors hover:bg-muted/30">
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-3">
                                    <div class="grid size-9 place-items-center rounded-lg bg-brand-100 text-brand-700 dark:bg-brand-900/50 dark:text-brand-300">
                                        <RouteIcon class="size-4" />
                                    </div>
                                    <div class="flex flex-col">
                                        <span class="font-medium">{{ rota.rot_nome }}</span>
                                        <span class="text-xs text-muted-foreground">
                                            {{ rota.anoLetivo?.anl_ano }}
                                            <template v-if="rota.rot_zona"> · {{ rota.rot_zona === 'rural' ? 'Rural' : 'Urbana' }}</template>
                                        </span>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-muted-foreground">{{ turnos[rota.rot_turno] ?? rota.rot_turno }}</td>
                            <td class="px-4 py-3">
                                <span v-if="rota.veiculo" class="inline-flex items-center gap-1.5">
                                    <MapPinned class="size-3.5 text-muted-foreground" />
                                    {{ rota.veiculo.vei_placa }}
                                    <span class="text-xs text-muted-foreground">({{ rota.veiculo.vei_capacidade }})</span>
                                </span>
                                <span v-else class="text-muted-foreground">—</span>
                            </td>
                            <td class="px-4 py-3 text-muted-foreground">{{ rota.motorista?.fun_nome ?? '—' }}</td>
                            <td class="px-4 py-3 text-center">
                                <span :class="['inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-medium', ocupacaoClass(rota)]">
                                    <Users class="size-3" />
                                    {{ rota.passageiros_count ?? 0 }}<template v-if="rota.veiculo">/{{ rota.veiculo.vei_capacidade }}</template>
                                </span>
                            </td>
                            <td class="px-4 py-3 text-center">
                                <span :class="['inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium', rota.rot_fl_ativo ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300' : 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400']">
                                    {{ rota.rot_fl_ativo ? 'Ativa' : 'Inativa' }}
                                </span>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex items-center justify-end gap-1">
                                    <Link :href="`/transporte/rotas/${rota.rot_id}/edit?view=1`">
                                        <Button variant="ghost" size="sm" title="Visualizar"><Eye class="size-4 text-brand-600" /></Button>
                                    </Link>
                                    <template v-if="!isReadOnly">
                                        <Link :href="`/transporte/rotas/${rota.rot_id}/edit`">
                                            <Button variant="ghost" size="sm" title="Editar"><Pencil class="size-4" /></Button>
                                        </Link>
                                        <Button v-if="podeExcluir" variant="ghost" size="sm" title="Remover" class="text-rose-600 hover:bg-rose-50 hover:text-rose-700 dark:hover:bg-rose-900/30" @click="remove(rota)">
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
                        <template v-if="rotas.total > 0">{{ rotas.from }}–{{ rotas.to }} de {{ rotas.total }} registro{{ rotas.total !== 1 ? 's' : '' }}</template>
                        <template v-else>Nenhum registro</template>
                    </span>
                    <div v-if="rotas.last_page > 1" class="flex flex-wrap gap-1">
                        <Link v-for="(link, i) in rotas.links" :key="i" :href="link.url ?? '#'" v-html="link.label" :class="['rounded-md px-3 py-1 text-xs', link.active ? 'bg-brand-600 text-white' : 'border bg-background hover:bg-muted', !link.url && 'pointer-events-none opacity-40']" preserve-scroll />
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
