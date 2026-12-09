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
  clinicAddress: string | null
  clinicPhone: string | null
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
  ).map(({ type, title, quadrants, count }) => {
    const rows = quadrants.flatMap((quadrant) => Array.from({ length: count }, (_, index) => toothRow(quadrant * 10 + index + 1)))
      .filter((row) => row.findings.length || row.indicated.length || row.performed.length)
    return { type, title, rows }
  })
})

function printReport() {
  window.print()
}
</script>

<template>
  <Head :title="`Odontograma · ${patient.record_number}`" />
  <main class="preview">
    <div class="preview-controls">
      <nav class="report-actions" aria-label="Acciones del informe">
        <Link :href="appUrl(`/patients/${patient.id}/odontogram`)">← Volver al odontograma</Link>
        <button type="button" :disabled="logoPending" @click="printReport">{{ logoPending ? 'Cargando logo…' : 'Imprimir / Guardar PDF' }}</button>
      </nav>
      <details>
        <summary>Cómo guardar o compartir el PDF</summary>
        <p>En la ventana de impresión, elige «Guardar como PDF» y desactiva «Encabezados y pies de página» si el navegador ofrece esa opción. En iPad, abre la vista previa y usa Compartir.</p>
      </details>
    </div>
    <article class="report">
      <header class="report-header">
        <div class="report-brand" :class="{ 'has-logo': clinicLogoUrl && !logoFailed, 'has-contact': clinicAddress || clinicPhone }">
          <img v-if="clinicLogoUrl && !logoFailed" :src="clinicLogoUrl" alt="" width="104" height="58" @load="logoPending = false" @error="logoFailed = true; logoPending = false" />
          <div class="brand-name">
            <p class="brand-label">Clínica dental</p>
            <p class="clinic-name">{{ clinicName }}</p>
          </div>
          <address v-if="clinicAddress || clinicPhone" class="clinic-contact">
            <p v-if="clinicAddress">{{ clinicAddress }}</p>
            <p v-if="clinicPhone">Tel. {{ clinicPhone }}</p>
          </address>
        </div>
        <h1>Informe del odontograma</h1>
        <dl class="report-identity">
          <div><dt>Paciente</dt><dd>{{ patient.name }}</dd></div>
          <div><dt>Historia clínica</dt><dd>{{ patient.record_number }}</dd></div>
          <div v-if="professionalName || issuedBy"><dt>{{ professionalName ? 'Profesional del último encuentro' : 'Emitido por' }}</dt><dd>{{ professionalName || issuedBy }}</dd></div>
          <div><dt>Fecha del informe</dt><dd>{{ dates.format(new Date(generatedAt)) }}</dd></div>
          <div v-if="issuedBy && professionalName && issuedBy !== professionalName"><dt>Emitido por</dt><dd>{{ issuedBy }}</dd></div>
        </dl>
      </header>
      <section v-for="section in sections" :key="section.type" class="dentition-report">
        <div class="clinical-overview">
          <h2>{{ section.title }} <span>· Notación FDI</span></h2>
          <div class="overview-content">
            <div inert aria-hidden="true" class="report-chart">
              <OdontogramChart :matrix="matrix" :dentition="section.type" :treatment-status-by-tooth="treatmentByTooth.status" />
            </div>
            <dl class="report-legend" aria-label="Leyenda del odontograma">
              <div><dt>Hallazgo clínico</dt><dd>El color dentro de la pieza identifica la condición registrada.</dd></div>
              <div><dt class="indicated">◆ Indicado / pendiente</dt><dd>Tratamiento propuesto o aprobado que aún no se ha realizado.</dd></div>
              <div><dt class="performed">✓ Realizado</dt><dd>Procedimiento documentado como realizado.</dd></div>
            </dl>
          </div>
        </div>
        <div v-if="section.rows.length" class="table-wrap">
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
                <span v-else class="empty">—<span class="sr-only">Sin registro</span></span>
              </td>
            </tr>
          </tbody>
          </table>
        </div>
        <p v-else class="no-records">Sin registros clínicos para esta dentición.</p>
        <p v-if="section.rows.length" class="table-note">— Sin registro en esa categoría. Solo se muestran piezas con información documentada.</p>
      </section>
    </article>
  </main>
</template>

