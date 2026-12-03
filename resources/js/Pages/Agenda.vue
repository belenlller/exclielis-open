<script setup>
import { ref, computed, watch, onMounted } from 'vue';
import { router } from '@inertiajs/vue3';
import {
  CalendarPlus, Plus, ChevronLeft, ChevronRight, CheckCircle2,
  Search, MapPin, CalendarClock, Activity, X, UserPlus, Lock, History,
} from 'lucide-vue-next';
import { useAutosave } from '@/composables/useAutosave';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Card, CardContent } from '@/Components/ui/card';
import { Button } from '@/Components/ui/button';
import { Badge } from '@/Components/ui/badge';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select } from '@/Components/ui/select';
import { Textarea } from '@/Components/ui/textarea';
import { Dialog } from '@/Components/ui/dialog';
import EventCalendar from '@/Components/Calendar/EventCalendar.vue';

// ── Props (ver AgendaController::index) ──────────────────────────────────────
const props = defineProps({
  patients: { type: Array, default: () => [] },
  studyTypes: { type: Array, default: () => [] },
  branches: { type: Array, default: () => [] },
  doctors: { type: Array, default: () => [] },
  payers: { type: Array, default: () => [] }, // dependencias (el precio depende de ésta)
  selectedBranchId: { type: Number, default: null }, // sucursal activa (selector global)
  successMessage: { type: String, default: '' },
});

// ── Estado del calendario ────────────────────────────────────────────────────
const VIEWS = [
  { key: 'timeGridDay', label: 'Día' },
  { key: 'timeGridWeek', label: 'Semana' },
  { key: 'dayGridMonth', label: 'Mes' },
];
const view = ref('timeGridDay');
const viewDate = ref(new Date());
const colorMode = ref('labArea'); // 'labArea' | 'status'
const rawEvents = ref([]);

// Sucursal activa = la del selector GLOBAL del layout (prop del backend).
// null = "Todas las sucursales" (muestra los eventos de todas).
const branchFilter = computed(() => props.selectedBranchId);

// ── Color por área o por estado (paleta sobria) ───────
// Fondo a baja opacidad + borde y texto del tono. Nada de neón.
const LAB_AREA_COLORS = {
  HEM: { bg: 'rgba(13,148,136,0.12)', border: '#0d9488', text: '#0f766e' }, // teal (acento)
  QUI: { bg: 'rgba(99,102,241,0.12)', border: '#6366f1', text: '#4338ca' }, // indigo
  MIC: { bg: 'rgba(100,116,139,0.14)', border: '#64748b', text: '#334155' }, // slate
  INM: { bg: 'rgba(8,145,178,0.12)', border: '#0891b2', text: '#0e7490' },  // cyan
  URO: { bg: 'rgba(217,119,6,0.12)', border: '#d97706', text: '#b45309' },  // amber
};
const STATUS_COLORS = {
  sky:     { bg: 'rgba(14,165,233,0.12)', border: '#0ea5e9', text: '#0369a1' },
  amber:   { bg: 'rgba(245,158,11,0.14)', border: '#f59e0b', text: '#b45309' },
  emerald: { bg: 'rgba(16,185,129,0.12)', border: '#10b981', text: '#047857' },
  rose:    { bg: 'rgba(244,63,94,0.12)',  border: '#f43f5e', text: '#be123c' },
  neutral: { bg: 'rgba(100,116,139,0.12)', border: '#64748b', text: '#334155' },
};

function toneForStatus(status) {
  const s = (status || '').toLowerCase();
  if (s.includes('cancel')) return 'rose';
  if (s.includes('entreg') || s.includes('aprob')) return 'emerald';
  if (s.includes('retraso') || s.includes('espera') || s.includes('para entrega')) return 'amber';
  if (s.includes('proceso') || s.includes('agend') || s.includes('revis') || s.includes('genera')) return 'sky';
  return 'neutral';
}

function colorFor(ev) {
  if (colorMode.value === 'labArea') {
    return LAB_AREA_COLORS[ev.extendedProps?.labAreaCode] ?? STATUS_COLORS.neutral;
  }
  return STATUS_COLORS[toneForStatus(ev.extendedProps?.status)];
}

// ── Eventos derivados (filtrados por la sucursal seleccionada) ────────────────
const calendarEvents = computed(() =>
  rawEvents.value
    .filter((e) => branchFilter.value == null || e.extendedProps?.branchId === branchFilter.value)
    .map((e) => {
      // Bloqueos (Reservado): fondo tenue propio, sin paleta de área/estado.
      if (e.extendedProps?.isBlock) {
        return { ...e, backgroundColor: 'rgba(100,116,139,0.18)', textColor: '#475569' };
      }
      const c = colorFor(e);
      return { ...e, backgroundColor: c.bg, borderColor: c.border, textColor: c.text };
    }),
);

