<template>
  <AppLayout>
    <div class="mx-auto max-w-[1400px] space-y-6">
      <!-- Mensajes de éxito / error -->
      <div
        v-if="$page.props.errors.error"
        class="flex items-start gap-2 rounded-md border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700"
        role="alert"
      >
        <AlertTriangle class="mt-0.5 h-4 w-4 shrink-0" />
        <span>{{ $page.props.errors.error }}</span>
      </div>
      <div
        v-if="successMessage"
        class="flex items-start gap-2 rounded-md border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700"
        role="status"
      >
        <CheckCircle2 class="mt-0.5 h-4 w-4 shrink-0" />
        <span>{{ successMessage }}</span>
      </div>

      <!-- KPIs -->
      <section class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <Card v-for="(k, i) in kpiCards" :key="k.label" :style="{ '--i': i }" class="cr-stagger">
          <CardContent>
            <div class="flex items-start justify-between">
              <div class="text-xs font-medium uppercase tracking-wider text-muted-foreground">{{ k.label }}</div>
              <span class="flex h-8 w-8 items-center justify-center rounded-md" :class="k.iconWrap">
                <component :is="k.icon" class="h-4 w-4" />
              </span>
            </div>
            <div :class="['mt-2 font-mono text-2xl font-semibold tabular-nums', k.tone]">{{ k.value }}</div>
            <div class="mt-1 text-xs text-muted-foreground">{{ k.hint }}</div>
          </CardContent>
        </Card>
      </section>

      <!-- Filtros + tabla (+ panel derecho de recepción al seleccionar una fila) -->
      <div :class="['grid grid-cols-1 items-start gap-6', selectedStudy ? 'xl:grid-cols-12' : '']">
      <Card :class="['cr-rise overflow-hidden', selectedStudy ? 'xl:col-span-8' : '']">
        <!-- Barra de filtros -->
        <div class="border-b border-border bg-muted/40 p-4">
          <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-12">
            <div class="lg:col-span-2">
              <Label for="f-branch" class="mb-1 block text-xs">Sucursal</Label>
              <Select
                id="f-branch"
                v-model="filterForm.branch_id"
                :disabled="$page.props.auth?.user?.role !== 1 && !!$page.props.auth?.user?.branch_id"
              >
                <option v-for="b in catalogs.branches" :key="b.id" :value="b.id">{{ b.name }}</option>
              </Select>
            </div>
            <div class="lg:col-span-2">
              <Label for="f-start" class="mb-1 block text-xs">Desde</Label>
              <Input id="f-start" v-model="filterForm.start_date" type="date" />
            </div>
            <div class="lg:col-span-2">
              <Label for="f-end" class="mb-1 block text-xs">Hasta</Label>
              <Input id="f-end" v-model="filterForm.end_date" type="date" />
            </div>
            <div class="lg:col-span-2">
              <Label for="f-status" class="mb-1 block text-xs">Estado</Label>
              <Select id="f-status" v-model="filterForm.status">
                <option :value="null">Todos</option>
                <option v-for="s in catalogs.statuses" :key="s.value" :value="s.value">{{ s.label }}</option>
              </Select>
            </div>
            <div class="lg:col-span-3">
              <Label for="f-search" class="mb-1 block text-xs">Buscar</Label>
              <div class="relative">
                <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                <Input
                  id="f-search"
                  v-model="filterForm.search"
                  placeholder="Paciente o notas…"
                  class="pl-9"
                  @keyup.enter="applyFilters"
                />
              </div>
            </div>
            <div class="flex items-end lg:col-span-1">
              <Button variant="primary" class="w-full" @click="applyFilters">Filtrar</Button>
            </div>
          </div>
        </div>

        <!-- Cabecera de la tabla -->
        <div class="flex items-center justify-between border-b border-border px-4 py-3">
          <div class="flex items-center gap-2">
            <ClipboardList class="h-[18px] w-[18px] text-primary" />
            <h2 class="text-sm font-semibold text-foreground">Estudios en lista de trabajo</h2>
          </div>
          <Button variant="primary" size="sm" @click="openCreateDrawer">
            <Plus class="h-4 w-4" /> Nuevo Registro
          </Button>
        </div>

        <!-- Tabla densa -->
        <div class="overflow-x-auto">
          <table class="w-full border-collapse">
            <thead>
              <tr class="border-b border-border text-left text-xs font-medium uppercase tracking-wide text-muted-foreground">
                <th class="px-3 py-2 font-medium">ID</th>
                <th class="px-3 py-2 font-medium">Fecha</th>
                <th class="px-3 py-2 font-medium">Paciente / Información</th>
                <th class="px-3 py-2 font-medium">Sucursal</th>
                <th class="px-3 py-2 font-medium">Convenio</th>
                <th class="px-3 py-2 font-medium">Estudios solicitados</th>
                <th class="px-3 py-2 text-right font-medium">Total s/IVA</th>
                <th class="px-3 py-2 text-center font-medium">Estado</th>
                <th class="px-3 py-2 text-center font-medium">Pago</th>
                <th class="px-3 py-2 text-center font-medium">Acciones</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="studies.length === 0">
                <td colspan="10" class="px-3 py-10 text-center text-sm text-muted-foreground">
                  No se encontraron estudios registrados para los filtros seleccionados.
                </td>
              </tr>
              <template v-for="study in studies" :key="study.id">
                <tr
                  class="cursor-pointer border-b border-border/60 align-top transition-colors hover:bg-muted/50"
                  :class="{
                    'bg-muted/60': isRowExpanded(study.id),
                    'bg-teal-50/60 ring-1 ring-inset ring-teal-200': selectedStudy?.id === study.id,
                  }"
                  @click="selectStudy(study)"
                >
                  <td class="px-3 py-2.5 font-mono text-xs font-medium text-muted-foreground tabular-nums">#{{ study.id }}</td>
                  <td class="px-3 py-2.5 font-mono text-xs text-muted-foreground tabular-nums">{{ formatDate(study.study_date) }}</td>
                  <td class="px-3 py-2.5">
                    <div class="text-sm font-medium text-foreground">
                      {{ study.patient.first_name }} {{ study.patient.paternal_last_name }} {{ study.patient.maternal_last_name }}
                    </div>
                    <div class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-xs text-muted-foreground">
                      <span class="inline-flex items-center gap-1"><Cake class="h-3 w-3" />{{ calculateAge(study.patient.birth_date) }} años</span>
                      <span class="inline-flex items-center gap-1"><User class="h-3 w-3" />{{ study.patient.gender }}</span>
                      <span class="inline-flex items-center gap-1"><Phone class="h-3 w-3" />{{ study.patient.phone_primary }}</span>
                    </div>
                  </td>
                  <td class="px-3 py-2.5">
                    <Badge tone="teal">{{ study.branch.name }}</Badge>
                  </td>
                  <td class="px-3 py-2.5">
                    <Badge tone="neutral">{{ study.payer.name }}</Badge>
                  </td>
                  <td class="px-3 py-2.5">
                    <div class="flex max-w-[260px] flex-wrap gap-1">
                      <span
                        v-for="st in study.study_types"
                        :key="st.id"
                        class="inline-flex items-center rounded-md border border-border px-1.5 py-0.5 text-xs font-medium text-muted-foreground"
                      >{{ st.name }}</span>
                    </div>
                  </td>
                  <td class="px-3 py-2.5 text-right font-mono text-sm font-medium text-foreground tabular-nums">
                    ${{ formatPrice(calculateStudyTotal(study)) }}
                  </td>
                  <td class="px-3 py-2.5 text-center">
                    <!-- "Para entrega" es clicable: registra la entrega (3→4) -->
                    <button
                      v-if="study.status === 3"
                      type="button"
                      title="Registrar entrega de resultados"
                      class="focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring rounded-md"
                      @click.stop="openDeliver(study)"
                    >
                      <Badge tone="amber" class="cursor-pointer gap-1 hover:bg-amber-100">
                        <PackageCheck class="h-3 w-3" /> Para entrega
                      </Badge>
                    </button>
                    <Badge v-else :tone="statusTone(study.status)">{{ getStatusLabel(study.status) }}</Badge>
                    <div v-if="study.delivered_to" class="mt-0.5 text-[11px] text-muted-foreground">
                      a {{ study.delivered_to }}
                    </div>
                  </td>
                  <td class="px-3 py-2.5 text-center">
                    <Badge :tone="pagoPill(study).tone">{{ pagoPill(study).label }}</Badge>
                  </td>
                  <td class="px-3 py-2.5">
                    <div class="flex items-center justify-center gap-1">
                      <button
                        type="button"
                        @click.stop="toggleRow(study.id)"
                        :title="isRowExpanded(study.id) ? 'Contraer detalle' : 'Ver desglose financiero'"
                        :aria-expanded="isRowExpanded(study.id)"
                        class="flex h-8 w-8 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-muted hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                      >
                        <ChevronUp v-if="isRowExpanded(study.id)" class="h-4 w-4" />
                        <ChevronDown v-else class="h-4 w-4" />
                      </button>
                      <Button
                        v-if="!isStudyPaid(study)"
                        variant="primary"
                        size="sm"
                        @click.stop="openCheckoutModal(study)"
                      >
                        <DollarSign class="h-3.5 w-3.5" /> Cobrar
                      </Button>
                      <Badge v-else tone="emerald" class="gap-1">
                        <CheckCircle2 class="h-3.5 w-3.5" /> Pagado
                      </Badge>
                    </div>
                  </td>
                </tr>

                <!-- Fila expandida: desglose -->
                <tr v-if="isRowExpanded(study.id)" class="border-b border-border bg-muted/40">
                  <td colspan="10" class="px-4 py-4">
                    <div class="grid grid-cols-1 gap-5 lg:grid-cols-12">
                      <!-- Desglose de costos -->
                      <div class="lg:col-span-7">
                        <div class="mb-2 flex items-center gap-1.5 text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                          <Receipt class="h-4 w-4 text-primary" />
                          Desglose de costos y honorarios (server-side)
                        </div>
                        <div class="overflow-hidden rounded-md border border-border bg-card">
                          <table class="w-full border-collapse">
                            <thead>
                              <tr class="border-b border-border text-left text-xs font-medium uppercase tracking-wide text-muted-foreground">
                                <th class="px-3 py-2 font-medium">Estudio</th>
                                <th class="px-3 py-2 text-right font-medium">Base s/IVA</th>
                                <th class="px-3 py-2 text-right font-medium">Hon. médico</th>
                                <th class="px-3 py-2 text-right font-medium">Hon. técnico</th>
                                <th class="px-3 py-2 text-right font-medium">Material</th>
                              </tr>
                            </thead>
                            <tbody>
                              <tr v-for="cost in study.costs" :key="cost.id" class="border-b border-border/60 last:border-0">
                                <td class="px-3 py-2 text-sm text-foreground">{{ cost.study_type.name }}</td>
                                <td class="px-3 py-2 text-right font-mono text-sm text-foreground tabular-nums">${{ formatPrice(cost.price) }}</td>
                                <td class="px-3 py-2 text-right font-mono text-sm text-muted-foreground tabular-nums">${{ formatPrice(cost.doctor_fee) }}</td>
                                <td class="px-3 py-2 text-right font-mono text-sm text-muted-foreground tabular-nums">${{ formatPrice(cost.technician_fee) }}</td>
                                <td class="px-3 py-2 text-right font-mono text-sm text-muted-foreground tabular-nums">${{ formatPrice(cost.material_cost) }}</td>
                              </tr>
                              <tr class="border-t border-border bg-muted/40 font-semibold">
                                <td class="px-3 py-2 text-xs uppercase tracking-wide text-foreground">Total s/IVA</td>
                                <td class="px-3 py-2 text-right font-mono text-sm text-foreground tabular-nums">${{ formatPrice(calculateStudyTotal(study)) }}</td>
                                <td class="px-3 py-2 text-right font-mono text-sm text-muted-foreground tabular-nums">${{ formatPrice(sumStudyField(study, 'doctor_fee')) }}</td>
                                <td class="px-3 py-2 text-right font-mono text-sm text-muted-foreground tabular-nums">${{ formatPrice(sumStudyField(study, 'technician_fee')) }}</td>
                                <td class="px-3 py-2 text-right font-mono text-sm text-muted-foreground tabular-nums">${{ formatPrice(sumStudyField(study, 'material_cost')) }}</td>
                              </tr>
                            </tbody>
                          </table>
                        </div>
                      </div>

                      <!-- Historial de pagos -->
                      <div class="lg:col-span-5">
                        <div class="mb-2 flex items-center gap-1.5 text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                          <CreditCard class="h-4 w-4 text-primary" />
                          Historial de pagos registrados
                        </div>
                        <div
                          v-if="study.payments.length === 0"
                          class="rounded-md border border-border bg-card px-4 py-4 text-center text-xs text-muted-foreground"
                        >
                          No existen pagos vinculados a este estudio en base de datos.
                        </div>
                        <div v-else class="space-y-2">
                          <div v-for="pay in study.payments" :key="pay.id" class="rounded-md border border-border bg-card p-3">
                            <div class="mb-1 flex items-center justify-between text-xs">
                              <span class="font-mono font-semibold text-foreground tabular-nums">PAGO #{{ pay.id }}</span>
                              <span class="font-mono text-muted-foreground tabular-nums">{{ formatDate(pay.created_at) }}</span>
                            </div>
                            <div class="grid grid-cols-2 gap-x-3 gap-y-0.5 text-xs">
                              <span class="text-muted-foreground">Forma de pago:
                                <span class="font-medium text-foreground">{{ methodLabel(pay.payment_method) }}</span>
                                <span v-if="pay.card_last4" class="font-mono tabular-nums"> ·•••• {{ pay.card_last4 }} {{ pay.card_bank }}</span>
                                <span v-else-if="pay.reference" class="font-mono tabular-nums"> · ref {{ pay.reference }}</span>
                              </span>
                              <span class="text-right text-muted-foreground">Subtotal: <span class="font-mono font-medium text-foreground tabular-nums">${{ formatPrice(pay.subtotal) }}</span></span>
                              <span class="text-muted-foreground">Folio: <span class="font-medium text-foreground">{{ pay.billing_folio || 'N/A' }}</span></span>
                              <span class="text-right text-muted-foreground">Descuento: <span class="font-mono font-medium text-foreground tabular-nums">${{ formatPrice(pay.discount_amount) }}</span></span>
                              <span class="text-muted-foreground">Recaudó: <span class="font-medium text-foreground">{{ pay.collected_by }}</span></span>
                              <span class="text-right font-semibold text-primary">Total c/IVA: <span class="font-mono tabular-nums">${{ formatPrice(pay.total) }}</span></span>
                            </div>
                            <!-- Nota de venta imprimible: folio consecutivo (se asigna al primer recibo en pagos migrados) -->
                            <div class="mt-2 flex items-center justify-between border-t border-border/60 pt-2">
                              <span class="text-xs text-muted-foreground">
                                Nota de venta (folio propio):
                                <span class="font-mono font-medium text-foreground tabular-nums">{{ pay.receipt_folio ?? 'se asigna al imprimir (pago migrado)' }}</span>
                              </span>
                              <Button variant="secondary" size="sm" @click="openReceipt(pay.id)">
                                <Printer class="h-3.5 w-3.5" /> Recibo
                              </Button>
                            </div>
                          </div>
                        </div>
                        <div v-if="study.notes" class="mt-3 text-xs">
                          <span class="font-medium text-foreground">Notas clínicas:</span>
                          <span class="ml-1 italic text-muted-foreground">"{{ study.notes }}"</span>
                        </div>
                      </div>
                    </div>
                  </td>
                </tr>
              </template>
            </tbody>
          </table>
        </div>
      </Card>

      <!-- PANEL DERECHO DE RECEPCIÓN: Información / Solicitud / Cobro -->
      <Card v-if="selectedStudy" class="cr-rise self-start xl:sticky xl:top-6 xl:col-span-4">
        <!-- Cabecera del panel -->
        <div class="flex items-center justify-between border-b border-border px-4 py-3">
          <div class="min-w-0">
            <div class="text-xs font-medium uppercase tracking-wide text-muted-foreground">
              Estudio seleccionado · <span class="font-mono tabular-nums">#{{ selectedStudy.id }}</span>
            </div>
            <div class="truncate text-sm font-semibold text-foreground">
              {{ selectedStudy.patient.first_name }} {{ selectedStudy.patient.paternal_last_name }} {{ selectedStudy.patient.maternal_last_name }}
            </div>
          </div>
          <button
            type="button"
            class="rounded-md p-1.5 text-muted-foreground transition-colors hover:bg-muted hover:text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
            aria-label="Cerrar panel"
            @click="closePanel"
          >
            <X class="h-4 w-4" />
          </button>
        </div>

        <!-- Tabs -->
        <div class="flex border-b border-border">
          <button
            v-for="t in [
              { key: 'info', label: 'Información', icon: Info },
              { key: 'solicitud', label: 'Solicitud', icon: ListChecks },
              { key: 'cobro', label: 'Cobro', icon: Wallet },
            ]"
            :key="t.key"
            type="button"
            :class="['flex flex-1 items-center justify-center gap-1.5 px-2 py-2.5 text-xs font-medium transition-colors',
              panelTab === t.key
                ? 'border-b-2 border-primary text-primary'
                : 'text-muted-foreground hover:text-foreground']"
            @click="panelTab = t.key"
          >
            <component :is="t.icon" class="h-3.5 w-3.5" /> {{ t.label }}
          </button>
        </div>

        <CardContent class="space-y-4">
          <!-- Borrador recuperable (autoguardado) -->
          <div
            v-if="panelDraft.restoreAvailable.value"
            class="flex items-center justify-between gap-2 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-700"
          >
            <span class="flex items-center gap-1.5"><History class="h-3.5 w-3.5" /> Hay cambios sin guardar.</span>
            <span class="flex gap-2">
              <button type="button" class="font-medium underline" @click="panelDraft.restore()">Recuperar</button>
              <button type="button" class="text-amber-600/80" @click="panelDraft.discard()">Descartar</button>
            </span>
          </div>

          <!-- TAB: INFORMACIÓN (verificación de recepción + GUARDAR) -->
          <template v-if="panelTab === 'info'">
            <div
              v-if="selectedStudy.status === 8"
              class="rounded-md border border-sky-200 bg-sky-50 px-3 py-2 text-xs text-sky-700"
            >
              Cita <span class="font-semibold">Agendada</span>: al GUARDAR confirmas que el paciente
              <span class="font-semibold">está en el edificio</span> y el estudio pasa a "En proceso".
            </div>

            <div class="space-y-3">
              <div>
                <Label class="mb-1 block text-xs">Fecha del estudio</Label>
                <Input v-model="panelForm.study_date" type="datetime-local" />
              </div>
              <div>
                <Label class="mb-1 block text-xs">Dependencia / Convenio</Label>
                <Select v-model="panelForm.payer_id">
                  <option v-for="p in catalogs.payers" :key="p.id" :value="p.id">{{ p.name }}</option>
                </Select>
              </div>
              <div>
                <Label class="mb-1 block text-xs">Doctor que envía</Label>
                <Select v-model="panelForm.doctor_id">
                  <option :value="null">— Sin asignar —</option>
                  <option v-for="d in catalogs.doctors" :key="d.id" :value="d.id">{{ d.name }}</option>
                </Select>
              </div>
              <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <div>
                  <Label class="mb-1 block text-xs">Técnico</Label>
                  <Select v-model="panelForm.technician_id">
                    <option :value="null">— Seleccione —</option>
                    <option v-for="t in catalogs.technicians" :key="t.id" :value="t.id">{{ t.name }}</option>
                  </Select>
                </div>
                <div>
                  <Label class="mb-1 block text-xs">Médico que interpreta</Label>
                  <Select v-model="panelForm.radiologist_id">
                    <option :value="null">— Seleccione —</option>
                    <option v-for="r in catalogs.radiologists" :key="r.id" :value="r.id">{{ r.name }}</option>
                  </Select>
                </div>
              </div>
              <div>
                <Label class="mb-1 block text-xs">Estudio(s) a realizar</Label>
                <!-- Misma UX que la agenda: escribir → filtrar con precio (Meili/Scout) -->
                <div class="relative">
                  <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                  <Input v-model="panelStudyQuery" class="pl-9" placeholder="Escriba para buscar estudios…" />
                </div>
                <div v-if="panelStudyResults.length" class="mt-1 max-h-40 overflow-y-auto rounded-md border border-border">
                  <button
                    v-for="st in panelStudyResults"
                    :key="st.id"
                    type="button"
                    class="flex w-full items-center justify-between gap-2 px-3 py-1.5 text-left text-sm text-foreground transition-colors hover:bg-muted focus-visible:bg-muted focus-visible:outline-none"
                    @click="addPanelStudy(st)"
                  >
                    <span>{{ st.name }} <span class="text-xs text-muted-foreground">{{ st.labAreaCode }}</span></span>
                    <span class="font-mono text-xs tabular-nums text-muted-foreground">
                      {{ st.price != null ? '$' + formatPrice(st.price) : 's/precio' }}
                    </span>
                  </button>
                </div>
                <p v-else-if="panelStudyQuery.length >= 2" class="mt-1 text-xs text-muted-foreground">Sin coincidencias.</p>

                <!-- Seleccionados -->
                <div v-if="panelSelectedStudies.length" class="mt-2 space-y-1">
                  <div
                    v-for="st in panelSelectedStudies"
                    :key="st.id"
                    class="flex items-center justify-between gap-2 rounded-md border border-teal-100 bg-teal-50/60 px-3 py-1.5 text-sm text-teal-800"
                  >
                    <span>{{ st.name }}</span>
                    <span class="flex items-center gap-2">
                      <span class="font-mono text-xs tabular-nums">${{ formatPrice(st.price) }}</span>
                      <button type="button" class="rounded p-0.5 text-teal-600 hover:bg-teal-100" @click="removePanelStudy(st.id)">
                        <X class="h-3.5 w-3.5" />
                      </button>
                    </span>
                  </div>
                </div>
                <p class="mt-1 text-right text-xs text-muted-foreground">
                  Subtotal s/IVA:
                  <span class="font-mono font-semibold tabular-nums text-foreground">${{ formatPrice(panelSubtotal) }}</span>
                </p>
              </div>
              <div>
                <Label class="mb-1 block text-xs">Notas / indicaciones</Label>
                <textarea
                  v-model="panelForm.notes"
                  rows="2"
                  class="w-full rounded-md border border-input bg-card px-3 py-2 text-sm text-foreground placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                ></textarea>
              </div>

              <Button variant="primary" class="w-full" :disabled="panelSaving" @click="savePanel">
                <Save class="h-4 w-4" />
                {{ panelSaving ? 'Guardando…' : (selectedStudy.status === 8 ? 'Guardar · paciente en el edificio' : 'Guardar') }}
              </Button>
            </div>
          </template>

          <!-- TAB: SOLICITUD DE ESTUDIOS (desglose de costos, solo lectura) -->
          <template v-else-if="panelTab === 'solicitud'">
            <div class="space-y-2">
              <div
                v-for="cost in selectedStudy.costs"
                :key="cost.id"
                class="rounded-md border border-border bg-card p-3 text-sm"
              >
                <div class="flex items-center justify-between">
                  <span class="font-medium text-foreground">{{ cost.study_type.name }}</span>
                  <span class="font-mono tabular-nums text-foreground">${{ formatPrice(cost.price) }}</span>
                </div>
                <div class="mt-1 grid grid-cols-3 gap-1 text-xs text-muted-foreground">
                  <span>Hon. méd: <span class="font-mono tabular-nums">${{ formatPrice(cost.doctor_fee) }}</span></span>
                  <span>Hon. téc: <span class="font-mono tabular-nums">${{ formatPrice(cost.technician_fee) }}</span></span>
                  <span>Material: <span class="font-mono tabular-nums">${{ formatPrice(cost.material_cost) }}</span></span>
                </div>
              </div>
              <div class="flex items-center justify-between rounded-md border border-teal-200 bg-teal-50 px-3 py-2">
                <span class="text-xs font-semibold uppercase tracking-wide text-teal-700">Total s/IVA</span>
                <span class="font-mono text-lg font-semibold tabular-nums text-teal-700">${{ formatPrice(calculateStudyTotal(selectedStudy)) }}</span>
              </div>
            </div>
          </template>

          <!-- TAB: COBRO (estado de pago + POS) -->
          <template v-else>
            <div class="space-y-3">
              <div class="flex items-center justify-between">
                <span class="text-xs font-medium uppercase tracking-wide text-muted-foreground">Estado del pago</span>
                <Badge :tone="pagoPill(selectedStudy).tone">{{ pagoPill(selectedStudy).label }}</Badge>
              </div>
              <div
                v-if="selectedStudy.payments.length === 0"
                class="rounded-md border border-border bg-muted/40 px-3 py-3 text-center text-xs text-muted-foreground"
              >
                Sin pagos registrados.
              </div>
              <div v-else class="space-y-2">
                <div v-for="pay in selectedStudy.payments" :key="pay.id" class="rounded-md border border-border bg-card p-3 text-xs">
                  <div class="flex items-center justify-between">
                    <span class="font-mono font-semibold tabular-nums text-foreground">PAGO #{{ pay.id }}</span>
                    <span class="font-mono font-semibold tabular-nums text-primary">${{ formatPrice(pay.total) }}</span>
                  </div>
                  <div class="mt-0.5 text-muted-foreground">
                    {{ formatDate(pay.created_at) }} · {{ methodLabel(pay.payment_method) }}
                    <span v-if="pay.card_last4" class="font-mono tabular-nums">·•••• {{ pay.card_last4 }}</span>
                  </div>
                </div>
              </div>
              <Button
                v-if="!isStudyPaid(selectedStudy)"
                variant="primary"
                class="w-full"
                @click="openCheckoutModal(selectedStudy)"
              >
                <DollarSign class="h-4 w-4" /> Cobrar ahora
              </Button>
            </div>
          </template>
        </CardContent>
      </Card>
      </div>
    </div>

    <!-- DRAWER: ALTA DE NUEVO ESTUDIO -->
    <Dialog
      v-model:open="createDrawer"
      variant="drawer"
      title="Registrar nuevo estudio"
      description="Alta de paciente y orden de estudios"
    >
      <!-- Cabecera del drawer (slate-900) -->
      <div class="flex h-16 shrink-0 items-center gap-2 bg-nav px-5 text-white">
        <FilePlus class="h-[18px] w-[18px] text-teal-400" />
        <h2 class="text-sm font-semibold">Registrar nuevo estudio</h2>
      </div>

      <form class="flex min-h-0 flex-1 flex-col" @submit.prevent="submitCreateStudy">
        <div class="min-h-0 flex-1 space-y-5 overflow-y-auto p-5">
          <!-- 1. Paciente -->
          <div>
            <div class="mb-3 flex items-center justify-between">
              <span class="text-xs font-semibold uppercase tracking-wide text-muted-foreground">Información del paciente</span>
              <div class="inline-flex rounded-md border border-border p-0.5">
                <button
                  type="button"
                  @click="patientSearchMode = true"
                  :class="cn('rounded px-3 py-1 text-xs font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring',
                    patientSearchMode ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-muted')"
                >Buscar existente</button>
                <button
                  type="button"
                  @click="patientSearchMode = false"
                  :class="cn('rounded px-3 py-1 text-xs font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring',
                    !patientSearchMode ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:bg-muted')"
                >Nuevo paciente</button>
              </div>
            </div>

            <!-- Modo A: buscar paciente existente -->
            <div v-if="patientSearchMode" class="rounded-md border border-border bg-muted/40 p-4">
              <Label for="patient-search" class="mb-1 block text-xs">Buscar paciente</Label>
              <div class="relative">
                <UserSearch class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                <Input
                  id="patient-search"
                  v-model="patientSearchQuery"
                  class="pl-9"
                  placeholder="Escriba nombre o teléfono…"
                  autocomplete="off"
                  @focus="patientListOpen = true"
                  @input="patientListOpen = true"
                  @keydown.esc="patientListOpen = false"
                />
                <!-- Lista de resultados -->
                <ul
                  v-if="patientListOpen && patientAutocompleteList.length"
                  class="absolute z-20 mt-1 max-h-56 w-full overflow-y-auto rounded-md border border-border bg-card py-1 shadow-[0_8px_24px_rgba(15,23,42,0.12)]"
                >
                  <li v-for="p in patientAutocompleteList" :key="p.id">
                    <button
                      type="button"
                      @click="selectPatientFromList(p)"
                      class="flex w-full items-center px-3 py-1.5 text-left text-sm text-foreground transition-colors hover:bg-muted focus-visible:bg-muted focus-visible:outline-none"
                    >{{ p.label }}</button>
                  </li>
                </ul>
                <p
                  v-else-if="patientListOpen && patientSearchQuery.length >= 2"
                  class="absolute z-20 mt-1 w-full rounded-md border border-border bg-card px-3 py-2 text-xs text-muted-foreground shadow-[0_8px_24px_rgba(15,23,42,0.12)]"
                >Sin coincidencias.</p>
              </div>

              <div v-if="selectedPatientObj" class="mt-3 grid grid-cols-2 gap-x-3 gap-y-1 text-xs">
                <span class="text-muted-foreground">Nombre: <span class="font-medium text-foreground">{{ selectedPatientObj.first_name }} {{ selectedPatientObj.paternal_last_name }}</span></span>
                <span class="text-muted-foreground">Teléfono: <span class="font-medium text-foreground">{{ selectedPatientObj.phone_primary }}</span></span>
                <span class="col-span-2 text-muted-foreground">Dirección: <span class="font-medium text-foreground">{{ selectedPatientObj.address || 'N/A' }}</span></span>
              </div>
            </div>

            <!-- Modo B: nuevo paciente -->
            <div v-else class="grid grid-cols-1 gap-3 rounded-md border border-border bg-muted/40 p-4 sm:grid-cols-3">
              <!-- Captura por foto de identificación (IA) -->
              <div class="sm:col-span-3 flex flex-wrap items-center gap-3 rounded-md border border-dashed border-border bg-background/60 p-3">
                <input ref="idFileInput" type="file" accept="image/*" capture="environment" class="hidden" @change="onIdFileSelected" />
                <Button type="button" variant="secondary" :disabled="scanState.loading" @click="triggerIdScan">
                  <Loader2 v-if="scanState.loading" class="h-4 w-4 animate-spin" />
                  <Camera v-else class="h-4 w-4" />
                  {{ scanState.loading ? 'Leyendo identificación…' : 'Escanear identificación (IA)' }}
                </Button>
                <span class="text-xs text-muted-foreground">Toma o sube una foto del INE/IFE/credencial y la IA rellena los datos.</span>
                <p v-if="scanState.error" class="w-full text-xs text-rose-600">{{ scanState.error }}</p>
                <p v-else-if="scanState.result" class="w-full text-xs text-emerald-600">
                  Datos prellenados desde {{ scanState.result.document_type }}. Revisa y corrige antes de guardar.
                </p>
              </div>
              <div>
                <Label for="np-first" class="mb-1 block text-xs">Nombre(s)*</Label>
                <Input id="np-first" v-model="createStudyForm.first_name" required />
              </div>
              <div>
                <Label for="np-pat" class="mb-1 block text-xs">Ape. paterno*</Label>
                <Input id="np-pat" v-model="createStudyForm.paternal_last_name" required />
              </div>
              <div>
                <Label for="np-mat" class="mb-1 block text-xs">Ape. materno</Label>
                <Input id="np-mat" v-model="createStudyForm.maternal_last_name" />
              </div>
              <div class="sm:col-span-1">
                <Label for="np-gender" class="mb-1 block text-xs">Género*</Label>
                <Select id="np-gender" v-model="createStudyForm.gender" required>
                  <option value="M">M</option>
                  <option value="F">F</option>
                </Select>
              </div>
              <div class="sm:col-span-2">
                <Label for="np-birth" class="mb-1 block text-xs">Fecha nacimiento*</Label>
                <Input id="np-birth" v-model="createStudyForm.birth_date" type="date" required />
              </div>
              <div class="sm:col-span-1">
                <Label for="np-phone" class="mb-1 block text-xs">Teléfono primario*</Label>
                <Input id="np-phone" v-model="createStudyForm.phone_primary" required />
              </div>
              <div class="sm:col-span-2">
                <Label for="np-email" class="mb-1 block text-xs">Correo electrónico</Label>
                <Input id="np-email" v-model="createStudyForm.email" type="email" />
              </div>
              <div class="sm:col-span-3">
                <Label for="np-addr" class="mb-1 block text-xs">Dirección completa</Label>
                <Input id="np-addr" v-model="createStudyForm.address" />
              </div>
            </div>
          </div>

          <!-- 2. Orden de estudios -->
          <div>
            <div class="mb-3 text-xs font-semibold uppercase tracking-wide text-muted-foreground">Información de la orden</div>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
              <div>
                <Label for="os-branch" class="mb-1 block text-xs">Sucursal de atención*</Label>
                <Select
                  id="os-branch"
                  v-model="createStudyForm.branch_id"
                  required
                  :disabled="$page.props.auth?.user?.role !== 1 && !!$page.props.auth?.user?.branch_id"
                >
                  <option v-for="b in catalogs.branches" :key="b.id" :value="b.id">{{ b.name }}</option>
                </Select>
              </div>
              <div>
                <Label for="os-payer" class="mb-1 block text-xs">Convenio / aseguradora*</Label>
                <Select id="os-payer" v-model="createStudyForm.payer_id" required @update:model-value="onPayerChanged">
                  <option v-for="p in catalogs.payers" :key="p.id" :value="p.id">{{ p.name }}</option>
                </Select>
              </div>

              <!-- Médico solicitante (autocomplete) -->
              <div class="sm:col-span-2">
                <Label for="os-doctor" class="mb-1 block text-xs">Médico solicitante</Label>
                <div class="relative">
                  <Stethoscope class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                  <Input
                    id="os-doctor"
                    v-model="doctorSearchQuery"
                    class="pl-9"
                    placeholder="Escriba para buscar o registrar nuevo…"
                    autocomplete="off"
                    @focus="doctorListOpen = true"
                    @input="doctorListOpen = true"
                    @keydown.esc="doctorListOpen = false"
                  />
                  <ul
                    v-if="doctorListOpen && doctorAutocompleteList.length"
                    class="absolute z-20 mt-1 max-h-56 w-full overflow-y-auto rounded-md border border-border bg-card py-1 shadow-[0_8px_24px_rgba(15,23,42,0.12)]"
                  >
                    <li v-for="d in doctorAutocompleteList" :key="d.id">
                      <button
                        type="button"
                        @click="selectDoctorFromList(d)"
                        class="flex w-full items-center px-3 py-1.5 text-left text-sm text-foreground transition-colors hover:bg-muted focus-visible:bg-muted focus-visible:outline-none"
                      >{{ d.label }}</button>
                    </li>
                  </ul>
                </div>
                <!-- Registro de médico nuevo por texto libre -->
                <div v-if="!selectedDoctorObj" class="mt-2">
                  <Input
                    v-model="createStudyForm.doctor_name"
                    placeholder="Ej. Dr. Juan Pérez (médico nuevo)"
                  />
                  <p class="mt-1 text-xs text-muted-foreground">
                    Si no selecciona un médico existente, escriba el nombre aquí para registrarlo automáticamente.
                  </p>
                </div>
              </div>

              <!-- Estudios a realizar: misma UX que la agenda (escribir → filtrar con precio) -->
              <div class="sm:col-span-2">
                <Label class="mb-1 block text-xs">Estudios a realizar (uno o varios)*</Label>
                <div class="relative">
                  <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                  <Input v-model="createStudyQuery" class="pl-9" placeholder="Escriba para buscar estudios (ej. biometría hemática)…" />
                </div>
                <div v-if="createStudyResults.length" class="mt-1 max-h-44 overflow-y-auto rounded-md border border-border bg-card">
                  <button
                    v-for="st in createStudyResults"
                    :key="st.id"
                    type="button"
                    class="flex w-full items-center justify-between gap-2 px-3 py-1.5 text-left text-sm text-foreground transition-colors hover:bg-muted focus-visible:bg-muted focus-visible:outline-none"
                    @click="addCreateStudy(st)"
                  >
                    <span>{{ st.name }} <span class="text-xs text-muted-foreground">{{ st.labAreaCode }}</span></span>
                    <span class="font-mono text-xs tabular-nums text-muted-foreground">
                      {{ st.price != null ? '$' + formatPrice(st.price) : 's/precio' }}
                    </span>
                  </button>
                </div>
                <p v-else-if="createStudyQuery.length >= 2" class="mt-1 text-xs text-muted-foreground">Sin coincidencias.</p>

                <!-- Seleccionados (con precio del convenio elegido) -->
                <div v-if="createStudyForm.study_type_ids.length" class="mt-2 space-y-1">
                  <div
                    v-for="id in createStudyForm.study_type_ids"
                    :key="id"
                    class="flex items-center justify-between gap-2 rounded-md border border-teal-100 bg-teal-50/60 px-3 py-1.5 text-sm text-teal-800"
                  >
                    <span>{{ studyTypeName(id) }}</span>
                    <span class="flex items-center gap-2">
                      <span class="font-mono text-xs tabular-nums">${{ formatPrice(getStudyTypePrice(id, createStudyForm.payer_id)) }}</span>
                      <button type="button" @click="removeStudyType(id)" class="rounded p-0.5 text-teal-600 hover:bg-teal-100" aria-label="Quitar">
                        <X class="h-3.5 w-3.5" />
                      </button>
                    </span>
                  </div>
                </div>
              </div>

              <div class="sm:col-span-2">
                <Label for="os-reason" class="mb-1 block text-xs">Causa / a quién corresponda</Label>
                <Input id="os-reason" v-model="createStudyForm.placeholder_reason" placeholder="Ej. A QUIEN CORRESPONDA…" />
              </div>

              <div class="sm:col-span-2">
                <Label for="os-notes" class="mb-1 block text-xs">Notas clínicas / indicaciones</Label>
                <textarea
                  id="os-notes"
                  v-model="createStudyForm.notes"
                  rows="2"
                  class="w-full rounded-md border border-input bg-card px-3 py-2 text-sm text-foreground placeholder:text-muted-foreground transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                ></textarea>
              </div>
            </div>

            <!-- Preview subtotal -->
            <div class="mt-4 flex items-center justify-between rounded-md border border-teal-200 bg-teal-50 px-4 py-3">
              <span class="text-xs font-semibold uppercase tracking-wide text-teal-700">Subtotal estimado (s/IVA)</span>
              <span class="font-mono text-2xl font-semibold text-teal-700 tabular-nums">${{ formatPrice(computedClientSubtotal) }}</span>
            </div>
          </div>
        </div>

        <!-- Acciones del drawer (footer fijo) -->
        <div class="flex shrink-0 gap-3 border-t border-border bg-card p-4">
          <Button type="button" variant="secondary" class="flex-1" @click="createDrawer = false">Cancelar</Button>
          <Button type="submit" variant="primary" class="flex-1" :disabled="savingStudy">
            {{ savingStudy ? 'Registrando…' : 'Registrar' }}
          </Button>
        </div>
      </form>
    </Dialog>

    <!-- DIALOG: COBRO POS -->
    <Dialog
      v-model:open="checkoutDialog"
      variant="modal"
      title="Punto de venta — cobro de estudios"
      description="Cobro POS del estudio"
    >
      <template v-if="checkoutStudy">
        <!-- Cabecera POS (teal) -->
        <div class="flex h-14 shrink-0 items-center gap-2 rounded-t-lg bg-nav px-5 text-white">
          <CashRegister class="h-[18px] w-[18px] text-teal-400" />
          <h2 class="text-sm font-semibold">Punto de venta (POS) · Cobro</h2>
        </div>

        <div class="min-h-0 flex-1 space-y-4 overflow-y-auto p-5">
          <!-- Resumen -->
          <div>
            <div class="text-xs font-medium uppercase tracking-wide text-muted-foreground">Orden #{{ checkoutStudy.id }}</div>
            <div class="text-base font-semibold text-foreground">{{ checkoutStudy.patient.first_name }} {{ checkoutStudy.patient.paternal_last_name }}</div>
            <div class="text-xs text-muted-foreground">Convenio activo: <span class="font-medium text-foreground">{{ checkoutStudy.payer.name }}</span></div>
            <div class="mt-3 space-y-1 rounded-md border border-border bg-muted/40 p-3">
              <div
                v-for="st in checkoutStudy.study_types"
                :key="st.id"
                class="flex items-center justify-between text-sm"
              >
                <span class="text-foreground">{{ st.name }}</span>
                <span class="font-mono font-medium text-foreground tabular-nums">${{ formatPrice(getStudyTypePrice(st.id, checkoutStudy.payer_id)) }}</span>
              </div>
            </div>
          </div>

          <!-- Descuento y método -->
          <div class="grid grid-cols-2 gap-3">
            <div>
              <Label for="co-disc-type" class="mb-1 block text-xs">Tipo descuento</Label>
              <Select id="co-disc-type" v-model="checkoutForm.discount_type">
                <option value="pesos">Pesos ($)</option>
                <option value="percentage">Porcentaje (%)</option>
              </Select>
            </div>
            <div>
              <Label for="co-disc-amt" class="mb-1 block text-xs">Cantidad</Label>
              <Input id="co-disc-amt" v-model.number="checkoutForm.discount_amount" type="number" min="0" />
            </div>
            <div class="col-span-2">
              <Label for="co-method" class="mb-1 block text-xs">Forma de pago*</Label>
              <Select id="co-method" v-model="checkoutForm.payment_method" required>
                <option v-for="m in catalogs.paymentMethods" :key="m.value" :value="m.value">{{ m.label }}</option>
              </Select>
            </div>

            <!-- Tarjeta: últimos 4 dígitos + banco -->
            <template v-if="methodRequiresCard">
              <div>
                <Label for="co-last4" class="mb-1 block text-xs">Últimos 4 dígitos*</Label>
                <Input
                  id="co-last4" v-model="checkoutForm.card_last4" maxlength="4" inputmode="numeric"
                  pattern="[0-9]{4}" placeholder="0000" class="font-mono tabular-nums"
                />
              </div>
              <div>
                <Label for="co-bank" class="mb-1 block text-xs">Banco*</Label>
                <Select id="co-bank" v-model="checkoutForm.card_bank">
                  <option value="">Seleccione…</option>
                  <option v-for="b in catalogs.banks" :key="b" :value="b">{{ b }}</option>
                </Select>
              </div>
            </template>

            <!-- Referencia / SPEI (transferencia) o número de cheque -->
            <div v-if="['transferencia', 'cheque'].includes(checkoutForm.payment_method)" class="col-span-2">
              <Label for="co-ref" class="mb-1 block text-xs">
                {{ checkoutForm.payment_method === 'cheque' ? 'Número de cheque' : 'Referencia / SPEI' }}
              </Label>
              <Input id="co-ref" v-model="checkoutForm.reference" class="font-mono tabular-nums" />
            </div>
          </div>

          <!-- Recálculo (espejo del server-side) -->
          <div class="space-y-1.5 rounded-md border border-border bg-muted/40 p-4 text-sm">
            <div class="flex justify-between text-muted-foreground">
              <span>Subtotal s/IVA</span>
              <span class="font-mono font-medium text-foreground tabular-nums">${{ formatPrice(checkoutCalculatedMath.subtotal) }}</span>
            </div>
            <div class="flex justify-between text-rose-600">
              <span>Descuento aplicado</span>
              <span class="font-mono font-medium tabular-nums">-${{ formatPrice(checkoutCalculatedMath.discountReal) }}</span>
            </div>
            <div class="flex justify-between border-t border-border pt-1.5 text-muted-foreground">
              <span>Base gravable</span>
              <span class="font-mono font-medium text-foreground tabular-nums">${{ formatPrice(checkoutCalculatedMath.netSubtotal) }}</span>
            </div>
            <div class="flex justify-between text-muted-foreground">
              <span>IVA recalculado (16%)</span>
              <span class="font-mono font-medium text-foreground tabular-nums">${{ formatPrice(checkoutCalculatedMath.tax) }}</span>
            </div>
            <div class="mt-1 flex items-center justify-between border-t border-border pt-2">
              <span class="text-sm font-semibold text-foreground">Total neto c/IVA</span>
              <span class="font-mono text-2xl font-semibold text-primary tabular-nums">${{ formatPrice(checkoutCalculatedMath.total) }}</span>
            </div>
          </div>

          <div>
            <!-- El folio propio (nota de venta) lo asigna el sistema al cobrar;
                 este campo es SOLO para el folio de factura externa. -->
            <Label for="co-folio" class="mb-1 block text-xs">Folio de factura (opcional)</Label>
            <Input id="co-folio" v-model="checkoutForm.billing_folio" />
            <p class="mt-1 text-xs text-muted-foreground">
              La nota de venta recibe su folio consecutivo propio automáticamente al cobrar.
            </p>
          </div>
          <div>
            <Label for="co-notes" class="mb-1 block text-xs">Notas del cobro</Label>
            <textarea
              id="co-notes"
              v-model="checkoutForm.notes"
              rows="2"
              class="w-full rounded-md border border-input bg-card px-3 py-2 text-sm text-foreground placeholder:text-muted-foreground transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
            ></textarea>
          </div>
        </div>

        <!-- Acciones POS -->
        <div class="flex shrink-0 gap-3 border-t border-border bg-card p-4">
          <Button type="button" variant="secondary" class="flex-1" @click="checkoutDialog = false">Cancelar</Button>
          <Button type="button" variant="primary" class="flex-1" :disabled="payingPOS" @click="submitPOSPayment">
            {{ payingPOS ? 'Cobrando…' : 'Confirmar y cobrar' }}
          </Button>
        </div>
      </template>
    </Dialog>

    <!-- DIALOG: ENTREGA DE RESULTADOS (3 → 4) -->
    <Dialog v-model:open="deliverDialog" variant="modal" title="Registrar entrega" content-class="max-w-md">
      <template #default="{ close }">
        <div v-if="deliverStudyObj" class="flex flex-col">
          <div class="shrink-0 border-b border-border px-6 py-4">
            <h2 class="flex items-center gap-2 text-base font-semibold text-foreground">
              <PackageCheck class="h-[18px] w-[18px] text-primary" />
              Registrar entrega de resultados
            </h2>
          </div>
          <div class="space-y-3 px-6 py-5">
            <p class="text-sm text-muted-foreground">
              Estudio <span class="font-mono font-medium tabular-nums text-foreground">#{{ deliverStudyObj.id }}</span> de
              <span class="font-medium text-foreground">
                {{ deliverStudyObj.patient.first_name }} {{ deliverStudyObj.patient.paternal_last_name }}
              </span>. El estudio pasará a <span class="font-semibold text-foreground">Entregado</span>.
            </p>
            <div>
              <Label class="mb-1 block text-xs">¿A quién se entrega?*</Label>
              <Input
                v-model="deliverForm.delivered_to"
                placeholder="ej. al paciente / a su esposa María…"
                @keyup.enter="deliverForm.delivered_to && submitDeliver()"
              />
            </div>
          </div>
          <div class="flex shrink-0 items-center justify-end gap-2 border-t border-border px-6 py-4">
            <Button variant="secondary" @click="close">Cancelar</Button>
            <Button variant="primary" :disabled="!deliverForm.delivered_to || delivering" @click="submitDeliver">
              <PackageCheck class="h-4 w-4" />
              {{ delivering ? 'Registrando…' : 'Confirmar entrega' }}
            </Button>
          </div>
        </div>
      </template>
    </Dialog>
  </AppLayout>
