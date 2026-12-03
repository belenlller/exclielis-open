<template>
  <AppLayout>
    <div class="space-y-6">
      <!-- Barra superior: buscador + alta -->
      <Card class="cr-rise">
        <CardContent class="p-4">
          <form @submit.prevent="searchPatients" class="flex flex-col gap-3 sm:flex-row sm:items-center">
            <div class="relative flex-1">
              <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-[var(--text-subtle)]" />
              <Input
                v-model="searchForm.search"
                class="pl-9"
                placeholder="Buscar paciente por nombre, correo o teléfono..."
              />
            </div>
            <div class="flex gap-2">
              <Button type="submit" variant="primary">
                <Search class="h-4 w-4" />
                Buscar
              </Button>
              <Button type="button" variant="secondary" @click="openWizardModal()">
                <UserPlus class="h-4 w-4" />
                Nuevo Paciente
              </Button>
            </div>
          </form>
        </CardContent>
      </Card>

      <!-- Tabla de pacientes -->
      <Card class="cr-rise overflow-hidden">
        <Table>
          <TableHeader>
            <TableRow class="hover:bg-transparent">
              <TableHead>Nombre Completo</TableHead>
              <TableHead>Género</TableHead>
              <TableHead>Fecha de Nacimiento</TableHead>
              <TableHead class="text-center">Edad</TableHead>
              <TableHead>Celular / Teléfono</TableHead>
              <TableHead>Email</TableHead>
              <TableHead class="text-center">Estudios</TableHead>
              <TableHead class="text-right">Acciones</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            <TableRow v-for="patient in patients.data" :key="patient.id">
              <TableCell class="font-medium text-foreground">
                {{ patient.paternal_last_name }} {{ patient.maternal_last_name || '' }}, {{ patient.first_name }}
              </TableCell>
              <TableCell>
                <!-- Valor real de patient.gender (BD: Masculino/Femenino/Otro) -->
                <Badge :tone="genderTone(patient.gender)">{{ patient.gender || 'No especificado' }}</Badge>
              </TableCell>
              <TableCell class="text-muted-foreground">
                {{ formatDate(patient.birth_date) }}
              </TableCell>
              <TableCell class="text-center tabular-nums text-muted-foreground">
                {{ patient.age != null ? patient.age + ' años' : '—' }}
              </TableCell>
              <TableCell class="tabular-nums text-muted-foreground">{{ patient.phone_primary }}</TableCell>
              <TableCell class="text-muted-foreground">{{ patient.email || 'No registrado' }}</TableCell>
              <TableCell class="text-center">
                <Badge tone="teal">{{ patient.studies_count }} estudios</Badge>
              </TableCell>
              <TableCell class="text-right">
                <div class="flex items-center justify-end gap-1">
                  <Button
                    variant="ghost"
                    size="icon"
                    @click="togglePin(patient)"
                    :title="isPinned(patient.id) ? 'Quitar de pacientes fijados' : 'Fijar paciente'"
                  >
                    <Pin
                      class="h-4 w-4"
                      :class="isPinned(patient.id) ? 'fill-teal-600 text-teal-600' : 'text-muted-foreground'"
                    />
                  </Button>
                  <Button variant="ghost" size="icon" @click="openExpediente(patient.id)" title="Expediente Clínico">
                    <FolderOpen class="h-4 w-4" />
                  </Button>
                  <Button variant="ghost" size="icon" @click="viewHistory(patient.id)" title="Ver Historial Clínico">
                    <History class="h-4 w-4" />
                  </Button>
                  <Button variant="ghost" size="icon" @click="openWizardModal(patient)" title="Editar Datos">
                    <Pencil class="h-4 w-4" />
                  </Button>
                </div>
              </TableCell>
            </TableRow>
            <TableRow v-if="patients.data.length === 0" class="hover:bg-transparent">
              <TableCell colspan="7" class="py-10 text-center text-muted-foreground">
                No hay pacientes registrados que coincidan con la búsqueda.
              </TableCell>
            </TableRow>
          </TableBody>
        </Table>

        <!-- Paginación -->
        <div class="flex items-center justify-between border-t border-border px-4 py-3">
          <span class="text-xs text-muted-foreground">
            Mostrando registros {{ patients.from || 0 }} - {{ patients.to || 0 }} de {{ patients.total }}
          </span>
          <div class="flex flex-wrap items-center gap-1">
            <button
              v-for="(link, idx) in patients.links"
              :key="idx"
              type="button"
              :disabled="!link.url"
              @click="navigatePage(link.url)"
              :class="[
                'inline-flex h-8 min-w-8 items-center justify-center rounded-md px-2 text-sm font-medium transition-colors duration-150 ease-out focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:cursor-not-allowed disabled:opacity-40',
                link.active
                  ? 'bg-primary text-primary-foreground'
                  : 'text-muted-foreground hover:bg-muted hover:text-foreground',
              ]"
              v-html="link.label"
            ></button>
          </div>
        </div>
      </Card>
    </div>

    <!-- WIZARD: alta/edición en 2 pasos -->
    <Dialog
      v-model:open="wizardModal"
      variant="modal"
      :title="patientForm.id ? 'Editar Paciente' : 'Registro de Paciente (Expediente)'"
      content-class="max-w-2xl"
    >
      <template #default="{ close }">
        <div class="flex max-h-[92vh] flex-col">
          <!-- Cabecera -->
          <div class="shrink-0 border-b border-border px-6 py-4">
            <h2 class="text-base font-semibold text-foreground">
              {{ patientForm.id ? 'Editar Paciente' : 'Registro de Paciente (Expediente)' }}
            </h2>
            <p class="mt-1 text-sm text-muted-foreground">
              {{ step === 1 ? 'Paso 1 de 2 — Datos generales del expediente.' : 'Paso 2 de 2 — Antecedentes clínicos.' }}
            </p>
          </div>

          <!-- Indicador de pasos -->
          <div class="flex shrink-0 items-center gap-6 border-b border-border bg-muted/50 px-6 py-3">
            <div class="flex items-center gap-2 text-xs font-medium" :class="step === 1 ? 'text-primary' : 'text-muted-foreground'">
              <span
                class="flex h-5 w-5 items-center justify-center rounded-full text-[11px]"
                :class="step === 1 ? 'bg-primary text-primary-foreground' : 'bg-slate-200 text-slate-500'"
              >1</span>
              DATOS GENERALES
            </div>
            <div class="h-px flex-1 bg-border"></div>
            <div class="flex items-center gap-2 text-xs font-medium" :class="step === 2 ? 'text-primary' : 'text-muted-foreground'">
              <span
                class="flex h-5 w-5 items-center justify-center rounded-full text-[11px]"
                :class="step === 2 ? 'bg-primary text-primary-foreground' : 'bg-slate-200 text-slate-500'"
              >2</span>
              ANTECEDENTES CLÍNICOS
            </div>
          </div>

          <!-- Cuerpo -->
          <div class="flex-1 overflow-y-auto px-6 py-5">
            <!-- PASO 1: GENERALES -->
            <div v-if="step === 1" class="grid grid-cols-1 gap-4 sm:grid-cols-3">
              <!-- Captura por foto de identificación (IA) -->
              <div class="sm:col-span-3 flex flex-wrap items-center gap-3 rounded-md border border-dashed border-border bg-muted/40 p-3">
                <input ref="idFileInput" type="file" accept="image/*" capture="environment" class="hidden" @change="onIdFileSelected" />
                <Button type="button" variant="secondary" :disabled="scan.loading" @click="triggerIdScan">
                  <Loader2 v-if="scan.loading" class="h-4 w-4 animate-spin" />
                  <Camera v-else class="h-4 w-4" />
                  {{ scan.loading ? 'Leyendo identificación…' : 'Escanear identificación (IA)' }}
                </Button>
                <span class="text-xs text-muted-foreground">Toma o sube una foto del INE/IFE/credencial y la IA rellena los datos.</span>
                <p v-if="scan.error" class="w-full text-xs text-rose-600">{{ scan.error }}</p>
                <p v-else-if="scan.result" class="w-full text-xs text-emerald-600">
                  Datos prellenados desde {{ scan.result.document_type }}. Revisa y corrige antes de guardar.
                </p>
              </div>
              <div class="space-y-1.5">
                <Label>Nombre(s)</Label>
                <Input v-model="patientForm.first_name" />
              </div>
              <div class="space-y-1.5">
                <Label>Apellido Paterno</Label>
                <Input v-model="patientForm.paternal_last_name" />
              </div>
              <div class="space-y-1.5">
                <Label>Apellido Materno</Label>
                <Input v-model="patientForm.maternal_last_name" />
              </div>

              <div class="space-y-1.5">
                <Label>Género</Label>
                <Select v-model="patientForm.gender">
                  <option value="M">Masculino</option>
                  <option value="F">Femenino</option>
                  <option value="O">Otro</option>
                </Select>
              </div>
              <div class="space-y-1.5">
                <Label>Fecha de Nacimiento</Label>
                <Input v-model="patientForm.birth_date" type="date" />
              </div>
              <div class="space-y-1.5">
                <Label>Estado Civil</Label>
                <Select v-model="patientForm.civil_status">
                  <option value="Soltero(a)">Soltero(a)</option>
                  <option value="Casado(a)">Casado(a)</option>
                  <option value="Divorciado(a)">Divorciado(a)</option>
                  <option value="Viudo(a)">Viudo(a)</option>
                  <option value="Unión Libre">Unión Libre</option>
                </Select>
              </div>

              <div class="space-y-1.5 sm:col-span-1">
                <Label>Celular / Teléfono Primario</Label>
                <Input v-model="patientForm.phone_primary" />
              </div>
              <div class="space-y-1.5 sm:col-span-2">
                <Label>Teléfono Secundario</Label>
                <Input v-model="patientForm.phone_secondary" />
              </div>

              <div class="space-y-1.5 sm:col-span-2">
                <Label>Correo Electrónico</Label>
                <Input v-model="patientForm.email" type="email" />
              </div>
              <div class="space-y-1.5">
                <Label>Ocupación</Label>
                <Input v-model="patientForm.occupation" />
              </div>

              <div class="space-y-1.5">
                <Label>Estado</Label>
                <Input v-model="patientForm.state" />
              </div>
              <div class="space-y-1.5 sm:col-span-2">
                <Label>Municipio</Label>
                <Input v-model="patientForm.municipality" />
              </div>

              <div class="space-y-1.5 sm:col-span-3">
                <Label>Dirección Completa (Calle, Número, Colonia)</Label>
                <Input v-model="patientForm.address" />
              </div>
            </div>

            <!-- PASO 2: ANTECEDENTES -->
            <div v-if="step === 2" class="space-y-5">
              <div class="space-y-1.5">
                <Label>Referido por / Médico Tratante</Label>
                <Input v-model="patientForm.referred_by" />
              </div>

              <div>
                <h3 class="mb-3 text-sm font-semibold text-foreground">
                  Historial Médico de Relevancia (Alergias, Prótesis, etc.)
                </h3>
                <div class="space-y-2.5">
                  <label class="flex items-center gap-2.5 text-sm text-foreground">
                    <input v-model="patientForm.medical_history.prosthesis" type="checkbox" class="cr-check" />
                    ¿Cuenta con prótesis metálicas?
                  </label>
                  <label class="flex items-center gap-2.5 text-sm text-foreground">
                    <input v-model="patientForm.medical_history.pacemaker" type="checkbox" class="cr-check" />
                    ¿Tiene marcapasos cardíaco?
                  </label>
                  <label class="flex items-center gap-2.5 text-sm text-foreground">
                    <input v-model="patientForm.medical_history.allergies" type="checkbox" class="cr-check" />
                    ¿Es alérgico a medicamentos/contraste de yodo?
                  </label>
                  <label class="flex items-center gap-2.5 text-sm text-foreground">
                    <input v-model="patientForm.medical_history.pregnancy" type="checkbox" class="cr-check" />
                    ¿Hay posibilidad de embarazo? (Mujeres)
                  </label>
                </div>
              </div>

              <div class="space-y-1.5">
                <Label>Notas Clínicas / Observaciones Adicionales</Label>
                <Textarea v-model="patientForm.medical_history.notes" rows="4" />
              </div>
            </div>
          </div>

          <!-- Pie -->
          <div class="flex shrink-0 items-center justify-end gap-2 border-t border-border px-6 py-4">
            <Button v-if="step === 2" variant="secondary" @click="step = 1">
              <ChevronLeft class="h-4 w-4" />
              Anterior
            </Button>
            <Button v-if="step === 1" variant="primary" @click="step = 2">
              Siguiente
              <ChevronRight class="h-4 w-4" />
            </Button>
            <Button v-if="step === 2" variant="primary" @click="savePatient(close)">
              <Save class="h-4 w-4" />
              Guardar Paciente
            </Button>
          </div>
        </div>
      </template>
    </Dialog>

    <!-- HISTORIAL CLÍNICO -->
    <Dialog
      v-model:open="historyModal"
      variant="modal"
      title="Historial de Estudios"
      content-class="max-w-3xl"
    >
      <template #default="{ close }">
        <div v-if="selectedHistory" class="flex max-h-[92vh] flex-col">
          <!-- Cabecera -->
          <div class="shrink-0 border-b border-border px-6 py-4">
            <h2 class="text-base font-semibold text-foreground">Historial de Estudios</h2>
            <p class="mt-1 text-sm text-muted-foreground">
              Expediente: {{ selectedHistory.patient.first_name }} {{ selectedHistory.patient.paternal_last_name }}
            </p>
          </div>

          <!-- Cuerpo -->
          <div class="flex-1 overflow-y-auto px-6 py-5">
            <div v-if="selectedHistory.studies.length === 0" class="py-10 text-center text-muted-foreground">
              Este paciente no cuenta con estudios previos en el sistema.
            </div>

            <!-- Timeline de estudios -->
            <ol v-else class="relative space-y-4 border-l border-border pl-6">
              <li
                v-for="study in selectedHistory.studies"
                :key="study.id"
                class="relative"
              >
                <span class="absolute -left-[27px] top-3 h-2.5 w-2.5 rounded-full border-2 border-card bg-primary"></span>
                <div class="rounded-lg border border-border bg-muted/40 p-4">
                  <div class="mb-2 flex items-center justify-between">
                    <span class="text-sm font-semibold text-foreground">Estudio #{{ study.id }}</span>
                    <Badge tone="teal">{{ study.branch?.name }}</Badge>
                  </div>
                  <div class="mb-2 text-xs font-medium text-muted-foreground">
                    Fecha: {{ study.study_date.substring(0, 10) }}
                  </div>

                  <div class="mb-2 flex flex-wrap items-center gap-1 text-sm text-foreground">
                    <span class="mr-1 font-medium">Servicio(s):</span>
                    <Badge v-for="type in study.study_types" :key="type.id" tone="neutral">{{ type.name }}</Badge>
                  </div>

                  <div class="mt-2 flex items-center justify-between border-t border-border pt-2">
                    <div class="text-xs text-muted-foreground">
                      Costo Total:
                      <span class="font-mono font-semibold text-foreground tabular-nums">${{ parseFloat(study.total_price).toFixed(2) }}</span>
                    </div>
                    <Badge :tone="statusTone(study.status)">Estatus: {{ study.status }}</Badge>
                  </div>
                </div>
              </li>
            </ol>
          </div>

          <!-- Pie -->
          <div class="flex shrink-0 items-center justify-end gap-2 border-t border-border px-6 py-4">
            <Button variant="secondary" @click="close">Cerrar Historial</Button>
          </div>
        </div>
      </template>
    </Dialog>
  </AppLayout>