// ── Leyenda según el modo de color ───────────────────────────────────────────
const legend = computed(() => {
  if (colorMode.value === 'labArea') {
    return [
      { key: 'HEM', label: 'HEM · Hematología', color: LAB_AREA_COLORS.HEM.border },
      { key: 'QUI', label: 'QUI · Química Clínica', color: LAB_AREA_COLORS.QUI.border },
      { key: 'MIC', label: 'MIC · Microbiología', color: LAB_AREA_COLORS.MIC.border },
      { key: 'INM', label: 'INM · Inmunología', color: LAB_AREA_COLORS.INM.border },
      { key: 'URO', label: 'URO · Uroanálisis', color: LAB_AREA_COLORS.URO.border },
    ];
  }
  return [
    { key: 'sky', label: 'En proceso / Agendado', color: STATUS_COLORS.sky.border },
    { key: 'amber', label: 'Pendiente / Retraso / Para entrega', color: STATUS_COLORS.amber.border },
    { key: 'emerald', label: 'Entregado / Aprobado', color: STATUS_COLORS.emerald.border },
    { key: 'rose', label: 'Cancelado', color: STATUS_COLORS.rose.border },
  ];
});

// ── Título del periodo (según vista) ─────────────────────────────────────────
const periodTitle = computed(() => {
  const d = viewDate.value;
  if (view.value === 'dayGridMonth') {
    return d.toLocaleDateString('es-MX', { month: 'long', year: 'numeric' });
  }
  if (view.value === 'timeGridWeek') {
    const start = new Date(d);
    start.setDate(d.getDate() - d.getDay()); // semana domingo-sábado (firstDay=0)
    const end = new Date(start);
    end.setDate(start.getDate() + 6);
    const fmt = (x) => x.toLocaleDateString('es-MX', { day: 'numeric', month: 'short' });
    return `${fmt(start)} – ${fmt(end)} ${end.getFullYear()}`;
  }
  return d.toLocaleDateString('es-MX', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
});

// ── Navegación ───────────────────────────────────────────────────────────────
function shift(dir) {
  const d = new Date(viewDate.value);
  if (view.value === 'timeGridWeek') d.setDate(d.getDate() + 7 * dir);
  else if (view.value === 'dayGridMonth') d.setMonth(d.getMonth() + dir);
  else d.setDate(d.getDate() + dir); // día
  viewDate.value = d;
}
function goToday() { viewDate.value = new Date(); }
function setView(key) { view.value = key; }

// ── Contenido de cada bloque (legible: paciente · estudio · hora, sin truncar
//    lo esencial). En mes va en una línea compacta. ───────────────────────────
function esc(s) {
  return String(s ?? '').replace(/[&<>"]/g, (c) => (
    { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]
  ));
}
function eventContent(info) {
  const ep = info.event.extendedProps || {};
  if (ep.isBlock) {
    return { html: `<div class="cr-ev"><span class="cr-ev__study">${esc(info.event.title)}</span></div>` };
  }
  const time = (info.event.start || new Date()).toLocaleTimeString('es-MX', {
    hour: '2-digit', minute: '2-digit', hour12: false,
  });
  const patient = esc(ep.patient || info.event.title);
  const study = esc(ep.study || '');
  const isMonth = (info.view?.type || view.value) === 'dayGridMonth';
  if (isMonth) {
    return { html: `<div class="cr-ev cr-ev--month"><span class="cr-ev__time">${time}</span><span class="cr-ev__patient">${patient}</span></div>` };
  }
  return {
    html: `<div class="cr-ev"><span class="cr-ev__time">${time}</span><span class="cr-ev__patient">${patient}</span><span class="cr-ev__study">${study}</span></div>`,
  };
}

// Opciones passthrough hacia EC (densidad legible + render propio del bloque).
const calendarOptions = computed(() => ({
  // Franjas de 15 min (duración mínima de cita = 15 min).
  slotDuration: '00:15:00',
  slotHeight: 28,
  eventContent,
}));

// ── Carga de eventos por rango visible (lo dispara EC en datesSet) ───────────
function ymd(d) {
  const x = new Date(d);
  return new Date(x.getTime() - x.getTimezoneOffset() * 60000).toISOString().slice(0, 10);
}
function onDatesSet(info) {
  const start = ymd(info.start);
  const end = ymd(info.end);
  fetch(`/agenda/events?start=${start}&end=${end}`)
    .then((res) => res.json())
    .then((data) => { rawEvents.value = data; })
    .catch((e) => console.error('Error cargando eventos de agenda', e));
}

// ── Detalle al hover (popover ligero) ────────────────────────────────────────
const hover = ref(null);
function onEventEnter(info) {
  const ep = info.event.extendedProps || {};
  const je = info.jsEvent;
  hover.value = {
    patient: ep.patient || info.event.title,
    study: ep.study || '',
    branch: ep.branch || '',
    status: ep.status || '',
    labAreaCode: ep.labAreaCode || '',
    time: (info.event.start || new Date()).toLocaleString('es-MX', {
      weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit',
    }),
    x: je ? je.clientX : 0,
    y: je ? je.clientY : 0,
  };
}
function onEventLeave() { hover.value = null; }

// ── Detalle al clic (modal existente) ────────────────────────────────────────
const eventDetailModal = ref(false);
const selectedEvent = ref(null);
function onEventClick(ev) {
  selectedEvent.value = {
    title: ev.title,
    start: ev.start,
    extendedProps: ev.extendedProps || {},
  };
  hover.value = null;
  eventDetailModal.value = true;
}
function formatDateTime(value) {
  if (!value) return '';
  return new Date(value).toLocaleString('es-MX', {
    weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit',
  });
}

// ── Crear cita: inicio/fin, equipo, dependencia, paciente con
//    edad/teléfonos, alta rápida, buscador de estudios con precio,
//    Reservar (bloqueo sin paciente). Autoguardado transversal (useAutosave). ──
const scheduleModal = ref(false);
const successVisible = ref(!!props.successMessage);
const patientSearchQuery = ref('');
const patientAutocompleteList = ref([]);
const selectedPatient = ref(null); // objeto completo (edad, nacimiento, teléfonos)

const scheduleForm = ref({
  patient_id: null,
  branch_id: null,
  payer_id: null,
  study_date: '',
  scheduled_end: '',
  study_type_ids: [],
  doctor_id: null,
  notes: '',
  is_reserve: false,       // true = bloquear horario sin paciente ("Reservar")
  reserve_reason: '',
  selected_studies: [],    // [{id, name, price}] para chips + total (UI)
});

// Autoguardado: borrador server + localStorage; se ofrece restaurar al abrir.
const draft = useAutosave('agenda.cita', scheduleForm);

watch(patientSearchQuery, async (val) => {
  if (val && val.length >= 2) {
    try {
      const response = await fetch(`/patients/autocomplete?q=${encodeURIComponent(val)}`);
      patientAutocompleteList.value = await response.json();
    } catch (e) { console.error(e); }
  } else {
    patientAutocompleteList.value = [...props.patients];
  }
});

function pickPatient(p) {
  scheduleForm.value.patient_id = p.id;
  selectedPatient.value = p;
  patientSearchQuery.value = '';
}

// ── Alta rápida de paciente ────────────────────
const showQuickRegister = ref(false);
const quickSaving = ref(false);
const quickError = ref('');
const quickForm = ref({
  first_name: '', paternal_last_name: '', maternal_last_name: '',
  phone_primary: '', birth_date: '', gender: 'O',
});

function xsrf() {
  const m = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
  return m ? decodeURIComponent(m[1]) : '';
}

async function quickRegister() {
  quickError.value = '';
  quickSaving.value = true;
  try {
    const res = await fetch('/patients/quick', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json', 'Accept': 'application/json',
        'X-XSRF-TOKEN': xsrf(), 'X-Requested-With': 'XMLHttpRequest',
      },
      body: JSON.stringify(quickForm.value),
    });
    if (!res.ok) {
      const err = await res.json().catch(() => ({}));
      quickError.value = err.message || 'No se pudo registrar el paciente.';
      return;
    }
    const patient = await res.json();
    pickPatient(patient);
    showQuickRegister.value = false;
    quickForm.value = { first_name: '', paternal_last_name: '', maternal_last_name: '', phone_primary: '', birth_date: '', gender: 'O' };
  } catch {
    quickError.value = 'Error de red al registrar.';
  } finally {
    quickSaving.value = false;
  }
}

