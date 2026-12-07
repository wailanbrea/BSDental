<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3'
import { appUrl } from '@/lib/url'
import { computed, nextTick, ref, watch } from 'vue'
import ClinicLayout from '@/Layouts/ClinicLayout.vue'
import OdontogramChart from '@/Components/Odontogram/OdontogramChart.vue'
import PeriodontalPanel from '@/Components/Odontogram/PeriodontalPanel.vue'
import { AlertTriangle, ArrowLeft, CheckCircle2, ChevronRight, CircleDot, Clock3, FileClock, History, Images, Pill, ReceiptText, RotateCcw, Save, ShieldCheck, Stethoscope, X } from 'lucide-vue-next'

defineOptions({ layout: ClinicLayout })

interface MedicalHistory {
  allergies: string[] | null
  systemic_conditions: string[] | null
  current_medications?: string[] | null
}
interface PatientDetails {
  id: string
  record_number: string
  full_name: string
  age: number | null
  medical_history: MedicalHistory | null
}
interface OdontogramDetails {
  id: string
  patient_id: string
  type: 'adult' | 'pediatric' | 'mixed'
  caries_risk_level: string | null
  caries_risk_factors: string[] | null
}
type SurfaceKey = 'all' | 'vestibular' | 'lingual_palatal' | 'mesial' | 'distal' | 'occlusal_incisal'
type ConditionKey = 'caries' | 'restored_composite' | 'restored_amalgam' | 'crown' | 'endodontic' | 'missing' | 'implant' | 'prosthesis' | 'sealant' | 'fracture' | 'healthy'
type LifecycleKey = 'initial_diagnosis' | 'planned' | 'approved' | 'completed'
type EntryType = 'finding' | 'diagnosis' | 'procedure' | 'device' | 'anatomical_state'
type ClinicalStatus = 'active' | 'inactive' | 'resolved' | 'recurrence'
type VerificationStatus = 'provisional' | 'differential' | 'confirmed' | 'refuted' | 'entered_in_error'
interface ConditionSummary {
  id: string
  condition: ConditionKey
  surface: SurfaceKey
  surfaces?: SurfaceKey[]
  entry_type?: EntryType
  clinical_status?: ClinicalStatus
  verification_status?: VerificationStatus
  clinical_code?: string | null
  clinical_display?: string | null
  supersedes_entry_id?: string | null
  amendment_reason?: string | null
  lifecycle_state: LifecycleKey
  recorded_at: string
  notes: string | null
}
interface ToothData {
  tooth_number: number
  conditions: ConditionSummary[]
  surfaces: Partial<Record<SurfaceKey, { condition: ConditionKey; lifecycle_state: LifecycleKey }>>
  latest_state: LifecycleKey
}
interface EntryLog extends ConditionSummary {
  tooth_number: number
  recorded_by?: { name: string } | null
  encounter?: { id: string; encounter_date?: string } | null
}
interface PeriodontalMeasurement {
  tooth_number: number
  site: 'mb' | 'b' | 'db' | 'ml' | 'l' | 'dl'
  probing_depth: number | null
  recession: number | null
  bleeding: boolean
  plaque: boolean
  suppuration: boolean
  mobility: number | null
  furcation: number | null
  is_implant: boolean
}
interface PeriodontalExam {
  id: string
  status: string
  recorded_at: string
  measurements: PeriodontalMeasurement[]
}
interface PeriodontalSummary {
  sites: number
  maxProbingDepth: number | null
  bleedingSites: number
  plaqueSites: number
  suppurationSites: number
  mobility: number | null
  furcation: number | null
}
interface DentalFile {
  id: string
  category: string
  original_name: string
  mime_type: string
  tooth_number: number | null
  odontogram_entry_id: string | null
  taken_at: string | null
  created_at: string
}
interface PlannedTreatment {
  id: string
  tooth_number: number
  surface: string
  lifecycle_state: 'planned' | 'approved' | 'completed'
  treatment_plan_id: string | null
  treatment_status: string | null
  procedure: { id: string; name: string; code: string | null }
  quote: { id: string; quote_number: string; status: string }
}

const props = defineProps<{
  patient: PatientDetails
  odontogram: OdontogramDetails
  matrix: Record<number, ToothData>
  entries: EntryLog[]
  periodontalExam: PeriodontalExam | null
  dentalFiles: DentalFile[]
  plannedTreatments: PlannedTreatment[]
}>()

const permanentUpper = [
  [18, 17, 16, 15, 14, 13, 12, 11],
  [21, 22, 23, 24, 25, 26, 27, 28],
]
const permanentLower = [
  [48, 47, 46, 45, 44, 43, 42, 41],
  [31, 32, 33, 34, 35, 36, 37, 38],
]
const primaryUpper = [
  [55, 54, 53, 52, 51],
  [61, 62, 63, 64, 65],
]
const primaryLower = [
  [85, 84, 83, 82, 81],
  [71, 72, 73, 74, 75],
]