</template>

<script setup>
import { ref, computed, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { cn } from '@/lib/utils';
import { Card, CardContent } from '@/Components/ui/card';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import { Select } from '@/Components/ui/select';
import { Dialog } from '@/Components/ui/dialog';
import {
  AlertTriangle, CheckCircle2, Search, ClipboardList, Plus, Cake, User, Phone,
  ChevronUp, ChevronDown, DollarSign, Receipt, CreditCard, FilePlus, UserSearch,
  Stethoscope, X, Banknote as CashRegister, Camera, Loader2, Printer,
  Save, PackageCheck, History, Info, ListChecks, Wallet,
} from 'lucide-vue-next';
import { useAutosave } from '@/composables/useAutosave';

const props = defineProps({
  studies: Array,
  filters: Object,
  kpis: Object,
  catalogs: Object,
});

const successMessage = ref(null);

// Row Expand State
const expandedRows = ref([]);
const isRowExpanded = (id) => expandedRows.value.includes(id);
const toggleRow = (id) => {
  if (expandedRows.value.includes(id)) {
    expandedRows.value = expandedRows.value.filter(rowId => rowId !== id);
  } else {
    expandedRows.value.push(id);
  }
};

// Filters Setup
const filterForm = ref({
  branch_id: props.filters.branch_id || null,
  start_date: props.filters.start_date || '',
  end_date: props.filters.end_date || '',
  status: props.filters.status || null,
  search: props.filters.search || '',
});

const applyFilters = () => {
  router.get('/main', filterForm.value, {
    preserveState: true,
    preserveScroll: true,
  });
};

// Helper de sucursal. El rol del usuario se muestra desde el backend vía
// role_label (UserRole::label(), única fuente de verdad; ver AppLayout.vue).
const userBranch = computed(() => {
  const currentBranchId = router.page?.props?.auth?.user?.branch_id;
  if (!currentBranchId) return null;
  return props.catalogs.branches.find(b => b.id === currentBranchId) || null;
});

const getStatusLabel = (status) => {
  const match = props.catalogs.statuses.find(s => s.value === status);
  return match ? match.label : 'Desconocido';
};

const getStatusColor = (status) => {
  const mapping = {
    1: 'blue',      // En proceso
    2: 'purple',    // Generado
    3: 'teal',      // Para entrega
    4: 'success',   // Entregado
    5: 'error',     // Retraso
    6: 'grey',      // Cancelado
    7: 'amber',     // En espera
    8: 'indigo',    // Agendado
    9: 'orange',    // En revisión
    10: 'blue-grey',// Revisado
    11: 'success'   // Aprobado
  };
  return mapping[status] || 'grey';
};

// Tonos de badge por estado: fondo color/10 + texto color/700.
// Mapea StudyStatus a las tonalidades del design system.
const statusTone = (status) => ({
  1: 'sky',     // En proceso
  2: 'sky',     // Generado
  3: 'amber',   // Para entrega
  4: 'emerald', // Entregado
  5: 'rose',    // Retraso
  6: 'rose',    // Cancelado
  7: 'amber',   // En espera
  8: 'sky',     // Agendado
  9: 'amber',   // En revisión
  10: 'sky',    // Revisado
  11: 'emerald',// Aprobado
}[status] ?? 'neutral');

// Math Helpers
const formatPrice = (price) => {
  const num = parseFloat(price);
  if (isNaN(num)) return '0.00';
  return num.toFixed(2).replace(/\d(?=(\d{3})+\.)/g, '$&,');
};

const calculateStudyTotal = (study) => {
  return study.costs.reduce((sum, cost) => sum + parseFloat(cost.price), 0);
};

const sumStudyField = (study, field) => {
  return study.costs.reduce((sum, cost) => sum + parseFloat(cost[field] || 0), 0);
};

const isStudyPaid = (study) => {
  return study.payments && study.payments.length > 0;
};

// Columna Pago: SOLO estado de cobro (revisión de producto: nunca repetir "Agendado"
// aquí). Derivado de payments (verdad del cobro), nunca de flags.
const pagoPill = (study) => (
  isStudyPaid(study)
    ? { tone: 'emerald', label: 'Pagado' }
    : { tone: 'amber', label: 'Sin pago' }
);

// ----------------------------------------------------
// PANEL DERECHO DE RECEPCIÓN (Información / Solicitud / Cobro).
// GUARDAR = paciente en el edificio (AGENDADO → EN PROCESO, ciclo RIS).
// ----------------------------------------------------
const selectedStudy = ref(null);
const panelTab = ref('info');
const panelSaving = ref(false);

const panelForm = ref({
  study_id: null, patient_id: null, payer_id: null, doctor_id: null,
  technician_id: null, radiologist_id: null, study_date: '', study_type_ids: [], notes: '',
});

// Autoguardado del panel (un borrador; solo se ofrece si es del mismo estudio).
const panelDraft = useAutosave('worklist.panel', panelForm);

const toLocalInput = (dateStr) => {
  const d = new Date(dateStr);
  return new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().substring(0, 16);
};

// Buscador de estudios del panel (misma UX que la agenda: escribir → filtrar con precio).
const panelStudyQuery = ref('');
const panelStudyResults = ref([]);
const panelSelectedStudies = ref([]); // [{id, name, price}]
let panelStudyTimer = null;

watch(panelStudyQuery, (val) => {
  clearTimeout(panelStudyTimer);
  if (!val || val.length < 2) { panelStudyResults.value = []; return; }
  panelStudyTimer = setTimeout(async () => {
    try {
      const payer = panelForm.value.payer_id ?? '';
      const res = await fetch(`/agenda/study-types?q=${encodeURIComponent(val)}&payer_id=${payer}`);
      panelStudyResults.value = await res.json();
    } catch { panelStudyResults.value = []; }
  }, 250);
});

// Si cambia el convenio, refrescar precios de los chips desde la matriz local.
watch(() => panelForm.value.payer_id, (payerId) => {
  panelSelectedStudies.value = panelSelectedStudies.value.map((st) => ({
    ...st,
    price: getStudyTypePrice(st.id, payerId),
  }));
});

const addPanelStudy = (st) => {
  if (!panelForm.value.study_type_ids.includes(st.id)) {
    panelForm.value.study_type_ids.push(st.id);
    panelSelectedStudies.value.push({ id: st.id, name: st.name, price: st.price ?? getStudyTypePrice(st.id, panelForm.value.payer_id) });
  }
  panelStudyQuery.value = '';
  panelStudyResults.value = [];
};

const removePanelStudy = (id) => {
  panelForm.value.study_type_ids = panelForm.value.study_type_ids.filter((x) => x !== id);
  panelSelectedStudies.value = panelSelectedStudies.value.filter((x) => x.id !== id);
};

const selectStudy = async (study) => {
  selectedStudy.value = study;
  panelTab.value = 'info';
  panelDraft.stop();
  panelForm.value = {
    study_id: study.id,
    patient_id: study.patient_id,
    payer_id: study.payer_id,
    doctor_id: study.doctor_id,
    technician_id: study.technician_id,
    radiologist_id: study.radiologist_id,
    study_date: toLocalInput(study.study_date),
    study_type_ids: study.study_types.map((s) => s.id),
    notes: study.notes || '',
  };
  // Chips desde los costos reales del estudio (nombre + precio cobrado).
  panelSelectedStudies.value = study.costs.map((c) => ({
    id: c.study_type.id,
    name: c.study_type.name,
    price: parseFloat(c.price),
  }));
  panelStudyQuery.value = '';
  panelStudyResults.value = [];
  await panelDraft.check((p) => p.study_id === study.id);
  panelDraft.start();
};

const closePanel = () => {
  panelDraft.stop();
  selectedStudy.value = null;
};

const panelSubtotal = computed(() =>
  panelSelectedStudies.value.reduce((sum, st) => sum + (Number(st.price) || 0), 0),
);

const savePanel = () => {
  panelSaving.value = true;
  router.put(`/studies/${panelForm.value.study_id}`, panelForm.value, {
    preserveScroll: true,
    onSuccess: () => {
      panelDraft.clear();
      closePanel();
      successMessage.value = 'Estudio guardado correctamente.';
      setTimeout(() => { successMessage.value = null; }, 5000);
    },
    onFinish: () => { panelSaving.value = false; },
  });
};

// ----------------------------------------------------
// ENTREGA DE RESULTADOS (3 → 4 con "a quién")
// ----------------------------------------------------
const deliverDialog = ref(false);
const deliverStudyObj = ref(null);
const deliverForm = ref({ delivered_to: '' });
const delivering = ref(false);

const openDeliver = (study) => {
  deliverStudyObj.value = study;
  deliverForm.value = { delivered_to: '' };
  deliverDialog.value = true;
};

const submitDeliver = () => {
  delivering.value = true;
  router.post(`/studies/${deliverStudyObj.value.id}/deliver`, deliverForm.value, {
    preserveScroll: true,
    onSuccess: () => {
      deliverDialog.value = false;
      successMessage.value = 'Entrega registrada correctamente.';
      setTimeout(() => { successMessage.value = null; }, 5000);
    },
    onFinish: () => { delivering.value = false; },
  });
};

const formatDate = (dateStr) => {
  if (!dateStr) return '';
  const d = new Date(dateStr);
  return d.toLocaleString('es-MX', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit'
  });
};

