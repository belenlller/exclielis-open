<script setup>
import { ref, computed } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import {
  LayoutDashboard, Calendar, ClipboardList, FileText, Users, FolderCog,
  Wallet, BarChart3, Warehouse, Megaphone, FileCheck2,
  ChevronLeft, ChevronRight, LogOut, PanelLeft, Activity, Pin, X,
} from 'lucide-vue-next';
import { cn } from '@/lib/utils';

const page = usePage();
const rail = ref(false);

const user = computed(() => page.props.auth?.user);
// Marca white-label desde el shared prop de Inertia (config/branding.php), nunca hardcodeada.
const brandName = computed(() => page.props.branding?.name ?? 'Laboratorio Clínico');
const branches = computed(() => page.props.catalogs?.branches || page.props.branches || []);
const selectedBranch = ref(user.value?.branch_id ?? null);

// Navegación — iconos Lucide con propósito.
// `can` = clave de permiso; si está presente, el ítem solo se muestra si el rol lo tiene.
const navItems = [
  { title: 'Inicio', icon: LayoutDashboard, path: '/dashboard' },
  { title: 'Agenda', icon: Calendar, path: '/agenda', can: 'agenda' },
  { title: 'Lista de Trabajo', icon: ClipboardList, path: '/main', can: 'worklist' },
  { title: 'Procedimientos', icon: FileText, path: '/interpretations', can: 'interpretaciones' },
  { title: 'Pacientes', icon: Users, path: '/patients', can: 'pacientes' },
  { title: 'Catálogos', icon: FolderCog, path: '/catalogs', can: 'catalogos' },
  { title: 'Finanzas', icon: Wallet, path: '/finances', can: 'finanzas' },
  { title: 'Reportes', icon: BarChart3, path: '/reports', can: 'reportes' },
  { title: 'Inventarios', icon: Warehouse, path: '/inventory', can: 'inventario' },
  { title: 'Marketing', icon: Megaphone, path: '/marketing', can: 'marketing' },
  { title: 'Doc. Legales', icon: FileCheck2, path: '/documentoslegales', can: 'legales' },
  { title: 'Créditos IA', icon: Activity, path: '/ai-credits', adminOnly: true },
];

// Filtra por permisos del backend. Sin `can` = visible para todo autenticado.
// `adminOnly` = solo rol ADMIN (1) mientras la autorización migra a Policies/Gates.
const perms = computed(() => page.props.auth?.can ?? {});
const visibleNavItems = computed(() => navItems.filter(
  (i) => (!i.can || perms.value[i.can]) && (!i.adminOnly || user.value?.role === 1),
));

const currentPath = computed(() => page.url.split('?')[0]);
const isActive = (path) =>
  path === '/dashboard' ? currentPath.value === '/dashboard' : currentPath.value.startsWith(path);

const currentTitle = computed(() => navItems.find((i) => isActive(i.path))?.title ?? 'Panel');

const userInitials = computed(() => {
  const n = user.value?.name?.trim() ?? '';
  const parts = n.split(/\s+/);
  return ((parts[0]?.[0] ?? 'U') + (parts[1]?.[0] ?? '')).toUpperCase();
});

const userBranchName = computed(() => {
  if (!user.value?.branch_id) return 'Corporativo';
  return branches.value.find((b) => b.id === user.value.branch_id)?.name ?? 'Sucursal';
});

const navigate = (path) => router.get(path, {}, { preserveState: true, preserveScroll: true });
const logout = () => router.post('/logout');

// --- Pacientes fijados: atajo omnipresente en el header ---------------
// Solo el personal que puede ver Pacientes ve el atajo (mismo gate que el endpoint).
const canSeePinned = computed(() => !!perms.value.pacientes);

// Chip por nivel de seguimiento; el color llega ya resuelto del backend (fuente única).
const pinChipClass = {
  rose: 'bg-rose-50 text-rose-700',
  amber: 'bg-amber-50 text-amber-700',
  teal: 'bg-teal-50 text-teal-700',
  slate: 'bg-slate-100 text-slate-600',
};

const pinnedOpen = ref(false);
const pinnedLoading = ref(false);
const pinnedPatients = ref([]);
const pinnedCount = ref(0);

// Carga bajo demanda (al montar y al abrir el menú). Fail-silent: un atajo roto
// nunca debe tumbar el layout.
const refreshPinned = async () => {
  if (!canSeePinned.value) return;
  pinnedLoading.value = true;
  try {
    const res = await fetch('/pinned-patients', {
      headers: { Accept: 'application/json' },
      credentials: 'same-origin',
    });
    if (!res.ok) return;
    const data = await res.json();
    pinnedPatients.value = data.patients ?? [];
    pinnedCount.value = data.count ?? 0;
  } catch {
    // silencio deliberado
  } finally {
    pinnedLoading.value = false;
  }
};

