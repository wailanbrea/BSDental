<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import OdontogramChart from '@/Components/Odontogram/OdontogramChart.vue'
import { appUrl } from '@/lib/url'

type ChartMatrix = InstanceType<typeof OdontogramChart>['$props']['matrix']
type TreatmentStatus = 'planned' | 'approved' | 'completed'
type RecordLine = { id: string; name: string; surfaces: string; date: string | null; status?: string; notes?: string | null }

const props = defineProps<{
  patient: { id: string; name: string; record_number: string }
  clinicName: string
  clinicLogoUrl: string | null
  professionalName: string | null
  issuedBy: string | null
  generatedAt: string
  dentitionType: 'adult' | 'pediatric' | 'mixed'
  matrix: ChartMatrix
  treatments: { id: string; tooth_number: number; surface: string; name: string; lifecycle_state: TreatmentStatus; date: string | null }[]
}>()

const conditions: Record<string, string> = {
  caries: 'Caries', restored_composite: 'Restauración en resina', restored_amalgam: 'Restauración en amalgama',
  crown: 'Corona', endodontic: 'Endodoncia', missing: 'Pieza ausente', implant: 'Implante',
  prosthesis: 'Prótesis', sealant: 'Sellante', fracture: 'Fractura', healthy: 'Sano / sin hallazgo',
}
const surfaceNames: Record<string, string> = {
  all: 'Pieza completa', vestibular: 'Vestibular', lingual_palatal: 'Lingual / palatina',
  mesial: 'Mesial', distal: 'Distal', occlusal_incisal: 'Oclusal / incisal',
}
const clinicalStates: Record<string, string> = { active: 'Activo', inactive: 'Inactivo', resolved: 'Resuelto', recurrence: 'Recurrencia' }
const treatmentStates: Record<TreatmentStatus, string> = { planned: 'Indicado, pendiente', approved: 'Aprobado, pendiente', completed: 'Realizado' }
const headings = [
  { key: 'findings', title: 'Hallazgos', className: '' },
  { key: 'indicated', title: '◆ Indicados / pendientes', className: 'indicated' },
  { key: 'performed', title: '✓ Realizados', className: 'performed' },
] as const

const dates = new Intl.DateTimeFormat('es-DO', { dateStyle: 'medium' })
const logoPending = ref(Boolean(props.clinicLogoUrl))
const logoFailed = ref(false)

function labelSurfaces(surfaces: string[]) {
  return surfaces.map((surface) => surfaceNames[surface] ?? surface).join(' · ')
}

const treatmentByTooth = computed(() => {
  const status: Record<number, { indicated?: boolean; performed?: boolean }> = {}
  const items: Record<number, typeof props.treatments> = {}
  for (const item of props.treatments) {
    (items[item.tooth_number] ??= []).push(item)
    const tooth = (status[item.tooth_number] ??= {})
    tooth[item.lifecycle_state === 'completed' ? 'performed' : 'indicated'] = true
  }
  return { status, items }
})