const calculateAge = (birthDateStr) => {
  if (!birthDateStr) return '';
  const birth = new Date(birthDateStr);
  const today = new Date();
  let age = today.getFullYear() - birth.getFullYear();
  const m = today.getMonth() - birth.getMonth();
  if (m < 0 || (m === 0 && today.getDate() < birth.getDate())) {
    age--;
  }
  return age;
};

// KPIs (presentación reskin; cifras desde props.kpis, sin cambiar el shape).
const kpiCards = computed(() => [
  {
    label: 'Estudios hoy',
    value: String(props.kpis?.today_count ?? 0),
    hint: 'Registrados en la fecha actual',
    tone: 'text-foreground',
    icon: ClipboardList,
    iconWrap: 'bg-sky-50 text-sky-600',
  },
  {
    label: 'Recaudación hoy',
    value: '$' + formatPrice(props.kpis?.today_collection),
    hint: 'Dinero ingresado hoy (c/IVA)',
    tone: 'text-primary',
    icon: CashRegister,
    iconWrap: 'bg-teal-50 text-primary',
  },
  {
    label: 'Estudios pendientes',
    value: String(props.kpis?.pending_count ?? 0),
    hint: 'Pacientes en lista sin saldar pago',
    tone: 'text-amber-600',
    icon: AlertTriangle,
    iconWrap: 'bg-amber-50 text-amber-600',
  },
  {
    label: 'Por cobrar',
    value: '$' + formatPrice(props.kpis?.pending_total),
    hint: 'Monto pendiente de cobro s/descuento',
    tone: 'text-rose-600',
    icon: DollarSign,
    iconWrap: 'bg-rose-50 text-rose-600',
  },
]);

