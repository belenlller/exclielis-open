<script setup>
import { reactive, computed } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import {
  BarChart3, Building2, Layers, Activity, Search, Download, ScrollText, Wallet,
} from 'lucide-vue-next';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Card, CardHeader, CardTitle, CardContent } from '@/Components/ui/card';
import { Button } from '@/Components/ui/button';
import { Badge } from '@/Components/ui/badge';
import BarReport from '@/charts/BarReport.vue';

const page = usePage();

const props = defineProps({
  tipo: { type: String, default: 'directivo' },
  report: { type: Object, default: () => ({}) },
  branches: { type: Array, default: () => [] },
  filters: { type: Object, default: () => ({}) },
  branchLocked: { type: Boolean, default: false },
});

// Tipos de reporte (clave = la que entiende el backend).
const reportTypes = [
  { value: 'directivo', title: 'Directivo', desc: 'Estudios y cobro por convenio', icon: Building2 },
  { value: 'area', title: 'Por área', desc: 'Demanda e ingreso por área del laboratorio', icon: Layers },
  { value: 'productividad', title: 'Productividad', desc: 'Estudios por técnico y médico', icon: Activity },
  { value: 'sabana', title: 'Sábana', desc: 'Línea por servicio, montos auditables', icon: ScrollText },
  { value: 'corte', title: 'Corte de caja', desc: 'Cobrado por cajero y forma de pago', icon: Wallet },
];

const form = reactive({
  tipo: props.filters.tipo ?? props.tipo,
  branch_id: props.filters.branch_id ?? null,
  start_date: props.filters.start_date ?? '',
  end_date: props.filters.end_date ?? '',
});

const activeTitle = computed(
  () => reportTypes.find((r) => r.value === props.tipo)?.title ?? 'Reporte',
);

// --- Datos para la gráfica de barras (directivo / área / corte) ---
const chartData = computed(() => {
  if (props.tipo === 'area') {
    return (props.report.rows || []).map((r) => ({ label: r.labArea, value: r.amount }));
  }
  if (props.tipo === 'directivo') {
    // Top tipos de estudio por conteo (la gráfica del directivo).
    return (props.report.studyTypeCounts || [])
      .slice(0, 12)
      .map((r) => ({ label: r.study_type, value: r.studies_count }));
  }
  if (props.tipo === 'corte') {
    return (props.report.byMethod || []).map((r) => ({ label: r.method, value: r.total }));
  }
  return [];
});

// La Sábana no lleva gráfica (es un libro línea por línea); las demás sí cuando hay datos.
const showChart = computed(() => props.tipo !== 'productividad' && props.tipo !== 'sabana' && chartData.value.length > 0);
const chartIsMoney = computed(() => props.tipo === 'area' || props.tipo === 'corte');
const chartTitle = computed(() => ({
  area: 'Ingreso cobrado por área',
  corte: 'Cobro por forma de pago',
  directivo: 'Estudios por tipo de estudio',
}[props.tipo] ?? 'Resumen'));