function toothRow(number: number) {
  const findings: RecordLine[] = []
  const indicated: RecordLine[] = []
  const performed: RecordLine[] = []
  const entries = props.matrix[number]?.conditions ?? []
  const superseded = new Set(entries.map((entry) => entry.supersedes_entry_id))
  const currentEntries = entries.filter((entry) => !superseded.has(entry.id) && !['refuted', 'entered_in_error'].includes(entry.verification_status ?? ''))
  const seenFindings = new Set<string>()
  for (const entry of [...currentEntries].reverse()) {
    const surfaces = entry.surfaces?.length ? entry.surfaces : [entry.surface]
    const line: RecordLine = { id: entry.id, name: conditions[entry.condition] ?? entry.condition, surfaces: labelSurfaces(surfaces), date: entry.recorded_at, notes: entry.notes }
    const isProcedure = !['caries', 'fracture', 'healthy'].includes(entry.condition)
    if (isProcedure && entry.lifecycle_state === 'completed') {
      performed.push({ ...line, name: entry.condition === 'missing' ? 'Exodoncia realizada (pieza ausente)' : line.name })
    } else if (isProcedure && (entry.lifecycle_state === 'planned' || entry.lifecycle_state === 'approved')) {
      const completedLater = currentEntries.some((done) => {
        const doneSurfaces = done.surfaces?.length ? done.surfaces : [done.surface]
        return done.condition === entry.condition && done.lifecycle_state === 'completed' && done.recorded_at >= entry.recorded_at
          && surfaces.every((surface) => doneSurfaces.includes('all') || doneSurfaces.includes(surface))
      })
      if (!completedLater) indicated.push({ ...line, status: treatmentStates[entry.lifecycle_state] })
    } else {
      const key = `${entry.condition}:${[...surfaces].sort().join(',')}`
      if (seenFindings.has(key)) continue
      seenFindings.add(key)
      findings.push({ ...line, status: entry.verification_status === 'provisional' ? 'Provisional' : clinicalStates[entry.clinical_status ?? 'active'] })
    }
  }
  for (const item of treatmentByTooth.value.items[number] ?? []) {
    const lines = item.lifecycle_state === 'completed' ? performed : indicated
    lines.push({ id: item.id, name: item.name, surfaces: labelSurfaces([item.surface]), date: item.date, status: treatmentStates[item.lifecycle_state] })
  }
  return { number, findings, indicated, performed }
}

const sections = computed(() => {
  const storedTeeth = [...Object.keys(props.matrix).map(Number), ...Object.keys(treatmentByTooth.value.items).map(Number)]
  return ([
    { type: 'permanent' as const, title: 'Dentición permanente', quadrants: [1, 2, 3, 4], count: 8 },
    { type: 'primary' as const, title: 'Dentición temporal', quadrants: [5, 6, 7, 8], count: 5 },
  ]).filter(({ type, quadrants }) =>
    props.dentitionType === 'mixed' || (props.dentitionType === 'pediatric' ? type === 'primary' : type === 'permanent')
    || storedTeeth.some((tooth) => quadrants.includes(Math.floor(tooth / 10))),
  ).map(({ type, title, quadrants, count }) => ({
    type,
    title,
    rows: quadrants.flatMap((quadrant) => Array.from({ length: count }, (_, index) => toothRow(quadrant * 10 + index + 1))),
  }))
})

function printReport() {
  window.print()
}
</script>

<template>
  <Head :title="`Odontograma · ${patient.record_number}`" />
  <main class="report">
    <nav class="report-actions">
      <Link :href="appUrl(`/patients/${patient.id}/odontogram`)">Volver al odontograma</Link>
      <button type="button" :disabled="logoPending" @click="printReport">{{ logoPending ? 'Cargando logo…' : 'Imprimir / Guardar PDF' }}</button>
    </nav>
    <p class="print-help">Elige «Guardar como PDF» en la ventana de impresión. En iPad, abre la vista previa y usa Compartir para guardar o enviar el PDF.</p>
    <header class="report-header">
      <div class="report-brand">
        <img v-if="clinicLogoUrl && !logoFailed" :src="clinicLogoUrl" alt="" width="144" height="72" @load="logoPending = false" @error="logoFailed = true; logoPending = false" />
        <p>{{ clinicName }}</p>
      </div>
      <h1>Informe del odontograma</h1>
      <p><strong>{{ patient.name }}</strong> · Historia clínica {{ patient.record_number }}</p>
      <p v-if="professionalName">Profesional del último encuentro: <strong>{{ professionalName }}</strong></p>
      <p v-if="issuedBy && issuedBy !== professionalName">Emitido por: <strong>{{ issuedBy }}</strong></p>
      <p>Generado el {{ dates.format(new Date(generatedAt)) }}</p>
    </header>
    <div class="report-legend">
      <span class="indicated">◆ Indicado o aprobado, pendiente</span>
      <span class="performed">✓ Realizado</span>
      <p>Los hallazgos se detallan por pieza. «Sin registro» indica que no hay un registro en esa categoría.</p>
    </div>
    <section v-for="section in sections" :key="section.type" class="dentition-report">
      <h2>{{ section.title }}</h2>
      <div inert aria-hidden="true" class="report-chart">
        <OdontogramChart :matrix="matrix" :dentition="section.type" :treatment-status-by-tooth="treatmentByTooth.status" />
      </div>
      <div class="table-wrap">
        <table>
          <caption>Detalle clínico por pieza · {{ section.title }}</caption>
          <thead>
            <tr><th scope="col">FDI</th><th v-for="heading in headings" :key="heading.key" scope="col" :class="heading.className">{{ heading.title }}</th></tr>
          </thead>
          <tbody>
            <tr v-for="row in section.rows" :key="row.number">
              <th scope="row">{{ row.number }}</th>
              <td v-for="heading in headings" :key="heading.key">
                <ul v-if="row[heading.key].length">
                  <li v-for="line in row[heading.key]" :key="line.id">
                    <strong :class="heading.className">{{ line.name }}</strong>
                    <p>{{ line.surfaces }}<template v-if="line.date"> · {{ dates.format(new Date(line.date)) }}</template></p>
                    <p v-if="line.status">{{ line.status }}</p>
                    <p v-if="line.notes" class="clinical-note">{{ line.notes }}</p>
                  </li>
                </ul>
                <span v-else class="empty">Sin registro</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </main>