// ----------------------------------------------------
// ALTA DE ESTUDIOS (DRAWER FLOW)
// ----------------------------------------------------
const createDrawer = ref(false);
const patientSearchMode = ref(true);
const savingStudy = ref(false);

const createStudyForm = ref({
  patient_id: null,
  // New Patient info
  first_name: '',
  paternal_last_name: '',
  maternal_last_name: '',
  gender: 'M',
  birth_date: '',
  phone_primary: '',
  phone_secondary: '',
  email: '',
  address: '',
  state: 'Chihuahua',
  municipality: 'Chihuahua',
  civil_status: 'Soltero/a',
  occupation: '',

  // Study Parameters
  branch_id: router.page?.props?.auth?.user?.branch_id || 1,
  payer_id: 1, // Default "Público en General"
  doctor_id: null,
  doctor_name: '',
  study_type_ids: [],
  placeholder_reason: '',
  notes: '',
});

// Patient Autocomplete Search
const patientSearchQuery = ref('');
const patientAutocompleteList = ref([]);
const selectedPatientObj = ref(null);
const patientListOpen = ref(false); // UI-only: visibilidad del dropdown del autocomplete

watch(patientSearchQuery, async (val) => {
  if (val && val.length >= 2) {
    try {
      const response = await fetch(`/patients/autocomplete?q=${encodeURIComponent(val)}`);
      patientAutocompleteList.value = await response.json();
    } catch (e) {
      console.error(e);
    }
  } else {
    patientAutocompleteList.value = [];
  }
});

