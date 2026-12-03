<template>
  <AppLayout>
    <!-- Mensajes de éxito / error (flash de sesión: envío de correo, aprobaciones, etc.) -->
    <div
      v-if="successMessage"
      class="mb-4 flex items-start gap-2 rounded-md border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700"
      role="status"
    >
      <CheckCircle2 class="mt-0.5 h-4 w-4 shrink-0" />
      <span>{{ successMessage }}</span>
    </div>
    <div
      v-if="errorMessage"
      class="mb-4 flex items-start gap-2 rounded-md border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700"
      role="alert"
    >
      <AlertTriangle class="mt-0.5 h-4 w-4 shrink-0" />
      <span>{{ errorMessage }}</span>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
      <!-- Columna izquierda: Bandeja de estudios (lista densa seleccionable) -->
      <Card class="lg:col-span-4">
        <CardHeader class="border-b border-border pb-4">
          <CardTitle class="flex items-center gap-2 text-base">
            <FolderOpen class="h-[18px] w-[18px] text-primary" />
            Bandeja de Estudios
          </CardTitle>
        </CardHeader>

        <CardContent class="space-y-4">
          <!-- Filtros -->
          <form @submit.prevent="applyFilters" class="space-y-3">
            <div class="relative">
              <Search class="pointer-events-none absolute left-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-[var(--text-subtle)]" />
              <Input
                v-model="filterForm.search"
                placeholder="Buscar por paciente..."
                class="pl-8"
              />
            </div>
            <div class="grid grid-cols-2 gap-3">
              <div class="space-y-1">
                <label class="text-xs font-medium text-muted-foreground">Desde</label>
                <Input v-model="filterForm.start_date" type="date" />
              </div>
              <div class="space-y-1">
                <label class="text-xs font-medium text-muted-foreground">Hasta</label>
                <Input v-model="filterForm.end_date" type="date" />
              </div>
            </div>
            <div class="grid grid-cols-2 gap-3">
              <div class="space-y-1">
                <label class="text-xs font-medium text-muted-foreground">Médico que interpreta</label>
                <Select v-model="filterForm.medico_id">
                  <option :value="null">Todos</option>
                  <option v-for="r in radiologists" :key="r.id" :value="r.id">{{ r.name }}</option>
                </Select>
              </div>
              <div class="space-y-1">
                <label class="text-xs font-medium text-muted-foreground">Estado</label>
                <Select v-model="filterForm.status">
                  <option :value="null">Todos</option>
                  <option v-for="s in statuses" :key="s.value" :value="s.value">{{ s.label }}</option>
                </Select>
              </div>
            </div>
            <div class="flex gap-2">
              <Button type="submit" size="default" class="flex-1">
                <Search class="h-4 w-4" />
                Buscar Estudios
              </Button>
              <Button type="button" variant="secondary" title="Limpiar fechas (buscar en todo el histórico)" @click="clearDates">
                <FilterX class="h-4 w-4" />
              </Button>
            </div>
          </form>

          <div class="h-px bg-border"></div>

          <!-- Lista de estudios -->
          <div v-if="studies.length > 0" class="max-h-[480px] space-y-1.5 overflow-y-auto pr-1">
            <button
              v-for="std in studies"
              :key="std.id"
              type="button"
              @click="selectStudy(std)"
              :class="cn(
                'w-full rounded-md border px-3 py-2.5 text-left transition-colors duration-150 ease-out',
                'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-1',
                selectedStudy?.id === std.id
                  ? 'border-primary bg-teal-50/60'
                  : 'border-border bg-card hover:bg-muted',
              )"
            >
              <div class="mb-1 flex items-center justify-between gap-2">
                <span class="truncate text-sm font-medium text-foreground">
                  {{ std.patient?.paternal_last_name }}, {{ std.patient?.first_name }}
                </span>
                <Badge :tone="statusTone(std.status)" class="shrink-0">
                  {{ statusLabel(std.status) }}
                </Badge>
              </div>
              <div class="truncate text-xs text-muted-foreground">
                {{ std.studyTypes?.[0]?.name || 'Estudio Clínico' }}
              </div>
              <div class="mt-1 flex items-center justify-between text-xs text-[var(--text-subtle)]">
                <span class="font-mono tabular-nums">Folio #{{ std.id }}</span>
                <span class="font-mono tabular-nums">{{ formatDate(std.study_date) }}</span>
              </div>
            </button>
          </div>
          <div v-else class="py-12 text-center text-sm text-[var(--text-subtle)]">
            No se encontraron estudios en este rango.
          </div>
        </CardContent>
      </Card>

      <!-- Columna derecha: Panel de interpretación -->
      <Card v-if="selectedStudy" class="lg:col-span-8">
        <CardContent class="space-y-6">
          <!-- Cabecera del paciente/estudio activo -->
          <div class="flex items-start justify-between gap-4">
            <div class="min-w-0">
              <h1 class="truncate text-xl font-semibold text-foreground">
                {{ selectedStudy.patient?.paternal_last_name }} {{ selectedStudy.patient?.maternal_last_name }}, {{ selectedStudy.patient?.first_name }}
              </h1>
              <p class="mt-1 text-sm text-muted-foreground">
                {{ selectedStudy.studyTypes?.[0]?.name }}
                <span class="text-[var(--text-subtle)]">•</span>
                <span class="font-mono tabular-nums">Folio #{{ selectedStudy.id }}</span>
              </p>
            </div>
            <div class="shrink-0 text-right">
              <Badge tone="teal">{{ selectedStudy.branch?.name }}</Badge>
              <p class="mt-2 text-xs text-[var(--text-subtle)]">
                Registrado: <span class="font-mono tabular-nums">{{ formatDate(selectedStudy.study_date) }}</span>
              </p>
            </div>
          </div>

          <!-- Pestañas: Interpretación / Insumos consumidos / Datos de solicitud -->
          <Tabs v-model="activeTab">
            <TabsList>
              <TabsTrigger value="interpretacion">
                <FileEdit class="h-4 w-4" />
                Interpretación
              </TabsTrigger>
              <TabsTrigger value="materiales">
                <Stethoscope class="h-4 w-4" />
                Insumos Consumidos
              </TabsTrigger>
              <TabsTrigger value="solicitud">
                <ClipboardList class="h-4 w-4" />
                Datos de Solicitud
              </TabsTrigger>
              <TabsTrigger value="consentimientos">
                <FileSignature class="h-4 w-4" />
                Consentimientos
              </TabsTrigger>
            </TabsList>

            <!-- Pestaña: Interpretación -->
            <TabsContent value="interpretacion">
              <form @submit.prevent="saveDraft" class="space-y-4">
                <!-- Borrador recuperable (autoguardado): el médico no pierde texto -->
                <div
                  v-if="editorDraft.restoreAvailable.value"
                  class="flex items-center justify-between gap-2 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-700"
                >
                  <span class="flex items-center gap-1.5">
                    <History class="h-3.5 w-3.5" /> Hay una interpretación sin guardar de una sesión anterior.
                  </span>
                  <span class="flex gap-2">
                    <button type="button" class="font-medium underline" @click="editorDraft.restore()">Recuperar</button>
                    <button type="button" class="text-amber-600/80" @click="editorDraft.discard()">Descartar</button>
                  </span>
                </div>

                <div class="space-y-1.5">
                  <div class="flex items-center justify-between">
                    <label class="text-sm font-medium text-muted-foreground">
                      Escriba los resultados de la interpretación aquí
                    </label>
                    <span v-if="editorDraft.lastSavedAt.value" class="text-[11px] text-muted-foreground">
                      Autoguardado {{ editorDraft.lastSavedAt.value.toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit' }) }}
                    </span>
                  </div>
                  <Textarea
                    v-model="editorForm.text"
                    rows="16"
                    required
                    placeholder="HALLAZGOS CLÍNICOS:&#10;&#10;CONCLUSIONES:&#10;&#10;IMPRESIÓN DIAGNÓSTICA:"
                    class="min-h-[360px] font-mono text-sm leading-relaxed"
                  />
                </div>

                <!-- Acciones -->
                <div class="flex flex-wrap gap-3">
                  <Button type="submit" :disabled="editorSaving">
                    <Save class="h-4 w-4" />
                    {{ editorSaving ? 'Guardando…' : 'Guardar Borrador' }}
                  </Button>

                  <!-- Captura de resultados de analito. Se muestra según el mismo gate
                       'capturar-resultado' que protege la ruta en el backend (fuente única): si
                       el responsable del producto ajusta los roles del gate, este botón lo sigue automáticamente. -->
                  <Button
                    v-if="$page.props.auth?.can?.capturar_resultado"
                    type="button"
                    variant="secondary"
                    title="Capturar los valores medidos de los analitos de este estudio"
                    @click="goToCapture"
                  >
                    <FlaskConical class="h-4 w-4" />
                    Capturar resultados
                  </Button>

                  <Button
                    v-if="selectedStudyInterpretation"
                    type="button"
                    variant="secondary"
                    @click="approveInterpretation"
                  >
                    <CheckCircle2 class="h-4 w-4 text-[var(--success)]" />
                    Aprobar Reporte
                  </Button>

                  <Button
                    v-if="selectedStudyInterpretation?.id"
                    type="button"
                    variant="secondary"
                    @click="viewPdf"
                  >
                    <FileText class="h-4 w-4" />
                    Ver PDF de Reporte
                  </Button>

                  <!-- Entrega de resultados al paciente (solo reportes aprobados) -->
                  <Button
                    v-if="isApproved"
                    type="button"
                    variant="secondary"
                    :disabled="emailSending || !selectedStudy.patient?.email"
                    :title="selectedStudy.patient?.email
                      ? `Enviar el PDF del reporte a ${selectedStudy.patient.email}`
                      : 'El paciente no tiene correo electrónico registrado'"
                    @click="sendEmail"
                  >
                    <Mail class="h-4 w-4" />
                    {{ emailSending ? 'Enviando…' : 'Enviar por correo' }}
                  </Button>

                  <Button
                    v-if="isApproved"
                    type="button"
                    variant="secondary"
                    :disabled="whatsappSending"
                    title="Compartir enlace tokenizado de resultados por WhatsApp"
                    @click="shareWhatsApp"
                  >
                    <MessageCircle class="h-4 w-4" />
                    Compartir WhatsApp
                  </Button>
                </div>
              </form>
            </TabsContent>

            <!-- Pestaña: Insumos consumidos -->
            <TabsContent value="materiales">
              <h3 class="mb-4 text-sm font-semibold text-foreground">Insumos y Consumibles Utilizados</h3>

              <div class="mb-6 grid grid-cols-1 gap-3 sm:grid-cols-12">
                <div class="space-y-1.5 sm:col-span-6">
                  <label class="text-xs font-medium text-muted-foreground">Insumo / Material</label>
                  <Select v-model="materialForm.material_id">
                    <option value="">Seleccione un insumo</option>
                    <option v-for="mat in materials" :key="mat.id" :value="mat.id">
                      {{ mat.name }}
                    </option>
                  </Select>
                </div>
                <div class="space-y-1.5 sm:col-span-3">
                  <label class="text-xs font-medium text-muted-foreground">Cantidad</label>
                  <Input v-model.number="materialForm.quantity" type="number" class="font-mono tabular-nums" />
                </div>
                <div class="flex items-end sm:col-span-3">
                  <Button type="button" variant="secondary" class="w-full" @click="addMaterial">
                    <Plus class="h-4 w-4" />
                    Agregar
                  </Button>
                </div>
              </div>

              <!-- Tabla de insumos seleccionados -->
              <div class="overflow-hidden rounded-md border border-border">
                <table class="w-full">
                  <thead>
                    <tr class="border-b border-border bg-muted/50">
                      <th class="px-3 py-2 text-left text-xs font-medium uppercase tracking-wide text-[var(--text-subtle)]">Insumo</th>
                      <th class="px-3 py-2 text-center text-xs font-medium uppercase tracking-wide text-[var(--text-subtle)]">Cantidad</th>
                      <th class="px-3 py-2 text-right text-xs font-medium uppercase tracking-wide text-[var(--text-subtle)]">Acción</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr
                      v-for="(mat, idx) in selectedMaterials"
                      :key="idx"
                      class="border-b border-border last:border-0"
                    >
                      <td class="px-3 py-2 text-sm text-foreground">{{ mat.name }}</td>
                      <td class="px-3 py-2 text-center font-mono text-sm tabular-nums text-foreground">{{ mat.quantity }}</td>
                      <td class="px-3 py-2 text-right">
                        <Button type="button" variant="ghost" size="icon" class="ml-auto" @click="removeMaterial(idx)">
                          <Trash2 class="h-4 w-4 text-[var(--danger)]" />
                        </Button>
                      </td>
                    </tr>
                    <tr v-if="selectedMaterials.length === 0">
                      <td colspan="3" class="px-3 py-6 text-center text-sm text-[var(--text-subtle)]">
                        No se han cargado insumos a este estudio.
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
              <div class="mt-3 flex items-center justify-between">
                <p class="text-xs text-muted-foreground">Al guardar se descuenta el stock de la sucursal (queda en bitácora de inventario).</p>
                <Button type="button" :disabled="materialsSaving" @click="saveMaterials">
                  <Save class="h-4 w-4" /> {{ materialsSaving ? 'Guardando…' : 'Guardar consumo' }}
                </Button>
              </div>
            </TabsContent>

            <!-- Pestaña: Datos de solicitud -->
            <TabsContent value="solicitud">
              <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div class="rounded-lg border border-border p-4">
                  <h4 class="mb-3 text-sm font-semibold text-foreground">Expediente del Paciente</h4>
                  <dl class="space-y-2 text-sm">
                    <div class="flex gap-2">
                      <dt class="font-medium text-muted-foreground">Edad:</dt>
                      <dd class="text-foreground">{{ selectedStudy.patient?.age }} años</dd>
                    </div>
                    <div class="flex gap-2">
                      <dt class="font-medium text-muted-foreground">Sexo:</dt>
                      <dd class="text-foreground">{{ selectedStudy.patient?.sex === 'M' ? 'Masculino' : 'Femenino' }}</dd>
                    </div>
                    <div class="flex gap-2">
                      <dt class="font-medium text-muted-foreground">Fecha de Nacimiento:</dt>
                      <dd class="text-foreground">{{ selectedStudy.patient?.birth_date }}</dd>
                    </div>
                    <div class="flex gap-2">
                      <dt class="font-medium text-muted-foreground">Correo:</dt>
                      <dd class="text-foreground">{{ selectedStudy.patient?.email || 'N/A' }}</dd>
                    </div>
                    <div class="flex gap-2">
                      <dt class="font-medium text-muted-foreground">Teléfono:</dt>
                      <dd class="text-foreground">{{ selectedStudy.patient?.phone || 'N/A' }}</dd>
                    </div>
                  </dl>
                </div>

                <div class="rounded-lg border border-border p-4">
                  <h4 class="mb-3 text-sm font-semibold text-foreground">Información Médica</h4>
                  <dl class="space-y-2 text-sm">
                    <div class="flex gap-2">
                      <dt class="font-medium text-muted-foreground">Médico que envía:</dt>
                      <dd class="text-foreground">{{ selectedStudy.doctor?.name || 'A QUIEN CORRESPONDA' }}</dd>
                    </div>
                    <div class="flex gap-2">
                      <dt class="font-medium text-muted-foreground">Indicaciones / Notas:</dt>
                      <dd class="text-foreground">{{ selectedStudy.notes || 'Ninguna' }}</dd>
                    </div>
                    <div class="flex gap-2">
                      <dt class="font-medium text-muted-foreground">Motivo omitido (si aplica):</dt>
                      <dd class="text-foreground">{{ selectedStudy.placeholder_reason || 'N/A' }}</dd>
                    </div>
                  </dl>
                </div>
              </div>
            </TabsContent>



            <!-- Pestaña: Consentimientos informados (NOM-004 §10) -->
            <TabsContent value="consentimientos">
              <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">
                <div class="space-y-2">
                  <h4 class="text-sm font-semibold text-foreground">Consentimientos del procedimiento</h4>
                  <div
                    v-for="c in selectedStudy.consent_forms"
                    :key="c.id"
                    class="rounded-md border border-border bg-card p-3"
                  >
                    <div class="flex items-center justify-between gap-2">
                      <span class="text-sm font-medium text-foreground">{{ consentTypes[c.type] ?? c.type }}</span>
                      <Badge v-if="c.signed_at" tone="emerald" class="gap-1"><CheckCircle2 class="h-3 w-3" /> Firmado</Badge>
                      <Badge v-else tone="amber">Pendiente de firma</Badge>
                    </div>
                    <p class="mt-1 text-xs text-muted-foreground" style="max-height: 3rem; overflow: hidden;">{{ c.content }}</p>
                    <div class="mt-2 flex items-center justify-between border-t border-border/60 pt-2 text-xs text-muted-foreground">
                      <span v-if="c.signed_at" class="font-mono tabular-nums">
                        {{ formatDate(c.signed_at) }}<span v-if="c.witness"> · testigo: {{ c.witness }}</span>
                      </span>
                      <span v-else></span>
                      <button v-if="!c.signed_at" type="button" class="font-medium text-primary hover:underline" @click="signConsent(c)">
                        Marcar firmado
                      </button>
                    </div>
                  </div>
                  <p v-if="!selectedStudy.consent_forms?.length" class="py-4 text-center text-xs text-muted-foreground">
                    Sin consentimientos generados para este procedimiento.
                  </p>
                </div>

                <div class="space-y-3 rounded-md border border-border p-4">
                  <h4 class="text-sm font-semibold text-foreground">Generar consentimiento</h4>
                  <Select v-model="consentForm.type">
                    <option v-for="(label, type) in consentTypes" :key="type" :value="type">{{ label }}</option>
                  </Select>
                  <Textarea v-model="consentForm.content" rows="8" placeholder="Texto del consentimiento informado (riesgos específicos del procedimiento, alternativas, autorización)…" />
                  <Button type="button" :disabled="!consentForm.content || consentSaving" @click="saveConsent">
                    <FileSignature class="h-4 w-4" /> {{ consentSaving ? 'Generando…' : 'Generar (pendiente de firma)' }}
                  </Button>
                  <p class="text-xs text-muted-foreground">
                    En fotografía clínica: el consentimiento de uso en expediente es distinto al de uso publicitario.
                  </p>
                </div>
              </div>
            </TabsContent>

            <!-- Pestaña: Nota quirúrgica ESTRUCTURADA (patrón Exclie + NOM-004 §8.8) -->

            <!-- Pestaña: Enfermería (hoja por turno: signos, MAR, balance, escalas) -->
          </Tabs>
        </CardContent>
      </Card>

      <!-- Estado vacío -->
      <Card v-else class="lg:col-span-8">
        <CardContent class="flex min-h-[480px] flex-col items-center justify-center p-12 text-center">
          <div class="mb-4 flex h-16 w-16 items-center justify-center rounded-full bg-muted">
            <ClipboardCheck class="h-8 w-8 text-[var(--text-subtle)]" />
          </div>
          <h2 class="mb-2 text-lg font-semibold text-foreground">Estación de Trabajo Médica</h2>
          <p class="max-w-md text-sm text-muted-foreground">
            Seleccione un estudio de la bandeja izquierda para ver los antecedentes clínicos, capturar la
            interpretación del reporte o registrar insumos.
          </p>
        </CardContent>
      </Card>
    </div>
  </AppLayout>
</template>

<script setup>
import { useForm, router, usePage } from '@inertiajs/vue3';
import { ref, computed, watch } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { useAutosave } from '@/composables/useAutosave';
import { cn } from '@/lib/utils';
import { Card, CardHeader, CardTitle, CardContent } from '@/Components/ui/card';
import { Button } from '@/Components/ui/button';
import { Badge } from '@/Components/ui/badge';
import { Input } from '@/Components/ui/input';
import { Textarea } from '@/Components/ui/textarea';
import { Tabs, TabsList, TabsTrigger, TabsContent } from '@/Components/ui/tabs';
import { Select } from '@/Components/ui/select';
import {
  FolderOpen, Search, FileEdit, Stethoscope, ClipboardList, ClipboardCheck,
  Save, CheckCircle2, FileText, Plus, Trash2, Mail, MessageCircle, AlertTriangle,
  History, FilterX, Syringe, ShieldCheck, FileSignature, Lock, HeartPulse, Scissors, BedDouble,
  FlaskConical,
} from 'lucide-vue-next';

const props = defineProps({
  studies: Array,
  materials: Array,
  radiologists: { type: Array, default: () => [] },
  statuses: { type: Array, default: () => [] },
  consentTypes: { type: Object, default: () => ({}) },
  canWriteNotes: { type: Boolean, default: false },
  diagnosisKinds: { type: Object, default: () => ({}) },
  filters: Object,
  successMessage: String,
  errorMessage: String,
});

// Marca white-label desde el shared prop de Inertia (config/branding.php), nunca
// hardcodeada: el mensaje de entrega al paciente NO puede llevar el nombre de otro cliente.
const page = usePage();
const brandName = computed(() => page.props.branding?.name ?? 'Laboratorio Clínico');

const filterForm = useForm({
  search: props.filters.search || '',
  start_date: props.filters.start_date || '',
  end_date: props.filters.end_date || '',
  medico_id: props.filters.medico_id || null,
  status: props.filters.status || null,
});

// "Limpiar fechas": manda fechas vacías explícitas → histórico completo.
const clearDates = () => {
  filterForm.start_date = '';
  filterForm.end_date = '';
  applyFilters();
};

const selectedStudy = ref(null);
const activeTab = ref('interpretacion');
const selectedMaterials = ref([]);

const materialForm = ref({
  material_id: '',
  quantity: 1,
});

// Editor con AUTOGUARDADO (healthcare: el médico no debe perder texto por cierre
// de ventana o logout). Doble respaldo server (form_drafts) + localStorage.
// NOM-004: el borrador SOLO rellena el editor; al guardar, el server versiona y
// jamás pisa una interpretación aprobada.
const editorForm = ref({
  study_id: '',
  study_type_id: '',
  text: '',
});
const editorSaving = ref(false);
const editorDraft = useAutosave('interpretacion', editorForm);

const selectStudy = async (study) => {
  selectedStudy.value = study;
  // Consumo persistido si existe; si no, pre-llenar con el BOM del servicio
  // (material necesario por estudio).
  if (study.material_consumptions?.length) {
    selectedMaterials.value = study.material_consumptions.map((c) => ({
      material_id: c.material_id,
      name: c.material?.name ?? `Insumo #${c.material_id}`,
      quantity: parseFloat(c.quantity),
    }));
  } else {
    const bom = (study.study_types ?? []).flatMap((st) =>
      (st.materials ?? []).map((m) => ({
        material_id: m.id,
        name: m.name,
        quantity: parseFloat(m.pivot?.quantity ?? 1),
      })),
    );
    const merged = new Map();
    bom.forEach((i) => {
      const prev = merged.get(i.material_id);
      merged.set(i.material_id, prev ? { ...i, quantity: prev.quantity + i.quantity } : i);
    });
    selectedMaterials.value = [...merged.values()];
  }
  editorDraft.stop();

  // Set draft report if study already has current interpretation
  const currentInterp = study.interpretations?.find(i => i.is_current);
  editorForm.value = {
    study_id: study.id,
    study_type_id: study.study_types?.[0]?.id || '',
    text: currentInterp ? currentInterp.text : '',
  };
  // Nota quirúrgica estructurada + recuperación de borrador propio.
  qxDraft.stop();
  loadSurgicalNote(study);
  await qxDraft.check((p) => p.study_id === study.id
    && (p.findings || p.procedure_description || p.diagnosis_pre_op || '').length > 0);
  qxDraft.start();
  // Ofrecer recuperación solo si el borrador es de ESTE estudio y trae texto.
  await editorDraft.check((p) => p.study_id === study.id && (p.text || '').length > 0);
  editorDraft.start();
};

const selectedStudyInterpretation = computed(() => {
  return selectedStudy.value?.interpretations?.find(i => i.is_current) || null;
});

const saveDraft = () => {
  editorSaving.value = true;
  router.post('/interpretations', editorForm.value, {
    preserveState: false,
    preserveScroll: true,
    onSuccess: () => {
      // El server ya tiene la versión: descartar el borrador de autoguardado.
      editorDraft.clear();
      const updatedStudy = props.studies.find(s => s.id === selectedStudy.value.id);
      if (updatedStudy) selectStudy(updatedStudy);
    },
    onFinish: () => { editorSaving.value = false; },
  });
};

// ── Consentimientos ──────────────────────────────────────────────────────────
const consentForm = ref({ type: 'procedimiento', content: '' });
const consentSaving = ref(false);
const saveConsent = () => {
  consentSaving.value = true;
  router.post(`/studies/${selectedStudy.value.id}/consents`, consentForm.value, {
    preserveScroll: true,
    onSuccess: () => { consentForm.value.content = ''; refreshSelected(); },
    onFinish: () => { consentSaving.value = false; },
  });
};
const signConsent = (c) => {
  const witness = window.prompt('Testigo (opcional):', '');
  if (witness === null) return;
  router.post(`/consents/${c.id}/sign`, { witness: witness || null }, {
    preserveScroll: true,
    onSuccess: () => refreshSelected(),
  });
};

// ── Nota quirúrgica ESTRUCTURADA (patrón Exclie + NOM-004 §8.8) ──────────────
const emptySurgicalNote = () => ({
  surgeon: '', anesthesiologist: '', assistants: '',
  diagnosis_pre_op: '', diagnosis_post_op: '', surgery_time: null,
  findings: '', procedure_description: '',
  gauze_count: '', bleeding_ml: null, pathology_specimens: '', incidents: '',
  study_id: null,
});
const surgicalForm = ref(emptySurgicalNote());
const surgicalSaving = ref(false);
const surgicalFinalized = computed(() => !!selectedStudy.value?.surgical_note?.finalized_at);
const qxDraft = useAutosave('procedimiento.notaqx', surgicalForm);

const loadSurgicalNote = (study) => {
  const n = study?.surgical_note;
  surgicalForm.value = n ? {
    surgeon: n.surgeon ?? '', anesthesiologist: n.anesthesiologist ?? '', assistants: n.assistants ?? '',
    diagnosis_pre_op: n.diagnosis_pre_op ?? '', diagnosis_post_op: n.diagnosis_post_op ?? '',
    surgery_time: n.surgery_time, findings: n.findings ?? '',
    procedure_description: n.procedure_description ?? '',
    gauze_count: n.gauze_count ?? '', bleeding_ml: n.bleeding_ml,
    pathology_specimens: n.pathology_specimens ?? '', incidents: n.incidents ?? '',
    study_id: study.id,
  } : { ...emptySurgicalNote(), study_id: study?.id ?? null };
};
const saveSurgicalNote = (finalize = false) => {
  surgicalSaving.value = true;
  router.put(`/studies/${selectedStudy.value.id}/surgical-note`, {
    ...surgicalForm.value, finalize,
  }, {
    preserveScroll: true,
    onSuccess: () => { qxDraft.clear(); refreshSelected(); },
    onFinish: () => { surgicalSaving.value = false; },
  });
};

// ── Diagnósticos CIE (patrón Exclie: buscar → código+título) ─────────────────
const cieQuery = ref('');
const cieResults = ref([]);
const cieKind = ref('preoperatorio');
let cieTimer = null;
watch(cieQuery, (val) => {
  clearTimeout(cieTimer);
  if (!val || val.length < 2) { cieResults.value = []; return; }
  cieTimer = setTimeout(async () => {
    try {
      const res = await fetch(`/cie/search?q=${encodeURIComponent(val)}`);
      cieResults.value = await res.json();
    } catch { cieResults.value = []; }
  }, 250);
});
const addDiagnosis = (c) => {
  router.post(`/studies/${selectedStudy.value.id}/diagnoses`, {
    cie_code: c.code ?? null,
    cie_title: c.title,
    kind: cieKind.value,
  }, { preserveScroll: true, onSuccess: () => { cieQuery.value = ''; cieResults.value = []; refreshSelected(); } });
};
const addFreeDiagnosis = () => {
  if (cieQuery.value.length < 3) return;
  addDiagnosis({ code: null, title: cieQuery.value });
};
const removeDiagnosis = (d) => router.delete(`/diagnoses/${d.id}`, { preserveScroll: true, onSuccess: () => refreshSelected() });

// ── Cama del paciente (recuperación/observación) ─────────────────────────────
const bedDraft = ref(null);

// Tras cada guardado, re-apuntar selectedStudy a la versión fresca de props.
const refreshSelected = () => {
  const updated = props.studies.find((s) => s.id === selectedStudy.value?.id);
  if (updated) {
    selectedStudy.value = updated;
    loadSurgicalNote(updated);
  }
};

const approveInterpretation = () => {
  if (!selectedStudyInterpretation.value?.id) return;
  router.post(`/interpretations/${selectedStudyInterpretation.value.id}/approve`, {}, {
    preserveState: false,
    onSuccess: () => {
      selectedStudy.value = null;
    }
  });
};

const viewPdf = () => {
  if (!selectedStudyInterpretation.value?.id) return;
  window.open(`/interpretations/${selectedStudyInterpretation.value.id}/pdf`, '_blank');
};

// Navega a la página de captura de resultados de analito del estudio seleccionado
// (ruta 'results.capture' → GET /studies/{study}/capturar, protegida por can:capturar-resultado).
const goToCapture = () => {
  if (!selectedStudy.value?.id) return;
  router.get(`/studies/${selectedStudy.value.id}/capturar`);
};

// El reporte vigente está aprobado (StudyStatus::APROBADO = 11): ya es entregable al paciente.
const isApproved = computed(() => Number(selectedStudyInterpretation.value?.status) === 11);

// --- Entrega de resultados: correo con PDF adjunto + enlace tokenizado ---
const emailSending = ref(false);

const sendEmail = () => {
  if (!selectedStudyInterpretation.value?.id || emailSending.value) return;
  emailSending.value = true;
  router.post(`/interpretations/${selectedStudyInterpretation.value.id}/email`, {}, {
    preserveScroll: true,
    onFinish: () => { emailSending.value = false; },
  });
};

// --- Compartir por WhatsApp: enlace tokenizado de result_tokens (sin exponer
// usuario ni contraseña) ---
const whatsappSending = ref(false);

const shareWhatsApp = async () => {
  if (!selectedStudy.value?.id || whatsappSending.value) return;

  const defaultPhone = selectedStudy.value.patient?.phone || '+52';
  const phone = window.prompt('Número de WhatsApp del paciente (con código de país):', defaultPhone);
  if (phone === null || phone.trim() === '') return;

  whatsappSending.value = true;
  try {
    // El backend reutiliza el token vigente o emite uno nuevo (result_tokens, 72 h).
    const xsrf = decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/) || [])[1] || '');
    const res = await fetch(`/studies/${selectedStudy.value.id}/token`, {
      method: 'POST',
      headers: { 'X-XSRF-TOKEN': xsrf, Accept: 'application/json' },
      credentials: 'same-origin',
    });
    const data = await res.json();
    if (!res.ok || !data.url) {
      window.alert('No se pudo generar el enlace temporal de resultados.');
      return;
    }

    const patientName = `${selectedStudy.value.patient?.first_name || ''} ${selectedStudy.value.patient?.paternal_last_name || ''}`.trim();
    const expira = new Date(data.expires_at).toLocaleString('es-MX', { dateStyle: 'long', timeStyle: 'short' });
    const message = `— ${brandName.value.toUpperCase()} —\n` +
      `${patientName}, es un gusto saludarle.\n\n` +
      `Dé clic en la siguiente liga para consultar y descargar sus resultados de forma segura, sin necesidad de contraseña:\n` +
      `${data.url}\n\n` +
      `Este enlace es personal y vence el ${expira}.\n\n` +
      `Toda su información se maneja con estricta confidencialidad. Compartir este enlace es responsabilidad exclusiva del paciente o su tutor.\n\n` +
      `¡Saludos cordiales!\nEquipo de ${brandName.value}`;

    const digits = phone.replace(/\D/g, '');
    const waUrl = digits
      ? `https://wa.me/${digits}?text=${encodeURIComponent(message)}`
      : `https://wa.me/?text=${encodeURIComponent(message)}`;
    window.open(waUrl, '_blank', 'noopener');
  } catch (e) {
    window.alert('No se pudo generar el enlace temporal de resultados.');
  } finally {
    whatsappSending.value = false;
  }
};