const conditions: Array<{
  value: ConditionKey
  label: string
  short: string
  dot: string
}> = [
  {
    value: 'caries',
    label: 'Caries activa',
    short: 'Caries',
    dot: 'bg-[#E5484D]',
  },
  {
    value: 'restored_composite',
    label: 'Restauración en resina',
    short: 'Resina',
    dot: 'bg-[#3478F6]',
  },
  {
    value: 'restored_amalgam',
    label: 'Restauración en amalgama',
    short: 'Amalgama',
    dot: 'bg-[#667085]',
  },
  { value: 'crown', label: 'Corona', short: 'Corona', dot: 'bg-[#EAAA08]' },
  {
    value: 'endodontic',
    label: 'Endodoncia',
    short: 'Endodoncia',
    dot: 'bg-[#8B5CF6]',
  },
  {
    value: 'missing',
    label: 'Pieza ausente',
    short: 'Ausente',
    dot: 'bg-[#CBD5E1]',
  },
  {
    value: 'implant',
    label: 'Implante',
    short: 'Implante',
    dot: 'bg-[#12B76A]',
  },
  {
    value: 'prosthesis',
    label: 'Prótesis',
    short: 'Prótesis',
    dot: 'bg-[#F79009]',
  },
  {
    value: 'sealant',
    label: 'Sellante',
    short: 'Sellante',
    dot: 'bg-[#14B8A6]',
  },
  {
    value: 'fracture',
    label: 'Fractura',
    short: 'Fractura',
    dot: 'bg-[#B42318]',
  },
  {
    value: 'healthy',
    label: 'Sano / sin hallazgo',
    short: 'Sano',
    dot: 'bg-white border border-[#9AAEAA]',
  },
]
const surfaces: Array<{ value: SurfaceKey; label: string; short: string }> = [
  { value: 'all', label: 'Pieza completa', short: 'Toda' },
  { value: 'mesial', label: 'Mesial', short: 'M' },
  { value: 'occlusal_incisal', label: 'Oclusal / incisal', short: 'O/I' },
  { value: 'distal', label: 'Distal', short: 'D' },
  { value: 'vestibular', label: 'Vestibular', short: 'V' },
  { value: 'lingual_palatal', label: 'Lingual / palatina', short: 'L/P' },
]
const lifecycleOptions: Array<{
  value: LifecycleKey
  label: string
  description: string
}> = [
  {
    value: 'initial_diagnosis',
    label: 'Diagnóstico',
    description: 'Hallazgo clínico inicial',
  },
  {
    value: 'planned',
    label: 'Planificado',
    description: 'Incluido en propuesta terapéutica',
  },
  {
    value: 'approved',
    label: 'Aprobado',
    description: 'Autorizado por el paciente',
  },
  {
    value: 'completed',
    label: 'Realizado',
    description: 'Tratamiento ejecutado',
  },
]
const entryTypes: Array<{ value: EntryType; label: string }> = [
  { value: 'finding', label: 'Hallazgo' },
  { value: 'diagnosis', label: 'Diagnóstico' },
  { value: 'procedure', label: 'Procedimiento' },
  { value: 'device', label: 'Dispositivo / implante' },
  { value: 'anatomical_state', label: 'Estado anatómico' },
]
const clinicalStatuses: Array<{ value: ClinicalStatus; label: string }> = [
  { value: 'active', label: 'Activo' },
  { value: 'inactive', label: 'Inactivo' },
  { value: 'resolved', label: 'Resuelto' },
  { value: 'recurrence', label: 'Recurrencia' },
]
const verificationStatuses: Array<{
  value: VerificationStatus
  label: string
}> = [
  { value: 'provisional', label: 'Provisional' },
  { value: 'differential', label: 'Diferencial' },
  { value: 'confirmed', label: 'Confirmado' },
  { value: 'refuted', label: 'Descartado' },
  { value: 'entered_in_error', label: 'Registrado por error' },
]

const dentition = ref<'permanent' | 'primary'>(props.odontogram.type === 'pediatric' ? 'primary' : 'permanent')
const selectedTooth = ref<number | null>(null)
const selectedTeeth = ref<number[]>([])
const selectedSurfacesByTooth = ref<Record<number, SurfaceKey[]>>({})
const historyScope = ref<'surface' | 'selected' | 'all'>('all')
const historySection = ref<HTMLElement | null>(null)
const savedEntryNotice = ref(false)
const loadedEntry = ref<EntryLog | null>(null)
const amendmentMode = ref(false)
const form = useForm<{
  tooth_number: number | null
  tooth_numbers: number[]
  tooth_selections: Array<{ tooth_number: number; surfaces: SurfaceKey[] }>
  surfaces: SurfaceKey[]
  condition: ConditionKey
  entry_type: EntryType
  clinical_status: ClinicalStatus
  verification_status: VerificationStatus
  lifecycle_state: LifecycleKey
  notes: string
  supersedes_entry_id: string | null
  amendment_reason: string
}>({
  tooth_number: null,
  tooth_numbers: [],
  tooth_selections: [],
  surfaces: ['all'],
  condition: 'caries',
  entry_type: 'diagnosis',
  clinical_status: 'active',
  verification_status: 'confirmed',
  lifecycle_state: 'initial_diagnosis',
  notes: '',
  supersedes_entry_id: null,
  amendment_reason: '',
})
const riskForm = useForm<{
  caries_risk_level: string
  caries_risk_factors: string[]
}>({
  caries_risk_level: props.odontogram.caries_risk_level || 'moderate',
  caries_risk_factors: props.odontogram.caries_risk_factors || [],
})