const onPatientSelected = (patient) => {
  if (patient) {
    createStudyForm.value.patient_id = patient.id;
  } else {
    createStudyForm.value.patient_id = null;
  }
};

// UI-only: seleccionar un paciente de la lista del autocomplete (mantiene el wiring original).
const selectPatientFromList = (patient) => {
  selectedPatientObj.value = patient;
  patientSearchQuery.value = patient.label;
  patientListOpen.value = false;
  onPatientSelected(patient);
};

// Doctor Autocomplete Search
const doctorSearchQuery = ref('');
const doctorAutocompleteList = ref([]);
const selectedDoctorObj = ref(null);
const doctorListOpen = ref(false); // UI-only: visibilidad del dropdown del autocomplete

watch(doctorSearchQuery, async (val) => {
  if (val && val.length >= 2) {
    try {
      const response = await fetch(`/doctors/autocomplete?q=${encodeURIComponent(val)}`);
      doctorAutocompleteList.value = await response.json();
    } catch (e) {
      console.error(e);
    }
  } else {
    doctorAutocompleteList.value = [];
  }
});

const onDoctorSelected = (doc) => {
  if (doc) {
    createStudyForm.value.doctor_id = doc.id;
    createStudyForm.value.doctor_name = doc.name;
  } else {
    createStudyForm.value.doctor_id = null;
  }
};