const addMaterial = () => {
  if (!materialForm.value.material_id) return;
  const matObj = props.materials.find(m => String(m.id) === String(materialForm.value.material_id));
  if (!matObj) return;

  selectedMaterials.value.push({
    material_id: matObj.id,
    name: matObj.name,
    quantity: materialForm.value.quantity,
  });

  materialForm.value.material_id = '';
  materialForm.value.quantity = 1;
};

const removeMaterial = (index) => {
  selectedMaterials.value.splice(index, 1);
};

// Persistir el consumo real (descuenta stock de la sucursal por delta).
const materialsSaving = ref(false);
const saveMaterials = () => {
  materialsSaving.value = true;
  router.put(`/studies/${selectedStudy.value.id}/materials`, {
    items: selectedMaterials.value.map((m) => ({ material_id: m.material_id, quantity: m.quantity })),
  }, {
    preserveScroll: true,
    onSuccess: () => refreshSelected(),
    onFinish: () => { materialsSaving.value = false; },
  });
};

// ── Enfermería: hoja por turno (signos, MAR, balance, escalas) ───────────────

// ── Eventos transanestésicos (tabla add-row) ─────────────────────────────────

const applyFilters = () => {
  filterForm.get('/interpretations', {
    preserveState: true,
  });
};



const formatDate = (dateString) => {
  if (!dateString) return '';
  const date = new Date(dateString);
  return date.toLocaleDateString('es-MX', { day: '2-digit', month: 'short', year: 'numeric' });
};

// Etiquetas de estado desde el backend (StudyStatus es la única fuente de verdad;
// los mapas locales previos tenían nombres inexistentes tipo "Registrado").
const statusLabel = (status) => props.statuses.find((s) => s.value === status)?.label ?? `Estado ${status}`;

// Tono de badge por estado (mismo mapa que Worklist).
const statusTone = (status) => ({
  1: 'sky',     // En proceso
  2: 'sky',     // Generado
  3: 'amber',   // Para entrega
  4: 'emerald', // Entregado
  5: 'rose',    // Retraso
  7: 'amber',   // En espera
  9: 'amber',   // En revisión
  10: 'sky',    // Revisado
  11: 'emerald',// Aprobado
}[status] ?? 'neutral');
</script>