const togglePinned = () => {
  pinnedOpen.value = !pinnedOpen.value;
  if (pinnedOpen.value) refreshPinned();
};

const goToPatient = (patientId) => {
  pinnedOpen.value = false;
  router.get(`/patients/${patientId}/expediente`);
};

const unpin = (pinId) => {
  router.delete(`/pinned-patients/${pinId}`, {
    preserveScroll: true,
    preserveState: true,
    onSuccess: () => refreshPinned(),
  });
};

if (canSeePinned.value) refreshPinned();
const changeBranch = () =>
  router.get(currentPath.value, { branch_id: selectedBranch.value }, { preserveState: true, preserveScroll: true });
</script>

<template>
  <div class="app-shell flex min-h-screen">
    <!-- Sidebar (única zona oscura, slate-900) -->
    <aside
      :class="cn(
        'flex shrink-0 flex-col border-r border-nav-2 bg-nav text-slate-300 transition-[width] duration-150 ease-out',
        rail ? 'w-16' : 'w-64',
      )"
    >
      <!-- Marca -->
      <div class="flex h-16 items-center gap-3 px-4">
        <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-md bg-primary text-primary-foreground">
          <Activity class="h-5 w-5" />
        </div>
        <div v-show="!rail" class="leading-tight">
          <div class="text-sm font-semibold text-white">{{ brandName }}</div>
          <div class="text-[11px] font-medium tracking-wide text-teal-400">Plataforma clínica</div>
        </div>
      </div>

      <!-- Perfil -->
      <div v-if="user" class="mx-3 mb-2 flex items-center gap-3 rounded-lg bg-nav-2/60 px-3 py-2.5" :class="{ 'justify-center': rail }">
        <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-primary text-xs font-semibold text-white">
          {{ userInitials }}
        </div>
        <div v-show="!rail" class="min-w-0">
          <div class="truncate text-sm font-medium text-white" :title="user.name">{{ user.name }}</div>
          <div class="mt-0.5 flex items-center gap-1.5">
            <span class="rounded bg-teal-500/15 px-1.5 py-0.5 text-[11px] font-medium text-teal-300">{{ user.role_label }}</span>
            <span class="truncate text-[11px] text-slate-400">{{ userBranchName }}</span>
          </div>
        </div>
      </div>

      <!-- Navegación -->
      <nav class="flex-1 space-y-0.5 px-2 py-2">
        <button
          v-for="item in visibleNavItems"
          :key="item.path"
          type="button"
          @click="navigate(item.path)"
          :title="rail ? item.title : undefined"
          :class="cn(
            'group flex w-full items-center gap-3 rounded-md px-3 py-2 text-sm font-medium transition-colors duration-150 ease-out',
            'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-1 focus-visible:ring-offset-nav',
            isActive(item.path)
              ? 'bg-nav-2 text-white'
              : 'text-slate-300 hover:bg-white/5 hover:text-white',
            rail && 'justify-center',
          )"
        >
          <span :class="cn('flex items-center', isActive(item.path) && '-ml-px border-l-2 border-primary pl-2.5')">
            <component :is="item.icon" class="h-[18px] w-[18px] shrink-0" />
          </span>
          <span v-show="!rail" class="truncate">{{ item.title }}</span>
        </button>
      </nav>

      <!-- Pie: colapsar + logout -->
      <div class="space-y-0.5 border-t border-nav-2 px-2 py-2">
        <button
          type="button"
          @click="rail = !rail"
          class="flex w-full items-center gap-3 rounded-md px-3 py-2 text-xs font-medium text-slate-400 transition-colors hover:bg-white/5 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
          :class="{ 'justify-center': rail }"
        >
          <ChevronRight v-if="rail" class="h-4 w-4" />
          <ChevronLeft v-else class="h-4 w-4" />
          <span v-show="!rail">Contraer menú</span>
        </button>
        <button
          type="button"
          @click="logout"
          class="flex w-full items-center gap-3 rounded-md px-3 py-2 text-xs font-medium text-rose-300 transition-colors hover:bg-rose-500/10 hover:text-rose-200 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-400"
          :class="{ 'justify-center': rail }"
        >
          <LogOut class="h-4 w-4" />
          <span v-show="!rail">Cerrar sesión</span>
        </button>
      </div>
    </aside>

    <!-- Columna principal -->
    <div class="flex min-w-0 flex-1 flex-col">
      <!-- Topbar -->
      <header class="flex h-16 shrink-0 items-center gap-3 border-b border-border bg-card px-6">
        <button
          type="button"
          @click="rail = !rail"
          class="flex h-9 w-9 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
        >
          <PanelLeft class="h-[18px] w-[18px]" />
        </button>
        <h1 class="text-base font-semibold text-foreground">{{ currentTitle }}</h1>

        <div class="ml-auto flex items-center gap-3">
          <!-- Pacientes fijados: atajo omnipresente, en TODAS las pantallas -->
          <div v-if="canSeePinned" class="relative">
            <button
              type="button"
              @click="togglePinned"
              :title="`Pacientes fijados (${pinnedCount})`"
              aria-label="Pacientes fijados"
              class="relative flex h-9 w-9 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
            >
              <Pin class="h-[18px] w-[18px] text-teal-600" />
              <span
                v-if="pinnedCount > 0"
                class="absolute -right-1 -top-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-teal-600 px-1 text-[10px] font-semibold leading-none text-white"
              >{{ pinnedCount > 99 ? '99+' : pinnedCount }}</span>
            </button>

            <!-- Overlay para cerrar al hacer clic fuera -->
            <button
              v-if="pinnedOpen"
              type="button"
              tabindex="-1"
              aria-hidden="true"
              class="fixed inset-0 z-40 cursor-default"
              @click="pinnedOpen = false"
            />

            <!-- Menú desplegable -->
            <div
              v-if="pinnedOpen"
              class="absolute right-0 z-50 mt-2 w-80 overflow-hidden rounded-lg border border-border bg-card shadow-lg"
            >
              <div class="flex items-center justify-between border-b border-border px-4 py-2.5">
                <span class="flex items-center gap-2 text-sm font-semibold text-foreground">
                  <Pin class="h-4 w-4 text-teal-600" /> Pacientes fijados
                </span>
                <button
                  type="button"
                  @click="navigate('/patients'); pinnedOpen = false"
                  class="text-xs font-medium text-teal-700 hover:underline"
                >Ver todos</button>
              </div>

              <div class="max-h-80 overflow-y-auto">
                <p v-if="pinnedLoading" class="px-4 py-4 text-center text-sm text-muted-foreground">Cargando…</p>
                <p v-else-if="!pinnedPatients.length" class="px-4 py-6 text-center text-sm text-muted-foreground">
                  No tienes pacientes fijados.
                </p>
                <ul v-else class="divide-y divide-border">
                  <li
                    v-for="p in pinnedPatients"
                    :key="p.id"
                    class="group flex items-center gap-3 px-4 py-2.5 hover:bg-muted"
                  >
                    <button
                      type="button"
                      @click="goToPatient(p.patient_id)"
                      class="flex min-w-0 flex-1 items-center gap-3 text-left"
                    >
                      <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-teal-50 text-[11px] font-semibold text-teal-700">
                        {{ (p.name || '?').split(/\s+/).map((w) => w[0]).slice(0, 2).join('').toUpperCase() }}
                      </span>
                      <span class="min-w-0">
                        <span class="block truncate text-sm font-medium text-foreground">{{ p.name }}</span>
                        <span :class="cn('mt-0.5 inline-block rounded px-1.5 py-0.5 text-[11px] font-medium', pinChipClass[p.color] || pinChipClass.slate)">
                          {{ p.status }}
                        </span>
                        <span v-if="p.reason" class="ml-1 truncate text-[11px] text-muted-foreground">· {{ p.reason }}</span>
                      </span>
                    </button>
                    <button
                      type="button"
                      @click="unpin(p.id)"
                      :title="`Quitar a ${p.name} de fijados`"
                      class="shrink-0 rounded p-1 text-muted-foreground opacity-0 transition-opacity hover:bg-rose-50 hover:text-rose-600 focus-visible:opacity-100 group-hover:opacity-100"
                    >
                      <X class="h-4 w-4" />
                    </button>
                  </li>
                </ul>
              </div>

              <!-- Pie: fijar un nuevo paciente (contrato del patrón transversal) -->
              <div class="border-t border-border px-2 py-1.5">
                <button
                  type="button"
                  @click="navigate('/patients'); pinnedOpen = false"
                  class="flex w-full items-center gap-2 rounded-md px-2 py-1.5 text-sm font-medium text-teal-700 hover:bg-teal-50"
                >
                  <Pin class="h-4 w-4" /> Fijar nuevo paciente
                </button>
              </div>
            </div>
          </div>

          <!-- Selector de sucursal global (solo Admin) -->
          <select
            v-if="user?.role === 1 && branches.length"
            v-model="selectedBranch"
            @change="changeBranch"
            class="h-9 rounded-md border border-input bg-card px-3 text-sm text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
          >
            <option :value="null">Todas las sucursales</option>
            <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.name }}</option>
          </select>
          <span class="hidden text-sm text-muted-foreground md:block">{{ user?.name }}</span>
          <span class="rounded-md bg-teal-50 px-2 py-1 text-xs font-medium text-teal-700">{{ userBranchName }}</span>
        </div>
      </header>

      <!-- Contenido -->
      <main class="flex-1 overflow-y-auto bg-background p-6">
        <slot />
      </main>
    </div>
  </div>
</template>