// UI-only: seleccionar un médico de la lista del autocomplete (mantiene el wiring original).
const selectDoctorFromList = (doc) => {
  selectedDoctorObj.value = doc;
  doctorSearchQuery.value = doc.name ?? doc.label;
  doctorListOpen.value = false;
  onDoctorSelected(doc);
};

// Trigger pricing changes reactively in the UI
const getStudyTypePrice = (studyTypeId, payerId) => {
  const row = props.catalogs.pricingMatrix[studyTypeId];
  if (row && row[payerId] !== undefined) {
    return parseFloat(row[payerId]);
  }
  return 0.00;
};

// UI-only: convenio cambió (recalcula precios; el server es la fuente de verdad).
const onPayerChanged = () => {};

// Buscador de estudios del drawer de Nuevo Registro (misma UX que agenda/panel).
const createStudyQuery = ref('');
const createStudyResults = ref([]);
let createStudyTimer = null;

watch(createStudyQuery, (val) => {
  clearTimeout(createStudyTimer);
  if (!val || val.length < 2) { createStudyResults.value = []; return; }
  createStudyTimer = setTimeout(async () => {
    try {
      const payer = createStudyForm.value.payer_id ?? '';
      const res = await fetch(`/agenda/study-types?q=${encodeURIComponent(val)}&payer_id=${payer}`);
      createStudyResults.value = await res.json();
    } catch { createStudyResults.value = []; }
  }, 250);
});