const arches = computed(() =>
  dentition.value === 'permanent'
    ? {
        upper: permanentUpper,
        lower: permanentLower,
        count: 32,
        label: 'Permanente',
      }
    : {
        upper: primaryUpper,
        lower: primaryLower,
        count: 20,
        label: 'Temporal',
      },
)
const selectedData = computed(() => (selectedTooth.value !== null ? props.matrix[selectedTooth.value] : undefined))
const selectedEntries = computed(() => (selectedTooth.value !== null ? props.entries.filter((entry) => entry.tooth_number === selectedTooth.value) : []))
const activeHistorySurface = computed<Exclude<SurfaceKey, 'all'> | null>(() => (selectedTooth.value !== null && form.surfaces.length === 1 && form.surfaces[0] !== 'all' ? (form.surfaces[0] as Exclude<SurfaceKey, 'all'>) : null))
const visibleEntries = computed(() => {
  if (historyScope.value === 'all' || selectedTooth.value === null) return props.entries
  if (historyScope.value === 'surface' && activeHistorySurface.value) {
    return selectedEntries.value.filter((entry) => entrySurfaceValues(entry).some((surface) => surface === activeHistorySurface.value || surface === 'all'))
  }
  return selectedEntries.value
})
const allergies = computed(() => props.patient.medical_history?.allergies || [])
const systemicConditions = computed(() => props.patient.medical_history?.systemic_conditions || [])
const currentMedications = computed(() => props.patient.medical_history?.current_medications || [])
const selectedDentalFiles = computed(() => (selectedTooth.value === null ? props.dentalFiles : props.dentalFiles.filter((file) => !file.tooth_number || file.tooth_number === selectedTooth.value)))
const periodontalByTooth = computed<Record<number, PeriodontalSummary>>(() => {
  const grouped: Record<number, PeriodontalMeasurement[]> = {}
  for (const measurement of props.periodontalExam?.measurements ?? []) {
    ;(grouped[measurement.tooth_number] ??= []).push(measurement)
  }

  return Object.fromEntries(
    Object.entries(grouped).map(([tooth, measurements]) => {
      const numericMax = (field: 'probing_depth' | 'mobility' | 'furcation') => {
        const values = measurements.map((item) => item[field]).filter((value): value is number => value !== null)
        return values.length ? Math.max(...values) : null
      }
      return [
        Number(tooth),
        {
          sites: measurements.length,
          maxProbingDepth: numericMax('probing_depth'),
          bleedingSites: measurements.filter((item) => item.bleeding).length,
          plaqueSites: measurements.filter((item) => item.plaque).length,
          suppurationSites: measurements.filter((item) => item.suppuration).length,
          mobility: numericMax('mobility'),
          furcation: numericMax('furcation'),
        },
      ]
    }),
  )
})
const treatmentStatusByTooth = computed<Record<number, 'planned' | 'approved' | 'completed'>>(() => {
  const priority = { planned: 1, approved: 2, completed: 3 }
  return props.plannedTreatments.reduce<Record<number, 'planned' | 'approved' | 'completed'>>((statuses, item) => {
    const current = statuses[item.tooth_number]
    if (!current || priority[item.lifecycle_state] > priority[current]) statuses[item.tooth_number] = item.lifecycle_state
    return statuses
  }, {})
})
const selectedPlannedTreatments = computed(() => props.plannedTreatments.filter((item) => selectedTeeth.value.includes(item.tooth_number)))
const quoteUrl = computed(() => {
  const query = new URLSearchParams({
    surface: form.surfaces[0] || loadedEntry.value?.surfaces?.[0] || loadedEntry.value?.surface || 'all',
  })
  selectedTeeth.value.forEach((tooth) => query.append('tooth_numbers[]', String(tooth)))
  const sourceEntries = selectedTeeth.value.map((tooth) => latestEntryFor(tooth)).filter((entry): entry is EntryLog => Boolean(entry))
  sourceEntries.forEach((entry) => query.append('odontogram_entry_ids[]', entry.id))
  if (sourceEntries.length) query.set('clinical_note', sourceEntries.map((entry) => `Pieza ${entry.tooth_number}: ${conditionLabel(entry.condition)}`).join('; '))
  return appUrl(`/patients/${props.patient.id}/quotes/create?${query.toString()}`)
})