// ── Buscador de estudios con precio (motor Scout/Meili) ──
const studyQuery = ref('');
const studyResults = ref([]);
let studySearchTimer = null;

watch(studyQuery, (val) => {
  clearTimeout(studySearchTimer);
  if (!val || val.length < 2) { studyResults.value = []; return; }
  studySearchTimer = setTimeout(async () => {
    try {
      const payer = scheduleForm.value.payer_id ?? '';
      const res = await fetch(`/agenda/study-types?q=${encodeURIComponent(val)}&payer_id=${payer}`);
      studyResults.value = await res.json();
    } catch { studyResults.value = []; }
  }, 250);
});

// Si cambia la dependencia, los precios mostrados ya no aplican: relanzar búsqueda.
watch(() => scheduleForm.value.payer_id, () => {
  if (studyQuery.value.length >= 2) {
    const q = studyQuery.value;
    studyQuery.value = '';
    studyQuery.value = q;
  }
});

function addStudy(st) {
  if (!scheduleForm.value.study_type_ids.includes(st.id)) {
    scheduleForm.value.study_type_ids.push(st.id);
    scheduleForm.value.selected_studies.push(st);
  }
  studyQuery.value = '';
  studyResults.value = [];
}

function removeStudy(id) {
  scheduleForm.value.study_type_ids = scheduleForm.value.study_type_ids.filter((x) => x !== id);
  scheduleForm.value.selected_studies = scheduleForm.value.selected_studies.filter((x) => x.id !== id);
}

const estimatedTotal = computed(() =>
  scheduleForm.value.selected_studies.reduce((sum, s) => sum + (Number(s.price) || 0), 0),
);

// ── Apertura del modal ───────────────────────────────────────────────────────
function toLocalInput(date) {
  return new Date(date.getTime() - date.getTimezoneOffset() * 60000).toISOString().substring(0, 16);
}

