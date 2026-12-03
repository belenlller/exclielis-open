<template>
  <AppLayout>
    <div class="space-y-6">
      <!-- Mensajes -->
      <div
        v-if="successMessage"
        class="flex items-center gap-2 rounded-md border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-sm text-emerald-700"
      >
        <CheckCircle2 class="h-4 w-4 shrink-0" />
        {{ successMessage }}
      </div>
      <div
        v-if="errors && Object.keys(errors).length > 0"
        class="rounded-md border border-rose-200 bg-rose-50 px-4 py-2.5 text-sm text-rose-700"
      >
        <div v-for="(err, key) in errors" :key="key" class="flex items-center gap-2">
          <AlertCircle class="h-4 w-4 shrink-0" />
          {{ err }}
        </div>
      </div>

      <!-- KPIs (sin gradiente — color sólido + jerarquía) -->
      <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
        <Card class="cr-stagger" :style="{ '--i': 0 }">
          <CardContent class="flex items-center gap-4 p-5">
            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-md bg-slate-100 text-slate-600">
              <Package class="h-5 w-5" />
            </span>
            <div>
              <span class="block text-xs font-medium uppercase tracking-wide text-[var(--text-subtle)]">Catálogo de Materiales</span>
              <span class="font-mono text-2xl font-semibold tabular-nums text-foreground">{{ materials.length }}</span>
              <span class="mt-0.5 block text-xs text-muted-foreground">Materiales registrados</span>
            </div>
          </CardContent>
        </Card>

        <Card class="cr-stagger" :style="{ '--i': 1 }">
          <CardContent class="flex items-center gap-4 p-5">
            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-md bg-amber-50 text-amber-600">
              <AlertTriangle class="h-5 w-5" />
            </span>
            <div>
              <span class="block text-xs font-medium uppercase tracking-wide text-[var(--text-subtle)]">Stock Crítico (Bajo Mínimo)</span>
              <span class="font-mono text-2xl font-semibold tabular-nums" :class="criticalStockCount > 0 ? 'text-amber-600' : 'text-foreground'">{{ criticalStockCount }}</span>
              <span class="mt-0.5 block text-xs text-muted-foreground">Requieren reabastecimiento</span>
            </div>
          </CardContent>
        </Card>

        <Card class="cr-stagger" :style="{ '--i': 2 }">
          <CardContent class="flex items-center gap-4 p-5">
            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-md bg-teal-50 text-teal-600">
              <Truck class="h-5 w-5" />
            </span>
            <div>
              <span class="block text-xs font-medium uppercase tracking-wide text-[var(--text-subtle)]">Últimos Movimientos</span>
              <span class="font-mono text-2xl font-semibold tabular-nums text-foreground">{{ recentEntries.length }}</span>
              <span class="mt-0.5 block text-xs text-muted-foreground">Registros en bitácora reciente</span>
            </div>
          </CardContent>
        </Card>
      </div>

      <!-- Espacio de trabajo -->
      <Card class="cr-rise">
        <CardContent class="p-0">
          <Tabs v-model="tab" class="gap-0">
            <div class="flex flex-col gap-3 border-b border-border px-4 py-2 sm:flex-row sm:items-center sm:justify-between">
              <TabsList class="border-b-0">
                <TabsTrigger value="stock">
                  <ListChecks class="h-4 w-4" />
                  Stock por Sucursal
                </TabsTrigger>
                <TabsTrigger value="catalog">
                  <Database class="h-4 w-4" />
                  Catálogo de Materiales
                </TabsTrigger>
                <TabsTrigger value="entries">
                  <History class="h-4 w-4" />
                  Bitácora de Movimientos
                </TabsTrigger>
              </TabsList>

              <div class="flex flex-wrap items-center gap-2">
                <Button variant="secondary" size="sm" @click="openEntryModal">
                  <Plus class="h-4 w-4" />
                  Entrada Stock
                </Button>
                <Button variant="secondary" size="sm" @click="openTransferModal">
                  <ArrowLeftRight class="h-4 w-4" />
                  Traspaso
                </Button>
                <Button variant="primary" size="sm" @click="openMaterialModal">
                  <FlaskConical class="h-4 w-4" />
                  Nuevo Material
                </Button>
              </div>
            </div>

            <div class="p-4">
              <!-- TAB 1: STOCK POR SUCURSAL -->
              <TabsContent value="stock" class="space-y-4">
                <div class="relative max-w-md">
                  <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                  <Input v-model="stockSearch" placeholder="Buscar material en sucursales..." class="pl-9" />
                </div>

                <div class="overflow-hidden rounded-lg border border-border">
                  <Table>
                    <TableHeader>
                      <TableRow>
                        <TableHead>Material</TableHead>
                        <TableHead>Medida / Pres.</TableHead>
                        <TableHead v-for="branch in branches" :key="branch.id" class="text-center">
                          {{ branch.name }}
                        </TableHead>
                        <TableHead class="text-center">Estado General</TableHead>
                      </TableRow>
                    </TableHeader>
                    <TableBody>
                      <TableRow v-for="material in filteredStockMaterials" :key="material.id">
                        <TableCell>
                          <div class="text-sm font-medium text-foreground">{{ material.name }}</div>
                          <div class="text-xs text-muted-foreground">Prov: {{ material.provider }}</div>
                        </TableCell>
                        <TableCell>
                          <Badge tone="neutral" class="mr-1">{{ material.measure_unit }}</Badge>
                          <span class="text-xs text-muted-foreground">{{ material.presentation }}</span>
                        </TableCell>
                        <TableCell
                          v-for="branch in branches"
                          :key="branch.id"
                          class="text-center font-mono text-sm tabular-nums"
                        >
                          <span :class="getStockClass(getBranchQuantity(material, branch.id), material.min_quantity)">
                            {{ getBranchQuantity(material, branch.id) }}
                          </span>
                        </TableCell>
                        <TableCell class="text-center">
                          <Badge :tone="isStockCritical(material) ? 'rose' : 'emerald'">
                            <component :is="isStockCritical(material) ? AlertCircle : CheckCircle2" class="mr-1 h-3 w-3" />
                            {{ isStockCritical(material) ? 'Crítico' : 'Estable' }}
                          </Badge>
                        </TableCell>
                      </TableRow>
                      <TableRow v-if="filteredStockMaterials.length === 0">
                        <TableCell :colspan="3 + branches.length" class="py-10 text-center">
                          <PackageX class="mx-auto mb-2 h-10 w-10 text-muted-foreground" />
                          <div class="text-sm font-medium text-muted-foreground">No se encontraron materiales.</div>
                        </TableCell>
                      </TableRow>
                    </TableBody>
                  </Table>
                </div>
              </TabsContent>

              <!-- TAB 2: CATALOGO DE MATERIALES -->
              <TabsContent value="catalog" class="space-y-4">
                <div class="relative max-w-md">
                  <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                  <Input v-model="catalogSearch" placeholder="Buscar en catálogo..." class="pl-9" />
                </div>

                <div class="overflow-hidden rounded-lg border border-border">
                  <Table>
                    <TableHeader>
                      <TableRow>
                        <TableHead>Nombre</TableHead>
                        <TableHead>Proveedor</TableHead>
                        <TableHead>Unidad de Medida</TableHead>
                        <TableHead>Presentación</TableHead>
                        <TableHead class="text-right">Costo Unit.</TableHead>
                        <TableHead class="text-center">Cant. Mínima</TableHead>
                        <TableHead class="text-center">Estatus</TableHead>
                      </TableRow>
                    </TableHeader>
                    <TableBody>
                      <TableRow v-for="material in filteredCatalogMaterials" :key="material.id">
                        <TableCell class="text-sm font-medium text-foreground">{{ material.name }}</TableCell>
                        <TableCell class="text-sm text-muted-foreground">{{ material.provider }}</TableCell>
                        <TableCell class="text-sm">{{ material.measure_unit }}</TableCell>
                        <TableCell class="text-sm">{{ material.presentation }}</TableCell>
                        <TableCell class="text-right font-mono text-sm font-medium tabular-nums text-foreground">
                          ${{ parseFloat(material.cost).toFixed(2) }}
                        </TableCell>
                        <TableCell class="text-center font-mono text-sm tabular-nums text-foreground">{{ material.min_quantity }}</TableCell>
                        <TableCell class="text-center">
                          <Badge :tone="material.active ? 'emerald' : 'rose'">
                            {{ material.active ? 'Activo' : 'Inactivo' }}
                          </Badge>
                        </TableCell>
                      </TableRow>
                      <TableRow v-if="filteredCatalogMaterials.length === 0">
                        <TableCell colspan="7" class="py-10 text-center">
                          <PackageX class="mx-auto mb-2 h-10 w-10 text-muted-foreground" />
                          <div class="text-sm font-medium text-muted-foreground">No se encontraron materiales registrados.</div>
                        </TableCell>
                      </TableRow>
                    </TableBody>
                  </Table>
                </div>
              </TabsContent>

              <!-- TAB 3: BITACORA DE MOVIMIENTOS -->
              <TabsContent value="entries" class="space-y-4">
                <div class="relative max-w-md">
                  <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                  <Input v-model="entriesSearch" placeholder="Filtrar movimientos (Material, Factura, Nota)..." class="pl-9" />
                </div>

                <div class="overflow-hidden rounded-lg border border-border">
                  <Table>
                    <TableHeader>
                      <TableRow>
                        <TableHead>Fecha</TableHead>
                        <TableHead>Material</TableHead>
                        <TableHead>Sucursal</TableHead>
                        <TableHead class="text-center">Cantidad</TableHead>
                        <TableHead>Factura</TableHead>
                        <TableHead>Notas</TableHead>
                      </TableRow>
                    </TableHeader>
                    <TableBody>
                      <TableRow v-for="entry in filteredEntries" :key="entry.id">
                        <TableCell class="whitespace-nowrap font-mono text-xs tabular-nums text-muted-foreground">
                          {{ formatDateTime(entry.entry_date || entry.created_at) }}
                        </TableCell>
                        <TableCell class="text-sm font-medium text-foreground">
                          {{ entry.material ? entry.material.name : 'Material Eliminado' }}
                        </TableCell>
                        <TableCell>
                          <Badge tone="sky">{{ entry.branch ? entry.branch.name : 'N/A' }}</Badge>
                        </TableCell>
                        <TableCell class="text-center font-mono text-sm tabular-nums">
                          <span :class="parseFloat(entry.quantity) >= 0 ? 'text-teal' : 'text-error'">
                            {{ parseFloat(entry.quantity) >= 0 ? '+' : '' }}{{ entry.quantity }}
                          </span>
                        </TableCell>
                        <TableCell class="font-mono text-xs tabular-nums text-foreground">
                          {{ entry.invoice_number || 'N/A' }}
                        </TableCell>
                        <TableCell class="max-w-[250px] truncate text-xs text-muted-foreground">
                          {{ entry.notes || 'Sin anotaciones' }}
                        </TableCell>
                      </TableRow>
                      <TableRow v-if="filteredEntries.length === 0">
                        <TableCell colspan="6" class="py-10 text-center">
                          <History class="mx-auto mb-2 h-10 w-10 text-muted-foreground" />
                          <div class="text-sm font-medium text-muted-foreground">No hay movimientos recientes registrados.</div>
                        </TableCell>
                      </TableRow>
                    </TableBody>
                  </Table>
                </div>
              </TabsContent>

              <!-- CEYE: cargas de esterilización + trazabilidad carga→procedimiento -->

              <!-- Camas y Carro rojo -->
            </div>
          </Tabs>
        </CardContent>
      </Card>
    </div>

    <!-- DIÁLOGO 1: ENTRADA STOCK -->
    <Dialog v-model:open="entryModal" variant="modal" title="Entrada de Inventario">
      <template #default="{ close }">
        <div class="flex max-h-[92vh] flex-col">
          <div class="shrink-0 border-b border-border px-6 py-4">
            <h2 class="text-base font-semibold text-foreground">Entrada de Inventario</h2>
          </div>

          <div class="flex-1 space-y-4 overflow-y-auto px-6 py-5">
            <div class="space-y-1.5">
              <Label>Seleccionar Material</Label>
              <Select v-model="entryFormPayload.material_id">
                <option v-for="m in materials" :key="m.id" :value="m.id">{{ m.name }}</option>
              </Select>
            </div>
            <div class="space-y-1.5">
              <Label>Sucursal Destino</Label>
              <Select v-model="entryFormPayload.branch_id">
                <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.name }}</option>
              </Select>
            </div>
            <div class="grid grid-cols-2 gap-3">
              <div class="space-y-1.5">
                <Label>Cantidad</Label>
                <Input v-model="entryFormPayload.quantity" type="number" step="0.01" />
              </div>
              <div class="space-y-1.5">
                <Label>Factura / Remisión</Label>
                <Input v-model="entryFormPayload.invoice_number" />
              </div>
            </div>
            <div class="space-y-1.5">
              <Label>Fecha de Entrada</Label>
              <Input v-model="entryFormPayload.entry_date" type="date" />
            </div>
            <div class="space-y-1.5">
              <Label>Anotaciones / Observaciones</Label>
              <Textarea v-model="entryFormPayload.notes" rows="3" />
            </div>
          </div>

          <div class="flex shrink-0 items-center justify-end gap-2 border-t border-border px-6 py-4">
            <Button variant="secondary" @click="close">Cancelar</Button>
            <Button variant="primary" @click="saveEntry">Ingresar Stock</Button>
          </div>
        </div>
      </template>
    </Dialog>

    <!-- DIÁLOGO 2: TRASPASO -->
    <Dialog v-model:open="transferModal" variant="modal" title="Traspaso entre Sucursales">
      <template #default="{ close }">
        <div class="flex max-h-[92vh] flex-col">
          <div class="shrink-0 border-b border-border px-6 py-4">
            <h2 class="text-base font-semibold text-foreground">Traspaso entre Sucursales</h2>
          </div>

          <div class="flex-1 space-y-4 overflow-y-auto px-6 py-5">
            <div class="space-y-1.5">
              <Label>Material a Traspasar</Label>
              <Select v-model="transferFormPayload.material_id">
                <option v-for="m in materials" :key="m.id" :value="m.id">{{ m.name }}</option>
              </Select>
            </div>
            <div class="grid grid-cols-2 gap-3">
              <div class="space-y-1.5">
                <Label>Origen</Label>
                <Select v-model="transferFormPayload.from_branch_id">
                  <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.name }}</option>
                </Select>
              </div>
              <div class="space-y-1.5">
                <Label>Destino</Label>
                <Select v-model="transferFormPayload.to_branch_id">
                  <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.name }}</option>
                </Select>
              </div>
            </div>
            <div class="space-y-1.5">
              <Label>Cantidad a Enviar</Label>
              <Input v-model="transferFormPayload.quantity" type="number" step="0.01" />
            </div>
            <div class="space-y-1.5">
              <Label>Motivo del Traspaso / Notas</Label>
              <Textarea v-model="transferFormPayload.notes" rows="3" />
            </div>
          </div>

          <div class="flex shrink-0 items-center justify-end gap-2 border-t border-border px-6 py-4">
            <Button variant="secondary" @click="close">Cancelar</Button>
            <Button variant="primary" @click="saveTransfer">Completar Traspaso</Button>
          </div>
        </div>
      </template>
    </Dialog>

    <!-- DIÁLOGO 3: NUEVO MATERIAL -->
    <Dialog v-model:open="materialModal" variant="modal" title="Registrar Nuevo Material">
      <template #default="{ close }">
        <div class="flex max-h-[92vh] flex-col">
          <div class="shrink-0 border-b border-border px-6 py-4">
            <h2 class="text-base font-semibold text-foreground">Registrar Nuevo Material</h2>
          </div>

          <div class="flex-1 space-y-4 overflow-y-auto px-6 py-5">
            <div class="space-y-1.5">
              <Label>Nombre del Material</Label>
              <Input v-model="materialFormPayload.name" />
            </div>
            <div class="space-y-1.5">
              <Label>Proveedor</Label>
              <Input v-model="materialFormPayload.provider" />
            </div>
            <div class="grid grid-cols-2 gap-3">
              <div class="space-y-1.5">
                <Label>Unidad (Pza, Caja, Litro...)</Label>
                <Input v-model="materialFormPayload.measure_unit" />
              </div>
              <div class="space-y-1.5">
                <Label>Presentación (e.g. 50 pzs)</Label>
                <Input v-model="materialFormPayload.presentation" />
              </div>
            </div>
            <div class="grid grid-cols-2 gap-3">
              <div class="space-y-1.5">
                <Label>Costo Unitario ($)</Label>
                <Input v-model="materialFormPayload.cost" type="number" step="0.01" />
              </div>
              <div class="space-y-1.5">
                <Label>Cant. Mínima Alerta</Label>
                <Input v-model="materialFormPayload.min_quantity" type="number" step="0.01" />
              </div>
            </div>
            <label class="flex items-center gap-2.5 text-sm text-foreground">
              <input v-model="materialFormPayload.active" type="checkbox" class="cr-check" />
              Material Activo
            </label>
          </div>

          <div class="flex shrink-0 items-center justify-end gap-2 border-t border-border px-6 py-4">
            <Button variant="secondary" @click="close">Cancelar</Button>
            <Button variant="primary" @click="saveMaterial">Crear Material</Button>
          </div>
        </div>
      </template>
    </Dialog>
  </AppLayout>
