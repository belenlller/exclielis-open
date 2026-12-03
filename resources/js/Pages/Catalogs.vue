<template>
  <AppLayout>
    <div class="mx-auto max-w-[1400px] space-y-6">
      <!-- Mensajes de éxito / error -->
      <div
        v-if="successMessage"
        class="flex items-start gap-2 rounded-md border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700 cr-rise"
        role="status"
      >
        <CheckCircle2 class="mt-0.5 h-4 w-4 shrink-0" />
        <span>{{ successMessage }}</span>
      </div>
      <div
        v-if="errorMessage"
        class="flex items-start gap-2 rounded-md border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700 cr-rise"
        role="alert"
      >
        <AlertTriangle class="mt-0.5 h-4 w-4 shrink-0" />
        <span>{{ errorMessage }}</span>
      </div>

      <!-- Encabezado -->
      <div>
        <h1 class="text-xl font-semibold text-foreground">Catálogos y Configuración</h1>
        <p class="mt-1 text-sm text-muted-foreground">
          Servicios, convenios, dependencias, usuarios y PINs de cobro.
        </p>
      </div>

      <Tabs v-model="activeTab" class="cr-rise">
        <TabsList>
          <TabsTrigger value="services">
            <Stethoscope class="h-4 w-4" />
            Catálogo de Servicios
          </TabsTrigger>
          <TabsTrigger value="payers">
            <Handshake class="h-4 w-4" />
            Convenios y Dependencias
          </TabsTrigger>
          <TabsTrigger value="users">
            <Users class="h-4 w-4" />
            Usuarios y Seguridad (PINs)
          </TabsTrigger>
        </TabsList>

        <!-- 1. SERVICIOS -->
        <TabsContent value="services" class="space-y-4">
          <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="relative w-full sm:max-w-xs">
              <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-[var(--text-subtle)]" />
              <Input v-model="searchService" class="pl-9" placeholder="Buscar servicio..." />
            </div>
            <Button variant="primary" @click="openServiceModal()">
              <Plus class="h-4 w-4" />
              Nuevo Servicio
            </Button>
          </div>

          <Card class="overflow-hidden">
            <Table>
              <TableHeader>
                <TableRow class="hover:bg-transparent">
                  <TableHead class="w-10"></TableHead>
                  <TableHead>Servicio / Estudio</TableHead>
                  <TableHead class="text-center">Área</TableHead>
                  <TableHead class="text-center">Interpretable</TableHead>
                  <TableHead class="text-center">Estado</TableHead>
                  <TableHead class="text-right">Precio General (s/IVA)</TableHead>
                  <TableHead class="text-right">Acciones</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                <template v-for="service in filteredServices" :key="service.id">
                  <TableRow :class="expandedServices[service.id] ? 'bg-muted/40' : ''">
                    <TableCell class="text-center">
                      <Button
                        variant="ghost"
                        size="icon"
                        class="h-7 w-7"
                        :title="expandedServices[service.id] ? 'Ocultar tarifario' : 'Ver tarifario por convenio'"
                        @click="toggleService(service.id)"
                      >
                        <ChevronDown v-if="expandedServices[service.id]" class="h-4 w-4" />
                        <ChevronRight v-else class="h-4 w-4" />
                      </Button>
                    </TableCell>
                    <TableCell class="font-medium text-foreground">{{ service.name }}</TableCell>
                    <TableCell class="text-center">
                      <Badge tone="teal">{{ service.labArea?.name }}</Badge>
                    </TableCell>
                    <TableCell class="text-center">
                      <span class="inline-flex items-center justify-center">
                        <CheckCircle2 v-if="service.is_interpretable" class="h-4 w-4 text-emerald-600" />
                        <MinusCircle v-else class="h-4 w-4 text-[var(--text-subtle)]" />
                      </span>
                    </TableCell>
                    <TableCell class="text-center">
                      <Badge :tone="service.active ? 'emerald' : 'rose'">
                        {{ service.active ? 'Activo' : 'Inactivo' }}
                      </Badge>
                    </TableCell>
                    <TableCell class="text-right font-mono font-semibold text-foreground tabular-nums">
                      ${{ formatMoney(generalPrice(service.id)) }}
                    </TableCell>
                    <TableCell class="text-right">
                      <Button variant="ghost" size="icon" class="h-8 w-8" title="Editar servicio" @click="openServiceModal(service)">
                        <Pencil class="h-4 w-4" />
                      </Button>
                    </TableCell>
                  </TableRow>

                  <!-- Tarifario multi-convenio expandible -->
                  <TableRow v-if="expandedServices[service.id]" class="hover:bg-transparent bg-muted/40">
                    <TableCell></TableCell>
                    <TableCell colspan="6" class="py-3">
                      <div class="mb-2 text-xs font-medium uppercase tracking-wide text-[var(--text-subtle)]">
                        Tarifario por convenio (precios s/IVA)
                      </div>
                      <div
                        v-if="payerPrices(service.id).length"
                        class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3"
                      >
                        <div
                          v-for="row in payerPrices(service.id)"
                          :key="row.payerId"
                          class="flex items-center justify-between rounded-md border border-border bg-card px-3 py-1.5"
                        >
                          <span class="text-sm text-muted-foreground">{{ row.payerName }}</span>
                          <span class="font-mono text-sm font-semibold text-foreground tabular-nums">
                            ${{ formatMoney(row.price) }}
                          </span>
                        </div>
                      </div>
                      <div v-else class="text-sm italic text-muted-foreground">
                        Sin precios por convenio registrados para este servicio.
                      </div>
                    </TableCell>
                  </TableRow>
                </template>
              </TableBody>
            </Table>
          </Card>
        </TabsContent>

        <!-- 2. CONVENIOS Y DEPENDENCIAS -->
        <TabsContent value="payers" class="space-y-4">
          <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="relative w-full sm:max-w-xs">
              <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-[var(--text-subtle)]" />
              <Input v-model="searchPayer" class="pl-9" placeholder="Buscar dependencia..." />
            </div>
            <Button variant="primary" @click="openPayerModal()">
              <Plus class="h-4 w-4" />
              Nueva Dependencia
            </Button>
          </div>

          <Card class="overflow-hidden">
            <Table>
              <TableHeader>
                <TableRow class="hover:bg-transparent">
                  <TableHead>Dependencia o Aseguradora</TableHead>
                  <TableHead class="text-center">Estado</TableHead>
                  <TableHead class="text-right">Acciones</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                <TableRow v-for="payer in filteredPayers" :key="payer.id">
                  <TableCell class="font-medium text-foreground">{{ payer.name }}</TableCell>
                  <TableCell class="text-center">
                    <Badge :tone="payer.active ? 'emerald' : 'rose'">
                      {{ payer.active ? 'Activo' : 'Inactivo' }}
                    </Badge>
                  </TableCell>
                  <TableCell class="text-right">
                    <Button variant="ghost" size="icon" class="h-8 w-8" title="Editar dependencia" @click="openPayerModal(payer)">
                      <Pencil class="h-4 w-4" />
                    </Button>
                  </TableCell>
                </TableRow>
              </TableBody>
            </Table>
          </Card>
        </TabsContent>

        <!-- 3. USUARIOS Y SEGURIDAD -->
        <TabsContent value="users" class="space-y-4">
          <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="relative w-full sm:max-w-xs">
              <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-[var(--text-subtle)]" />
              <Input v-model="searchUser" class="pl-9" placeholder="Buscar usuario..." />
            </div>
            <Button variant="primary" @click="openUserModal()">
              <UserPlus class="h-4 w-4" />
              Nuevo Usuario
            </Button>
          </div>

          <Card class="overflow-hidden">
            <Table>
              <TableHeader>
                <TableRow class="hover:bg-transparent">
                  <TableHead>Nombre Completo</TableHead>
                  <TableHead>Email / Usuario</TableHead>
                  <TableHead class="text-center">Rol</TableHead>
                  <TableHead class="text-center">Sucursal</TableHead>
                  <TableHead class="text-center">Recibe KPIs</TableHead>
                  <TableHead class="text-center">Estado</TableHead>
                  <TableHead class="text-center">PIN de Cobro</TableHead>
                  <TableHead class="text-right">Acciones</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                <TableRow v-for="usr in filteredUsers" :key="usr.id">
                  <TableCell class="font-medium text-foreground">{{ usr.name }}</TableCell>
                  <TableCell class="text-muted-foreground">{{ usr.email }}</TableCell>
                  <TableCell class="text-center">
                    <Badge tone="teal">{{ user_role_label(usr.role) }}</Badge>
                  </TableCell>
                  <TableCell class="text-center text-muted-foreground">{{ usr.branch?.name || 'Todas' }}</TableCell>
                  <TableCell class="text-center">
                    <span class="inline-flex items-center justify-center">
                      <Eye v-if="usr.show_kpis" class="h-4 w-4 text-teal-600" />
                      <EyeOff v-else class="h-4 w-4 text-[var(--text-subtle)]" />
                    </span>
                  </TableCell>
                  <TableCell class="text-center">
                    <Badge :tone="usr.active ? 'emerald' : 'rose'">
                      {{ usr.active ? 'Activo' : 'Inactivo' }}
                    </Badge>
                  </TableCell>
                  <TableCell class="text-center">
                    <div class="flex items-center justify-center gap-1">
                      <span class="font-mono text-sm font-semibold tabular-nums text-foreground">{{ usr.pin || '----' }}</span>
                      <Button variant="ghost" size="icon" class="h-7 w-7" title="Modificar PIN" @click="openPinModal(usr)">
                        <KeyRound class="h-4 w-4" />
                      </Button>
                    </div>
                  </TableCell>
                  <TableCell class="text-right">
                    <Button variant="ghost" size="icon" class="h-8 w-8" title="Editar usuario" @click="openUserModal(usr)">
                      <Pencil class="h-4 w-4" />
                    </Button>
                  </TableCell>
                </TableRow>
              </TableBody>
            </Table>
          </Card>
        </TabsContent>
      </Tabs>
    </div>

    <!-- DIÁLOGO: SERVICIO -->
    <Dialog
      v-model:open="serviceModal"
      variant="modal"
      :title="serviceForm.id ? 'Editar Servicio' : 'Nuevo Servicio'"
      content-class="max-w-2xl"
    >
      <template #default="{ close }">
        <div class="flex max-h-[92vh] flex-col">
          <div class="shrink-0 border-b border-border px-6 py-4">
            <h2 class="text-base font-semibold text-foreground">
              {{ serviceForm.id ? 'Editar Servicio' : 'Nuevo Servicio' }}
            </h2>
            <p class="mt-1 text-sm text-muted-foreground">Datos del estudio y tarifario por convenio.</p>
          </div>

          <div class="flex-1 overflow-y-auto px-6 py-5">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
              <div class="space-y-1.5 sm:col-span-2">
                <Label>Nombre del Estudio</Label>
                <Input v-model="serviceForm.name" />
              </div>
              <div class="space-y-1.5">
                <Label>Área</Label>
                <Select v-model="serviceForm.lab_area_id">
                  <option v-for="m in labAreas" :key="m.id" :value="m.id">{{ m.name }}</option>
                </Select>
              </div>

              <label class="flex items-center gap-2 sm:col-span-3">
                <input
                  v-model="serviceForm.is_interpretable"
                  type="checkbox"
                  class="h-4 w-4 rounded border-border text-primary focus-visible:ring-2 focus-visible:ring-ring"
                />
                <span class="text-sm text-foreground">¿Requiere Interpretación?</span>
              </label>
              <label class="flex items-center gap-2 sm:col-span-3">
                <input
                  v-model="serviceForm.active"
                  type="checkbox"
                  class="h-4 w-4 rounded border-border text-primary focus-visible:ring-2 focus-visible:ring-ring"
                />
                <span class="text-sm text-foreground">Estudio Activo</span>
              </label>
            </div>

            <div class="mt-6">
              <h3 class="mb-3 text-sm font-semibold text-foreground">Precios por Dependencia / Convenio (s/IVA — el IVA 16% se calcula al cobrar)</h3>
              <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <div v-for="payer in payers" :key="payer.id" class="space-y-1.5">
                  <Label>{{ payer.name }}</Label>
                  <div class="relative">
                    <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-sm text-muted-foreground">$</span>
                    <Input
                      v-model="serviceForm.prices[payer.id]"
                      type="number"
                      step="0.01"
                      class="pl-6 font-mono tabular-nums"
                    />
                  </div>
                </div>
              </div>
            </div>

            <!-- BOM de insumos (material necesario + cantidad por servicio) -->
            <div class="mt-6">
              <h3 class="mb-3 text-sm font-semibold text-foreground">Material necesario (insumos que consume este servicio)</h3>
              <div class="grid grid-cols-1 gap-3 sm:grid-cols-12">
                <div class="space-y-1.5 sm:col-span-7">
                  <Label>Insumo / Material</Label>
                  <Select v-model="bomDraft.material_id">
                    <option :value="null">Seleccione un insumo…</option>
                    <option v-for="m in materials" :key="m.id" :value="m.id">{{ m.name }}</option>
                  </Select>
                </div>
                <div class="space-y-1.5 sm:col-span-3">
                  <Label>Cantidad</Label>
                  <Input v-model.number="bomDraft.quantity" type="number" step="0.01" min="0.01" class="font-mono tabular-nums" />
                </div>
                <div class="flex items-end sm:col-span-2">
                  <Button type="button" variant="secondary" class="w-full" @click="addBomItem">Agregar</Button>
                </div>
              </div>
              <div v-if="serviceForm.materials.length" class="mt-3 space-y-1.5">
                <div
                  v-for="(item, idx) in serviceForm.materials"
                  :key="item.material_id"
                  class="flex items-center justify-between gap-2 rounded-md border border-border bg-muted/40 px-3 py-1.5 text-sm"
                >
                  <span class="text-foreground">{{ materialName(item.material_id) }}</span>
                  <span class="flex items-center gap-3">
                    <span class="font-mono text-xs tabular-nums text-muted-foreground">× {{ item.quantity }}</span>
                    <button type="button" class="rounded p-0.5 text-muted-foreground hover:bg-muted hover:text-rose-600" @click="serviceForm.materials.splice(idx, 1)" aria-label="Quitar">✕</button>
                  </span>
                </div>
              </div>
              <p v-else class="mt-2 text-xs text-muted-foreground">Sin insumos asignados. El tab de insumos del procedimiento se pre-llenará con esta lista.</p>
            </div>
          </div>

          <div class="flex shrink-0 items-center justify-end gap-2 border-t border-border px-6 py-4">
            <Button variant="secondary" @click="close">Cancelar</Button>
            <Button variant="primary" @click="saveService">
              <Save class="h-4 w-4" />
              Guardar
            </Button>
          </div>
        </div>
      </template>
    </Dialog>

    <!-- DIÁLOGO: DEPENDENCIA -->
    <Dialog
      v-model:open="payerModal"
      variant="modal"
      :title="payerForm.id ? 'Editar Dependencia' : 'Nueva Dependencia'"
      content-class="max-w-md"
    >
      <template #default="{ close }">
        <div class="flex flex-col">
          <div class="shrink-0 border-b border-border px-6 py-4">
            <h2 class="text-base font-semibold text-foreground">
              {{ payerForm.id ? 'Editar Dependencia' : 'Nueva Dependencia' }}
            </h2>
          </div>

          <div class="flex-1 space-y-4 px-6 py-5">
            <div class="space-y-1.5">
              <Label>Nombre de la Institución / Dependencia</Label>
              <Input v-model="payerForm.name" />
            </div>
            <label class="flex items-center gap-2">
              <input
                v-model="payerForm.active"
                type="checkbox"
                class="h-4 w-4 rounded border-border text-primary focus-visible:ring-2 focus-visible:ring-ring"
              />
              <span class="text-sm text-foreground">Institución Activa</span>
            </label>
          </div>

          <div class="flex shrink-0 items-center justify-end gap-2 border-t border-border px-6 py-4">
            <Button variant="secondary" @click="close">Cancelar</Button>
            <Button variant="primary" @click="savePayer">
              <Save class="h-4 w-4" />
              Guardar
            </Button>
          </div>
        </div>
      </template>
    </Dialog>

    <!-- DIÁLOGO: USUARIO -->
    <Dialog
      v-model:open="userModal"
      variant="modal"
      :title="userForm.id ? 'Editar Usuario' : 'Nuevo Usuario'"
      content-class="max-w-xl"
    >
      <template #default="{ close }">
        <div class="flex max-h-[92vh] flex-col">
          <div class="shrink-0 border-b border-border px-6 py-4">
            <h2 class="text-base font-semibold text-foreground">
              {{ userForm.id ? 'Editar Usuario' : 'Nuevo Usuario' }}
            </h2>
          </div>

          <div class="flex-1 overflow-y-auto px-6 py-5">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <div class="space-y-1.5 sm:col-span-2">
                <Label>Nombre Completo</Label>
                <Input v-model="userForm.name" />
              </div>
              <div class="space-y-1.5">
                <Label>Correo Electrónico</Label>
                <Input v-model="userForm.email" type="email" />
              </div>
              <div class="space-y-1.5">
                <Label>Contraseña</Label>
                <Input
                  v-model="userForm.password"
                  type="password"
                  :placeholder="userForm.id ? 'Dejar en blanco para conservar' : 'Mínimo 6 caracteres'"
                />
              </div>
              <div class="space-y-1.5">
                <Label>Rol del Sistema</Label>
                <Select v-model="userForm.role">
                  <option v-for="r in roles" :key="r.value" :value="r.value">{{ r.label }}</option>
                </Select>
              </div>
              <div class="space-y-1.5">
                <Label>Sucursal</Label>
                <Select v-model="userForm.branch_id">
                  <option :value="null">Todas</option>
                  <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.name }}</option>
                </Select>
              </div>

              <div class="space-y-1.5">
                <Label>Cédula Profesional</Label>
                <Input
                  v-model="userForm.professional_id"
                  placeholder="Solo médicos que firman reportes"
                />
                <p class="text-xs text-muted-foreground">Se imprime bajo la firma en el PDF de resultados.</p>
              </div>
              <div class="space-y-1.5">
                <Label>Firma Digitalizada</Label>
                <input
                  type="file"
                  accept="image/png,image/jpeg"
                  class="block w-full text-sm text-muted-foreground file:mr-3 file:rounded-md file:border file:border-border file:bg-muted file:px-3 file:py-1.5 file:text-sm file:font-medium file:text-foreground hover:file:bg-muted/70"
                  @change="onSignatureSelected"
                />
                <p class="text-xs text-muted-foreground">
                  PNG o JPG, máx. 2 MB.
                  <span v-if="userForm.id && editingUserHasSignature">Ya hay una firma cargada; subir otra la reemplaza.</span>
                </p>
              </div>

              <label class="flex items-center gap-2">
                <input
                  v-model="userForm.show_kpis"
                  type="checkbox"
                  class="h-4 w-4 rounded border-border text-primary focus-visible:ring-2 focus-visible:ring-ring"
                />
                <span class="text-sm text-foreground">Recibe KPIs de Inicio</span>
              </label>
              <label class="flex items-center gap-2">
                <input
                  v-model="userForm.active"
                  type="checkbox"
                  class="h-4 w-4 rounded border-border text-primary focus-visible:ring-2 focus-visible:ring-ring"
                />
                <span class="text-sm text-foreground">Usuario Activo</span>
              </label>
            </div>
          </div>

          <div class="flex shrink-0 items-center justify-end gap-2 border-t border-border px-6 py-4">
            <Button variant="secondary" @click="close">Cancelar</Button>
            <Button variant="primary" @click="saveUser">
              <Save class="h-4 w-4" />
              Guardar
            </Button>
          </div>
        </div>
      </template>
    </Dialog>

    <!-- DIÁLOGO: PIN DE SEGURIDAD -->
    <Dialog
      v-model:open="pinModal"
      variant="modal"
      title="Actualizar PIN de Seguridad"
      content-class="max-w-sm"
    >
      <template #default="{ close }">
        <div class="flex flex-col">
          <div class="shrink-0 border-b border-border px-6 py-4">
            <h2 class="text-base font-semibold text-foreground">Actualizar PIN de Seguridad</h2>
            <p class="mt-1 text-sm text-muted-foreground">
              Código único de 4 dígitos para autorizaciones de cobro en recepción.
            </p>
          </div>

          <div class="flex-1 px-6 py-5">
            <div class="space-y-1.5">
              <Label>Código PIN</Label>
              <Input
                v-model="pinForm.pin"
                maxlength="4"
                inputmode="numeric"
                class="text-center font-mono text-xl font-semibold tracking-[0.4em] tabular-nums"
              />
            </div>
          </div>

          <div class="flex shrink-0 items-center justify-end gap-2 border-t border-border px-6 py-4">
            <Button variant="secondary" @click="close">Cancelar</Button>
            <Button variant="primary" @click="savePin">
              <Save class="h-4 w-4" />
              Guardar PIN
            </Button>
          </div>
        </div>
      </template>
    </Dialog>
  </AppLayout>
