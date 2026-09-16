<script setup lang="ts">
import ClinicLayout from '@/Layouts/ClinicLayout.vue'
import { appUrl } from '@/lib/url'
import { Head, Link, router } from '@inertiajs/vue3'
import { computed, reactive, ref } from 'vue'
import { CircleDollarSign, Download, FileText, FilterX, RotateCcw, Search, Send, ShieldCheck, ShieldX } from 'lucide-vue-next'

defineOptions({ layout: ClinicLayout })

interface Patient { id: string; full_name: string; record_number: string; insurance_company: string | null; insurance_policy_number: string | null }
interface Invoice { id: string; charge_number: string; concept: string; total_amount: number; paid_amount: number; balance_due: number; status: string; insurance_claim_status: string | null; insurance_claim_reference: string | null; insurance_submitted_at: string | null; insurance_paid_at: string | null; created_at: string; due_date: string | null; patient: Patient }
interface PaginationLink { url: string | null; label: string; active: boolean }
interface PaginatedInvoices { data: Invoice[]; links: PaginationLink[]; from: number | null; to: number | null; total: number }

const props = defineProps<{
  invoices: PaginatedInvoices
  filters: { search: string; insurance: string | null; status: string | null; claim_status: string | null; date_from: string | null; date_to: string | null }
  summary: { count: number; total: number; pending: number; submitted: number; claim_paid: number }
}>()

const filterForm = reactive({ search: props.filters.search || '', insurance: props.filters.insurance || '', status: props.filters.status || '', claim_status: props.filters.claim_status || '', date_from: props.filters.date_from || '', date_to: props.filters.date_to || '' })
const selectedIds = ref<string[]>([])
const claimReference = ref('')
const insuredInvoices = computed(() => props.invoices.data.filter(isInsured))
const allInsuredSelected = computed(() => insuredInvoices.value.length > 0 && insuredInvoices.value.every((invoice) => selectedIds.value.includes(invoice.id)))
const hasFilters = computed(() => Boolean(filterForm.search || filterForm.insurance || filterForm.status || filterForm.claim_status || filterForm.date_from || filterForm.date_to))
const exportUrl = computed(() => appUrl(`/billing/invoices/insurance-claims/export?invoice_ids=${encodeURIComponent(selectedIds.value.join(','))}`))

function applyFilters() {
  selectedIds.value = []
  router.get(appUrl('/billing/invoices'), filterForm, { preserveState: true, replace: true })
}
function clearFilters() {
  filterForm.search = ''
  filterForm.insurance = ''
  filterForm.status = ''
  filterForm.claim_status = ''
  filterForm.date_from = ''
  filterForm.date_to = ''
  applyFilters()
}
function isInsured(invoice: Invoice) { return Boolean(invoice.patient.insurance_company || invoice.patient.insurance_policy_number) }
function toggleVisibleInvoices() {
  if (allInsuredSelected.value) {
    selectedIds.value = selectedIds.value.filter((id) => !insuredInvoices.value.some((invoice) => invoice.id === id))
  } else {
    selectedIds.value = [...new Set([...selectedIds.value, ...insuredInvoices.value.map((invoice) => invoice.id)])]
  }
}
function updateClaims(claimStatus: 'pending' | 'submitted' | 'paid') {
  if (!selectedIds.value.length) return
  router.post(appUrl('/billing/invoices/insurance-claims'), {
    invoice_ids: selectedIds.value,
    claim_status: claimStatus,
    reference: claimReference.value || null,
  }, {
    preserveScroll: true,
    onSuccess: () => {
      selectedIds.value = []
      claimReference.value = ''
    },
  })
}
function money(value: number) { return new Intl.NumberFormat('es-DO', { style: 'currency', currency: 'USD' }).format(value) }
function date(value: string) { return new Intl.DateTimeFormat('es-DO', { dateStyle: 'medium' }).format(new Date(value)) }
function claimDate(invoice: Invoice) { return invoice.insurance_paid_at || invoice.insurance_submitted_at }
function statusLabel(status: string) { return ({ pending: 'Pendiente', partially_paid: 'Pago parcial', paid: 'Pagada', cancelled: 'Cancelada' } as Record<string, string>)[status] || status }
function statusClass(status: string) {
  if (status === 'paid') return 'border-[#ABEFC6] bg-[#ECFDF3] text-[#027A48]'
  if (status === 'partially_paid') return 'border-[#B2DDFF] bg-[#EFF8FF] text-[#175CD3]'
  if (status === 'cancelled') return 'border-[#D0D5DD] bg-[#F2F4F7] text-[#667085]'
  return 'border-[#FEDF89] bg-[#FFFAEB] text-[#B54708]'
}
function claimStatusLabel(status: string | null) { return ({ submitted: 'Enviada', paid: 'Cobrada' } as Record<string, string>)[status || ''] || 'Pendiente de envío' }
function claimStatusClass(status: string | null) {
  if (status === 'paid') return 'border-[#ABEFC6] bg-[#ECFDF3] text-[#027A48]'
  if (status === 'submitted') return 'border-[#B2DDFF] bg-[#EFF8FF] text-[#175CD3]'
  return 'border-[#FEDF89] bg-[#FFFAEB] text-[#B54708]'
}
function paginationLabel(label: string) {
  return label.replace('&laquo;', '‹').replace('&raquo;', '›')
}
</script>