</template>

<style scoped>
.report { max-width: 66rem; margin-inline: auto; padding: 1.25rem; color: #16202b; background: white; }
.report-actions { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.5rem; }
.report-actions a, .report-actions button { display: inline-grid; min-height: 3rem; place-items: center; padding-inline: 1rem; font-weight: 700; }
.report-actions a { text-decoration: underline; }
.report-actions button { background: #175cd3; color: white; }
.print-help, .report-header p, .report-legend p { margin-block: 0.35rem; }
.report-header { margin-block: 1.25rem; padding-block-end: 0.7rem; border-bottom: 1px solid #566675; }
.report-brand { display: flex; align-items: center; gap: 0.75rem; font-weight: 700; }
.report-brand img { width: 9rem; max-width: 35%; height: 4.5rem; object-fit: contain; object-position: left center; }
h1 { font-size: 1.75rem; font-weight: 750; }
h2, caption { font-size: 1.15rem; font-weight: 700; text-align: left; }
h2 { margin-block: 1rem 0.5rem; }
caption { margin-block-end: 0.5rem; }
.report-legend span { display: inline-block; margin-inline-end: 1rem; font-weight: 700; }
.report-chart { max-width: 23rem; margin: 0.5rem auto 1rem; }
.table-wrap { overflow-x: auto; }
table { width: 100%; min-width: 32rem; border-collapse: collapse; table-layout: fixed; text-align: left; }
th, td { padding: 0.4rem; border: 1px solid #b5bfc7; vertical-align: top; overflow-wrap: anywhere; }
thead th:first-child { width: 3rem; }
thead th { background: #eef2f4; }
li + li { margin-block-start: 0.45rem; }
.indicated { color: #175cd3; }
.performed { color: #b42318; }
.empty { color: #536172; }
.clinical-note { white-space: pre-wrap; }
@media print {
  @page { margin: 12mm; }
  .report { max-width: none; padding: 0; font-size: 9.5pt; print-color-adjust: exact; -webkit-print-color-adjust: exact; }
  .report-actions, .print-help { display: none; }
  .report-header { margin-block: 0 0.75rem; }
  .report-chart { max-width: 81mm; break-inside: avoid; }
  .dentition-report + .dentition-report { break-before: page; }
  h2 { break-after: avoid; }
  .table-wrap { overflow: visible; }
  table { min-width: 0; }
  thead { display: table-header-group; }
  tr { break-inside: avoid; }
}
</style>
