<script setup>
import { ref, computed } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import {
  Calendar, ClipboardList, FileText, Users, FolderCog, Wallet,
  BarChart3, Warehouse, Megaphone, FileCheck2, Search,
  TrendingUp, PieChart, Building2, UserPlus, FolderOpen, ArrowRight,
} from 'lucide-vue-next';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Card, CardHeader, CardTitle, CardContent } from '@/Components/ui/card';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import LineRevenue from '@/charts/LineRevenue.vue';
import BarBranches from '@/charts/BarBranches.vue';
import DonutLabAreas from '@/charts/DonutLabAreas.vue';

const page = usePage();

const props = defineProps({
  showKpis: Boolean,
  kpis: Object,
  counters: Object,
  filters: Object,
  branchStats: Array,
  labAreaStats: Array,
  ingresosSerie: { type: Array, default: () => [] },
  recentPatients: Array,
  recentStudies: Array,
  statuses: { type: Array, default: () => [] },
  catalogs: Object,
});

const searchQuery = ref('');

const currentFormattedDate = computed(() =>
  new Date().toLocaleDateString('es-MX', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }),
);

const userBranchName = computed(() => {
  const branches = props.catalogs?.branches || [];
  const user = page.props.auth?.user;
  if (!user?.branch_id) return 'Corporativo / Todas';
  return branches.find((b) => b.id === user.branch_id)?.name ?? 'Sucursal';
});

// Grid de módulos (iconos Lucide con propósito). `can` = permiso; sin él, visible para todos.
const perms = computed(() => page.props.auth?.can ?? {});
const menuModules = computed(() => {
  const c = props.counters || {};
  return [
    { title: 'Agenda de Citas', desc: 'Calendario clínico', icon: Calendar, path: '/agenda', counter: c.citas_hoy || 0 },
    { title: 'Lista de Trabajo', desc: 'Recepción y caja', icon: ClipboardList, path: '/main', counter: c.worklist_pendientes || 0 },
    { title: 'Interpretaciones', desc: 'Dictamen de estudios', icon: FileText, path: '/interpretations', counter: c.interpretaciones_pendientes || 0 },
    { title: 'Pacientes', desc: 'Registro e historial', icon: Users, path: '/patients', counter: 0 },
    { title: 'Catálogos', desc: 'Estudios y precios', icon: FolderCog, path: '/catalogs', counter: 0, can: 'catalogos' },
    { title: 'Finanzas', desc: 'Control de caja', icon: Wallet, path: '/finances', counter: 0, can: 'finanzas' },
    { title: 'Reportes', desc: 'Sábana y cortes', icon: BarChart3, path: '/reports', counter: 0, can: 'reportes' },
    { title: 'Inventarios', desc: 'Materiales', icon: Warehouse, path: '/inventory', counter: c.materiales_total || 0, can: 'inventario' },
    { title: 'Marketing', desc: 'Campañas', icon: Megaphone, path: '/marketing', counter: 0, can: 'marketing' },
    { title: 'Doc. Legales', desc: 'Consentimientos', icon: FileCheck2, path: '/documentoslegales', counter: 0, can: 'legales' },
  ].filter((m) => !m.can || perms.value[m.can]);
});

// KPIs financieros (tono semántico sobrio).
const kpiCards = computed(() => [
  { label: 'Ingresos Cobrados', value: money(props.kpis?.ingresos_cobrados), hint: 'Total cobrado en caja (periodo)', tone: 'text-foreground' },
  { label: 'Pendiente de Cobro', value: money(props.kpis?.pendiente_por_cobrar), hint: 'Estudios sin liquidar', tone: 'text-amber-600' },
  { label: 'Estudios Realizados', value: String(props.kpis?.estudios_realizados ?? 0), hint: 'Procesados en el periodo', tone: 'text-foreground', plain: true },
  { label: 'Descuentos', value: money(props.kpis?.descuentos_aplicados), hint: 'Bonificaciones aplicadas', tone: 'text-rose-600' },
]);

// Etiqueta de estado desde la fuente única del backend.
const statusLabelMap = computed(() => Object.fromEntries((props.statuses || []).map((s) => [s.value, s.label])));
const statusLabel = (v) => statusLabelMap.value[v] ?? v;

// Tonos de badge por estado.
const statusTone = (v) => ({
  1: 'sky', 2: 'sky', 3: 'amber', 4: 'emerald', 5: 'rose',
  6: 'rose', 7: 'amber', 8: 'sky', 9: 'amber', 10: 'sky', 11: 'emerald',
}[v] ?? 'neutral');

const navigate = (path) => router.get(path, {}, { preserveState: true, preserveScroll: true });

