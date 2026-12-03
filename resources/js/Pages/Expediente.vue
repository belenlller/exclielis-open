<script setup>
// Expediente clínico del paciente (multimodal, patrón Exclie):
// Resumen (alergias/antecedentes) · Notas NOM-004 versionadas con autoguardado ·
// Laboratorio e Imagen con adjuntos · Historial de estudios.
import { ref, computed } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Card, CardContent } from '@/Components/ui/card';
import { Button } from '@/Components/ui/button';
import { Badge } from '@/Components/ui/badge';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select } from '@/Components/ui/select';
import { Textarea } from '@/Components/ui/textarea';
import { Tabs, TabsList, TabsTrigger, TabsContent } from '@/Components/ui/tabs';
import {
  ArrowLeft, User, FileText, Paperclip, ClipboardList, Plus, Trash2,
  CheckCircle2, Lock, History, Upload, Download, AlertTriangle, Save,
} from 'lucide-vue-next';
import { useAutosave } from '@/composables/useAutosave';

const props = defineProps({
  patient: Object,
  noteTypes: Object,       // {clave: etiqueta}
  antecedentTypes: Object,
  fileKinds: Object,
  canWriteNotes: Boolean,
  successMessage: String,
});

const activeTab = ref('resumen');
const successVisible = ref(!!props.successMessage);