const addCreateStudy = (st) => {
  if (!createStudyForm.value.study_type_ids.includes(st.id)) {
    createStudyForm.value.study_type_ids.push(st.id);
  }
  createStudyQuery.value = '';
  createStudyResults.value = [];
};

// UI-only: nombre de un tipo de estudio por id (para los chips de seleccionados).
const studyTypeName = (id) => props.catalogs.studyTypes.find(st => st.id === id)?.name ?? id;
const removeStudyType = (id) => {
  createStudyForm.value.study_type_ids = createStudyForm.value.study_type_ids.filter(x => x !== id);
};

const computedClientSubtotal = computed(() => {
  const payerId = createStudyForm.value.payer_id;
  return createStudyForm.value.study_type_ids.reduce((sum, typeId) => {
    return sum + getStudyTypePrice(typeId, payerId);
  }, 0);
});

const openCreateDrawer = () => {
  // Reset form
  createStudyForm.value = {
    patient_id: null,
    first_name: '',
    paternal_last_name: '',
    maternal_last_name: '',
    gender: 'M',
    birth_date: '',
    phone_primary: '',
    phone_secondary: '',
    email: '',
    address: '',
    state: 'Chihuahua',
    municipality: 'Chihuahua',
    civil_status: 'Soltero/a',
    occupation: '',
    branch_id: router.page?.props?.auth?.user?.branch_id || props.catalogs.branches[0]?.id,
    payer_id: props.catalogs.payers[0]?.id || 1,
    doctor_id: null,
    doctor_name: '',
    study_type_ids: [],
    placeholder_reason: '',
    notes: '',
  };
  selectedPatientObj.value = null;
  selectedDoctorObj.value = null;
  patientSearchQuery.value = '';
  doctorSearchQuery.value = '';
  createStudyQuery.value = '';
  createStudyResults.value = [];
  patientSearchMode.value = true;
  createDrawer.value = true;
};