function resetScheduleForm(startDate = new Date()) {
  const end = new Date(startDate.getTime() + 30 * 60000); // fin default +30 min
  scheduleForm.value = {
    patient_id: null,
    branch_id: branchFilter.value ?? props.branches[0]?.id ?? null,
    payer_id: props.payers[0]?.id ?? null,
    study_date: toLocalInput(startDate),
    scheduled_end: toLocalInput(end),
    study_type_ids: [],
    doctor_id: null,
    notes: '',
    is_reserve: false,
    reserve_reason: '',
    selected_studies: [],
  };
  selectedPatient.value = null;
  patientSearchQuery.value = '';
  studyQuery.value = '';
}

async function openModalWithDraftCheck() {
  scheduleModal.value = true;
  await draft.check();   // ofrece restaurar si hay borrador (banner en el modal)
  draft.start();         // empieza a vigilar/autoguardar
}

function openScheduleModal() {
  resetScheduleForm();
  openModalWithDraftCheck();
}

// Click en slot vacío del calendario → cita prellenada (fecha/hora). Punto 4 del PDF.
function onDateClick(info) {
  resetScheduleForm(info.date);
  openModalWithDraftCheck();
}

// Duración mínima 15 min (validación amable en cliente; el server la repite).
const durationError = computed(() => {
  const { study_date, scheduled_end } = scheduleForm.value;
  if (!study_date || !scheduled_end) return '';
  const diff = (new Date(scheduled_end) - new Date(study_date)) / 60000;
  if (diff < 15) return 'La duración mínima de una cita es de 15 minutos.';
  return '';
});

function saveAppointment() {
  if (durationError.value) return;

  if (scheduleForm.value.is_reserve) {
    // Reservar = bloqueo sin paciente; aplica a toda la sucursal.
    router.post('/agenda/blocks', {
      branch_id: scheduleForm.value.branch_id,
      starts_at: scheduleForm.value.study_date,
      ends_at: scheduleForm.value.scheduled_end,
      reason: scheduleForm.value.reserve_reason || null,
    }, {
      onSuccess: () => {
        draft.clear();
        scheduleModal.value = false;
        onDatesSet({ start: viewDate.value, end: viewDate.value });
      },
    });
    return;
  }

  router.post('/agenda/appointments', scheduleForm.value, {
    onSuccess: () => {
      draft.clear();
      scheduleModal.value = false;
      onDatesSet({ start: viewDate.value, end: viewDate.value });
    },
  });
}

onMounted(() => {
  scheduleForm.value.branch_id = branchFilter.value ?? props.branches[0]?.id ?? null;
  patientAutocompleteList.value = [...props.patients];
});
</script>

