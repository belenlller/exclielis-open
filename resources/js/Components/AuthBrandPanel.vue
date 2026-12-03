<template>
  <!-- Panel de marca (izquierda, solo desktop) — la única zona oscura.
       Extraído de Login.vue para reutilizarlo en las vistas de recuperación de contraseña. -->
  <div class="relative hidden lg:flex flex-col justify-between overflow-hidden bg-slate-900 p-12 text-white">
    <div class="pointer-events-none absolute -right-32 -top-32 h-80 w-80 rounded-full bg-teal-500/[0.07] blur-3xl"></div>

    <div class="relative flex items-center gap-3">
      <div class="flex h-10 w-10 items-center justify-center rounded-lg bg-teal-600">
        <FlaskConical class="h-5 w-5 text-white" />
      </div>
      <span class="text-sm font-semibold uppercase tracking-wide text-slate-100">{{ brandName }}</span>
    </div>

    <div class="relative max-w-md">
      <h2 class="text-3xl font-semibold leading-[1.15] tracking-tight">
        La plataforma clínica para tu {{ brandTagline }}.
      </h2>
      <p class="mt-4 text-[15px] leading-relaxed text-slate-400">
        Recepción, cobro, interpretaciones, reportes y agenda — en un solo lugar, rápido y ordenado.
      </p>
      <ul class="mt-8 space-y-3 text-sm text-slate-300">
        <li class="flex items-center gap-2.5"><Check class="h-4 w-4 text-teal-400" /> Cobro y caja en tiempo real</li>
        <li class="flex items-center gap-2.5"><Check class="h-4 w-4 text-teal-400" /> Reportes: Sábana y Corte de caja</li>
        <li class="flex items-center gap-2.5"><Check class="h-4 w-4 text-teal-400" /> Interpretaciones y resultados</li>
      </ul>
    </div>

    <p class="relative text-xs text-slate-500">© {{ brandName }} · Plataforma clínica</p>
  </div>
</template>

<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { FlaskConical, Check } from 'lucide-vue-next';

// Marca white-label desde el shared prop de Inertia (config/branding.php), nunca hardcodeada.
// El descriptor de dominio (giro) también sale de config: un LIS lee su giro de la marca, no lo hardcodea.
const page = usePage();
const brandName = computed(() => page.props.branding?.name ?? 'Laboratorio Clínico');
const brandTagline = computed(() => (page.props.branding?.tagline ?? 'Laboratorio Clínico').toLowerCase());
</script>