</template>

<script>
import { router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Card, CardContent } from '@/Components/ui/card';
import { Button } from '@/Components/ui/button';
import { Badge } from '@/Components/ui/badge';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select } from '@/Components/ui/select';
import { Textarea } from '@/Components/ui/textarea';
import { Dialog } from '@/Components/ui/dialog';
import { Tabs, TabsList, TabsTrigger, TabsContent } from '@/Components/ui/tabs';
import { Table, TableHeader, TableBody, TableRow, TableHead, TableCell } from '@/Components/ui/table';
import {
  Package, AlertTriangle, Truck, ListChecks, Database, History, ShieldCheck,
  Plus, ArrowLeftRight, FlaskConical, Search, PackageX,
  CheckCircle2, AlertCircle,
} from 'lucide-vue-next';

export default {
  components: {
    AppLayout,
    Card, CardContent,
    Button, Badge, Input, Label, Select, Textarea, Dialog,
    Tabs, TabsList, TabsTrigger, TabsContent,
    Table, TableHeader, TableBody, TableRow, TableHead, TableCell,
    Package, AlertTriangle, Truck, ListChecks, Database, History,
    Plus, ArrowLeftRight, FlaskConical, Search, PackageX,
    CheckCircle2, AlertCircle,
  },
  props: {
    materials: Array,
    branches: Array,
    recentEntries: Array,
    warehouses: Array,
    successMessage: String,
    errors: Object,
  },
  data() {
    return {
      // Iconos usados dinámicamente en plantilla (component :is)
      AlertCircle,
      CheckCircle2,

      tab: 'stock',
      stockSearch: '',
      catalogSearch: '',
      entriesSearch: '',

      // Modal Triggers
      entryModal: false,
      transferModal: false,
      materialModal: false,

      // Form payloads
      entryFormPayload: {
        material_id: null,
        branch_id: null,
        quantity: '',
        invoice_number: '',
        notes: '',
        entry_date: new Date().toISOString().substring(0, 10),
      },
      transferFormPayload: {
        material_id: null,
        from_branch_id: null,
        to_branch_id: null,
        quantity: '',
        notes: '',
      },
      materialFormPayload: {
        name: '',
        provider: '',
        measure_unit: '',
        presentation: '',
        cost: '',
        min_quantity: '',
        active: true,
      },
    };
  },
  computed: {
    criticalStockCount() {
      return this.materials.filter(m => this.isStockCritical(m)).length;
    },
    filteredStockMaterials() {
      if (!this.stockSearch) return this.materials;
      const s = this.stockSearch.toLowerCase();
      return this.materials.filter(m =>
        m.name.toLowerCase().includes(s) ||
        m.provider.toLowerCase().includes(s)
      );
    },
    filteredCatalogMaterials() {
      if (!this.catalogSearch) return this.materials;
      const s = this.catalogSearch.toLowerCase();
      return this.materials.filter(m =>
        m.name.toLowerCase().includes(s) ||
        m.provider.toLowerCase().includes(s) ||
        m.measure_unit.toLowerCase().includes(s)
      );
    },
    filteredEntries() {
      if (!this.entriesSearch) return this.recentEntries;
      const s = this.entriesSearch.toLowerCase();
      return this.recentEntries.filter(e => {
        const matName = e.material ? e.material.name.toLowerCase() : '';
        const invNum = e.invoice_number ? e.invoice_number.toLowerCase() : '';
        const notes = e.notes ? e.notes.toLowerCase() : '';
        const branchName = e.branch ? e.branch.name.toLowerCase() : '';
        return matName.includes(s) || invNum.includes(s) || notes.includes(s) || branchName.includes(s);
      });
    }
  },

  methods: {
    getBranchQuantity(material, branchId) {
      const stock = material.stocks?.find(s => s.branch_id === branchId);
      return stock ? parseFloat(stock.quantity) : 0.00;
    },
    isStockCritical(material) {
      // Stock is critical if total quantity or individual branch quantities is below minimum
      if (!material.stocks || material.stocks.length === 0) return true;
      const min = parseFloat(material.min_quantity);
      return material.stocks.some(s => parseFloat(s.quantity) < min);
    },
    getStockClass(quantity, minQuantity) {
      const q = parseFloat(quantity);
      const min = parseFloat(minQuantity);
      if (q < 0) return 'text-error font-semibold';
      if (q < min) return 'text-warning font-semibold';
      return 'text-teal font-semibold';
    },
    logout() {
      router.post('/logout');
    },
    formatDateTime(isoStr) {
      if (!isoStr) return '';
      const d = new Date(isoStr);
      return d.toLocaleDateString('es-MX', {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit'
      });
    },

    // Modal triggers
    openEntryModal() {
      this.entryFormPayload.material_id = this.materials[0]?.id || null;
      this.entryFormPayload.branch_id = this.branches[0]?.id || null;
      this.entryFormPayload.quantity = '';
      this.entryFormPayload.invoice_number = '';
      this.entryFormPayload.notes = '';
      this.entryFormPayload.entry_date = new Date().toISOString().substring(0, 10);
      this.entryModal = true;
    },
    openTransferModal() {
      this.transferFormPayload.material_id = this.materials[0]?.id || null;
      this.transferFormPayload.from_branch_id = this.branches[0]?.id || null;
      this.transferFormPayload.to_branch_id = this.branches[1]?.id || null;
      this.transferFormPayload.quantity = '';
      this.transferFormPayload.notes = '';
      this.transferModal = true;
    },
    openMaterialModal() {
      this.materialFormPayload.name = '';
      this.materialFormPayload.provider = '';
      this.materialFormPayload.measure_unit = '';
      this.materialFormPayload.presentation = '';
      this.materialFormPayload.cost = '';
      this.materialFormPayload.min_quantity = '';
      this.materialFormPayload.active = true;
      this.materialModal = true;
    },

    // Save Handlers
    saveEntry() {
      router.post('/inventory/stock', this.entryFormPayload, {
        onSuccess: () => {
          this.entryModal = false;
        }
      });
    },
    saveTransfer() {
      router.post('/inventory/transfer', this.transferFormPayload, {
        onSuccess: () => {
          this.transferModal = false;
        }
      });
    },
    saveMaterial() {
      router.post('/inventory/materials', this.materialFormPayload, {
        onSuccess: () => {
          this.materialModal = false;
        }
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
/* Clases de color de stock devueltas por getStockClass() — tonos sobrios. */
.text-teal {
  color: var(--primary);
}
.text-warning {
  color: #d97706; /* amber-600 */
}
.text-error {
  color: #e11d48; /* rose-600 */
}
</style>
