<template>
  <Head title="Mis estudios" />
  <!-- Standalone: vista propia del paciente (light mode). -->
  <div class="app-shell font-sans flex min-h-screen flex-col bg-background text-foreground">
    <!-- Header -->
    <header class="border-b border-border bg-card">
      <div class="mx-auto flex h-14 max-w-6xl items-center gap-3 px-4 sm:px-6">
        <div class="flex h-9 w-9 items-center justify-center rounded-md bg-teal-600/10">
          <Radiation class="h-5 w-5 text-teal-600" />
        </div>
        <div class="min-w-0 leading-tight">
          <p class="truncate text-sm font-semibold text-foreground">{{ brandName }}</p>
          <p class="text-xs text-muted-foreground">Portal de pacientes</p>
        </div>

        <div class="ml-auto flex items-center gap-3">
          <span v-if="patient" class="hidden items-center gap-1.5 text-sm text-muted-foreground sm:flex">
            <UserCircle class="h-4 w-4" />
            <span class="font-medium text-foreground">{{ patient.full_name }}</span>
          </span>
          <Button variant="secondary" size="sm" @click="logout">
            <LogOut class="h-4 w-4" />
            Cerrar sesión
          </Button>
        </div>
      </div>
    </header>

    <main class="mx-auto w-full max-w-6xl flex-1 px-4 py-6 sm:px-6">
      <!-- Mensaje de éxito -->
      <div
        v-if="successMessage"
        class="mb-6 flex items-start gap-2 rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2.5 text-sm text-emerald-700"
        role="status"
      >
        <CheckCircle2 class="mt-0.5 h-4 w-4 shrink-0" />
        <span>{{ successMessage }}</span>
      </div>

      <!-- Banner de bienvenida -->
      <Card class="mb-6 cr-rise border-slate-700 bg-slate-900">
        <CardContent class="p-6">
          <p class="text-xs font-medium uppercase tracking-wide text-teal-400">Expediente clínico digital</p>
          <h1 class="mt-1 text-2xl font-semibold text-white">Bienvenido, {{ patient.full_name }}</h1>
          <p class="mt-2 max-w-2xl text-sm text-slate-300">
            Consulte el historial de sus estudios de laboratorio y descargue de manera oficial los reportes médicos autorizados.
          </p>
        </CardContent>
      </Card>

      <!-- Historial de estudios -->
      <Card class="cr-rise">
        <CardHeader class="border-b border-border pb-4">
          <CardTitle class="flex items-center gap-2 text-base">
            <History class="h-4 w-4 text-teal-600" />
            Historial de estudios clínicos
          </CardTitle>
        </CardHeader>

        <CardContent class="p-0">
          <div v-if="studies.length > 0" class="overflow-x-auto">
            <table class="w-full text-sm">
              <thead>
                <tr class="border-b border-border text-left text-xs uppercase tracking-wide text-muted-foreground">
                  <th class="px-4 py-3 font-medium">Fecha de estudio</th>
                  <th class="px-4 py-3 font-medium">Estudio realizado</th>
                  <th class="px-4 py-3 font-medium">Sucursal</th>
                  <th class="px-4 py-3 font-medium">Estado del reporte</th>
                  <th class="px-4 py-3 text-right font-medium">Acciones</th>
                </tr>
              </thead>
              <tbody>
                <tr
                  v-for="study in studies"
                  :key="study.id"
                  class="border-b border-border transition-colors duration-150 hover:bg-muted"
                  :class="{ 'bg-teal-50/60': highlightStudyId == study.id }"
                >
                  <td class="whitespace-nowrap px-4 py-3 font-medium text-foreground">
                    {{ formatDate(study.study_date) }}
                  </td>
                  <td class="px-4 py-3">
                    <div class="flex flex-wrap gap-1">
                      <Badge v-for="type in study.study_types" :key="type.id" tone="teal">
                        {{ type.name }}
                      </Badge>
                    </div>
                  </td>
                  <td class="px-4 py-3">
                    <span class="inline-flex items-center gap-1 text-muted-foreground">
                      <MapPin class="h-3.5 w-3.5" />
                      {{ study.branch?.name }}
                    </span>
                  </td>
                  <td class="px-4 py-3">
                    <Badge v-if="hasApprovedReport(study)" tone="emerald" class="gap-1">
                      <BadgeCheck class="h-3.5 w-3.5" />
                      Autorizado y firmado
                    </Badge>
                    <Badge v-else tone="amber" class="gap-1">
                      <Clock class="h-3.5 w-3.5" />
                      En proceso de dictamen
                    </Badge>
                  </td>
                  <td class="px-4 py-3 text-right">
                    <div class="flex flex-col items-end gap-1.5">
                      <Button
                        v-if="hasApprovedReport(study)"
                        size="sm"
                        @click="downloadReport(study.id)"
                      >
                        <FileText class="h-4 w-4" />
                        Descargar PDF
                      </Button>
                      <Button
                        v-if="hasAnalyteResults(study)"
                        size="sm"
                        variant="outline"
                        @click="downloadAnalyteResults(study.id)"
                      >
                        <FlaskConical class="h-4 w-4" />
                        Resultados de laboratorio
                      </Button>
                      <span v-if="!hasApprovedReport(study) && !hasAnalyteResults(study)" class="text-xs text-muted-foreground">
                        Disponible próximamente
                      </span>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <!-- Estado vacío -->
          <div v-else class="flex flex-col items-center px-4 py-14 text-center">
            <div class="mb-4 flex h-16 w-16 items-center justify-center rounded-full bg-teal-600/10">
              <ClipboardList class="h-8 w-8 text-teal-600" />
            </div>
            <h3 class="text-base font-semibold text-foreground">No se encontraron estudios</h3>
            <p class="mt-1 max-w-sm text-sm text-muted-foreground">
              Aún no cuenta con registros de estudios completados o aprobados en esta sucursal.
            </p>
          </div>
        </CardContent>
      </Card>
    </main>

    <!-- Footer -->
    <footer class="mt-auto border-t border-border bg-card py-6 text-center">
      <p class="text-xs font-semibold text-foreground">{{ brandName }}</p>
      <p class="mt-1 text-xs text-muted-foreground">
        © 2026 Todos los derechos reservados.
      </p>
    </footer>
  </div>