</template>

<script>
import { router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import {
  Stethoscope, Handshake, Users, Search, Plus, UserPlus, Pencil, Save,
  ChevronDown, ChevronRight, CheckCircle2, MinusCircle, AlertTriangle,
  Eye, EyeOff, KeyRound,
} from 'lucide-vue-next';
import { Card } from '@/Components/ui/card';
import { Button } from '@/Components/ui/button';
import { Badge } from '@/Components/ui/badge';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select } from '@/Components/ui/select';
import { Table, TableHeader, TableBody, TableRow, TableHead, TableCell } from '@/Components/ui/table';
import { Dialog } from '@/Components/ui/dialog';
import { Tabs, TabsList, TabsTrigger, TabsContent } from '@/Components/ui/tabs';

export default {
  components: {
    AppLayout,
    Stethoscope, Handshake, Users, Search, Plus, UserPlus, Pencil, Save,
    ChevronDown, ChevronRight, CheckCircle2, MinusCircle, AlertTriangle,
    Eye, EyeOff, KeyRound,
    Card, Button, Badge, Input, Label, Select,
    Table, TableHeader, TableBody, TableRow, TableHead, TableCell,
    Dialog, Tabs, TabsList, TabsTrigger, TabsContent,
  },
  props: {
    studyTypes: Array,
    payers: Array,
    materials: Array,
    users: Array,
    labAreas: Array,
    branches: Array,
    pricesMap: Object,
    roles: Array,
    successMessage: String,
    errorMessage: String,
    initialTab: {
      type: String,
      default: 'services'
    }
  },
  data() {
    return {
      activeTab: this.initialTab || 'services',
      searchService: '',
      searchPayer: '',
      searchUser: '',
      expandedServices: {},

      // Modals
      serviceModal: false,
      payerModal: false,
      userModal: false,
      pinModal: false,

      // Forms
      serviceForm: {
        id: null,
        name: '',
        lab_area_id: null,
        is_interpretable: true,
        active: true,
        prices: {},
        materials: [] // BOM: [{material_id, quantity}]
      },
      bomDraft: { material_id: null, quantity: 1 },
      payerForm: {
        id: null,
        name: '',
        active: true
      },
      userForm: {
        id: null,
        name: '',
        email: '',
        password: '',
        role: null,
        branch_id: null,
        show_kpis: true,
        active: true,
        // Cédula profesional y firma autógrafa del médico (PDF de resultados)
        professional_id: '',
        signature: null
      },
      editingUserHasSignature: false,
      pinForm: {
        user_id: null,
        pin: ''
      }
    };
  },
  computed: {
    filteredServices() {
      if (!this.searchService) return this.studyTypes;
      const term = this.searchService.toLowerCase();
      return this.studyTypes.filter(s =>
        s.name.toLowerCase().includes(term) ||
        s.labArea?.name.toLowerCase().includes(term)
      );
    },
    filteredPayers() {
      if (!this.searchPayer) return this.payers;
      const term = this.searchPayer.toLowerCase();
      return this.payers.filter(p => p.name.toLowerCase().includes(term));
    },
    filteredUsers() {
      if (!this.searchUser) return this.users;
      const term = this.searchUser.toLowerCase();
      return this.users.filter(u =>
        u.name.toLowerCase().includes(term) ||
        u.email.toLowerCase().includes(term)
      );
    }
  },
  methods: {
    formatMoney(val) {
      return parseFloat(val || 0).toLocaleString('es-MX', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
      });
    },
    user_role_label(roleVal) {
      const match = this.roles.find(r => r.value === parseInt(roleVal));
      return match ? match.label : 'Rol ' + roleVal;
    },
    toggleService(serviceId) {
      this.expandedServices[serviceId] = !this.expandedServices[serviceId];
    },
    // Precio "General" mostrado en la columna principal: usa la dependencia
    // marcada como pública/general si existe, si no el primer precio disponible.
    generalPrice(serviceId) {
      const prices = this.pricesMap[serviceId];
      if (!prices) return 0;
      // Buscar una dependencia tipo "Público / General"
      const generalPayer = this.payers.find(p => /p[uú]blico|general/i.test(p.name));
      if (generalPayer && prices[generalPayer.id] != null) {
        return prices[generalPayer.id];
      }
      const firstValue = Object.values(prices).find(v => v != null);
      return firstValue ?? 0;
    },
    // Lista de precios por convenio para un servicio: [{ payerId, payerName, price }]
    payerPrices(serviceId) {
      const prices = this.pricesMap[serviceId];
      if (!prices) return [];
      return this.payers
        .filter(p => prices[p.id] != null)
        .map(p => ({ payerId: p.id, payerName: p.name, price: prices[p.id] }));
    },
    logout() {
      router.post('/logout');
    },

    // Services methods
    openServiceModal(service = null) {
      if (service) {
        this.serviceForm.id = service.id;
        this.serviceForm.name = service.name;
        this.serviceForm.lab_area_id = service.lab_area_id;
        this.serviceForm.is_interpretable = !!service.is_interpretable;
        this.serviceForm.active = !!service.active;

        // Populate existing prices
        const currentPrices = {};
        this.payers.forEach(p => {
          currentPrices[p.id] = this.pricesMap[service.id]?.[p.id] || '';
        });
        this.serviceForm.prices = currentPrices;
        // BOM existente del servicio (viene eager-loaded con pivot.quantity)
        this.serviceForm.materials = (service.materials || []).map(m => ({
          material_id: m.id,
          quantity: parseFloat(m.pivot?.quantity ?? 1),
        }));
      } else {
        this.serviceForm.id = null;
        this.serviceForm.name = '';
        this.serviceForm.lab_area_id = this.labAreas[0]?.id || null;
        this.serviceForm.is_interpretable = true;
        this.serviceForm.active = true;

        const emptyPrices = {};
        this.payers.forEach(p => { emptyPrices[p.id] = ''; });
        this.serviceForm.prices = emptyPrices;
        this.serviceForm.materials = [];
      }
      this.bomDraft = { material_id: null, quantity: 1 };
      this.serviceModal = true;
    },
    saveService() {
      router.post('/catalogs/services', this.serviceForm, {
        onSuccess: () => {
          this.serviceModal = false;
        }
      });
    },
    // BOM de insumos por servicio
    addBomItem() {
      const id = this.bomDraft.material_id;
      const qty = parseFloat(this.bomDraft.quantity) || 0;
      if (!id || qty <= 0) return;
      const existing = this.serviceForm.materials.find(m => m.material_id === id);
      if (existing) existing.quantity = qty;
      else this.serviceForm.materials.push({ material_id: id, quantity: qty });
      this.bomDraft = { material_id: null, quantity: 1 };
    },
    materialName(id) {
      return (this.materials || []).find(m => m.id === id)?.name ?? `Insumo #${id}`;
    },

    // Payers methods
    openPayerModal(payer = null) {
      if (payer) {
        this.payerForm.id = payer.id;
        this.payerForm.name = payer.name;
        this.payerForm.active = !!payer.active;
      } else {
        this.payerForm.id = null;
        this.payerForm.name = '';
        this.payerForm.active = true;
      }
      this.payerModal = true;
    },
    savePayer() {
      router.post('/catalogs/payers', this.payerForm, {
        onSuccess: () => {
          this.payerModal = false;
        }
      });
    },

    // Users methods
    openUserModal(user = null) {
      if (user) {
        this.userForm.id = user.id;
        this.userForm.name = user.name;
        this.userForm.email = user.email;
        this.userForm.password = '';
        this.userForm.role = typeof user.role === 'object' ? user.role.value : parseInt(user.role);
        this.userForm.branch_id = user.branch_id;
        this.userForm.show_kpis = !!user.show_kpis;
        this.userForm.active = !!user.active;
        this.userForm.professional_id = user.professional_id || '';
        this.userForm.signature = null;
        this.editingUserHasSignature = !!user.signature_path;
      } else {
        this.userForm.id = null;
        this.userForm.name = '';
        this.userForm.email = '';
        this.userForm.password = '';
        this.userForm.role = this.roles[0]?.value || null;
        this.userForm.branch_id = null;
        this.userForm.show_kpis = true;
        this.userForm.active = true;
        this.userForm.professional_id = '';
        this.userForm.signature = null;
        this.editingUserHasSignature = false;
      }
      this.userModal = true;
    },
    onSignatureSelected(e) {
      // Imagen de la firma autógrafa; Inertia detecta el File y envía multipart/form-data.
      this.userForm.signature = e.target.files?.[0] || null;
    },
    saveUser() {
      router.post('/catalogs/users', this.userForm, {
        forceFormData: !!this.userForm.signature,
        onSuccess: () => {
          this.userModal = false;
        }
      });
    },

    // Security PIN methods
    openPinModal(user) {
      this.pinForm.user_id = user.id;
      this.pinForm.pin = user.pin || '';
      this.pinModal = true;
    },
    savePin() {
      router.post(`/catalogs/users/${this.pinForm.user_id}/pin`, {
        pin: this.pinForm.pin
      }, {
        onSuccess: () => {
          this.pinModal = false;
        }
      });
    }
  }
};
</script>