function latestEntryFor(tooth: number): EntryLog | undefined {
  return props.entries.find((entry) => entry.tooth_number === tooth)
}
function entrySurfaceValues(entry: EntryLog): SurfaceKey[] {
  return entry.surfaces?.length ? entry.surfaces : [entry.surface]
}
function latestEntryForSurface(tooth: number, surface: Exclude<SurfaceKey, 'all'>): EntryLog | undefined {
  return props.entries.find((entry) => entry.tooth_number === tooth && entrySurfaceValues(entry).some((value) => value === surface || value === 'all'))
}
function populateFormFromTooth(tooth: number, surface?: Exclude<SurfaceKey, 'all'>) {
  const entry = surface ? latestEntryForSurface(tooth, surface) : latestEntryFor(tooth)
  form.tooth_number = tooth
  form.clearErrors()
  loadedEntry.value = entry || null
  amendmentMode.value = false
  form.supersedes_entry_id = null
  form.amendment_reason = ''

  if (!entry) {
    form.surfaces = surface ? [surface] : ['all']
    selectedSurfacesByTooth.value[tooth] = [...form.surfaces]
    form.condition = 'caries'
    form.entry_type = 'diagnosis'
    form.clinical_status = 'active'
    form.verification_status = 'confirmed'
    form.lifecycle_state = 'initial_diagnosis'
    form.notes = ''
    return
  }

  form.surfaces = surface ? [surface] : entry.surfaces?.length ? [...entry.surfaces] : [entry.surface]
  selectedSurfacesByTooth.value[tooth] = [...form.surfaces]
  form.condition = entry.condition
  form.entry_type = entry.entry_type || entryTypeForCondition(entry.condition)
  form.clinical_status = entry.clinical_status || 'active'
  form.verification_status = entry.verification_status || 'confirmed'
  form.lifecycle_state = entry.lifecycle_state
  form.notes = entry.notes || ''
}
function selectTooth(tooth: number) {
  if (selectedTeeth.value.includes(tooth)) {
    selectedTeeth.value = selectedTeeth.value.filter((value) => value !== tooth)
    delete selectedSurfacesByTooth.value[tooth]
    selectedTooth.value = selectedTeeth.value.at(-1) ?? null
    if (selectedTooth.value === null) {
      loadedEntry.value = null
      amendmentMode.value = false
      historyScope.value = 'all'
    } else if (selectedTeeth.value.length === 1) {
      populateFormFromTooth(selectedTooth.value)
    } else {
      form.surfaces = [...surfacesForTooth(selectedTooth.value)]
    }
  } else {
    selectedTeeth.value = [...selectedTeeth.value, tooth]
    selectedSurfacesByTooth.value[tooth] = ['all']
    selectedTooth.value = tooth
    if (selectedTeeth.value.length === 1) {
      populateFormFromTooth(tooth)
    } else {
      form.surfaces = ['all']
      loadedEntry.value = null
      amendmentMode.value = false
      form.supersedes_entry_id = null
      form.amendment_reason = ''
    }
    historyScope.value = 'selected'
  }
  savedEntryNotice.value = false
}
function selectSurface(tooth: number, surface: Exclude<SurfaceKey, 'all'>) {
  if (!selectedTeeth.value.includes(tooth)) {
    selectedTeeth.value = [...selectedTeeth.value, tooth]
  }

  const current = surfacesForTooth(tooth).filter((value) => value !== 'all')
  const next = current.includes(surface) ? current.filter((value) => value !== surface) : [...current, surface]
  selectedSurfacesByTooth.value[tooth] = next.length ? next : ['all']
  selectedTooth.value = tooth
  form.surfaces = [...selectedSurfacesByTooth.value[tooth]]
  historyScope.value = form.surfaces.length === 1 && form.surfaces[0] !== 'all' ? 'surface' : 'selected'
  savedEntryNotice.value = false
  loadedEntry.value = null
  amendmentMode.value = false
  form.supersedes_entry_id = null
  form.amendment_reason = ''
}
function switchDentition(value: 'permanent' | 'primary') {
  dentition.value = value
  selectedTeeth.value = []
  selectedSurfacesByTooth.value = {}
  selectedTooth.value = null
  loadedEntry.value = null
  amendmentMode.value = false
  historyScope.value = 'all'
}
function removeSelectedTooth(tooth: number) {
  selectTooth(tooth)
}
function conditionLabel(condition?: ConditionKey) {
  return conditions.find((item) => item.value === condition)?.short || 'Sin hallazgos'
}
function surfaceLabel(surface: SurfaceKey) {
  return surfaces.find((item) => item.value === surface)?.label || surface
}
function lifecycleLabel(lifecycle: LifecycleKey) {
  return lifecycleOptions.find((item) => item.value === lifecycle)?.label || lifecycle
}
function lifecycleClass(lifecycle: LifecycleKey) {
  if (lifecycle === 'completed') return 'bg-[#ECFDF3] text-[#027A48] border-[#ABEFC6]'
  if (lifecycle === 'approved') return 'bg-[#EFF8FF] text-[#175CD3] border-[#B2DDFF]'
  if (lifecycle === 'planned') return 'bg-[#FFFAEB] text-[#B54708] border-[#FEDF89]'
  return 'bg-[#FFF1F0] text-[#B42318] border-[#FECDCA]'
}
function formatDate(value: string) {
  return new Intl.DateTimeFormat('es-DO', {
    dateStyle: 'medium',
    timeStyle: 'short',
  }).format(new Date(value))
}
function entryTypeForCondition(condition: ConditionKey): EntryType {
  if (['caries', 'fracture'].includes(condition)) return 'diagnosis'
  if (condition === 'missing') return 'anatomical_state'
  if (condition === 'implant') return 'device'
  if (['restored_composite', 'restored_amalgam', 'crown', 'endodontic', 'prosthesis', 'sealant'].includes(condition)) return 'procedure'
  return 'finding'
}
function surfacesForTooth(tooth: number): SurfaceKey[] {
  return selectedSurfacesByTooth.value[tooth] ?? ['all']
}
function toggleSurface(surface: SurfaceKey) {
  if (surface === 'all') {
    form.surfaces = ['all']
    for (const tooth of selectedTeeth.value) selectedSurfacesByTooth.value[tooth] = ['all']
    historyScope.value = 'selected'
    return
  }
  const next = form.surfaces.filter((value) => value !== 'all')
  form.surfaces = next.includes(surface) ? next.filter((value) => value !== surface) : [...next, surface]
  if (!form.surfaces.length) form.surfaces = ['all']
  for (const tooth of selectedTeeth.value) selectedSurfacesByTooth.value[tooth] = [...form.surfaces]
  historyScope.value = form.surfaces.length === 1 && form.surfaces[0] !== 'all' ? 'surface' : 'selected'
}
function toggleAmendment() {
  amendmentMode.value = !amendmentMode.value
  form.supersedes_entry_id = amendmentMode.value ? loadedEntry.value?.id || null : null
  if (!amendmentMode.value) form.amendment_reason = ''
}
function resetForm() {
  loadedEntry.value = null
  amendmentMode.value = false
  historyScope.value = 'selected'
  form.surfaces = ['all']
  selectedSurfacesByTooth.value = Object.fromEntries(selectedTeeth.value.map((tooth) => [tooth, ['all']]))
  form.condition = 'caries'
  form.entry_type = 'diagnosis'
  form.clinical_status = 'active'
  form.verification_status = 'confirmed'
  form.lifecycle_state = 'initial_diagnosis'
  form.notes = ''
  form.supersedes_entry_id = null
  form.amendment_reason = ''
  form.clearErrors()
}
function submitRisk() {
  riskForm.post(appUrl(`/patients/${props.patient.id}/odontogram/caries-risk`), { preserveScroll: true })
}
function submitEntry() {
  if (!selectedTeeth.value.length || selectedTooth.value === null) return
  form.tooth_number = selectedTooth.value
  form.tooth_numbers = [...selectedTeeth.value]
  form.tooth_selections = selectedTeeth.value.map((tooth) => ({
    tooth_number: tooth,
    surfaces: [...surfacesForTooth(tooth)],
  }))
  savedEntryNotice.value = false
  form.post(appUrl(`/patients/${props.patient.id}/odontogram/entries`), {
    preserveScroll: true,
    onSuccess: () => {
      historyScope.value = form.surfaces.length === 1 && form.surfaces[0] !== 'all' ? 'surface' : 'selected'
      savedEntryNotice.value = true
      nextTick(() => {
        if (selectedTeeth.value.length === 1 && selectedTooth.value !== null) populateFormFromTooth(selectedTooth.value)
        else resetForm()
        historySection.value?.scrollIntoView({
          behavior: 'smooth',
          block: 'start',
        })
      })
    },
  })
}
watch(
  () => form.condition,
  (condition) => {
    if (!loadedEntry.value || !amendmentMode.value) form.entry_type = entryTypeForCondition(condition)
  },
)
</script>