</template>

<script>
import { computed } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { Head } from '@inertiajs/vue3';
import {
  Radiation, UserCircle, LogOut, History, MapPin, BadgeCheck,
  Clock, FileText, ClipboardList, CheckCircle2, FlaskConical,
} from 'lucide-vue-next';
import { Card, CardHeader, CardTitle, CardContent } from '@/Components/ui/card';
import { Button } from '@/Components/ui/button';
import { Badge } from '@/Components/ui/badge';

export default {
  components: {
    Head, Radiation, UserCircle, LogOut, History, MapPin, BadgeCheck,
    Clock, FileText, ClipboardList, CheckCircle2, FlaskConical,
    Card, CardHeader, CardTitle, CardContent, Button, Badge,
  },
  props: {
    patient: Object,
    studies: Array,
    highlightStudyId: [Number, String],
    successMessage: String,
  },
  setup() {
    // Marca white-label desde el shared prop de Inertia (config/branding.php).
    const page = usePage();
    return {
      brandName: computed(() => page.props.branding?.name ?? 'Laboratorio Clínico'),
    };
  },
  methods: {
    logout() {
      router.post('/resultados/logout');
    },
    formatDate(dateStr) {
      if (!dateStr) return '';
      const date = new Date(dateStr);
      return date.toLocaleDateString('es-MX', {
        day: '2-digit',
        month: 'long',
        year: 'numeric'
      });
    },
    hasApprovedReport(study) {
      return study.interpretations && study.interpretations.length > 0;
    },
    // Bandera resuelta server-side: el backend ya aplicó el gate de estado entregable
    // y la existencia de resultado vigente. El Vue no reimplementa la regla.
    hasAnalyteResults(study) {
      return study.has_analyte_results === true;
    },
    downloadReport(studyId) {
      window.open(`/resultados/pdf/${studyId}`, '_blank');
    },
    downloadAnalyteResults(studyId) {
      window.open(`/resultados/analitos/${studyId}/pdf`, '_blank');
    }
  }
};
</script>