function money(value) {
  return '$' + Number(value || 0).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function selectType(value) {
  form.tipo = value;
  applyFilters();
}

function applyFilters() {
  router.get('/reports', { ...form }, { preserveState: true, preserveScroll: true });
}

function exportCSV() {
  const params = new URLSearchParams({
    tipo: form.tipo,
    start_date: form.start_date,
    end_date: form.end_date,
  });
  if (form.branch_id) params.set('branch_id', form.branch_id);
  window.location.href = `/reports/export?${params.toString()}`;
}
</script>

<template>
  <AppLayout>
    <div class="mx-auto max-w-[1400px] space-y-6">
      <!-- Selector de tipo de reporte -->
      <section>
        <h3 class="mb-3 text-sm font-semibold text-foreground">Tipo de reporte</h3>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
          <button
            v-for="(t, i) in reportTypes"
            :key="t.value"
            type="button"
            @click="selectType(t.value)"
            :style="{ '--i': i }"
            :class="[
              'cr-stagger group flex items-start gap-3 rounded-lg border bg-card p-4 text-left shadow-[0_1px_2px_rgba(15,23,42,0.04)] transition-colors duration-150 ease-out focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring',
              tipo === t.value ? 'border-primary ring-1 ring-primary' : 'border-border hover:border-primary',
            ]"
          >
            <span
              :class="[
                'flex h-10 w-10 shrink-0 items-center justify-center rounded-lg transition-colors',
                tipo === t.value ? 'bg-teal-50 text-primary' : 'bg-muted text-muted-foreground group-hover:bg-teal-50 group-hover:text-primary',
              ]"
            >
              <component :is="t.icon" class="h-5 w-5" />
            </span>
            <span>
              <span class="block text-sm font-medium text-foreground">{{ t.title }}</span>
              <span class="mt-0.5 block text-xs text-muted-foreground">{{ t.desc }}</span>
            </span>
          </button>
        </div>
      </section>

      <!-- Filtros -->
      <Card class="cr-rise">
        <CardContent class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
          <div class="grid flex-1 grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <label class="block">
              <span class="mb-1 block text-xs font-medium text-muted-foreground">Sucursal</span>
              <select
                v-model="form.branch_id"
                :disabled="branchLocked"
                class="h-9 w-full rounded-md border border-input bg-card px-3 text-sm text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:cursor-not-allowed disabled:opacity-60"
              >
                <option :value="null">Todas las sucursales</option>
                <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.name }}</option>
              </select>
            </label>
            <label class="block">
              <span class="mb-1 block text-xs font-medium text-muted-foreground">Desde</span>
              <input
                v-model="form.start_date"
                type="date"
                class="h-9 w-full rounded-md border border-input bg-card px-3 text-sm text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
              />
            </label>
            <label class="block">
              <span class="mb-1 block text-xs font-medium text-muted-foreground">Hasta</span>
              <input
                v-model="form.end_date"
                type="date"
                class="h-9 w-full rounded-md border border-input bg-card px-3 text-sm text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
              />
            </label>
          </div>
          <div class="flex items-center gap-2">
            <Button variant="primary" @click="applyFilters">
              <Search class="h-4 w-4" /> Generar
            </Button>
            <Button variant="secondary" @click="exportCSV">
              <Download class="h-4 w-4" /> Exportar CSV
            </Button>
          </div>
        </CardContent>
      </Card>

      <!-- Encabezado del reporte vigente -->
      <div class="flex items-center justify-between">
        <h2 class="flex items-center gap-2 text-lg font-semibold text-foreground">
          <BarChart3 class="h-[18px] w-[18px] text-primary" />
          Reporte {{ activeTitle }}
        </h2>
        <Badge tone="teal">
          {{ filters.start_date }} — {{ filters.end_date }}
        </Badge>
      </div>

      <!-- Gráfica (directivo / área) -->
      <Card v-if="showChart" class="cr-rise">
        <CardHeader>
          <CardTitle class="flex items-center gap-2">
            <BarChart3 class="h-[18px] w-[18px] text-primary" />
            {{ chartTitle }}
          </CardTitle>
        </CardHeader>
        <CardContent>
          <BarReport :data="chartData" :money="chartIsMoney" />
        </CardContent>
      </Card>

      <!-- ================= DIRECTIVO ================= -->
      <template v-if="tipo === 'directivo'">
        <Card class="cr-rise">
          <CardHeader>
            <CardTitle>Estudios por tipo de estudio</CardTitle>
          </CardHeader>
          <CardContent class="pt-3">
            <table class="w-full">
              <thead>
                <tr class="border-b border-border text-left text-xs font-medium uppercase tracking-wide text-muted-foreground">
                  <th class="pb-2 font-medium">Tipo de estudio</th>
                  <th class="pb-2 text-right font-medium">Estudios</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(r, i) in report.studyTypeCounts" :key="i" class="border-b border-border/60 last:border-0 transition-colors hover:bg-muted/60">
                  <td class="py-2 text-sm font-medium text-foreground">{{ r.study_type }}</td>
                  <td class="py-2 text-right font-mono text-sm text-foreground tabular-nums">{{ r.studies_count }}</td>
                </tr>
                <tr v-if="!report.studyTypeCounts?.length">
                  <td colspan="2" class="py-6 text-center text-xs text-muted-foreground">Sin estudios en el periodo</td>
                </tr>
              </tbody>
            </table>
          </CardContent>
        </Card>

        <Card class="cr-rise">
          <CardHeader>
            <CardTitle>Resumen por dependencia / convenio</CardTitle>
          </CardHeader>
          <CardContent class="pt-3">
            <table class="w-full">
              <thead>
                <tr class="border-b border-border text-left text-xs font-medium uppercase tracking-wide text-muted-foreground">
                  <th class="pb-2 font-medium">Dependencia / Convenio</th>
                  <th class="pb-2 text-right font-medium">Pacientes</th>
                  <th class="pb-2 text-right font-medium">Estudios</th>
                  <th class="pb-2 text-right font-medium">Total cobrado</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(r, i) in report.payerSummary" :key="i" class="border-b border-border/60 last:border-0 transition-colors hover:bg-muted/60">
                  <td class="py-2 text-sm font-medium text-foreground">{{ r.payer }}</td>
                  <td class="py-2 text-right font-mono text-sm text-muted-foreground tabular-nums">{{ r.patients_count }}</td>
                  <td class="py-2 text-right font-mono text-sm text-muted-foreground tabular-nums">{{ r.studies_count }}</td>
                  <td class="py-2 text-right font-mono text-sm font-medium text-foreground tabular-nums">{{ money(r.total_collected) }}</td>
                </tr>
                <tr v-if="!report.payerSummary?.length">
                  <td colspan="4" class="py-6 text-center text-xs text-muted-foreground">Sin cobranza en el periodo</td>
                </tr>
              </tbody>
            </table>
          </CardContent>
        </Card>
      </template>

      <!-- ================= ÁREA DE LABORATORIO ================= -->
      <template v-if="tipo === 'area'">
        <Card class="cr-rise">
          <CardHeader>
            <CardTitle>Estudios e ingreso por área</CardTitle>
          </CardHeader>
          <CardContent class="pt-3">
            <table class="w-full">
              <thead>
                <tr class="border-b border-border text-left text-xs font-medium uppercase tracking-wide text-muted-foreground">
                  <th class="pb-2 font-medium">Área</th>
                  <th class="pb-2 text-right font-medium">Estudios</th>
                  <th class="pb-2 text-right font-medium">Monto cobrado (c/IVA)</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(r, i) in report.rows" :key="i" class="border-b border-border/60 last:border-0 transition-colors hover:bg-muted/60">
                  <td class="py-2 text-sm font-medium text-foreground">{{ r.labArea }}</td>
                  <td class="py-2 text-right font-mono text-sm text-muted-foreground tabular-nums">{{ r.studies_count }}</td>
                  <td class="py-2 text-right font-mono text-sm font-medium text-foreground tabular-nums">{{ money(r.amount) }}</td>
                </tr>
                <tr v-if="!report.rows?.length">
                  <td colspan="3" class="py-6 text-center text-xs text-muted-foreground">Sin estudios en el periodo</td>
                </tr>
              </tbody>
            </table>
          </CardContent>
        </Card>
      </template>

      <!-- ================= PRODUCTIVIDAD ================= -->
      <template v-if="tipo === 'productividad'">
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
          <Card class="cr-rise">
            <CardHeader>
              <CardTitle>Productividad por técnico</CardTitle>
            </CardHeader>
            <CardContent class="pt-3">
              <table class="w-full">
                <thead>
                  <tr class="border-b border-border text-left text-xs font-medium uppercase tracking-wide text-muted-foreground">
                    <th class="pb-2 font-medium">Técnico</th>
                    <th class="pb-2 text-right font-medium">Estudios atendidos</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(r, i) in report.technicians" :key="i" class="border-b border-border/60 last:border-0 transition-colors hover:bg-muted/60">
                    <td class="py-2 text-sm font-medium text-foreground">{{ r.name }}</td>
                    <td class="py-2 text-right font-mono text-sm text-foreground tabular-nums">{{ r.studies_count }}</td>
                  </tr>
                  <tr v-if="!report.technicians?.length">
                    <td colspan="2" class="py-6 text-center text-xs text-muted-foreground">Sin estudios asignados a técnicos</td>
                  </tr>
                </tbody>
              </table>
            </CardContent>
          </Card>

          <Card class="cr-rise">
            <CardHeader>
              <CardTitle>Productividad por médico</CardTitle>
            </CardHeader>
            <CardContent class="pt-3">
              <table class="w-full">
                <thead>
                  <tr class="border-b border-border text-left text-xs font-medium uppercase tracking-wide text-muted-foreground">
                    <th class="pb-2 font-medium">Médico</th>
                    <th class="pb-2 text-right font-medium">Estudios atendidos</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(r, i) in report.radiologists" :key="i" class="border-b border-border/60 last:border-0 transition-colors hover:bg-muted/60">
                    <td class="py-2 text-sm font-medium text-foreground">{{ r.name }}</td>
                    <td class="py-2 text-right font-mono text-sm text-foreground tabular-nums">{{ r.studies_count }}</td>
                  </tr>
                  <tr v-if="!report.radiologists?.length">
                    <td colspan="2" class="py-6 text-center text-xs text-muted-foreground">Sin estudios asignados a médicos</td>
                  </tr>
                </tbody>
              </table>
            </CardContent>
          </Card>
        </div>
      </template>

      <!-- ================= SÁBANA ================= -->
      <template v-if="tipo === 'sabana'">
        <!-- Totales auditables -->
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
          <Card v-for="(k, i) in [
            { label: 'Total c/IVA', value: report.totals?.total, tone: 'text-foreground' },
            { label: 'Pagado (caja)', value: report.totals?.paid, tone: 'text-emerald-600' },
            { label: 'Pendiente (por cobrar)', value: report.totals?.pending, tone: 'text-amber-600' },
          ]" :key="i" :style="{ '--i': i }" class="cr-stagger">
            <CardContent>
              <div class="text-xs font-medium uppercase tracking-wider text-muted-foreground">{{ k.label }}</div>
              <div :class="['mt-2 font-mono text-2xl font-semibold tabular-nums', k.tone]">{{ money(k.value) }}</div>
            </CardContent>
          </Card>
        </div>

        <Card class="cr-rise">
          <CardHeader>
            <CardTitle>Sábana — {{ report.totals?.lines || 0 }} líneas · {{ report.totals?.studies || 0 }} estudios</CardTitle>
          </CardHeader>
          <CardContent class="pt-3">
            <div class="max-h-[640px] overflow-auto">
              <table class="w-full">
                <thead class="sticky top-0 bg-card">
                  <tr class="border-b border-border text-left text-xs font-medium uppercase tracking-wide text-muted-foreground">
                    <th class="pb-2 font-medium">ID</th>
                    <th class="pb-2 font-medium">Fecha</th>
                    <th class="pb-2 font-medium">Paciente</th>
                    <th class="pb-2 font-medium">Servicio</th>
                    <th class="pb-2 font-medium">Dependencia</th>
                    <th class="pb-2 text-right font-medium">s/IVA</th>
                    <th class="pb-2 text-right font-medium">IVA</th>
                    <th class="pb-2 text-right font-medium">c/IVA</th>
                    <th class="pb-2 text-center font-medium">Pago</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(l, i) in report.lines" :key="i" class="border-b border-border/60 last:border-0 transition-colors hover:bg-muted/60">
                    <td class="py-2 font-mono text-xs text-muted-foreground tabular-nums">{{ l.study_id }}</td>
                    <td class="py-2 font-mono text-xs text-muted-foreground tabular-nums">{{ l.date }}</td>
                    <td class="py-2 text-sm text-foreground">{{ l.patient }}</td>
                    <td class="py-2 text-sm text-foreground">
                      {{ l.service }}
                      <span v-if="l.mark" class="ml-1 text-xs text-rose-600">· {{ l.mark }}</span>
                    </td>
                    <td class="py-2 text-xs text-muted-foreground">{{ l.payer }}</td>
                    <td class="py-2 text-right font-mono text-sm text-muted-foreground tabular-nums">{{ money(l.price_subtotal) }}</td>
                    <td class="py-2 text-right font-mono text-xs text-muted-foreground tabular-nums">{{ money(l.iva) }}</td>
                    <td class="py-2 text-right font-mono text-sm font-medium text-foreground tabular-nums">{{ money(l.price_total) }}</td>
                    <td class="py-2 text-center">
                      <Badge :tone="l.status === 'Pagado' ? 'emerald' : 'amber'">{{ l.status }}</Badge>
                    </td>
                  </tr>
                  <tr v-if="!report.lines?.length">
                    <td colspan="9" class="py-6 text-center text-xs text-muted-foreground">Sin estudios en el periodo</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </CardContent>
        </Card>
      </template>

      <!-- ================= CORTE DE CAJA ================= -->
      <template v-if="tipo === 'corte'">
        <Card class="cr-rise">
          <CardContent class="flex flex-col gap-1 sm:flex-row sm:items-end sm:justify-between">
            <div>
              <div class="text-xs font-medium uppercase tracking-wider text-muted-foreground">Total cobrado en el periodo</div>
              <div class="mt-1 font-mono text-2xl font-semibold text-foreground tabular-nums">{{ money(report.totals?.total) }}</div>
            </div>
            <div class="text-sm text-muted-foreground">{{ report.totals?.count || 0 }} cobros</div>
          </CardContent>
        </Card>

        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
          <Card class="cr-rise">
            <CardHeader><CardTitle>Por cajero</CardTitle></CardHeader>
            <CardContent class="pt-3">
              <table class="w-full">
                <thead>
                  <tr class="border-b border-border text-left text-xs font-medium uppercase tracking-wide text-muted-foreground">
                    <th class="pb-2 font-medium">Cajero</th>
                    <th class="pb-2 text-right font-medium">Cobros</th>
                    <th class="pb-2 text-right font-medium">Total</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(r, i) in report.byCashier" :key="i" class="border-b border-border/60 last:border-0 transition-colors hover:bg-muted/60">
                    <td class="py-2 text-sm font-medium text-foreground">{{ r.cashier }}</td>
                    <td class="py-2 text-right font-mono text-sm text-muted-foreground tabular-nums">{{ r.count }}</td>
                    <td class="py-2 text-right font-mono text-sm font-medium text-foreground tabular-nums">{{ money(r.total) }}</td>
                  </tr>
                  <tr v-if="!report.byCashier?.length">
                    <td colspan="3" class="py-6 text-center text-xs text-muted-foreground">Sin cobros en el periodo</td>
                  </tr>
                </tbody>
              </table>
            </CardContent>
          </Card>

          <Card class="cr-rise">
            <CardHeader><CardTitle>Por forma de pago</CardTitle></CardHeader>
            <CardContent class="pt-3">
              <table class="w-full">
                <thead>
                  <tr class="border-b border-border text-left text-xs font-medium uppercase tracking-wide text-muted-foreground">
                    <th class="pb-2 font-medium">Forma de pago</th>
                    <th class="pb-2 text-right font-medium">Cobros</th>
                    <th class="pb-2 text-right font-medium">Total</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(r, i) in report.byMethod" :key="i" class="border-b border-border/60 last:border-0 transition-colors hover:bg-muted/60">
                    <td class="py-2 text-sm font-medium text-foreground">{{ r.method }}</td>
                    <td class="py-2 text-right font-mono text-sm text-muted-foreground tabular-nums">{{ r.count }}</td>
                    <td class="py-2 text-right font-mono text-sm font-medium text-foreground tabular-nums">{{ money(r.total) }}</td>
                  </tr>
                  <tr v-if="!report.byMethod?.length">
                    <td colspan="3" class="py-6 text-center text-xs text-muted-foreground">Sin cobros en el periodo</td>
                  </tr>
                </tbody>
              </table>
            </CardContent>
          </Card>
        </div>
      </template>
    </div>
  </AppLayout>
</template>