<template>
  <Head :title="`Odontograma — ${patient.full_name}`" />
  <main class="space-y-5 bg-[#F8FAFC] p-4 text-[#131B2E] md:p-6">
    <nav class="flex flex-wrap items-center gap-2 text-xs text-[#64748B]">
      <Link :href="appUrl('/patients')" class="hover:text-primary">Pacientes</Link><ChevronRight class="h-3.5 w-3.5" /><Link :href="appUrl(`/patients/${patient.id}`)" class="hover:text-primary">{{ patient.full_name }}</Link
      ><ChevronRight class="h-3.5 w-3.5" /><span class="font-semibold text-[#344054]">Odontograma</span>
    </nav>
    <header class="flex flex-col gap-4 border border-[#D8E0DE] bg-white p-4 shadow-[0_4px_12px_rgba(15,23,42,0.04)] lg:flex-row lg:items-center lg:justify-between">
      <div class="flex items-center gap-3">
        <div class="grid h-12 w-12 shrink-0 place-items-center bg-primary-selected font-bold text-primary">
          {{ patient.full_name.charAt(0) }}
        </div>
        <div>
          <div class="flex flex-wrap items-baseline gap-2">
            <h1 class="text-xl font-bold">
              {{ patient.full_name }}
            </h1>
            <span class="font-mono text-xs text-[#64748B]">{{ patient.record_number }}</span>
          </div>
          <p class="mt-1 text-xs text-[#64748B]">{{ patient.age ? `${patient.age} años · ` : '' }}Registro dental FDI con trazabilidad clínica</p>
        </div>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <span v-for="allergy in allergies" :key="allergy" class="inline-flex items-center gap-1.5 border border-[#FDA29B] bg-[#FEF3F2] px-2.5 py-1.5 text-xs font-semibold text-[#B42318]"><AlertTriangle class="h-3.5 w-3.5" />Alergia: {{ allergy }}</span
        ><span v-for="condition in systemicConditions" :key="condition" class="inline-flex items-center gap-1.5 border border-[#FEDF89] bg-[#FFFAEB] px-2.5 py-1.5 text-xs font-semibold text-[#B54708]"><CircleDot class="h-3.5 w-3.5" />{{ condition }}</span
        ><span v-for="medication in currentMedications" :key="medication" class="inline-flex items-center gap-1.5 border border-[#B2DDFF] bg-[#EFF8FF] px-2.5 py-1.5 text-xs font-semibold text-[#175CD3]"><Pill class="h-3.5 w-3.5" />Medicamento: {{ medication }}</span
        ><Link :href="appUrl(`/patients/${patient.id}`)" class="inline-flex h-9 items-center gap-2 border border-[#9AAEAA] bg-white px-3 text-xs font-semibold text-[#344054] hover:bg-[#F2F4F7]"><ArrowLeft class="h-4 w-4" />Ficha 360</Link>
      </div>
    </header>

    <section class="grid gap-5 2xl:grid-cols-[minmax(0,1fr)_360px]">
      <div class="min-w-0 border border-[#D8E0DE] bg-white shadow-[0_4px_12px_rgba(15,23,42,0.04)]">
        <header class="flex flex-col gap-3 border-b border-[#D8E0DE] bg-[#F7FAF9] px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
          <div>
            <h2 class="flex items-center gap-2 text-sm font-bold"><Stethoscope class="h-4 w-4 text-primary" />Odontograma interactivo</h2>
            <p class="mt-0.5 text-xs text-[#64748B]">Haz clic en varias piezas para aplicarles el mismo registro. Pulsa otra vez para quitar una.</p>
          </div>
          <div class="inline-flex w-fit border border-[#9AAEAA] bg-white p-0.5"><button type="button" class="h-8 px-3 text-xs font-semibold" :class="dentition === 'permanent' ? 'bg-primary text-white' : 'text-[#52615E]'" @click="switchDentition('permanent')">Permanente · 32</button><button type="button" class="h-8 px-3 text-xs font-semibold" :class="dentition === 'primary' ? 'bg-primary text-white' : 'text-[#52615E]'" @click="switchDentition('primary')">Temporal · 20</button></div>
        </header>
        <div class="overflow-x-auto bg-[#FBFCFC] p-4 sm:p-6 lg:p-8">
          <OdontogramChart :matrix="matrix" :dentition="dentition" :selected-tooth="selectedTooth" :selected-teeth="selectedTeeth" :selected-surfaces-by-tooth="selectedSurfacesByTooth" :periodontal-by-tooth="periodontalByTooth" :treatment-status-by-tooth="treatmentStatusByTooth" @select="selectTooth" @select-surface="selectSurface" />
        </div>
        <footer class="flex flex-wrap items-center gap-x-4 gap-y-2 border-t border-[#D8E0DE] px-4 py-3">
          <span class="mr-1 text-[10px] font-bold uppercase tracking-wider text-[#64748B]">Convenciones</span><span v-for="condition in conditions.slice(0, 8)" :key="condition.value" class="inline-flex items-center gap-1.5 text-[11px] text-[#52615E]"><i class="h-2.5 w-2.5 rounded-full" :class="condition.dot"></i>{{ condition.short }}</span
          ><span class="inline-flex items-center gap-1.5 text-[11px] text-[#52615E]"><i class="h-2.5 w-2.5 rounded-full bg-[#F79009]"></i>Planificado</span><span class="inline-flex items-center gap-1.5 text-[11px] text-[#52615E]"><i class="h-2.5 w-2.5 rounded-full bg-[#1570EF]"></i>Aprobado</span><span class="inline-flex items-center gap-1.5 text-[11px] text-[#52615E]"><i class="h-2.5 w-2.5 rounded-full bg-[#039855]"></i>Realizado</span><span class="w-full border-t border-[#E4E7EC] pt-2 text-[10px] text-[#64748B]">Los segmentos coloreados representan hallazgos clínicos. El indicador circular muestra procedimientos presupuestados o ejecutados.</span>
        </footer>
      </div>

      <aside class="h-fit border border-[#D8E0DE] bg-white shadow-[0_4px_12px_rgba(15,23,42,0.04)] 2xl:sticky 2xl:top-20">
        <header class="border-b border-[#D8E0DE] p-4">
          <p class="text-[10px] font-bold uppercase tracking-[0.14em] text-[#64748B]">{{ selectedTeeth.length === 0 ? 'Sin selección' : selectedTeeth.length === 1 ? 'Pieza seleccionada' : `${selectedTeeth.length} piezas seleccionadas` }}</p>
          <div v-if="selectedTeeth.length" class="mt-2 flex flex-wrap gap-2">
            <span v-for="tooth in selectedTeeth" :key="tooth" class="inline-flex h-8 items-center gap-1 border border-primary-container bg-primary-selected px-2 font-mono text-sm font-bold text-primary">
              {{ tooth }}
              <small class="font-sans text-[9px] font-semibold">{{ surfacesForTooth(tooth).map((value) => surfaces.find((item) => item.value === value)?.short).join(' · ') }}</small>
              <button type="button" class="grid h-5 w-5 place-items-center hover:bg-white" :aria-label="`Quitar pieza ${tooth}`" @click="removeSelectedTooth(tooth)"><X class="h-3.5 w-3.5" /></button>
            </span>
          </div>
          <p class="mt-2 text-xs text-[#64748B]">{{ selectedTeeth.length === 0 ? 'Haz clic en una o varias piezas del odontograma para comenzar.' : selectedTeeth.length === 1 ? `${selectedEntries.length} registros históricos en la pieza` : 'La condición se guardará individualmente en cada pieza.' }}</p>
        </header>
        <div v-if="!selectedTeeth.length" class="p-5 text-center text-xs text-[#64748B]">
          <Stethoscope class="mx-auto mb-2 h-7 w-7 text-[#9AAEAA]" />
          <p class="font-semibold text-[#344054]">Ninguna pieza seleccionada</p>
          <p class="mt-1">Selecciona una o varias piezas dentales en el gráfico para registrar hallazgos, tratamientos o crear un presupuesto.</p>
        </div>
        <form v-else class="space-y-4 p-4" @submit.prevent="submitEntry">
          <section v-if="selectedPlannedTreatments.length" class="border border-[#B2DDFF] bg-[#EFF8FF] p-3">
            <p class="text-[10px] font-bold uppercase tracking-[0.12em] text-[#175CD3]">Tratamiento relacionado</p>
            <div class="mt-2 divide-y divide-[#B2DDFF]">
              <div v-for="item in selectedPlannedTreatments" :key="item.id" class="flex items-center justify-between gap-2 py-2 text-xs">
                <div><strong class="text-[#131B2E]">Pieza {{ item.tooth_number }} · {{ item.procedure.name }}</strong><p class="mt-0.5 text-[#52615E]">{{ item.lifecycle_state === 'completed' ? 'Realizado' : item.lifecycle_state === 'approved' ? 'Aprobado' : 'Planificado' }} · {{ item.quote.quote_number }}</p></div>
                <Link :href="appUrl(`/quotes/${item.quote.id}`)" class="shrink-0 font-semibold text-[#175CD3]">Ver</Link>
              </div>
            </div>
          </section>
          <div v-if="loadedEntry" class="flex items-start gap-2 border border-[#B2DDFF] bg-[#EFF8FF] p-3 text-[11px] leading-4 text-[#175CD3]" role="status">
            <FileClock class="mt-0.5 h-4 w-4 shrink-0" /><span><strong>Último registro cargado:</strong> {{ formatDate(loadedEntry.recorded_at) }} · Puedes modificar estos datos; al guardar se creará una nueva evolución sin alterar la anterior.</span>
          </div>
          <div v-else class="flex items-start gap-2 border border-[#D8E0DE] bg-[#F7FAF9] p-3 text-[11px] leading-4 text-[#52615E]"><CircleDot class="mt-0.5 h-4 w-4 shrink-0" /><span>Esta pieza no tiene registros previos. El formulario está listo para documentar el primer hallazgo.</span></div>
          <fieldset>
            <legend class="mb-2 text-xs font-bold text-[#344054]">
              Superficies afectadas
              <span class="font-normal text-[#64748B]">· se aplican a las piezas seleccionadas</span>
            </legend>
            <div class="grid grid-cols-3 gap-2">
              <button v-for="surface in surfaces" :key="surface.value" type="button" class="min-h-10 border px-2 py-1.5 text-xs font-semibold" :class="form.surfaces.includes(surface.value) ? 'border-primary bg-primary-selected text-primary' : 'border-[#BDC9C6] bg-white text-[#52615E]'" @click="toggleSurface(surface.value)">
                <span class="block font-mono font-bold">{{ surface.short }}</span
                ><span class="text-[9px] font-normal">{{ surface.label }}</span>
              </button>
            </div>
            <p v-if="form.errors.surfaces" class="mt-1 text-xs text-[#B42318]">
              {{ form.errors.surfaces }}
            </p>
          </fieldset>
          <label class="block"
            ><span class="mb-1.5 block text-xs font-bold text-[#344054]">Condición clínica</span
            ><select v-model="form.condition" class="h-10 w-full border border-[#9AAEAA] bg-white px-3 text-sm outline-none focus:border-primary">
              <option v-for="condition in conditions" :key="condition.value" :value="condition.value">
                {{ condition.label }}
              </option>
            </select>
            <p v-if="form.errors.condition" class="mt-1 text-xs text-[#B42318]">
              {{ form.errors.condition }}
            </p></label
          >
          <div class="grid grid-cols-2 gap-2">
            <label class="block"
              ><span class="mb-1.5 block text-xs font-bold text-[#344054]">Tipo clínico</span
              ><select v-model="form.entry_type" class="h-10 w-full border border-[#9AAEAA] bg-white px-2 text-xs">
                <option v-for="type in entryTypes" :key="type.value" :value="type.value">
                  {{ type.label }}
                </option>
              </select></label
            ><label class="block"
              ><span class="mb-1.5 block text-xs font-bold text-[#344054]">Verificación</span
              ><select v-model="form.verification_status" class="h-10 w-full border border-[#9AAEAA] bg-white px-2 text-xs">
                <option v-for="status in verificationStatuses" :key="status.value" :value="status.value">
                  {{ status.label }}
                </option>
              </select></label
            >
          </div>
          <label class="block"
            ><span class="mb-1.5 block text-xs font-bold text-[#344054]">Estado clínico</span
            ><select v-model="form.clinical_status" class="h-10 w-full border border-[#9AAEAA] bg-white px-3 text-sm">
              <option v-for="status in clinicalStatuses" :key="status.value" :value="status.value">
                {{ status.label }}
              </option>
            </select></label
          >
          <label class="block"
            ><span class="mb-1.5 block text-xs font-bold text-[#344054]">Estado asistencial</span
            ><select v-model="form.lifecycle_state" class="h-10 w-full border border-[#9AAEAA] bg-white px-3 text-sm outline-none focus:border-primary">
              <option v-for="state in lifecycleOptions" :key="state.value" :value="state.value">{{ state.label }} — {{ state.description }}</option>
            </select>
            <p v-if="form.errors.lifecycle_state" class="mt-1 text-xs text-[#B42318]">
              {{ form.errors.lifecycle_state }}
            </p></label
          >
          <label class="block"
            ><span class="mb-1.5 block text-xs font-bold text-[#344054]">Nota clínica</span><textarea v-model="form.notes" rows="3" maxlength="500" class="w-full border border-[#9AAEAA] px-3 py-2 text-sm outline-none placeholder:text-[#98A2B3] focus:border-primary" placeholder="Hallazgo, profundidad, material o conducta…"></textarea><span class="mt-1 block text-right font-mono text-[10px] text-[#98A2B3]">{{ form.notes.length }}/500</span>
            <p v-if="form.errors.notes" class="mt-1 text-xs text-[#B42318]">
              {{ form.errors.notes }}
            </p></label
          >
          <div v-if="loadedEntry && selectedTeeth.length === 1" class="border border-[#D8E0DE] bg-[#FBFCFC] p-3">
            <label class="flex cursor-pointer items-center gap-2 text-xs font-semibold"><input :checked="amendmentMode" type="checkbox" class="h-4 w-4 accent-primary" @change="toggleAmendment" />Este registro corrige al último guardado</label
            ><label v-if="amendmentMode" class="mt-3 block"
              ><span class="mb-1 block text-xs font-bold">Motivo de la corrección</span><textarea v-model="form.amendment_reason" rows="2" class="w-full border border-[#9AAEAA] px-2 py-1.5 text-xs" placeholder="Explique por qué se corrige el registro anterior"></textarea>
              <p v-if="form.errors.amendment_reason" class="mt-1 text-xs text-[#B42318]">
                {{ form.errors.amendment_reason }}
              </p></label
            >
          </div>
          <div class="flex items-start gap-2 border border-[#B2DDFF] bg-[#EFF8FF] p-3 text-[11px] leading-4 text-[#175CD3]"><ShieldCheck class="mt-0.5 h-4 w-4 shrink-0" /><span>Cada cambio crea una entrada histórica. Las correcciones conservan el registro original.</span></div>
          <Link :href="quoteUrl" class="inline-flex min-h-10 w-full items-center justify-center gap-2 border border-primary-container bg-primary-subtle px-4 py-2 text-center text-sm font-bold text-primary-container"><ReceiptText class="h-4 w-4 shrink-0" />Crear presupuesto para {{ selectedTeeth.length === 1 ? `pieza ${selectedTooth}` : `${selectedTeeth.length} piezas` }}</Link>
          <div class="flex gap-2">
            <button type="button" class="inline-flex h-10 items-center justify-center gap-2 border border-[#9AAEAA] px-3 text-xs font-semibold text-[#52615E]" @click="resetForm"><RotateCcw class="h-3.5 w-3.5" />Limpiar</button><button type="submit" :disabled="form.processing" class="inline-flex h-10 flex-1 items-center justify-center gap-2 bg-primary px-4 text-sm font-bold text-white disabled:cursor-wait disabled:opacity-60"><Save class="h-4 w-4" />{{ form.processing ? 'Guardando…' : selectedTeeth.length > 1 ? `Guardar en ${selectedTeeth.length} piezas` : 'Guardar registro' }}</button>
          </div>
        </form>
      </aside>
    </section>

    <section class="grid gap-5 xl:grid-cols-[minmax(0,1fr)_360px]">
      <PeriodontalPanel :patient-id="patient.id" :selected-tooth="selectedTooth" :exam="periodontalExam" />
      <div class="space-y-5">
        <form class="border border-[#D8E0DE] bg-white p-4" @submit.prevent="submitRisk">
          <h2 class="text-sm font-bold">Riesgo de caries</h2>
          <p class="mt-1 text-xs text-[#64748B]">Evaluación global del paciente.</p>
          <select v-model="riskForm.caries_risk_level" class="mt-3 h-10 w-full border border-[#9AAEAA] px-3 text-sm">
            <option value="low">Bajo</option>
            <option value="moderate">Moderado</option>
            <option value="high">Alto</option>
            <option value="extreme">Extremo</option></select
          ><button type="submit" :disabled="riskForm.processing" class="mt-3 h-9 w-full bg-primary px-3 text-xs font-bold text-white">Actualizar riesgo</button>
        </form>
        <section class="border border-[#D8E0DE] bg-white">
          <header class="border-b border-[#D8E0DE] p-4">
            <h2 class="flex items-center gap-2 text-sm font-bold"><Images class="h-4 w-4 text-primary" />{{ selectedTooth ? `Imágenes de la pieza ${selectedTooth}` : 'Imágenes clínicas del paciente' }}</h2>
            <p class="mt-1 text-xs text-[#64748B]">Radiografías y fotografías vinculadas.</p>
          </header>
          <div v-if="selectedDentalFiles.length" class="divide-y divide-[#E4E7EC]">
            <a v-for="file in selectedDentalFiles" :key="file.id" :href="appUrl(`/patient-files/${file.id}/view`)" target="_blank" rel="noopener" class="flex items-center justify-between gap-3 p-3 text-xs hover:bg-[#F7FAF9]"
              ><span class="truncate font-semibold">{{ file.original_name }}</span
              ><span class="shrink-0 text-primary-container">Ver →</span></a
            >
          </div>
          <div v-else class="p-4 text-xs text-[#64748B]">No hay imágenes vinculadas a esta pieza.</div>
          <Link :href="appUrl(`/patients/${patient.id}`)" class="block border-t border-[#D8E0DE] p-3 text-center text-xs font-bold text-primary-container">Adjuntar desde la ficha 360</Link>
        </section>
      </div>
    </section>

    <section ref="historySection" class="scroll-mt-20 border border-[#D8E0DE] bg-white shadow-[0_4px_12px_rgba(15,23,42,0.04)]">
      <header class="flex flex-col gap-3 border-b border-[#D8E0DE] bg-[#F7FAF9] px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h2 class="flex items-center gap-2 text-sm font-bold"><History class="h-4 w-4 text-primary" />Trazabilidad del odontograma</h2>
          <p class="mt-0.5 text-xs text-[#64748B]">Diagnósticos y transiciones conservados en orden cronológico inverso.</p>
        </div>
        <div class="inline-flex w-fit flex-wrap border border-[#9AAEAA] bg-white p-0.5">
          <button v-if="activeHistorySurface" type="button" class="h-8 px-3 text-xs font-semibold" :class="historyScope === 'surface' ? 'bg-primary text-white' : 'text-[#52615E]'" @click="historyScope = 'surface'">
            {{ surfaceLabel(activeHistorySurface) }}</button
          ><button v-if="selectedTooth" type="button" class="h-8 px-3 text-xs font-semibold" :class="historyScope === 'selected' ? 'bg-primary text-white' : 'text-[#52615E]'" @click="historyScope = 'selected'">Pieza {{ selectedTooth }}</button><button type="button" class="h-8 px-3 text-xs font-semibold" :class="historyScope === 'all' ? 'bg-primary text-white' : 'text-[#52615E]'" @click="historyScope = 'all'">Todo el historial</button>
        </div>
      </header>
      <div v-if="savedEntryNotice" class="flex items-start gap-2 border-b border-[#ABEFC6] bg-[#ECFDF3] px-4 py-3 text-xs text-[#027A48]" role="status">
        <CheckCircle2 class="mt-0.5 h-4 w-4 shrink-0" /><span><strong>Registro guardado.</strong> Aquí puedes consultar {{ historyScope === 'surface' && activeHistorySurface ? `la superficie ${surfaceLabel(activeHistorySurface).toLowerCase()}` : `todo el historial de la pieza ${selectedTooth}` }}.</span>
      </div>
      <div v-if="visibleEntries.length" class="divide-y divide-[#E4E7EC]">
        <article v-for="entry in visibleEntries" :key="entry.id" class="grid gap-3 px-4 py-3 sm:grid-cols-[70px_minmax(160px,1fr)_minmax(170px,1.4fr)_auto] sm:items-center">
          <div>
            <span class="font-mono text-lg font-bold text-primary">{{ entry.tooth_number }}</span>
            <p class="text-[10px] text-[#98A2B3]">Pieza FDI</p>
          </div>
          <div>
            <p class="text-sm font-semibold">
              {{ conditionLabel(entry.condition) }}
            </p>
            <p class="mt-0.5 text-xs text-[#64748B]">
              {{ (entry.surfaces || [entry.surface]).map(surfaceLabel).join(' · ') }}
            </p>
            <p class="mt-1 text-[10px] font-bold uppercase text-primary-container">
              {{ entryTypes.find((type) => type.value === entry.entry_type)?.label || 'Hallazgo' }}
              ·
              {{ verificationStatuses.find((status) => status.value === entry.verification_status)?.label || 'Confirmado' }}
            </p>
          </div>
          <div>
            <p class="text-xs text-[#344054]">
              {{ entry.notes || 'Sin observaciones adicionales.' }}
            </p>
            <p v-if="entry.amendment_reason" class="mt-1 text-[10px] font-semibold text-[#B54708]">Corrección: {{ entry.amendment_reason }}</p>
            <p class="mt-1 flex items-center gap-1 text-[10px] text-[#98A2B3]">
              <Clock3 class="h-3 w-3" />{{ formatDate(entry.recorded_at) }}
              ·
              {{ entry.recorded_by?.name || 'Usuario del sistema' }}
            </p>
          </div>
          <span class="w-fit border px-2 py-1 text-[10px] font-bold" :class="lifecycleClass(entry.lifecycle_state)">{{ lifecycleLabel(entry.lifecycle_state) }}</span>
        </article>
      </div>
      <div v-else class="grid min-h-40 place-items-center p-6 text-center">
        <div>
          <FileClock class="mx-auto h-8 w-8 text-[#98A2B3]" />
          <p class="mt-2 text-sm font-semibold text-[#344054]">
            {{ historyScope === 'surface' && activeHistorySurface ? `Sin registros en ${surfaceLabel(activeHistorySurface).toLowerCase()}` : 'Sin registros para esta pieza' }}
          </p>
          <p class="mt-1 text-xs text-[#64748B]">
            {{ historyScope === 'surface' ? 'Documenta el primer hallazgo clínico de esta superficie.' : 'Selecciona una superficie y documenta el primer hallazgo clínico.' }}
          </p>
        </div>
      </div>
    </section>
    <footer class="flex flex-wrap items-center justify-between gap-2 pb-3 text-[11px] text-[#64748B]">
      <span class="inline-flex items-center gap-1.5"><Stethoscope class="h-3.5 w-3.5" />Notación FDI · {{ arches.label }} · {{ arches.count }} piezas</span><span class="inline-flex items-center gap-1.5"><CheckCircle2 class="h-3.5 w-3.5 text-[#027A48]" />{{ entries.length }} eventos clínicos trazables</span>
    </footer>
  </main>
</template>