<template>
  <AppLayout>
    <div class="mx-auto max-w-[1500px] space-y-6">
      <!-- Aviso de éxito -->
      <div
        v-if="successVisible && successMessage"
        class="cr-rise flex items-center justify-between gap-3 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700"
      >
        <span class="flex items-center gap-2">
          <CheckCircle2 class="h-4 w-4 shrink-0" />
          {{ successMessage }}
        </span>
        <button
          type="button"
          class="rounded-md p-1 text-emerald-600 transition-colors hover:bg-emerald-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-400"
          @click="successVisible = false"
        >
          <X class="h-4 w-4" />
        </button>
      </div>

      <div class="grid grid-cols-1 gap-6 lg:grid-cols-5">
        <!-- Panel lateral: programación + leyenda -->
        <Card class="cr-rise lg:col-span-1">
          <CardContent class="space-y-5">
            <div>
              <h2 class="flex items-center gap-2 text-sm font-semibold text-foreground">
                <CalendarPlus class="h-[18px] w-[18px] text-primary" />
                Programación
              </h2>
              <p class="mt-2 text-xs text-muted-foreground">
                Elija la vista y la sucursal arriba, o registre una cita con el botón rápido.
              </p>
            </div>

            <Button variant="primary" class="w-full" @click="openScheduleModal">
              <Plus class="h-4 w-4" />
              Agendar Cita Rápida
            </Button>

            <div class="h-px bg-border"></div>

            <!-- Modo de color -->
            <div>
              <h3 class="mb-2 text-xs font-medium uppercase tracking-wider text-muted-foreground">
                Color por
              </h3>
              <div class="inline-flex rounded-md border border-border p-0.5">
                <button
                  type="button"
                  :class="[
                    'rounded px-2.5 py-1 text-xs font-medium transition-colors',
                    colorMode === 'labArea' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:text-foreground',
                  ]"
                  @click="colorMode = 'labArea'"
                >
                  Área
                </button>
                <button
                  type="button"
                  :class="[
                    'rounded px-2.5 py-1 text-xs font-medium transition-colors',
                    colorMode === 'status' ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:text-foreground',
                  ]"
                  @click="colorMode = 'status'"
                >
                  Estado
                </button>
              </div>
            </div>

            <!-- Leyenda -->
            <div>
              <h3 class="mb-3 text-xs font-medium uppercase tracking-wider text-muted-foreground">
                {{ colorMode === 'labArea' ? 'Áreas del laboratorio' : 'Estatus de Franjas' }}
              </h3>
              <ul class="space-y-2">
                <li
                  v-for="item in legend"
                  :key="item.key"
                  class="flex items-center gap-2.5 text-xs text-foreground"
                >
                  <span class="h-2.5 w-2.5 shrink-0 rounded-full" :style="{ backgroundColor: item.color }"></span>
                  {{ item.label }}
                </li>
              </ul>
            </div>
          </CardContent>
        </Card>

        <!-- Calendario -->
        <Card class="cr-rise lg:col-span-4">
          <CardContent class="space-y-4">
            <!-- Toolbar: selector de vista (arriba-izquierda) + navegación + sucursal -->
            <div class="flex flex-wrap items-center justify-between gap-3">
              <div class="flex flex-wrap items-center gap-3">
                <!-- Selector de vista -->
                <div class="inline-flex rounded-md border border-border p-0.5">
                  <button
                    v-for="v in VIEWS"
                    :key="v.key"
                    type="button"
                    :class="[
                      'rounded px-3 py-1.5 text-xs font-medium transition-colors',
                      view === v.key ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:text-foreground',
                    ]"
                    @click="setView(v.key)"
                  >
                    {{ v.label }}
                  </button>
                </div>

                <!-- Navegación -->
                <div class="flex items-center gap-1">
                  <Button variant="secondary" size="icon" aria-label="Anterior" @click="shift(-1)">
                    <ChevronLeft class="h-[18px] w-[18px]" />
                  </Button>
                  <Button variant="secondary" size="icon" aria-label="Siguiente" @click="shift(1)">
                    <ChevronRight class="h-[18px] w-[18px]" />
                  </Button>
                  <Button variant="secondary" size="sm" @click="goToday">Hoy</Button>
                </div>

                <h2 class="text-base font-semibold capitalize text-foreground">{{ periodTitle }}</h2>
              </div>
            </div>

            <!-- Render del calendario -->
            <div class="cr-agenda h-[calc(100vh-13rem)] min-h-[640px] overflow-hidden rounded-lg border border-border">
              <EventCalendar
                :view="view"
                :date="viewDate"
                :events="calendarEvents"
                :options="calendarOptions"
                @dates-set="onDatesSet"
                @event-click="onEventClick"
                @event-mouse-enter="onEventEnter"
                @event-mouse-leave="onEventLeave"
                @date-click="onDateClick"
              />
            </div>
          </CardContent>
        </Card>
      </div>
    </div>

    <!-- Popover de detalle al hover -->
    <Teleport to="body">
      <div
        v-if="hover"
        class="pointer-events-none fixed z-50 w-64 rounded-lg border border-border bg-popover p-3 text-popover-foreground shadow-[0_8px_24px_rgba(15,23,42,0.12)]"
        :style="{ left: Math.min(hover.x + 14, 99999) + 'px', top: (hover.y + 14) + 'px' }"
      >
        <p class="text-sm font-semibold text-foreground">{{ hover.patient }}</p>
        <p class="mt-0.5 text-xs text-muted-foreground">{{ hover.study }}</p>
        <div class="mt-2 space-y-1 text-xs">
          <p class="flex items-center gap-1.5 font-mono tabular-nums text-foreground">
            <CalendarClock class="h-3.5 w-3.5 text-muted-foreground" /> {{ hover.time }}
          </p>
          <p class="flex items-center gap-1.5 text-foreground">
            <MapPin class="h-3.5 w-3.5 text-muted-foreground" /> {{ hover.branch }}
          </p>
          <p class="flex items-center gap-1.5 text-foreground">
            <Activity class="h-3.5 w-3.5 text-muted-foreground" /> {{ hover.status }}
            <span v-if="hover.labAreaCode" class="text-muted-foreground">· {{ hover.labAreaCode }}</span>
          </p>
        </div>
      </div>
    </Teleport>

    <!-- ── DIÁLOGO: AGENDAR NUEVA CITA ─────────────────────────────────────── -->
    <Dialog v-model:open="scheduleModal" variant="modal" title="Agendar Nueva Cita" content-class="max-w-xl">
      <template #default="{ close }">
        <div class="flex max-h-[92vh] flex-col">
          <div class="shrink-0 border-b border-border px-6 py-4">
            <h2 class="flex items-center gap-2 text-base font-semibold text-foreground">
              <CalendarPlus class="h-[18px] w-[18px] text-primary" />
              Agendar Nueva Cita
            </h2>
          </div>

          <div class="flex-1 space-y-4 overflow-y-auto px-6 py-5">
            <!-- Borrador recuperable (autoguardado) -->
            <div
              v-if="draft.restoreAvailable.value"
              class="flex items-center justify-between gap-2 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-700"
            >
              <span class="flex items-center gap-1.5"><History class="h-3.5 w-3.5" /> Hay una captura sin terminar.</span>
              <span class="flex gap-2">
                <button type="button" class="font-medium underline" @click="draft.restore()">Recuperar</button>
                <button type="button" class="text-amber-600/80" @click="draft.discard()">Descartar</button>
              </span>
            </div>

            <!-- Reservar (bloqueo sin paciente) -->
            <label class="flex items-center gap-2.5 text-sm text-foreground">
              <input v-model="scheduleForm.is_reserve" type="checkbox" class="cr-check" />
              <Lock class="h-4 w-4 text-muted-foreground" />
              Reservar horario (sin paciente): mantenimiento, ausencia, bloqueo
            </label>

            <!-- Paciente (solo citas) -->
            <div v-if="!scheduleForm.is_reserve" class="space-y-1.5">
              <div class="flex items-center justify-between">
                <Label>Paciente</Label>
                <button
                  type="button"
                  class="flex items-center gap-1 text-xs font-medium text-primary hover:underline"
                  @click="showQuickRegister = !showQuickRegister"
                >
                  <UserPlus class="h-3.5 w-3.5" /> Registrar nuevo
                </button>
              </div>

              <!-- Alta rápida -->
              <div v-if="showQuickRegister" class="space-y-2 rounded-md border border-border bg-muted/40 p-3">
                <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
                  <Input v-model="quickForm.first_name" placeholder="Nombre *" />
                  <Input v-model="quickForm.paternal_last_name" placeholder="Apellido paterno *" />
                  <Input v-model="quickForm.maternal_last_name" placeholder="Apellido materno" />
                </div>
                <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
                  <Input v-model="quickForm.phone_primary" placeholder="Teléfono *" />
                  <Input v-model="quickForm.birth_date" type="date" />
                  <Select v-model="quickForm.gender">
                    <option value="O">Género…</option>
                    <option value="F">Femenino</option>
                    <option value="M">Masculino</option>
                  </Select>
                </div>
                <p v-if="quickError" class="text-xs text-rose-600">{{ quickError }}</p>
                <div class="flex justify-end">
                  <Button variant="primary" size="sm" :disabled="quickSaving" @click="quickRegister">
                    <UserPlus class="h-3.5 w-3.5" />
                    {{ quickSaving ? 'Registrando…' : 'Registrar paciente' }}
                  </Button>
                </div>
              </div>

              <div class="relative">
                <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-[var(--text-subtle)]" />
                <Input v-model="patientSearchQuery" class="pl-9" placeholder="Escriba nombre o teléfono para buscar..." />
              </div>

              <!-- Datos del paciente seleccionado (edad · nacimiento · teléfonos) -->
              <div
                v-if="selectedPatient"
                class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-md border border-teal-100 bg-teal-50/60 px-3 py-2 text-xs text-teal-800"
              >
                <span class="text-sm font-semibold">{{ selectedPatient.full_name ?? selectedPatient.fullName ?? selectedPatient.label }}</span>
                <span v-if="selectedPatient.age != null">{{ selectedPatient.age }} años</span>
                <span v-if="selectedPatient.birth_date" class="font-mono tabular-nums">{{ selectedPatient.birth_date }}</span>
                <span v-if="selectedPatient.phone_primary" class="font-mono tabular-nums">{{ selectedPatient.phone_primary }}</span>
                <span v-if="selectedPatient.studies_count != null">{{ selectedPatient.studies_count }} estudios previos</span>
              </div>

              <div v-if="patientSearchQuery.length >= 2" class="max-h-44 overflow-y-auto rounded-md border border-border">
                <button
                  v-for="p in patientAutocompleteList"
                  :key="p.id"
                  type="button"
                  class="block w-full px-3 py-2 text-left text-sm text-foreground transition-colors hover:bg-muted focus-visible:bg-muted focus-visible:outline-none"
                  :class="scheduleForm.patient_id === p.id ? 'bg-teal-50 text-teal-700' : ''"
                  @click="pickPatient(p)"
                >
                  {{ p.label ?? p.fullName }}
                </button>
                <p v-if="!patientAutocompleteList.length" class="px-3 py-2 text-xs text-muted-foreground">
                  Sin coincidencias.
                </p>
              </div>
              <p v-else-if="!selectedPatient" class="text-xs text-muted-foreground">Escriba al menos 2 caracteres para buscar.</p>
            </div>

            <!-- Sucursal · Dependencia -->
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <div class="space-y-1.5">
                <Label>Sucursal</Label>
                <Select v-model="scheduleForm.branch_id">
                  <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.name }}</option>
                </Select>
              </div>
              <div v-if="!scheduleForm.is_reserve" class="space-y-1.5">
                <Label>Dependencia / Convenio</Label>
                <Select v-model="scheduleForm.payer_id">
                  <option v-for="py in payers" :key="py.id" :value="py.id">{{ py.name }}</option>
                </Select>
              </div>
            </div>

            <!-- Inicio · Fin (mínimo 15 min) -->
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <div class="space-y-1.5">
                <Label>Inicio</Label>
                <Input v-model="scheduleForm.study_date" type="datetime-local" />
              </div>
              <div class="space-y-1.5">
                <Label>Fin</Label>
                <Input v-model="scheduleForm.scheduled_end" type="datetime-local" />
              </div>
            </div>
            <p v-if="durationError" class="text-xs text-rose-600">{{ durationError }}</p>

            <!-- Motivo de la reserva -->
            <div v-if="scheduleForm.is_reserve" class="space-y-1.5">
              <Label>Motivo de la reserva</Label>
              <Input v-model="scheduleForm.reserve_reason" placeholder="ej. Mantenimiento del TAC" />
            </div>

            <!-- Estudios: buscador con precio (escribir → filtrar) -->
            <div v-if="!scheduleForm.is_reserve" class="space-y-1.5">
              <Label>Estudios / Servicios Requeridos</Label>
              <div class="relative">
                <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-[var(--text-subtle)]" />
                <Input v-model="studyQuery" class="pl-9" placeholder="Escriba para buscar estudios (ej. biometría hemática)..." />
              </div>
              <div v-if="studyResults.length" class="max-h-44 overflow-y-auto rounded-md border border-border">
                <button
                  v-for="st in studyResults"
                  :key="st.id"
                  type="button"
                  class="flex w-full items-center justify-between gap-2 px-3 py-2 text-left text-sm text-foreground transition-colors hover:bg-muted focus-visible:bg-muted focus-visible:outline-none"
                  @click="addStudy(st)"
                >
                  <span>{{ st.name }} <span class="text-xs text-muted-foreground">{{ st.labAreaCode }}</span></span>
                  <span class="font-mono text-xs tabular-nums text-muted-foreground">
                    {{ st.price != null ? '$ ' + Number(st.price).toLocaleString('es-MX', { minimumFractionDigits: 2 }) : 's/precio' }}
                  </span>
                </button>
              </div>
              <p v-else-if="studyQuery.length >= 2" class="text-xs text-muted-foreground">Sin coincidencias.</p>

              <!-- Seleccionados + total estimado -->
              <div v-if="scheduleForm.selected_studies.length" class="space-y-1.5 pt-1">
                <div
                  v-for="st in scheduleForm.selected_studies"
                  :key="st.id"
                  class="flex items-center justify-between gap-2 rounded-md border border-teal-100 bg-teal-50/60 px-3 py-1.5 text-sm text-teal-800"
                >
                  <span>{{ st.name }}</span>
                  <span class="flex items-center gap-2">
                    <span class="font-mono text-xs tabular-nums">
                      {{ st.price != null ? '$ ' + Number(st.price).toLocaleString('es-MX', { minimumFractionDigits: 2 }) : '—' }}
                    </span>
                    <button type="button" class="rounded p-0.5 text-teal-600 hover:bg-teal-100" @click="removeStudy(st.id)">
                      <X class="h-3.5 w-3.5" />
                    </button>
                  </span>
                </div>
                <p class="text-right text-xs text-muted-foreground">
                  Subtotal estimado (s/IVA):
                  <span class="font-mono font-semibold tabular-nums text-foreground">
                    $ {{ estimatedTotal.toLocaleString('es-MX', { minimumFractionDigits: 2 }) }}
                  </span>
                </p>
              </div>
            </div>

            <div v-if="!scheduleForm.is_reserve" class="space-y-1.5">
              <Label>Médico Tratante / Enviado por</Label>
              <Select v-model="scheduleForm.doctor_id">
                <option :value="null">— Sin asignar —</option>
                <option v-for="d in doctors" :key="d.id" :value="d.id">{{ d.name }}</option>
              </Select>
            </div>

            <div v-if="!scheduleForm.is_reserve" class="space-y-1.5">
              <Label>Notas / Indicaciones Preparatorias</Label>
              <Textarea v-model="scheduleForm.notes" rows="3" />
            </div>
          </div>

          <div class="flex shrink-0 items-center justify-between gap-2 border-t border-border px-6 py-4">
            <span v-if="draft.lastSavedAt.value" class="text-[11px] text-muted-foreground">
              Borrador guardado {{ draft.lastSavedAt.value.toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit' }) }}
            </span>
            <span v-else></span>
            <span class="flex gap-2">
              <Button variant="secondary" @click="close">Cancelar</Button>
              <Button variant="primary" :disabled="!!durationError" @click="saveAppointment">
                <component :is="scheduleForm.is_reserve ? Lock : CalendarPlus" class="h-4 w-4" />
                {{ scheduleForm.is_reserve ? 'Reservar Horario' : 'Agendar Cita' }}
              </Button>
            </span>
          </div>
        </div>
      </template>
    </Dialog>

    <!-- ── DIÁLOGO: DETALLES DE CITA ───────────────────────────────────────── -->
    <Dialog v-model:open="eventDetailModal" variant="modal" title="Detalles de Cita" content-class="max-w-md">
      <template #default="{ close }">
        <div v-if="selectedEvent" class="flex flex-col">
          <div class="shrink-0 border-b border-border px-6 py-4">
            <h2 class="text-base font-semibold text-foreground">Detalles de Cita</h2>
          </div>

          <div class="space-y-4 px-6 py-5">
            <div>
              <span class="text-xs font-medium uppercase tracking-wider text-muted-foreground">Paciente</span>
              <p class="mt-0.5 text-sm font-semibold text-foreground">
                {{ selectedEvent.extendedProps.patient ?? selectedEvent.title }}
              </p>
            </div>

            <div>
              <span class="text-xs font-medium uppercase tracking-wider text-muted-foreground">Estudios</span>
              <div class="mt-1">
                <Badge tone="teal">{{ selectedEvent.extendedProps.study }}</Badge>
              </div>
            </div>

            <div class="grid grid-cols-2 gap-4">
              <div>
                <span class="flex items-center gap-1 text-xs font-medium uppercase tracking-wider text-muted-foreground">
                  <CalendarClock class="h-3.5 w-3.5" /> Fecha / Hora
                </span>
                <p class="mt-0.5 font-mono text-sm font-medium tabular-nums text-foreground">
                  {{ formatDateTime(selectedEvent.start) }}
                </p>
              </div>
              <div>
                <span class="flex items-center gap-1 text-xs font-medium uppercase tracking-wider text-muted-foreground">
                  <MapPin class="h-3.5 w-3.5" /> Sucursal
                </span>
                <p class="mt-0.5 text-sm font-medium text-foreground">
                  {{ selectedEvent.extendedProps.branch }}
                </p>
              </div>
            </div>

            <div class="border-t border-border pt-4">
              <span class="flex items-center gap-1 text-xs font-medium uppercase tracking-wider text-muted-foreground">
                <Activity class="h-3.5 w-3.5" /> Estado Clínico
              </span>
              <div class="mt-1.5">
                <Badge :tone="toneForStatus(selectedEvent.extendedProps.status)">
                  {{ selectedEvent.extendedProps.status }}
                </Badge>
              </div>
            </div>
          </div>

          <div class="flex shrink-0 items-center justify-end gap-2 border-t border-border px-6 py-4">
            <Button variant="secondary" @click="close">Cerrar</Button>
          </div>
        </div>
      </template>
    </Dialog>
  </AppLayout>
</template>

<style scoped>
/* Checkbox sobrio con acento teal, igual que en Pacientes. */
.cr-check {
  height: 1rem;
  width: 1rem;
  border-radius: 4px;
  accent-color: var(--primary);
  cursor: pointer;
}
</style>

<style>
/* ── Tematización de @event-calendar a los tokens del sistema de diseño ──────────
   Mapeo de variables --ec-* a slate/teal, Geist, bordes finos y densidad.
   Global (no scoped) porque EC monta su propio DOM fuera del scope del SFC.
   Acotado a .cr-agenda para no afectar otros calendarios. */
.cr-agenda .ec {
  --ec-bg-color: var(--card);
  --ec-border-color: var(--border);
  --ec-text-color: var(--foreground);
  --ec-day-bg-color: var(--card);
  --ec-today-bg-color: color-mix(in srgb, var(--primary) 6%, var(--card));
  --ec-highlight-color: color-mix(in srgb, var(--primary) 12%, transparent);
  --ec-now-indicator-color: var(--primary);
  --ec-popup-bg-color: var(--popover);
  font-family: var(--font-sans);
  font-size: 0.8125rem; /* 13px, densidad clínica */
  color: var(--foreground);
  background: var(--card);
}
/* Cabeceras de día: estilo de tabla del sistema de diseño. */
.cr-agenda .ec-header,
.cr-agenda .ec-col-head {
  color: var(--muted-foreground);
  font-weight: 500;
  text-transform: capitalize;
}
/* Horas del eje en Geist Mono con cifras tabulares. */
.cr-agenda .ec-time,
.cr-agenda .ec-sidebar,
.cr-agenda .ec-days .ec-day-head {
  font-family: var(--font-mono);
  font-variant-numeric: tabular-nums;
}
/* Bloques de evento: radio contenido, borde fino izquierdo de acento, legibles. */
.cr-agenda .ec-event {
  border: 1px solid var(--ec-event-border-color, transparent);
  border-left-width: 3px;
  border-radius: 6px;
  padding: 2px 6px;
  box-shadow: none;
}
.cr-agenda .cr-ev {
  display: flex;
  flex-direction: column;
  line-height: 1.25;
  overflow: hidden;
}
.cr-agenda .cr-ev--month {
  flex-direction: row;
  align-items: center;
  gap: 4px;
}
.cr-agenda .cr-ev__time {
  font-family: var(--font-mono);
  font-variant-numeric: tabular-nums;
  font-size: 0.6875rem; /* 11px */
  font-weight: 600;
  opacity: 0.9;
}
.cr-agenda .cr-ev__patient {
  font-weight: 600;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.cr-agenda .cr-ev__study {
  font-size: 0.6875rem;
  opacity: 0.78;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
/* Respetar reducción de movimiento. */
@media (prefers-reduced-motion: reduce) {
  .cr-agenda .ec * { transition: none !important; }
}
</style>