<style scoped>
.preview {
  min-block-size: 100vh;
  padding: 1rem clamp(0.5rem, 3vw, 2rem) 2rem;
  background: #e9eef0;
  color: #163034;
}
.preview-controls, .report { max-inline-size: 51rem; margin-inline: auto; }
.preview-controls { margin-block-end: 1rem; font-size: 0.875rem; }
.preview-controls details { max-inline-size: 44rem; padding: 0.25rem 0; }
.preview-controls summary { cursor: pointer; text-decoration: underline; }
.preview-controls details p { margin-block-start: 0.4rem; }
.report-actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 0.25rem 1rem;
}
.report-actions a, .report-actions button {
  display: inline-grid;
  min-block-size: 3rem;
  place-items: center;
  font-weight: 650;
}
.report-actions a { text-decoration: underline; text-underline-offset: 0.18em; }
.report-actions button { padding-inline: 1.05rem; border-radius: 0.4rem; background: #174d51; color: white; }
.report-actions button:disabled { opacity: 0.65; }
.report {
  padding: clamp(1rem, 5vw, 3.2rem);
  background: white;
  color: #182d30;
  box-shadow: 0 0.3rem 1.75rem #18363820;
  font-size: 0.93rem;
  line-height: 1.4;
}
.report-header { margin-block-end: 1.35rem; }
.report-brand {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  align-items: center;
  gap: 0.85rem 1rem;
  border-block-start: 0.28rem solid #174d51;
  border-block-end: 1px solid #aebfc0;
  padding-block: 0.9rem;
}
.report-brand.has-contact { grid-template-columns: minmax(0, 1.15fr) minmax(0, 0.85fr); }
.report-brand.has-logo { grid-template-columns: 6.5rem minmax(0, 1fr); }
.report-brand.has-logo.has-contact { grid-template-columns: 6.5rem minmax(0, 1.15fr) minmax(0, 0.85fr); }
.report-brand img { display: block; inline-size: 6.5rem; block-size: 3.6rem; object-fit: contain; object-position: left center; }
.brand-name { min-inline-size: 0; }
.brand-label { margin-block-end: 0.25rem; font-size: 0.72em; font-weight: 750; letter-spacing: 0.1em; text-transform: uppercase; color: #236e73; }
.clinic-name { font-size: 1.12em; font-weight: 750; line-height: 1.25; text-wrap: balance; overflow-wrap: anywhere; }
.clinic-contact { min-inline-size: 0; border-inline-start: 1px solid #cedcdd; padding-inline-start: 1rem; font-size: 0.9em; font-style: normal; color: #425c60; white-space: pre-line; overflow-wrap: anywhere; }
h1 { margin-block: 1.05rem 0.7rem; font-size: 2em; line-height: 1.12; font-weight: 750; letter-spacing: -0.025em; }
.report-identity {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 0.55rem 1.25rem;
  border-block: 1px solid #d5e1e1;
  padding: 0.65rem 0.8rem;
  background: #f3f7f7;
}
.report-identity dt { font-size: 0.77em; letter-spacing: 0.05em; color: #435e62; text-transform: uppercase; }
.report-identity dd { font-weight: 650; overflow-wrap: anywhere; }
.clinical-overview { margin-block: 1rem 1.1rem; }
.clinical-overview h2, caption { font-size: 1.13em; font-weight: 750; text-align: left; }
.clinical-overview h2 span { font-size: 0.78em; color: #425c60; font-weight: 500; }
.overview-content { display: grid; grid-template-columns: minmax(0, 3fr) minmax(0, 2fr); align-items: center; gap: 1rem; }
.report-chart { inline-size: min(100%, 19rem); margin: 0.5rem auto 0; }
.report-chart :deep(.odontogram-shell) { border: 0; background: white; box-shadow: none; }
.report-chart :deep(.odontogram-heading) { display: none; }
.report-legend { border-inline-start: 1px solid #aebfc0; padding-inline-start: 1rem; font-size: 0.88em; }
.report-legend div + div { margin-block-start: 0.7rem; }
.report-legend dt { font-weight: 750; }
.report-legend dd { color: #425c60; }
caption { margin-block-end: 0.45rem; }
.table-wrap { overflow-x: auto; }
table { width: 100%; min-width: 27rem; border-collapse: collapse; table-layout: fixed; text-align: left; font-size: 0.9em; }
th, td { padding: 0.32rem 0.42rem; border-block-end: 1px solid #cddada; vertical-align: top; overflow-wrap: anywhere; }
thead th:first-child { width: 3rem; }
thead th { background: #eef4f4; border-block-start: 1px solid #91acac; }
tbody th { color: #174d51; font-variant-numeric: tabular-nums; }
tbody tr:nth-child(even) { background: #f7f9f9; }
li + li { margin-block-start: 0.38rem; padding-block-start: 0.38rem; border-block-start: 1px solid #d5e1e1; }
.indicated { color: #175cd3; }
.performed { color: #b42318; }
.empty, .table-note { color: #52676a; }
.no-records { padding-block: 0.8rem; border-block: 1px solid #d5e1e1; color: #52676a; }
.clinical-note { white-space: pre-wrap; }
.table-note { margin-block-start: 0.4rem; font-size: 0.82em; }
@media screen and (max-width: 36rem) {
  .report-brand.has-contact { grid-template-columns: minmax(0, 1fr); }
  .report-brand.has-logo { grid-template-columns: 5rem minmax(0, 1fr); }
  .report-brand.has-logo.has-contact img { inline-size: 5rem; }
  .report-brand.has-logo.has-contact .clinic-contact { grid-column: 1 / -1; }
  .clinic-contact { border-inline-start: 0; border-block-start: 1px solid #d5e1e1; padding: 0.5rem 0 0; }
  .overview-content { grid-template-columns: minmax(0, 1fr); }
  .report-legend { border-inline-start: 0; border-block-start: 1px solid #d5e1e1; padding: 0.65rem 0 0; }
}
@media print {
  @page { size: A4; margin: 13mm; }
  .preview { min-block-size: 0; padding: 0; background: white; }
  .preview-controls { display: none; }
  .report {
    max-inline-size: none;
    padding: 0;
    box-shadow: none;
    font-size: 10pt;
    print-color-adjust: exact;
    -webkit-print-color-adjust: exact;
  }
  .report-header, .clinical-overview { break-inside: avoid; }
  .report-chart { inline-size: 62mm; }
  .dentition-report + .dentition-report { break-before: page; }
  h2, caption { break-after: avoid; }
  .table-wrap { overflow: visible; }
  table { min-width: 0; }
  thead { display: table-header-group; }
  tr { break-inside: avoid; }
}
</style>