const fmtDate = (d) => (d ? new Date(d).toLocaleDateString('es-MX', { day: '2-digit', month: 'short', year: 'numeric' }) : '');
const fmtDateTime = (d) => (d ? new Date(d).toLocaleString('es-MX', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '');
const fmtSize = (b) => (b > 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.round(b / 1024) + ' KB');

// ── Alergias ─────────────────────────────────────────────────────────────────
const allergyForm = ref({ substance: '', severity: '', reaction: '' });
const saveAllergy = () => {
  if (!allergyForm.value.substance) return;
  router.post(`/patients/${props.patient.id}/allergies`, allergyForm.value, {
    preserveScroll: true,
    onSuccess: () => { allergyForm.value = { substance: '', severity: '', reaction: '' }; },
  });
};
const deleteAllergy = (id) => router.delete(`/allergies/${id}`, { preserveScroll: true });

// ── Antecedentes ─────────────────────────────────────────────────────────────
const antecedentForm = ref({ type: 'patologico', description: '' });
const saveAntecedent = () => {
  if (!antecedentForm.value.description) return;
  router.post(`/patients/${props.patient.id}/antecedents`, antecedentForm.value, {
    preserveScroll: true,
    onSuccess: () => { antecedentForm.value.description = ''; },
  });
};
const deleteAntecedent = (id) => router.delete(`/antecedents/${id}`, { preserveScroll: true });

const antecedentsByType = computed(() => {
  const groups = {};
  (props.patient.antecedents || []).forEach((a) => {
    (groups[a.type] ||= []).push(a);
  });
  return groups;
});

// ── Notas clínicas (autoguardado + versionado NOM-004) ───────────────────────
const noteForm = ref({ note_id: null, type: 'evolucion', content: '', patient_id: props.patient.id });
const noteSaving = ref(false);
const noteDraft = useAutosave(`expediente.nota.${props.patient.id}`, noteForm);

const startNote = async (type = 'evolucion') => {
  noteDraft.stop();
  noteForm.value = { note_id: null, type, content: '', patient_id: props.patient.id };
  await noteDraft.check((p) => p.patient_id === props.patient.id && (p.content || '').length > 0);
  noteDraft.start();
};
const editNote = (note) => {
  noteDraft.stop();
  noteForm.value = { note_id: note.id, type: note.type, content: note.content, patient_id: props.patient.id };
  noteDraft.start();
};
const saveNote = () => {
  if (!noteForm.value.content) return;
  noteSaving.value = true;
  router.post(`/patients/${props.patient.id}/notes`, noteForm.value, {
    preserveScroll: true,
    onSuccess: () => {
      noteDraft.clear();
      noteForm.value = { note_id: null, type: noteForm.value.type, content: '', patient_id: props.patient.id };
    },
    onFinish: () => { noteSaving.value = false; },
  });
};
const finalizeNote = (note) => router.post(`/clinical-notes/${note.id}/finalize`, {}, { preserveScroll: true });

// Iniciar autosave al montar (por si llega con borrador pendiente).
startNote();

// ── Adjuntos (laboratorio e imagen) ──────────────────────────────────────────
const fileInput = ref(null);
const fileForm = ref({ kind: 'laboratorio', title: '' });
const uploading = ref(false);

const submitFile = () => {
  const file = fileInput.value?.files?.[0];
  if (!file || !fileForm.value.title) return;
  uploading.value = true;
  router.post(`/patients/${props.patient.id}/files`, {
    kind: fileForm.value.kind,
    title: fileForm.value.title,
    file,
  }, {
    forceFormData: true,
    preserveScroll: true,
    onSuccess: () => {
      fileForm.value = { kind: 'laboratorio', title: '' };
      if (fileInput.value) fileInput.value.value = '';
    },
    onFinish: () => { uploading.value = false; },
  });
};
const openFile = (id) => window.open(`/clinical-files/${id}`, '_blank');

const filesByKind = (kind) => (props.patient.clinical_files || []).filter((f) => f.kind === kind);
</script>

<template>
  <AppLayout>
    <div class="mx-auto max-w-[1200px] space-y-6">
      <!-- Volver + título -->
      <div class="flex items-center justify-between">
        <Button variant="secondary" size="sm" @click="router.get('/patients')">
          <ArrowLeft class="h-4 w-4" /> Pacientes
        </Button>
        <span class="text-xs text-muted-foreground">Expediente clínico · acceso registrado en bitácora</span>
      </div>

      <div v-if="successVisible && successMessage" class="flex items-center justify-between gap-2 rounded-md border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700">
        <span class="flex items-center gap-2"><CheckCircle2 class="h-4 w-4" /> {{ successMessage }}</span>
        <button type="button" class="text-emerald-600" @click="successVisible = false">✕</button>
      </div>

      <!-- Ficha del paciente -->
      <Card class="cr-rise">
        <CardContent class="flex flex-wrap items-center justify-between gap-4">
          <div class="flex items-center gap-4">
            <div class="flex h-14 w-14 items-center justify-center rounded-full bg-primary/10 text-lg font-semibold text-primary">
              {{ (patient.first_name?.[0] ?? '') + (patient.paternal_last_name?.[0] ?? '') }}
            </div>
            <div>
              <h1 class="text-xl font-semibold text-foreground">{{ patient.full_name }}</h1>
              <p class="text-sm text-muted-foreground">
                Expediente <span class="font-mono tabular-nums">#{{ patient.id }}</span>
                · {{ patient.age != null ? patient.age + ' años' : '' }}
                · {{ patient.gender }}
                · <span class="font-mono tabular-nums">{{ fmtDate(patient.birth_date) }}</span>
              </p>
            </div>
          </div>
          <div class="text-right text-sm">
            <p class="font-mono tabular-nums text-foreground">{{ patient.phone_primary }}</p>
            <p class="text-muted-foreground">{{ patient.email || 'Sin correo' }}</p>
          </div>
          <!-- Alergias SIEMPRE visibles (seguridad del paciente) -->
          <div v-if="patient.allergies?.length" class="w-full rounded-md border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-700">
            <AlertTriangle class="mr-1 inline h-4 w-4" />
            <strong>Alergias:</strong> {{ patient.allergies.map(a => a.substance).join(', ') }}
          </div>
        </CardContent>
      </Card>

      <Tabs v-model="activeTab">
        <TabsList>
          <TabsTrigger value="resumen"><User class="h-4 w-4" /> Resumen clínico</TabsTrigger>
          <TabsTrigger value="notas"><FileText class="h-4 w-4" /> Notas</TabsTrigger>
          <TabsTrigger value="adjuntos"><Paperclip class="h-4 w-4" /> Laboratorio e Imagen</TabsTrigger>
          <TabsTrigger value="estudios"><ClipboardList class="h-4 w-4" /> Estudios</TabsTrigger>
        </TabsList>

        <!-- ════ RESUMEN: alergias + antecedentes ════ -->
        <TabsContent value="resumen">
          <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <Card>
              <CardContent class="space-y-3">
                <h3 class="text-sm font-semibold text-foreground">Alergias</h3>
                <div v-for="a in patient.allergies" :key="a.id" class="flex items-center justify-between rounded-md border border-rose-100 bg-rose-50/60 px-3 py-1.5 text-sm">
                  <span class="text-rose-800">
                    <strong>{{ a.substance }}</strong>
                    <span v-if="a.severity" class="text-xs"> · {{ a.severity }}</span>
                    <span v-if="a.reaction" class="text-xs text-rose-600"> · {{ a.reaction }}</span>
                  </span>
                  <button type="button" class="rounded p-0.5 text-rose-400 hover:text-rose-700" @click="deleteAllergy(a.id)">
                    <Trash2 class="h-3.5 w-3.5" />
                  </button>
                </div>
                <p v-if="!patient.allergies?.length" class="text-xs text-muted-foreground">Sin alergias registradas.</p>
                <div class="grid grid-cols-1 gap-2 border-t border-border pt-3 sm:grid-cols-3">
                  <Input v-model="allergyForm.substance" placeholder="Sustancia *" />
                  <Select v-model="allergyForm.severity">
                    <option value="">Severidad…</option>
                    <option value="leve">Leve</option>
                    <option value="moderada">Moderada</option>
                    <option value="grave">Grave</option>
                  </Select>
                  <Input v-model="allergyForm.reaction" placeholder="Reacción" />
                </div>
                <Button variant="secondary" size="sm" :disabled="!allergyForm.substance" @click="saveAllergy">
                  <Plus class="h-3.5 w-3.5" /> Agregar alergia
                </Button>
              </CardContent>
            </Card>

            <Card>
              <CardContent class="space-y-3">
                <h3 class="text-sm font-semibold text-foreground">Antecedentes</h3>
                <div v-for="(label, type) in antecedentTypes" :key="type">
                  <template v-if="antecedentsByType[type]?.length">
                    <p class="mb-1 text-xs font-medium uppercase tracking-wide text-muted-foreground">{{ label }}</p>
                    <div v-for="ant in antecedentsByType[type]" :key="ant.id" class="mb-1 flex items-start justify-between gap-2 rounded-md border border-border bg-muted/40 px-3 py-1.5 text-sm">
                      <span class="text-foreground">{{ ant.description }}</span>
                      <button type="button" class="rounded p-0.5 text-muted-foreground hover:text-rose-600" @click="deleteAntecedent(ant.id)">
                        <Trash2 class="h-3.5 w-3.5" />
                      </button>
                    </div>
                  </template>
                </div>
                <p v-if="!patient.antecedents?.length" class="text-xs text-muted-foreground">Sin antecedentes registrados.</p>
                <div class="space-y-2 border-t border-border pt-3">
                  <Select v-model="antecedentForm.type">
                    <option v-for="(label, type) in antecedentTypes" :key="type" :value="type">{{ label }}</option>
                  </Select>
                  <Textarea v-model="antecedentForm.description" rows="2" placeholder="Descripción del antecedente…" />
                  <Button variant="secondary" size="sm" :disabled="!antecedentForm.description" @click="saveAntecedent">
                    <Plus class="h-3.5 w-3.5" /> Agregar antecedente
                  </Button>
                </div>
              </CardContent>
            </Card>
          </div>
        </TabsContent>

        <!-- ════ NOTAS NOM-004 ════ -->
        <TabsContent value="notas">
          <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <!-- Editor (solo médicos/admin) -->
            <Card v-if="canWriteNotes">
              <CardContent class="space-y-3">
                <div class="flex items-center justify-between">
                  <h3 class="text-sm font-semibold text-foreground">
                    {{ noteForm.note_id ? 'Editar nota' : 'Nueva nota' }}
                  </h3>
                  <span v-if="noteDraft.lastSavedAt.value" class="text-[11px] text-muted-foreground">
                    Autoguardado {{ noteDraft.lastSavedAt.value.toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit' }) }}
                  </span>
                </div>

                <div
                  v-if="noteDraft.restoreAvailable.value"
                  class="flex items-center justify-between gap-2 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-700"
                >
                  <span class="flex items-center gap-1.5"><History class="h-3.5 w-3.5" /> Hay una nota sin guardar.</span>
                  <span class="flex gap-2">
                    <button type="button" class="font-medium underline" @click="noteDraft.restore()">Recuperar</button>
                    <button type="button" class="text-amber-600/80" @click="noteDraft.discard()">Descartar</button>
                  </span>
                </div>

                <Select v-model="noteForm.type" :disabled="!!noteForm.note_id">
                  <option v-for="(label, type) in noteTypes" :key="type" :value="type">{{ label }}</option>
                </Select>
                <Textarea
                  v-model="noteForm.content"
                  rows="14"
                  class="min-h-[280px] font-mono text-sm leading-relaxed"
                  placeholder="Contenido de la nota clínica…"
                />
                <div class="flex gap-2">
                  <Button variant="primary" :disabled="!noteForm.content || noteSaving" @click="saveNote">
                    <Save class="h-4 w-4" /> {{ noteSaving ? 'Guardando…' : 'Guardar nota' }}
                  </Button>
                  <Button v-if="noteForm.note_id" variant="secondary" @click="startNote(noteForm.type)">Cancelar edición</Button>
                </div>
              </CardContent>
            </Card>
            <Card v-else>
              <CardContent class="py-10 text-center text-sm text-muted-foreground">
                Las notas clínicas solo pueden ser escritas por el personal médico.
              </CardContent>
            </Card>

            <!-- Lista de notas vigentes -->
            <Card>
              <CardContent class="space-y-2">
                <h3 class="text-sm font-semibold text-foreground">Notas del expediente</h3>
                <div
                  v-for="note in patient.clinical_notes"
                  :key="note.id"
                  class="rounded-md border border-border bg-card p-3"
                >
                  <div class="mb-1 flex items-center justify-between gap-2">
                    <Badge tone="teal">{{ noteTypes[note.type] ?? note.type }}</Badge>
                    <span class="flex items-center gap-2 text-xs text-muted-foreground">
                      <span class="font-mono tabular-nums">v{{ note.version }}</span>
                      <Badge v-if="note.finalized_at" tone="neutral" class="gap-1"><Lock class="h-3 w-3" /> Finalizada</Badge>
                      <Badge v-else tone="amber">Borrador</Badge>
                    </span>
                  </div>
                  <p class="whitespace-pre-line text-sm text-foreground" style="max-height: 7.5rem; overflow: hidden;">{{ note.content }}</p>
                  <div class="mt-2 flex items-center justify-between border-t border-border/60 pt-2 text-xs text-muted-foreground">
                    <span>{{ note.author?.name ?? '—' }} · <span class="font-mono tabular-nums">{{ fmtDateTime(note.created_at) }}</span></span>
                    <span v-if="canWriteNotes" class="flex gap-2">
                      <button type="button" class="font-medium text-primary hover:underline" @click="editNote(note)">
                        {{ note.finalized_at ? 'Nueva versión' : 'Editar' }}
                      </button>
                      <button v-if="!note.finalized_at" type="button" class="font-medium text-emerald-700 hover:underline" @click="finalizeNote(note)">
                        Finalizar
                      </button>
                    </span>
                  </div>
                </div>
                <p v-if="!patient.clinical_notes?.length" class="py-6 text-center text-xs text-muted-foreground">
                  Aún no hay notas en este expediente.
                </p>
              </CardContent>
            </Card>
          </div>
        </TabsContent>

        <!-- ════ ADJUNTOS: laboratorio e imagen ════ -->
        <TabsContent value="adjuntos">
          <div class="space-y-6">
            <Card>
              <CardContent class="space-y-3">
                <h3 class="text-sm font-semibold text-foreground">Subir resultado / documento</h3>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-12">
                  <div class="sm:col-span-3">
                    <Label class="mb-1 block text-xs">Tipo</Label>
                    <Select v-model="fileForm.kind">
                      <option v-for="(label, kind) in fileKinds" :key="kind" :value="kind">{{ label }}</option>
                    </Select>
                  </div>
                  <div class="sm:col-span-4">
                    <Label class="mb-1 block text-xs">Título *</Label>
                    <Input v-model="fileForm.title" placeholder="ej. Biometría hemática 10/06/2026" />
                  </div>
                  <div class="sm:col-span-3">
                    <Label class="mb-1 block text-xs">Archivo * (PDF/JPG/PNG, máx 25 MB)</Label>
                    <input ref="fileInput" type="file" accept=".pdf,.jpg,.jpeg,.png,.webp" class="block w-full text-sm text-muted-foreground file:mr-2 file:rounded-md file:border file:border-border file:bg-card file:px-3 file:py-1.5 file:text-sm file:text-foreground hover:file:bg-muted" />
                  </div>
                  <div class="flex items-end sm:col-span-2">
                    <Button variant="primary" class="w-full" :disabled="uploading || !fileForm.title" @click="submitFile">
                      <Upload class="h-4 w-4" /> {{ uploading ? 'Subiendo…' : 'Subir' }}
                    </Button>
                  </div>
                </div>
              </CardContent>
            </Card>

            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
              <Card v-for="(label, kind) in fileKinds" :key="kind">
                <CardContent class="space-y-2">
                  <h3 class="text-sm font-semibold text-foreground">{{ label }}</h3>
                  <div
                    v-for="f in filesByKind(kind)"
                    :key="f.id"
                    class="flex items-center justify-between gap-2 rounded-md border border-border bg-card px-3 py-2 text-sm"
                  >
                    <span class="min-w-0">
                      <span class="block truncate font-medium text-foreground">{{ f.title }}</span>
                      <span class="text-xs text-muted-foreground">
                        {{ fmtSize(f.size) }} · {{ f.uploader?.name ?? '—' }} · <span class="font-mono tabular-nums">{{ fmtDateTime(f.created_at) }}</span>
                      </span>
                    </span>
                    <Button variant="secondary" size="sm" @click="openFile(f.id)">
                      <Download class="h-3.5 w-3.5" /> Ver
                    </Button>
                  </div>
                  <p v-if="!filesByKind(kind).length" class="text-xs text-muted-foreground">Sin documentos.</p>
                </CardContent>
              </Card>
            </div>
          </div>
        </TabsContent>

        <!-- ════ ESTUDIOS (historial) ════ -->
        <TabsContent value="estudios">
          <Card>
            <CardContent class="space-y-2">
              <div
                v-for="st in patient.studies"
                :key="st.id"
                class="flex items-center justify-between gap-3 rounded-md border border-border bg-card px-3 py-2 text-sm"
              >
                <span class="min-w-0">
                  <span class="block truncate font-medium text-foreground">
                    {{ st.study_types?.map(t => t.name).join(', ') || 'Estudio' }}
                  </span>
                  <span class="text-xs text-muted-foreground">
                    Folio <span class="font-mono tabular-nums">#{{ st.id }}</span>
                    · {{ st.branch?.name }} · <span class="font-mono tabular-nums">{{ fmtDateTime(st.study_date) }}</span>
                  </span>
                </span>
                <Badge tone="sky">{{ st.status }}</Badge>
              </div>
              <p v-if="!patient.studies?.length" class="py-6 text-center text-xs text-muted-foreground">Sin estudios registrados.</p>
            </CardContent>
          </Card>
        </TabsContent>
      </Tabs>
    </div>
  </AppLayout>
</template>