// Etiqueta de forma de pago desde el catálogo del backend (PaymentMethod).
const methodLabel = (value) =>
  props.catalogs.paymentMethods?.find((m) => m.value === value)?.label ?? value;

// ----------------------------------------------------
// CAPTURA POR FOTO DE IDENTIFICACIÓN (IA)
// ----------------------------------------------------
const idFileInput = ref(null);
const scanState = ref({ loading: false, error: null, result: null });

const triggerIdScan = () => {
  scanState.value.error = null;
  idFileInput.value?.click();
};

const onIdFileSelected = async (e) => {
  const file = e.target.files?.[0];
  if (!file) return;
  scanState.value = { loading: true, error: null, result: null };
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
      scanState.value.error = data.error || 'No se pudo leer la identificación.';
      return;
    }
    // Prellenar solo los campos detectados; recepción revisa y corrige antes de guardar.
    const f = data.fields || {};
    ['first_name', 'paternal_last_name', 'maternal_last_name', 'gender', 'birth_date', 'state', 'municipality', 'address']
      .forEach((k) => { if (f[k]) createStudyForm.value[k] = f[k]; });
    scanState.value.result = data;
  } catch (err) {
    scanState.value.error = 'Error de red al escanear la identificación.';
  } finally {
    scanState.value.loading = false;
    e.target.value = '';
  }
};

const submitCreateStudy = () => {
  savingStudy.value = true;
  router.post('/studies', createStudyForm.value, {
    preserveState: false,
    preserveScroll: true,
    onSuccess: () => {
      createDrawer.value = false;
      successMessage.value = 'Estudio y paciente registrados exitosamente.';
      setTimeout(() => { successMessage.value = null; }, 5000);
    },
    onFinish: () => {
      savingStudy.value = false;
    }
  });
};

// ----------------------------------------------------
// COBRO POS (CHECKOUT MODAL FLOW)
// ----------------------------------------------------
const checkoutDialog = ref(false);
const checkoutStudy = ref(null);
const payingPOS = ref(false);

const checkoutForm = ref({
  study_ids: [],
  payment_method: 'efectivo',
  card_last4: '',
  card_bank: '',
  reference: '',
  discount_type: 'pesos',
  discount_amount: 0,
  billing_folio: '',
  notes: '',
});

// ¿La forma de pago elegida exige tarjeta (últimos 4 + banco)? Viene del enum.
const methodRequiresCard = computed(() =>
  props.catalogs.paymentMethods?.find((m) => m.value === checkoutForm.value.payment_method)?.requiresCard ?? false,
);

const openCheckoutModal = (study) => {
  checkoutStudy.value = study;
  checkoutForm.value = {
    study_ids: [study.id],
    payment_method: 'efectivo',
    card_last4: '',
    card_bank: '',
    reference: '',
    discount_type: 'pesos',
    discount_amount: 0,
    billing_folio: '',
    notes: '',
  };
  checkoutDialog.value = true;
};

// Abre la nota de venta imprimible en pestaña nueva (vista blade con window.print,
// mismo patrón que el PDF de interpretaciones).
const openReceipt = (paymentId) => {
  window.open(`/payments/${paymentId}/receipt`, '_blank');
};

// Recalculates dynamically in frontend matching strict server formulas
const checkoutCalculatedMath = computed(() => {
  if (!checkoutStudy.value) return { subtotal: 0, discountReal: 0, netSubtotal: 0, tax: 0, total: 0 };

  const subtotal = checkoutStudy.value.costs.reduce((sum, cost) => sum + parseFloat(cost.price), 0);
  const discAmount = parseFloat(checkoutForm.value.discount_amount) || 0;

  let discountReal = 0;
  if (checkoutForm.value.discount_type === 'percentage') {
    discountReal = subtotal * (discAmount / 100);
  } else {
    discountReal = discAmount;
  }

  if (discountReal > subtotal) {
    discountReal = subtotal;
  }

  const netSubtotal = subtotal - discountReal;
  const tax = netSubtotal * 0.16;
  const total = netSubtotal * 1.16;

  return {
    subtotal,
    discountReal,
    netSubtotal,
    tax,
    total,
  };
});

const submitPOSPayment = () => {
  payingPOS.value = true;
  router.post('/payments', checkoutForm.value, {
    preserveState: false,
    preserveScroll: true,
    onSuccess: () => {
      checkoutDialog.value = false;
      // El pago NO cambia el estado clínico (regla del ciclo RIS); solo el cobro.
      successMessage.value = 'Pago registrado correctamente.';
      setTimeout(() => { successMessage.value = null; }, 5000);
    },
    onFinish: () => {
      payingPOS.value = false;
    }
  });
};

</script>
