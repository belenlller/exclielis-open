<template>
  <Head title="Iniciar sesión" />
  <div class="font-sans min-h-screen lg:grid lg:grid-cols-[1.1fr_1fr]">
    <!-- Panel de marca (izquierda, solo desktop) — extraído a componente reutilizable -->
    <AuthBrandPanel />

    <!-- Formulario (derecha) -->
    <div class="flex items-center justify-center bg-[#f8fafc] px-4 py-12">
      <div class="w-full max-w-sm cr-rise">
        <!-- Marca compacta (visible en móvil) + encabezado -->
        <div class="mb-7">
          <div class="mb-5 flex items-center gap-2.5 lg:hidden">
            <div class="flex h-9 w-9 items-center justify-center rounded-lg bg-teal-600">
              <Radiation class="h-5 w-5 text-white" />
            </div>
            <span class="text-sm font-semibold text-slate-900">{{ brandName }}</span>
          </div>
          <h1 class="text-2xl font-semibold tracking-tight text-slate-900">Inicia sesión</h1>
          <p class="mt-1 text-sm text-slate-500">Ingresa con tu cuenta del sistema.</p>
        </div>

        <!-- Confirmación tras restablecer la contraseña -->
        <div v-if="status"
          class="mb-4 flex items-start gap-2.5 rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2.5 text-sm text-emerald-700">
          <CheckCircle2 class="mt-0.5 h-4 w-4 shrink-0" />
          <span>{{ status }}</span>
        </div>

        <form class="space-y-4" @submit.prevent="submit">
          <div class="space-y-1.5">
            <Label for="email">Correo electrónico</Label>
            <div class="relative">
              <Mail class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
              <Input id="email" v-model="form.email" type="email" autocomplete="email" required
                placeholder="nombre@laboratorio.com" :invalid="!!form.errors.email" class="pl-9" />
            </div>
            <p v-if="form.errors.email" class="flex items-center gap-1.5 text-xs text-rose-600">
              <AlertCircle class="h-3.5 w-3.5" /> {{ form.errors.email }}
            </p>
          </div>

          <div class="space-y-1.5">
            <div class="flex items-center justify-between">
              <Label for="password">Contraseña</Label>
              <Link href="/forgot-password"
                class="text-xs font-medium text-teal-700 transition-colors duration-150 hover:text-teal-800 focus-visible:outline-none focus-visible:rounded focus-visible:ring-2 focus-visible:ring-ring">
                ¿Olvidaste tu contraseña?
              </Link>
            </div>
            <div class="relative">
              <Lock class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
              <Input id="password" v-model="form.password" :type="showPassword ? 'text' : 'password'"
                autocomplete="current-password" required placeholder="••••••••"
                :invalid="!!form.errors.password" class="px-9" />
              <button type="button" @click="showPassword = !showPassword"
                :aria-label="showPassword ? 'Ocultar contraseña' : 'Mostrar contraseña'"
                class="absolute right-2.5 top-1/2 -translate-y-1/2 rounded p-1 text-slate-400 transition-colors duration-150 hover:text-slate-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">
                <EyeOff v-if="showPassword" class="h-4 w-4" />
                <Eye v-else class="h-4 w-4" />
              </button>
            </div>
            <p v-if="form.errors.password" class="flex items-center gap-1.5 text-xs text-rose-600">
              <AlertCircle class="h-3.5 w-3.5" /> {{ form.errors.password }}
            </p>
          </div>

          <label class="flex cursor-pointer items-center gap-2 text-sm text-slate-600 select-none">
            <input v-model="form.remember" type="checkbox"
              class="h-4 w-4 rounded border-slate-300 accent-teal-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" />
            Recordarme
          </label>

          <Button type="submit" class="w-full" :disabled="form.processing">
            <Loader2 v-if="form.processing" class="h-4 w-4 animate-spin" />
            <span>{{ form.processing ? 'Iniciando…' : 'Iniciar sesión' }}</span>
            <ArrowRight v-if="!form.processing" class="h-4 w-4" />
          </Button>
        </form>

        <div v-if="testingAccounts.length" class="my-5 flex items-center gap-3">
          <span class="h-px flex-1 bg-slate-200"></span>
          <span class="text-xs font-medium uppercase tracking-wide text-slate-400">Accesos rápidos de prueba</span>
          <span class="h-px flex-1 bg-slate-200"></span>
        </div>

        <div v-if="testingAccounts.length" class="grid grid-cols-2 gap-2">
          <button v-for="role in testingAccounts" :key="role.email" type="button"
            @click="quickLogin(role.email, role.password)" :disabled="form.processing"
            class="inline-flex items-center justify-center gap-2 rounded-md border border-slate-200 bg-white px-3 py-2 text-sm font-medium text-slate-700 transition-colors duration-150 ease-out hover:border-slate-300 hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:pointer-events-none disabled:opacity-50">
            <User class="h-4 w-4 text-slate-400" />
            {{ role.name }}
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, ref } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import {
  Radiation, Mail, Lock, Eye, EyeOff, AlertCircle,
  ArrowRight, User, Loader2, CheckCircle2,
} from 'lucide-vue-next';
import AuthBrandPanel from '@/Components/AuthBrandPanel.vue';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';

const showPassword = ref(false);

const page = usePage();
const status = computed(() => page.props.flash?.status);
// Marca white-label desde el shared prop de Inertia (config/branding.php).
const brandName = computed(() => page.props.branding?.name ?? 'Laboratorio Clínico');

const form = useForm({
  email: '',
  password: '',
  remember: false,
});

// Roles de prueba: un acceso por rol de la matriz de permisos
// para validar qué ve cada quien. Solo entorno de pruebas.
// Revisión 2026-11-23: solo con el servidor de desarrollo de Vite (`npm run dev`). En `npm run build`
// `import.meta.env.DEV` vale false, el arreglo queda vacío y estas credenciales ya no viajan en el
// bundle de producción (antes cualquiera las leía en el JS del login de un servidor real).
const testingAccounts = import.meta.env.DEV ? [
  { name: 'Admin', email: 'admin@lis.test', password: 'password' },
  { name: 'Administrativo', email: 'recep@lis.test', password: 'password' },
  { name: 'Recepción', email: 'recepcion@lis.test', password: 'password' },
  { name: 'Médico', email: 'validador@lis.test', password: 'password' },
  { name: 'Técnico', email: 'tecnico@lis.test', password: 'password' },
  { name: 'Capturista', email: 'captura@lis.test', password: 'password' },
] : [];

const quickLogin = (email, password) => {
  form.email = email;
  form.password = password;
  submit();
};

const submit = () => {
  form.post('/login', {
    onFinish: () => form.reset('password'),
  });
};
</script>