</template>

<script>
import { router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Search, UserPlus, History, FolderOpen, Pencil, ChevronLeft, ChevronRight, Save, Camera, Loader2, Pin } from 'lucide-vue-next';
import { Card, CardContent } from '@/Components/ui/card';
import { Button } from '@/Components/ui/button';
import { Badge } from '@/Components/ui/badge';
import { Input } from '@/Components/ui/input';
import { Textarea } from '@/Components/ui/textarea';
import { Label } from '@/Components/ui/label';
import { Select } from '@/Components/ui/select';
import { Table, TableHeader, TableBody, TableRow, TableHead, TableCell } from '@/Components/ui/table';
import { Dialog } from '@/Components/ui/dialog';

export default {
  components: {
    AppLayout,
    Search, UserPlus, History, Pencil, ChevronLeft, ChevronRight, Save, Camera, Loader2, Pin,
    Card, CardContent, Button, Badge, Input, Textarea, Label, Select,
    Table, TableHeader, TableBody, TableRow, TableHead, TableCell,
    Dialog,
  },
  props: {
    patients: Object,
    filters: Object,
    // mapa { patient_id: pin_id } de los fijados del usuario actual
    // en esta página. Vacío si no hay ninguno; el botón toggle lo lee.
    pinnedPins: {
      type: Object,
      default: () => ({}),
    },
  },
  data() {
    return {
      searchForm: {
        search: this.filters.search || '',
      },
      step: 1,
      wizardModal: false,
      historyModal: false,
      selectedHistory: null,
      scan: { loading: false, error: null, result: null },

      patientForm: {
        id: null,
        first_name: '',
        paternal_last_name: '',
        maternal_last_name: '',
        gender: 'M',
        birth_date: '',
        civil_status: 'Soltero(a)',
        phone_primary: '',
        phone_secondary: '',
        email: '',
        occupation: '',
        state: 'CHIHUAHUA',
        municipality: 'CHIHUAHUA',
        address: '',
        referred_by: '',
        medical_history: {
          prosthesis: false,
          pacemaker: false,
          allergies: false,
          pregnancy: false,
          notes: ''
        }
      }
    };
  },
  methods: {
    formatDate(dateStr) {
      if (!dateStr) return '';
      const d = new Date(dateStr);
      return d.toLocaleDateString('es-MX', {
        year: 'numeric',
        month: 'short',
        day: 'numeric'
      });
    },
    // Solo presentación: tono del badge según el valor real de gender (texto o código heredado).
    genderTone(gender) {
      const g = (gender || '').toLowerCase();
      if (g === 'femenino' || g === 'f') return 'rose';
      if (g === 'masculino' || g === 'm') return 'sky';
      return 'neutral';
    },
    // Solo presentación: tono del badge de estatus del estudio.
    statusTone(status) {
      const s = (status || '').toLowerCase();
      if (s.includes('pag') || s.includes('entrega') || s.includes('finaliz')) return 'emerald';
      if (s.includes('cancel')) return 'rose';
      if (s.includes('pend')) return 'amber';
      return 'sky';
    },
    logout() {
      router.post('/logout');
    },
    searchPatients() {
      router.get('/patients', { search: this.searchForm.search }, { preserveState: true });
    },
    navigatePage(url) {
      if (url) {
        router.get(url, {}, { preserveState: true });
      }
    },
    openWizardModal(patient = null) {
      this.step = 1;
      if (patient) {
        this.patientForm.id = patient.id;
        this.patientForm.first_name = patient.first_name;
        this.patientForm.paternal_last_name = patient.paternal_last_name;
        this.patientForm.maternal_last_name = patient.maternal_last_name || '';
        this.patientForm.gender = patient.gender;
        this.patientForm.birth_date = patient.birth_date ? patient.birth_date.substring(0, 10) : '';
        this.patientForm.civil_status = patient.civil_status || 'Soltero(a)';
        this.patientForm.phone_primary = patient.phone_primary;
        this.patientForm.phone_secondary = patient.phone_secondary || '';
        this.patientForm.email = patient.email || '';
        this.patientForm.occupation = patient.occupation || '';
        this.patientForm.state = patient.state || 'CHIHUAHUA';
        this.patientForm.municipality = patient.municipality || 'CHIHUAHUA';
        this.patientForm.address = patient.address || '';
        this.patientForm.referred_by = patient.referred_by || '';
        this.patientForm.medical_history = patient.medical_history || {
          prosthesis: false,
          pacemaker: false,
          allergies: false,
          pregnancy: false,
          notes: ''
        };
      } else {
        this.patientForm.id = null;
        this.patientForm.first_name = '';
        this.patientForm.paternal_last_name = '';
        this.patientForm.maternal_last_name = '';
        this.patientForm.gender = 'M';
        this.patientForm.birth_date = '';
        this.patientForm.civil_status = 'Soltero(a)';
        this.patientForm.phone_primary = '';
        this.patientForm.phone_secondary = '';
        this.patientForm.email = '';
        this.patientForm.occupation = '';
        this.patientForm.state = 'CHIHUAHUA';
        this.patientForm.municipality = 'CHIHUAHUA';
        this.patientForm.address = '';
        this.patientForm.referred_by = '';
        this.patientForm.medical_history = {
          prosthesis: false,
          pacemaker: false,
          allergies: false,
          pregnancy: false,
          notes: ''
        };
      }
      this.wizardModal = true;
    },
    savePatient(close) {
      router.post('/patients', this.patientForm, {
        onSuccess: () => {
          if (typeof close === 'function') close();
          else this.wizardModal = false;
        }
      });
    },
    triggerIdScan() {
      this.scan.error = null;
      this.$refs.idFileInput?.click();
    },
    async onIdFileSelected(e) {
      const file = e.target.files?.[0];
      if (!file) return;
      this.scan = { loading: true, error: null, result: null };
      try {
        const fd = new FormData();
        fd.append('image', file);
        const xsrf = decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/) || [])[1] || '');
        const res = await fetch('/patients/scan-id', {
          method: 'POST',
          headers: { 'X-XSRF-TOKEN': xsrf, Accept: 'application/json' },
          body: fd,
          credentials: 'same-origin',
        });
        const data = await res.json();
        if (!res.ok) {
          this.scan.error = data.error || 'No se pudo leer la identificación.';
          return;
        }
        // Prellenar solo los campos detectados; el usuario revisa y corrige antes de guardar.
        const f = data.fields || {};
        ['first_name', 'paternal_last_name', 'maternal_last_name', 'gender', 'birth_date', 'state', 'municipality', 'address']
          .forEach((k) => { if (f[k]) this.patientForm[k] = f[k]; });
        this.scan.result = data;
      } catch (err) {
        this.scan.error = 'Error de red al escanear la identificación.';
      } finally {
        this.scan.loading = false;
        e.target.value = '';
      }
    },
    // ¿está fijado el paciente por el usuario actual?
    isPinned(patientId) {
      return !!(this.pinnedPins && this.pinnedPins[patientId]);
    },
    // fijar/desfijar desde la lista. El controlador ancla la operación a
    // Auth (sin IDOR) y devuelve back(): Inertia re-renderiza con pinnedPins
    // fresco, así el botón refleja el nuevo estado sin recarga completa.
    togglePin(patient) {
      const pinId = this.pinnedPins?.[patient.id];
      if (pinId) {
        router.delete(`/pinned-patients/${pinId}`, { preserveScroll: true });
      } else {
        router.post(`/patients/${patient.id}/pin`, {}, { preserveScroll: true });
      }
    },
    openExpediente(id) {
      router.get(`/patients/${id}/expediente`);
    },
    viewHistory(patientId) {
      fetch(`/patients/history?id=${patientId}`)
        .then(res => res.json())
        .then(data => {
          this.selectedHistory = data;
          this.historyModal = true;
        });
    }
  }
};
</script>

<style scoped>
/* Checkbox sobrio con acento teal. */
.cr-check {
  height: 1rem;
  width: 1rem;
  border-radius: 4px;
  accent-color: var(--primary);
  cursor: pointer;
}
</style>