const triggerGlobalSearch = () => {
  if (!searchQuery.value.trim()) return;
  router.get('/main', { search: searchQuery.value }, { preserveState: true, preserveScroll: true });
};

function money(value) {
  return '$' + Number(value || 0).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}
function formatDate(d) {
  if (!d) return '';
  return new Date(d).toLocaleDateString('es-MX', { day: '2-digit', month: 'short', year: 'numeric' });
}
// Inicial del sexo real del paciente (misma fuente que el POS: patient.gender).
// "Masculino" → M, "Femenino" → F, "Otro" → O; robusto si llegara 'M'/'F' directo.
function genderShort(gender) {
  return gender ? gender.trim().charAt(0).toUpperCase() : '—';
}
</script>

<template>
  <AppLayout>
    <div class="mx-auto max-w-[1400px] space-y-6">
      <!-- Banner + buscador -->
      <Card class="cr-rise">
        <CardContent class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
          <div>
            <span class="text-xs font-medium uppercase tracking-wider text-primary">Panel de control general</span>
            <h2 class="mt-1 text-2xl font-semibold text-foreground">Hola de nuevo, {{ page.props.auth?.user?.name }}</h2>
            <p class="mt-1 text-sm text-muted-foreground">
              Sucursal: <span class="font-medium text-foreground">{{ userBranchName }}</span>
              <span class="text-muted-foreground"> · {{ currentFormattedDate }}</span>
            </p>
          </div>
          <div class="relative w-full sm:max-w-sm">
            <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
            <input
              v-model="searchQuery"
              type="text"
              placeholder="Buscar pacientes, estudios o médicos…"
              @keyup.enter="triggerGlobalSearch"
              class="h-9 w-full rounded-md border border-input bg-card pl-9 pr-3 text-sm text-foreground placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
            />
          </div>
        </CardContent>
      </Card>

      <!-- Grid de módulos -->
      <section>
        <h3 class="mb-3 text-sm font-semibold text-foreground">Módulos de control</h3>
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5">
          <button
            v-for="(m, i) in menuModules"
            :key="m.path"
            type="button"
            @click="navigate(m.path)"
            :style="{ '--i': i }"
            class="cr-stagger group relative flex flex-col items-center justify-center rounded-lg border border-border bg-card p-4 text-center shadow-[0_1px_2px_rgba(15,23,42,0.04)] transition-colors duration-150 ease-out hover:border-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
          >
            <span
              v-if="m.counter > 0"
              class="absolute right-2 top-2 inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-rose-600 px-1.5 font-mono text-[10px] font-semibold text-white tabular-nums"
            >{{ m.counter }}</span>
            <span class="mb-2 flex h-11 w-11 items-center justify-center rounded-lg bg-muted text-muted-foreground transition-colors group-hover:bg-teal-50 group-hover:text-primary">
              <component :is="m.icon" class="h-5 w-5" />
            </span>
            <span class="text-sm font-medium leading-tight text-foreground">{{ m.title }}</span>
            <span class="mt-0.5 text-xs text-muted-foreground">{{ m.desc }}</span>
          </button>
        </div>
      </section>

      <!-- KPIs (con permiso) -->
      <section v-if="showKpis">
        <h3 class="mb-3 text-sm font-semibold text-foreground">Desempeño clínico y financiero</h3>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
          <Card v-for="(k, i) in kpiCards" :key="k.label" :style="{ '--i': i }" class="cr-stagger">
            <CardContent>
              <div class="text-xs font-medium uppercase tracking-wider text-muted-foreground">{{ k.label }}</div>
              <div :class="['mt-2 font-mono text-2xl font-semibold tabular-nums', k.tone]">{{ k.value }}</div>
              <div class="mt-2 text-xs text-muted-foreground">{{ k.hint }}</div>
            </CardContent>
          </Card>
        </div>
      </section>

      <!-- Aviso para roles sin KPIs -->
      <Card v-else class="cr-rise border-sky-200 bg-sky-50/50">
        <CardContent class="text-sm text-muted-foreground">
          No cuentas con privilegios de indicadores financieros globales. Los ingresos de caja y los KPIs por sucursal
          están restringidos para tu nivel de acceso.
        </CardContent>
      </Card>

      <!-- Gráficas (con permiso) -->
      <section v-if="showKpis" class="space-y-4">
        <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
          <!-- Línea: ingresos por día -->
          <Card class="cr-rise lg:col-span-2">
            <CardHeader>
              <CardTitle class="flex items-center gap-2">
                <TrendingUp class="h-[18px] w-[18px] text-primary" />
                Ingresos cobrados por día
              </CardTitle>
            </CardHeader>
            <CardContent>
              <LineRevenue v-if="ingresosSerie.length" :data="ingresosSerie" />
              <p v-else class="py-10 text-center text-xs text-muted-foreground">Sin cobros registrados en el periodo</p>
            </CardContent>
          </Card>

          <!-- Donut: demanda por área del laboratorio -->
          <Card class="cr-rise">
            <CardHeader>
              <CardTitle class="flex items-center gap-2">
                <PieChart class="h-[18px] w-[18px] text-primary" />
                Demanda por área
              </CardTitle>
            </CardHeader>
            <CardContent>
              <DonutLabAreas v-if="labAreaStats.length" :data="labAreaStats" />
              <p v-else class="py-10 text-center text-xs text-muted-foreground">Sin estudios en el periodo</p>
            </CardContent>
          </Card>
        </div>

        <!-- Barras: recaudación y estudios por sucursal -->
        <Card class="cr-rise">
          <CardHeader>
            <CardTitle class="flex items-center gap-2">
              <Building2 class="h-[18px] w-[18px] text-primary" />
              Recaudación y estudios por sucursal
            </CardTitle>
          </CardHeader>
          <CardContent>
            <BarBranches v-if="branchStats.length" :data="branchStats" />
            <p v-else class="py-10 text-center text-xs text-muted-foreground">Sin datos de sucursales</p>
          </CardContent>
        </Card>
      </section>

      <!-- Actividad reciente -->
      <section class="grid grid-cols-1 gap-4 md:grid-cols-2">
        <!-- Pacientes recientes -->
        <Card class="cr-rise">
          <CardHeader>
            <CardTitle class="flex items-center gap-2">
              <UserPlus class="h-[18px] w-[18px] text-primary" />
              Pacientes recientes
            </CardTitle>
            <Button variant="ghost" size="sm" @click="navigate('/patients')">
              Ver todos <ArrowRight class="h-3.5 w-3.5" />
            </Button>
          </CardHeader>
          <CardContent class="pt-3">
            <table class="w-full">
              <thead>
                <tr class="border-b border-border text-left text-xs font-medium uppercase tracking-wide text-muted-foreground">
                  <th class="pb-2 font-medium">Paciente</th>
                  <th class="pb-2 text-center font-medium">Sexo</th>
                  <th class="pb-2 text-right font-medium">Registro</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="p in recentPatients" :key="p.id" class="border-b border-border/60 last:border-0 transition-colors hover:bg-muted/60">
                  <td class="py-2.5 text-sm font-medium text-foreground">
                    {{ p.paternal_last_name }} {{ p.maternal_last_name }}, {{ p.first_name }}
                  </td>
                  <td class="py-2.5 text-center">
                    <Badge tone="neutral" :title="p.gender">{{ genderShort(p.gender) }}</Badge>
                  </td>
                  <td class="py-2.5 text-right font-mono text-xs text-muted-foreground tabular-nums">{{ formatDate(p.created_at) }}</td>
                </tr>
                <tr v-if="!recentPatients?.length"><td colspan="3" class="py-6 text-center text-xs text-muted-foreground">Sin pacientes recientes</td></tr>
              </tbody>
            </table>
          </CardContent>
        </Card>

        <!-- Estudios recientes -->
        <Card class="cr-rise">
          <CardHeader>
            <CardTitle class="flex items-center gap-2">
              <FolderOpen class="h-[18px] w-[18px] text-primary" />
              Estudios recientes
            </CardTitle>
            <Button variant="ghost" size="sm" @click="navigate('/main')">
              Ver lista <ArrowRight class="h-3.5 w-3.5" />
            </Button>
          </CardHeader>
          <CardContent class="pt-3">
            <table class="w-full">
              <thead>
                <tr class="border-b border-border text-left text-xs font-medium uppercase tracking-wide text-muted-foreground">
                  <th class="pb-2 font-medium">Paciente</th>
                  <th class="pb-2 text-center font-medium">Estado</th>
                  <th class="pb-2 text-right font-medium">Importe</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="s in recentStudies" :key="s.id" class="border-b border-border/60 last:border-0 transition-colors hover:bg-muted/60">
                  <td class="py-2.5 text-sm font-medium text-foreground">
                    {{ s.patient ? `${s.patient.paternal_last_name}, ${s.patient.first_name}` : 'N/A' }}
                  </td>
                  <td class="py-2.5 text-center">
                    <Badge :tone="statusTone(s.status)">{{ statusLabel(s.status) }}</Badge>
                  </td>
                  <td class="py-2.5 text-right font-mono text-sm font-medium text-foreground tabular-nums">{{ money(s.total) }}</td>
                </tr>
                <tr v-if="!recentStudies?.length"><td colspan="3" class="py-6 text-center text-xs text-muted-foreground">Sin estudios recientes</td></tr>
              </tbody>
            </table>
          </CardContent>
        </Card>
      </section>
    </div>
  </AppLayout>
</template>