<template>
  <Head title="Facturas" />
  <main class="space-y-5 bg-[#F8FAFC] p-4 text-[#131B2E] md:p-6">
    <header class="flex flex-col gap-3 border-b border-[#D8E0DE] pb-4 sm:flex-row sm:items-end sm:justify-between">
      <div><h1 class="flex items-center gap-2 text-xl font-bold"><FileText class="h-5 w-5 text-primary" />Facturas</h1><p class="mt-1 text-xs text-[#64748B]">Registro general de cargos emitidos a pacientes.</p></div>
      <p class="text-xs text-[#64748B]">{{ summary.count }} factura{{ summary.count === 1 ? '' : 's' }}</p>
    </header>

    <section class="grid gap-3 sm:grid-cols-3 xl:grid-cols-5">
      <div class="border border-[#D8E0DE] bg-white p-4"><p class="text-[10px] font-bold uppercase text-[#64748B]">Facturas encontradas</p><strong class="mt-2 block font-mono text-2xl">{{ summary.count }}</strong></div>
      <div class="border border-[#D8E0DE] bg-white p-4"><p class="text-[10px] font-bold uppercase text-[#64748B]">Total facturado</p><strong class="mt-2 block font-mono text-2xl">{{ money(summary.total) }}</strong></div>
      <div class="border border-[#FEDF89] bg-[#FFFAEB] p-4"><p class="text-[10px] font-bold uppercase text-[#B54708]">Saldo pendiente</p><strong class="mt-2 block font-mono text-2xl text-[#B54708]">{{ money(summary.pending) }}</strong></div>
      <div class="border border-[#B2DDFF] bg-[#EFF8FF] p-4"><p class="text-[10px] font-bold uppercase text-[#175CD3]">Enviadas a ARS</p><strong class="mt-2 block font-mono text-2xl text-[#175CD3]">{{ summary.submitted }}</strong></div>
      <div class="border border-[#ABEFC6] bg-[#ECFDF3] p-4"><p class="text-[10px] font-bold uppercase text-[#027A48]">Cobradas a ARS</p><strong class="mt-2 block font-mono text-2xl text-[#027A48]">{{ summary.claim_paid }}</strong></div>
    </section>

    <form class="grid gap-3 border border-[#D8E0DE] bg-white p-4 md:grid-cols-2 xl:grid-cols-[minmax(230px,1fr)_150px_150px_170px_170px_170px_auto]" @submit.prevent="applyFilters">
      <label><span class="mb-1 block text-xs font-bold">Paciente, póliza o factura</span><div class="relative"><Search class="absolute left-3 top-2.5 h-4 w-4 text-[#667085]" /><input v-model="filterForm.search" class="h-10 w-full border border-[#9AAEAA] pl-9 pr-3 text-sm" placeholder="Nombre, póliza, número o concepto" /></div></label>
      <label><span class="mb-1 block text-xs font-bold">Desde</span><input v-model="filterForm.date_from" type="date" class="h-10 w-full border border-[#9AAEAA] bg-white px-2 text-sm" /></label>
      <label><span class="mb-1 block text-xs font-bold">Hasta</span><input v-model="filterForm.date_to" type="date" class="h-10 w-full border border-[#9AAEAA] bg-white px-2 text-sm" /></label>
      <label><span class="mb-1 block text-xs font-bold">Cobertura</span><select v-model="filterForm.insurance" class="h-10 w-full border border-[#9AAEAA] bg-white px-3 text-sm"><option value="">Todas</option><option value="with">Con seguro</option><option value="without">Sin seguro</option></select></label>
      <label><span class="mb-1 block text-xs font-bold">Estado</span><select v-model="filterForm.status" class="h-10 w-full border border-[#9AAEAA] bg-white px-3 text-sm"><option value="">Todos</option><option value="pending">Pendiente</option><option value="partially_paid">Pago parcial</option><option value="paid">Pagada</option><option value="cancelled">Cancelada</option></select></label>
      <label><span class="mb-1 block text-xs font-bold">Estado ARS</span><select v-model="filterForm.claim_status" class="h-10 w-full border border-[#9AAEAA] bg-white px-3 text-sm"><option value="">Todos</option><option value="pending">Pendiente de envío</option><option value="submitted">Enviada</option><option value="paid">Cobrada</option></select></label>
      <div class="flex items-end gap-2"><button type="submit" class="h-10 bg-primary px-4 text-sm font-bold text-white">Filtrar</button><button v-if="hasFilters" type="button" class="grid h-10 w-10 place-items-center border border-[#9AAEAA] text-[#52615E]" title="Limpiar filtros" @click="clearFilters"><FilterX class="h-4 w-4" /></button></div>
    </form>

    <section class="overflow-hidden border border-[#D8E0DE] bg-white">
      <div class="flex flex-col gap-3 border-b border-[#D8E0DE] bg-[#F7FAF9] p-3 lg:flex-row lg:items-center lg:justify-between">
        <div>
          <p class="text-xs font-bold text-[#344054]">{{ selectedIds.length }} factura{{ selectedIds.length === 1 ? '' : 's' }} seleccionada{{ selectedIds.length === 1 ? '' : 's' }}</p>
          <p class="mt-0.5 text-[10px] text-[#667085]">Solo se incluyen facturas de pacientes con ARS o póliza registrada.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <input v-model="claimReference" :disabled="!selectedIds.length" class="h-9 w-48 border border-[#9AAEAA] bg-white px-3 text-xs disabled:bg-[#F2F4F7]" placeholder="Lote o referencia ARS" />
          <a :href="selectedIds.length ? exportUrl : undefined" class="inline-flex h-9 items-center gap-1.5 border border-[#9AAEAA] bg-white px-3 text-xs font-bold text-[#344054]" :class="!selectedIds.length ? 'pointer-events-none opacity-50' : ''"><Download class="h-3.5 w-3.5" />Exportar</a>
          <button type="button" :disabled="!selectedIds.length" class="inline-flex h-9 items-center gap-1.5 bg-[#175CD3] px-3 text-xs font-bold text-white disabled:opacity-50" @click="updateClaims('submitted')"><Send class="h-3.5 w-3.5" />Marcar enviadas</button>
          <button type="button" :disabled="!selectedIds.length" class="inline-flex h-9 items-center gap-1.5 bg-[#027A48] px-3 text-xs font-bold text-white disabled:opacity-50" @click="updateClaims('paid')"><CircleDollarSign class="h-3.5 w-3.5" />Marcar cobradas</button>
          <button type="button" :disabled="!selectedIds.length" class="grid h-9 w-9 place-items-center border border-[#9AAEAA] bg-white text-[#52615E] disabled:opacity-50" title="Volver a pendiente" @click="updateClaims('pending')"><RotateCcw class="h-3.5 w-3.5" /></button>
        </div>
      </div>
      <div class="overflow-x-auto">
        <table class="w-full min-w-[1180px] text-left text-xs">
          <thead class="border-b border-[#D8E0DE] bg-[#F7FAF9] text-[#52615E]"><tr><th class="w-10 px-3 py-3"><input type="checkbox" :checked="allInsuredSelected" :disabled="!insuredInvoices.length" aria-label="Seleccionar facturas aseguradas visibles" class="h-4 w-4 accent-primary" @change="toggleVisibleInvoices" /></th><th class="px-3 py-3">Factura</th><th class="px-3 py-3">Paciente</th><th class="px-3 py-3">Seguro / póliza</th><th class="px-3 py-3">Concepto</th><th class="px-3 py-3">Fecha</th><th class="px-3 py-3 text-right">Total</th><th class="px-3 py-3 text-right">Saldo</th><th class="px-3 py-3">Factura</th><th class="px-3 py-3">Reclamación ARS</th></tr></thead>
          <tbody class="divide-y divide-[#E4E7EC]">
            <tr v-for="invoice in invoices.data" :key="invoice.id" class="hover:bg-[#F7FAF9]">
              <td class="px-3 py-3"><input v-model="selectedIds" type="checkbox" :value="invoice.id" :disabled="!isInsured(invoice)" :aria-label="`Seleccionar factura ${invoice.charge_number}`" class="h-4 w-4 accent-primary disabled:opacity-30" /></td>
              <td class="px-3 py-3"><Link :href="appUrl(`/charges/${invoice.id}`)" class="font-mono font-bold text-primary-container hover:underline">{{ invoice.charge_number }}</Link></td>
              <td class="px-3 py-3"><Link :href="appUrl(`/patients/${invoice.patient.id}`)" class="font-semibold hover:text-primary-container">{{ invoice.patient.full_name }}</Link><span class="mt-0.5 block font-mono text-[10px] text-[#667085]">{{ invoice.patient.record_number }}</span></td>
              <td class="px-3 py-3"><span v-if="isInsured(invoice)" class="flex items-start gap-2"><ShieldCheck class="mt-0.5 h-4 w-4 shrink-0 text-[#027A48]" /><span><b class="block">{{ invoice.patient.insurance_company || 'Seguro registrado' }}</b><span class="font-mono text-[10px] text-[#667085]">{{ invoice.patient.insurance_policy_number || 'Sin número de póliza' }}</span></span></span><span v-else class="flex items-center gap-2 text-[#667085]"><ShieldX class="h-4 w-4" />Sin seguro</span></td>
              <td class="max-w-[220px] truncate px-3 py-3" :title="invoice.concept">{{ invoice.concept }}</td><td class="px-3 py-3 text-[#52615E]">{{ date(invoice.created_at) }}</td><td class="px-3 py-3 text-right font-mono font-bold">{{ money(invoice.total_amount) }}</td><td class="px-3 py-3 text-right font-mono" :class="invoice.balance_due > 0 ? 'font-bold text-[#B42318]' : 'text-[#027A48]'">{{ money(invoice.balance_due) }}</td><td class="px-3 py-3"><span class="inline-flex border px-2 py-1 font-bold" :class="statusClass(invoice.status)">{{ statusLabel(invoice.status) }}</span></td>
              <td class="px-3 py-3"><span v-if="isInsured(invoice)" class="inline-flex border px-2 py-1 font-bold" :class="claimStatusClass(invoice.insurance_claim_status)">{{ claimStatusLabel(invoice.insurance_claim_status) }}</span><span v-else class="text-[#98A2B3]">No aplica</span><span v-if="invoice.insurance_claim_reference" class="mt-1 block font-mono text-[10px] text-[#667085]">{{ invoice.insurance_claim_reference }}</span><span v-if="claimDate(invoice)" class="mt-0.5 block text-[10px] text-[#667085]">{{ date(claimDate(invoice)!) }}</span></td>
            </tr>
            <tr v-if="!invoices.data.length"><td colspan="10" class="px-4 py-12 text-center text-sm text-[#667085]">No se encontraron facturas con estos filtros.</td></tr>
          </tbody>
        </table>
      </div>
      <footer v-if="invoices.links.length > 3" class="flex flex-wrap items-center justify-between gap-3 border-t border-[#D8E0DE] px-4 py-3"><p class="text-xs text-[#667085]">Mostrando {{ invoices.from }}-{{ invoices.to }} de {{ invoices.total }}</p><nav class="flex flex-wrap gap-1"><Link v-for="link in invoices.links" :key="link.label" :href="link.url || '#'" class="grid min-h-8 min-w-8 place-items-center border px-2 text-xs" :class="link.active ? 'border-primary bg-primary text-white' : link.url ? 'border-[#D0D5DD] bg-white text-[#344054]' : 'pointer-events-none border-[#EAECF0] text-[#98A2B3]'">{{ paginationLabel(link.label) }}</Link></nav></footer>
    </section>
  </main>
</template>
