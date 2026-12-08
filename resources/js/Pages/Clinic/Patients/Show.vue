<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3'
import { appUrl } from '@/lib/url'
import { statusLabel } from '@/lib/status'
import { optimizeImageFile, optimizeImageFiles } from '@/lib/imageOptimizer'
import ClinicLayout from '@/Layouts/ClinicLayout.vue'
import OdontogramChart from '@/Components/Odontogram/OdontogramChart.vue'
import {
    Activity,
    AlertTriangle,
    Calendar,
    Camera,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    ClipboardList,
    CreditCard,
    DollarSign,
    Download,
    Eye,
    FileHeart,
    FileText,
    FolderOpen,
    HeartPulse,
    Image as ImageIcon,
    LoaderCircle,
    Mail,
    Pencil,
    Phone,
    Plus,
    ReceiptText,
    RotateCw,
    ShieldAlert,
    Stethoscope,
    Trash2,
    Upload,
    User,
    X,
    ZoomIn,
    ZoomOut,
} from 'lucide-vue-next'
import { computed, onMounted, onUnmounted, ref } from 'vue'

interface Professional { full_name: string }
interface Appointment { id: string; branch_id: string; start_time: string; end_time: string; status: string; reason: string | null; professional?: Professional; appointment_type?: { name: string } }
interface Encounter { id: string; encounter_date: string; status: string; chief_complaint: string | null; vital_signs: Record<string, string | number> | null; professional?: Professional; evolution?: { subjective: string | null; objective: string | null; assessment: string | null; plan: string | null; treatment_performed: string | null }; diagnoses: Array<{ id: string; code: string; description: string }>; amendments: Array<{ id: string }> }
interface TreatmentItem { id: string; tooth_number: number | null; phase: number; price: number; status: string; procedure?: { name: string } }
interface TreatmentPlan { id: string; title: string; status: string; total_estimated: number; progress_percentage: number; items: TreatmentItem[] }
interface Quote { id: string; quote_number: string; alternative_name: string; status: string; grand_total: number; expires_at: string | null }
interface Charge { id: string; charge_number: string; concept: string; total_amount: number; paid_amount: number; balance_due: number; status: string; due_date: string | null }
interface Payment { id: string; payment_number: string; total_amount: number; status: string; paid_at: string }
interface PatientFile {
    id: string
    category: string
    original_name: string
    mime_type: string
    size_bytes: number
    notes: string | null
    tooth_number: number | null
    metadata?: { width?: number; height?: number; original_size_bytes?: number; optimized?: boolean } | null
    created_at: string
    updated_at?: string
}
interface Consent { id: string; title: string; signed_by_name: string; signed_at: string }
interface OdontogramEntry { id: string; tooth_number: number; surface: string; condition: string; lifecycle_state: string }

interface PatientDetails {
    id: string
    record_number: string
    first_name: string
    last_name: string
    full_name: string
    identification_type: string | null
    identification_number: string | null
    birth_date: string | null
    birth_place: string | null
    age: number | null
    gender: string | null
    marital_status: string | null
    nationality: string | null
    occupation: string | null
    ethnicity: string | null
    education_level: string | null
    phone: string | null
    secondary_phone: string | null
    email: string | null
    address: string | null
    neighborhood: string | null
    city: string | null
    blood_type: string | null
    status: string
    chief_complaint: string | null
    notes: string | null
    emergency_contact_name: string | null
    emergency_contact_phone: string | null
    emergency_contact_relationship: string | null
    medical_history: { allergies: string[] | null; systemic_conditions: string[] | null; current_medications: string[] | null; is_pregnant: boolean; has_pacemaker: boolean; bleeding_disorders: boolean; medical_notes: string | null } | null
    files: PatientFile[]
    profile_photo: PatientFile | null
    appointments: Appointment[]
    clinical_encounters: Encounter[]
    treatment_plans: TreatmentPlan[]
    quotes: Quote[]
    charges: Charge[]
    payments: Payment[]
    consents: Consent[]
    odontograms: Array<{ id: string; type: string; entries: OdontogramEntry[] }>
}

const props = defineProps<{
    patient: PatientDetails
    summary: { balance_due: number; next_appointment: Appointment | null; active_treatment_plan: TreatmentPlan | null; latest_encounter: Encounter | null }
}>()

const page = usePage()
const clinicCurrency = computed(() => ((page.props.clinic as { currency?: string } | null)?.currency) || 'DOP')

const activeTab = ref<'summary' | 'history' | 'odontogram' | 'appointments' | 'treatments' | 'quotes' | 'payments' | 'files'>('summary')
const fileFilter = ref<'all' | 'photo' | 'radiography' | 'document'>('all')
const isDragging = ref(false)
const optimizingFiles = ref(false)
interface StagedFileItem {
    key: string
    file: File
    previewUrl: string | null
}
const selectedFiles = ref<StagedFileItem[]>([])
const fileInputRef = ref<HTMLInputElement | null>(null)

const editingFile = ref<PatientFile | null>(null)
const editingFilePreview = ref<string | null>(null)
const optimizingReplacement = ref(false)
const editFileForm = useForm({
    category: 'photo',
    tooth_number: null as number | null,
    notes: '',
    file: null as File | null,
})

const fileForm = useForm({
    files: [] as File[],
    category: 'photo',
    tooth_number: null as number | null,
    notes: '',
})
const profilePhotoForm = useForm({ file: null as File | null, category: 'profile_photo' })

const lightboxIndex = ref<number | null>(null)
const lightboxRotation = ref(0)
const lightboxZoom = ref(1)

const clinicalFiles = computed(() => props.patient.files.filter((f) => f.category !== 'profile_photo'))
const imageFiles = computed(() => clinicalFiles.value.filter((f) => f.mime_type.startsWith('image/')))
const filteredFiles = computed(() => {
    if (fileFilter.value === 'all') return clinicalFiles.value
    if (fileFilter.value === 'photo') return clinicalFiles.value.filter((f) => f.category === 'photo')
    if (fileFilter.value === 'radiography') return clinicalFiles.value.filter((f) => f.category === 'radiography')
    return clinicalFiles.value.filter((f) => !['photo', 'radiography'].includes(f.category))
})
const filteredImageFiles = computed(() => filteredFiles.value.filter((f) => f.mime_type.startsWith('image/')))
const filteredNonImageFiles = computed(() => filteredFiles.value.filter((f) => !f.mime_type.startsWith('image/')))
const currentLightboxFile = computed(() => (lightboxIndex.value !== null ? imageFiles.value[lightboxIndex.value] ?? null : null))

const tabs = computed(() => [
    { id: 'summary', label: 'Resumen', icon: Activity },
    { id: 'history', label: 'Historia clínica', icon: FileHeart },
    { id: 'odontogram', label: 'Odontograma', icon: Stethoscope },
    { id: 'appointments', label: 'Citas', icon: Calendar },
    { id: 'treatments', label: 'Tratamientos', icon: ClipboardList },
    { id: 'quotes', label: 'Presupuestos', icon: ReceiptText },
    { id: 'payments', label: 'Pagos', icon: CreditCard },
    { id: 'files', label: `Fotos y documentos (${clinicalFiles.value.length})`, icon: FolderOpen },
] as const)

const teeth = [18,17,16,15,14,13,12,11,21,22,23,24,25,26,27,28,48,47,46,45,44,43,42,41,31,32,33,34,35,36,37,38,55,54,53,52,51,61,62,63,64,65,85,84,83,82,81,71,72,73,74,75]
const latestOdontogram = computed(() => props.patient.odontograms[0] || null)
const odontogramMatrix = computed(() => {
    const m: Record<number, any> = {}
    if (!latestOdontogram.value) return m
    for (const tooth of teeth) {
        const entries = latestOdontogram.value.entries.filter((e) => e.tooth_number === tooth)
        if (!entries.length) continue
        m[tooth] = {
            tooth_number: tooth,
            conditions: entries.map((e) => ({ id: e.id, condition: e.condition, surface: e.surface, lifecycle_state: e.lifecycle_state, recorded_at: '', notes: null })),
            surfaces: {},
            latest_state: entries[entries.length - 1].lifecycle_state,
        }
    }
    return m
})

const medicalAlerts = computed(() => [
    ...(props.patient.medical_history?.allergies || []).map((value) => ({ title: `Alergia a ${value}`, detail: 'Precaución farmacológica registrada', critical: true })),
    ...(props.patient.medical_history?.systemic_conditions || []).map((value) => ({ title: value, detail: 'Condición sistémica activa', critical: false })),
    ...(props.patient.medical_history?.current_medications || []).map((value) => ({ title: `Medicamento actual: ${value}`, detail: 'Considerar interacciones y contraindicaciones', critical: false })),
    ...(props.patient.medical_history?.bleeding_disorders ? [{ title: 'Trastorno de coagulación', detail: 'Evaluar riesgo de sangrado antes del procedimiento', critical: true }] : []),
    ...(props.patient.medical_history?.has_pacemaker ? [{ title: 'Paciente con marcapasos', detail: 'Verificar compatibilidad del equipo clínico', critical: true }] : []),
    ...(props.patient.medical_history?.is_pregnant ? [{ title: 'Embarazo registrado', detail: 'Aplicar precauciones clínicas correspondientes', critical: false }] : []),
])
const latestVitals = computed(() => props.summary.latest_encounter?.vital_signs || null)

function formatMoney(value: number | string | null) {
    return new Intl.NumberFormat('es-DO', { style: 'currency', currency: clinicCurrency.value }).format(Number(value || 0))
}
function formatDate(value: string | null, includeTime = false) {
    if (!value) return '—'
    if (!includeTime && /^\d{4}-\d{2}-\d{2}/.test(value)) {
        const [year, month, day] = value.slice(0, 10).split('-').map(Number)
        return new Intl.DateTimeFormat('es-DO', { dateStyle: 'medium' }).format(new Date(year, month - 1, day))
    }
    return new Intl.DateTimeFormat('es-DO', includeTime ? { dateStyle: 'medium', timeStyle: 'short' } : { dateStyle: 'medium' }).format(new Date(value))
}
function formatBytes(bytes: number) {
    if (bytes >= 1024 * 1024) return `${(bytes / (1024 * 1024)).toFixed(2)} MB`
    return `${(bytes / 1024).toFixed(1)} KB`
}
function genderLabel(gender: string | null) {
    if (gender === 'male') return 'Masculino'
    if (gender === 'female') return 'Femenino'
    if (gender === 'other') return 'Otro'
    return '—'
}
function categoryLabel(category: string) {
    const map: Record<string, string> = {
        photo: 'Fotografía clínica',
        radiography: 'Radiografía',
        document: 'Documento',
        lab_result: 'Laboratorio',
        consent: 'Consentimiento',
    }
    return map[category] ?? category
}

function fileVersionParam(file: PatientFile) {
    return encodeURIComponent(file.updated_at || file.created_at || '')
}

function handleFilesSelected(fileList: FileList | null) {
    if (!fileList || !fileList.length) return
    const existingKeys = new Set(selectedFiles.value.map((item) => item.key))
    const next = [...selectedFiles.value]
    for (const file of Array.from(fileList)) {
        if (next.length >= 20) break
        const key = `${file.name}-${file.size}-${file.lastModified}`
        if (existingKeys.has(key)) continue
        existingKeys.add(key)
        next.push({
            key,
            file,
            previewUrl: file.type.startsWith('image/') ? URL.createObjectURL(file) : null,
        })
    }
    selectedFiles.value = next
    if (fileInputRef.value) fileInputRef.value.value = ''
}

function removeSelectedFile(key: string) {
    const idx = selectedFiles.value.findIndex((item) => item.key === key)
    if (idx === -1) return
    const [removed] = selectedFiles.value.splice(idx, 1)
    if (removed?.previewUrl) URL.revokeObjectURL(removed.previewUrl)
}

function clearSelectedFiles() {
    for (const item of selectedFiles.value) {
        if (item.previewUrl) URL.revokeObjectURL(item.previewUrl)
    }
    selectedFiles.value = []
    if (fileInputRef.value) fileInputRef.value.value = ''
}

function onDropFiles(event: DragEvent) {
    isDragging.value = false
    handleFilesSelected(event.dataTransfer?.files ?? null)
}

async function uploadFiles() {
    if (!selectedFiles.value.length || fileForm.processing || optimizingFiles.value) return
    optimizingFiles.value = true
    try {
        const optimized = await optimizeImageFiles(selectedFiles.value.map((item) => item.file), {
            maxDimension: 1920,
            quality: 0.82,
        })
        fileForm.files = optimized
        fileForm.post(appUrl(`/patients/${props.patient.id}/files`), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                clearSelectedFiles()
                fileForm.reset('files', 'notes', 'tooth_number')
            },
        })
    } finally {
        optimizingFiles.value = false
    }
}

function openEditFile(file: PatientFile) {
    editingFile.value = file
    editFileForm.category = file.category
    editFileForm.tooth_number = file.tooth_number
    editFileForm.notes = file.notes || ''
    editFileForm.file = null
    editFileForm.clearErrors()
    if (editingFilePreview.value) {
        URL.revokeObjectURL(editingFilePreview.value)
        editingFilePreview.value = null
    }
}

function closeEditFile() {
    editingFile.value = null
    editFileForm.reset()
    editFileForm.clearErrors()
    if (editingFilePreview.value) {
        URL.revokeObjectURL(editingFilePreview.value)
        editingFilePreview.value = null
    }
}

function handleReplacementFile(event: Event) {
    const input = event.target as HTMLInputElement
    const file = input.files?.[0] ?? null
    editFileForm.file = file
    if (editingFilePreview.value) {
        URL.revokeObjectURL(editingFilePreview.value)
        editingFilePreview.value = null
    }
    if (file && file.type.startsWith('image/')) {
        editingFilePreview.value = URL.createObjectURL(file)
    }
}

async function submitEditFile() {
    if (!editingFile.value || editFileForm.processing || optimizingReplacement.value) return
    optimizingReplacement.value = true
    try {
        if (editFileForm.file) {
            editFileForm.file = await optimizeImageFile(editFileForm.file, { maxDimension: 1920, quality: 0.82 })
        }
        editFileForm.post(appUrl(`/patient-files/${editingFile.value.id}`), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => closeEditFile(),
        })
    } finally {
        optimizingReplacement.value = false
    }
}

async function uploadProfilePhoto(event: Event) {
    const input = event.target as HTMLInputElement
    const file = input.files?.[0]
    if (!file) return

    const optimized = await optimizeImageFile(file, { maxDimension: 640, quality: 0.8 })
    profilePhotoForm.file = optimized
    profilePhotoForm.post(appUrl(`/patients/${props.patient.id}/files`), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => profilePhotoForm.reset(),
    })
    input.value = ''
}

function openLightboxById(fileId: string) {
    const idx = imageFiles.value.findIndex((f) => f.id === fileId)
    if (idx === -1) return
    lightboxIndex.value = idx
    lightboxRotation.value = 0
    lightboxZoom.value = 1
}

function closeLightbox() {
    lightboxIndex.value = null
    lightboxRotation.value = 0
    lightboxZoom.value = 1
}

function stepLightbox(delta: number) {
    if (lightboxIndex.value === null || !imageFiles.value.length) return
    lightboxIndex.value = (lightboxIndex.value + delta + imageFiles.value.length) % imageFiles.value.length
    lightboxRotation.value = 0
    lightboxZoom.value = 1
}

function deleteFile(file: PatientFile) {
    if (!window.confirm(`¿Eliminar "${file.original_name}" de la ficha del paciente?`)) return
    router.delete(appUrl(`/patient-files/${file.id}`), {
        preserveScroll: true,
        onSuccess: () => {
            if (currentLightboxFile.value?.id === file.id) closeLightbox()
        },
    })
}

function onKeydown(event: KeyboardEvent) {
    if (editingFile.value && event.key === 'Escape') {
        closeEditFile()
        return
    }
    if (lightboxIndex.value === null) return
    if (event.key === 'Escape') closeLightbox()
    else if (event.key === 'ArrowRight') stepLightbox(1)
    else if (event.key === 'ArrowLeft') stepLightbox(-1)
}

onMounted(() => window.addEventListener('keydown', onKeydown))
onUnmounted(() => {
    window.removeEventListener('keydown', onKeydown)
    clearSelectedFiles()
    if (editingFilePreview.value) URL.revokeObjectURL(editingFilePreview.value)
})
</script>

<template>
    <Head :title="`${patient.full_name} — Ficha 360`" />
    <ClinicLayout>
        <div class="-m-4 overflow-x-clip sm:-m-6 lg:-m-8">
            <section class="border-b border-[#BDC9C6] bg-[#FAF8FF] px-6 py-5 lg:px-8">
                <div class="flex flex-col gap-5 xl:flex-row xl:items-center xl:justify-between">
                    <div class="flex items-start gap-4">
                        <div class="w-20 shrink-0">
                            <div class="grid h-20 w-20 place-items-center overflow-hidden rounded-lg border border-[#B7C8C4] bg-[#2458C6] text-xl font-bold text-white">
                                <img v-if="patient.profile_photo" :src="appUrl(`/patient-files/${patient.profile_photo.id}/view`)" :alt="`Foto de ${patient.full_name}`" class="h-full w-full object-cover" />
                                <span v-else>{{ patient.first_name[0] }}{{ patient.last_name[0] }}</span>
                            </div>
                            <label class="mt-2 flex cursor-pointer items-center justify-center gap-1 text-[11px] font-bold text-primary-container hover:underline">
                                <Camera class="h-3.5 w-3.5" />{{ profilePhotoForm.processing ? 'Subiendo…' : patient.profile_photo ? 'Cambiar foto' : 'Agregar foto' }}
                                <input type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" :disabled="profilePhotoForm.processing" @change="uploadProfilePhoto" />
                            </label>
                            <p v-if="profilePhotoForm.errors.file" class="mt-1 text-center text-[10px] leading-3 text-[#B42318]">{{ profilePhotoForm.errors.file }}</p>
                        </div>
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <h1 class="text-2xl font-bold text-[#131B2E]">{{ patient.full_name }}</h1>
                                <span class="bg-primary-selected px-2 py-1 text-xs font-bold text-primary-container">● Activo</span>
                            </div>
                            <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-sm text-[#52615E]">
                                <span class="font-mono"># {{ patient.record_number }}</span>
                                <span v-if="patient.identification_number">• {{ patient.identification_type || 'ID' }}: {{ patient.identification_number }}</span>
                                <span>• {{ patient.age ? `${patient.age} años` : 'Edad no registrada' }}</span>
                                <span v-if="patient.phone" class="inline-flex items-center gap-1"><Phone class="h-3.5 w-3.5" /> {{ patient.phone }}</span>
                                <span v-if="patient.email" class="inline-flex items-center gap-1"><Mail class="h-3.5 w-3.5" /> {{ patient.email }}</span>
                            </div>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap">
                        <Link :href="`/appointments?create=1&patient_id=${patient.id}`" class="inline-flex h-10 items-center justify-center gap-2 bg-primary px-3.5 text-xs font-semibold text-white sm:text-sm"><Calendar class="h-4 w-4 shrink-0" /> Agendar cita</Link>
                        <Link :href="`/patients/${patient.id}/encounters/create`" class="inline-flex h-10 items-center justify-center gap-2 border border-[#9AAEAA] bg-white px-3.5 text-xs font-semibold text-primary sm:text-sm"><FileHeart class="h-4 w-4 shrink-0" /> Nueva evolución</Link>
                        <Link :href="`/patients/${patient.id}/quotes/create`" class="inline-flex h-10 items-center justify-center gap-2 border border-[#9AAEAA] bg-white px-3.5 text-xs font-semibold text-primary sm:text-sm"><FileText class="h-4 w-4 shrink-0" /> Presupuesto</Link>
                        <Link :href="`/patients/${patient.id}/billing`" class="inline-flex h-10 items-center justify-center gap-2 border border-[#9AAEAA] bg-white px-3.5 text-xs font-semibold text-primary sm:text-sm"><DollarSign class="h-4 w-4 shrink-0" /> Cobro</Link>
                        <Link :href="`/patients/${patient.id}/edit`" class="col-span-2 inline-flex h-10 items-center justify-center gap-2 border border-[#9AAEAA] bg-white px-3.5 text-xs font-semibold text-[#344054] sm:col-span-1 sm:text-sm" aria-label="Editar paciente"><Pencil class="h-4 w-4 shrink-0" /> Editar</Link>
                    </div>
                </div>
            </section>

            <nav class="flex overflow-x-auto border-b border-[#BDC9C6] bg-[#FAF8FF] px-4 lg:px-8">
                <button v-for="tab in tabs" :key="tab.id" class="flex shrink-0 items-center gap-2 border-b-2 px-4 py-3 text-xs font-bold transition" :class="activeTab === tab.id ? 'border-primary-container text-primary-container' : 'border-transparent text-[#52615E] hover:text-[#131B2E]'" @click="activeTab = tab.id"><component :is="tab.icon" class="h-4 w-4" /> {{ tab.label }}</button>
            </nav>

            <div class="space-y-5 bg-[#F8FAFC] p-6 lg:p-8">
                <template v-if="activeTab === 'summary'">
                    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                        <article class="border border-[#F5A3A0] bg-[#FFF9F8] p-4"><h2 class="flex items-center gap-2 text-lg font-semibold text-[#B42318]"><AlertTriangle class="h-5 w-5" /> Alertas clínicas</h2><div v-if="medicalAlerts.length" class="mt-4 space-y-2"><div v-for="alert in medicalAlerts" :key="alert.title" class="border p-3" :class="alert.critical ? 'border-[#F5A3A0] bg-white text-[#B42318]' : 'border-[#FEC84B] bg-[#FFFAEB] text-[#93370D]' "><p class="font-semibold">{{ alert.title }}</p><p class="mt-1 text-xs opacity-80">{{ alert.detail }}</p></div></div><p v-else class="mt-4 text-sm text-[#667085]">Sin alertas médicas activas.</p></article>
                        <article class="border border-[#BDC9C6] bg-[#FAF8FF] p-4"><h2 class="flex items-center justify-between text-lg font-semibold text-[#131B2E]"><span class="flex items-center gap-2"><Calendar class="h-5 w-5 text-primary-container" /> Próxima cita</span></h2><div v-if="summary.next_appointment" class="mt-4 border border-[#CDD5DF] bg-[#F0F2FF] p-4"><p class="font-mono text-lg font-bold text-[#131B2E]">{{ formatDate(summary.next_appointment.start_time, true) }}</p><p class="mt-2 text-sm text-[#344054]">{{ summary.next_appointment.professional?.full_name || 'Profesional por asignar' }}</p><p class="mt-1 text-sm text-[#52615E]">{{ summary.next_appointment.appointment_type?.name || summary.next_appointment.reason || 'Consulta clínica' }}</p></div><p v-else class="mt-4 text-sm text-[#667085]">No hay citas futuras programadas.</p></article>
                        <article class="border border-[#BDC9C6] bg-[#FAF8FF] p-4"><h2 class="flex items-center gap-2 text-lg font-semibold text-[#131B2E]"><HeartPulse class="h-5 w-5 text-[#B42318]" /> Últimos signos vitales</h2><dl v-if="latestVitals" class="mt-4 grid grid-cols-2 gap-2"><div v-for="vital in [{ label: 'Presión', value: latestVitals.blood_pressure, unit: 'mmHg' }, { label: 'Pulso', value: latestVitals.heart_rate, unit: 'lpm' }, { label: 'Temp.', value: latestVitals.temperature, unit: '°C' }, { label: 'SpO₂', value: latestVitals.oxygen_saturation, unit: '%' }]" :key="vital.label" class="border border-[#D8E0DE] bg-white p-2"><dt class="text-[10px] font-bold uppercase text-[#667085]">{{ vital.label }}</dt><dd class="mt-1 font-mono font-bold text-[#131B2E]">{{ vital.value || '—' }} <small v-if="vital.value" class="text-[9px] font-normal">{{ vital.unit }}</small></dd></div></dl><p v-else class="mt-4 text-sm text-[#667085]">Se registrarán en la próxima evolución clínica.</p><Link v-if="summary.latest_encounter" :href="`/encounters/${summary.latest_encounter.id}`" class="mt-3 block text-right text-xs font-bold text-primary-container">Ver evolución →</Link></article>
                        <article class="border border-[#BDC9C6] bg-[#FAF8FF] p-4"><h2 class="flex items-center gap-2 text-lg font-semibold text-[#131B2E]"><CreditCard class="h-5 w-5 text-[#455A73]" /> Saldo pendiente</h2><div class="py-6 text-center"><p class="text-xs font-semibold text-[#667085]">Total a pagar</p><p class="mt-2 font-mono text-3xl font-bold text-[#131B2E]">{{ formatMoney(summary.balance_due) }}</p></div><Link :href="`/patients/${patient.id}/billing`" class="flex h-10 items-center justify-center gap-2 border border-primary-container text-sm font-semibold text-primary-container"><DollarSign class="h-4 w-4" /> Registrar pago</Link></article>
                    </div>

                    <div class="grid gap-4 xl:grid-cols-[2fr_1fr]">
                        <article class="border border-[#BDC9C6] bg-white p-5">
                            <div class="flex items-center justify-between border-b border-[#E4E7EC] pb-3">
                                <h2 class="flex items-center gap-2 text-lg font-semibold text-[#131B2E]"><User class="h-5 w-5 text-primary-container" /> Datos generales y admisión</h2>
                                <Link :href="`/patients/${patient.id}/edit`" class="text-xs font-bold text-primary-container hover:underline">Editar datos →</Link>
                            </div>
                            <dl class="mt-4 grid grid-cols-1 gap-x-6 gap-y-3 text-sm sm:grid-cols-2 lg:grid-cols-3">
                                <div><dt class="text-[11px] font-bold uppercase text-[#667085]">Documento</dt><dd class="mt-0.5 text-[#131B2E]">{{ patient.identification_number ? `${patient.identification_type || 'ID'} ${patient.identification_number}` : '—' }}</dd></div>
                                <div><dt class="text-[11px] font-bold uppercase text-[#667085]">Sexo / Estado civil</dt><dd class="mt-0.5 text-[#131B2E]">{{ genderLabel(patient.gender) }}<span v-if="patient.marital_status"> · {{ patient.marital_status }}</span></dd></div>
                                <div><dt class="text-[11px] font-bold uppercase text-[#667085]">Fecha de nacimiento</dt><dd class="mt-0.5 text-[#131B2E]">{{ formatDate(patient.birth_date) }}<span v-if="patient.age"> ({{ patient.age }} años)</span></dd></div>
                                <div><dt class="text-[11px] font-bold uppercase text-[#667085]">Lugar de nacimiento</dt><dd class="mt-0.5 text-[#131B2E]">{{ patient.birth_place || '—' }}</dd></div>
                                <div><dt class="text-[11px] font-bold uppercase text-[#667085]">Nacionalidad</dt><dd class="mt-0.5 text-[#131B2E]">{{ patient.nationality || '—' }}</dd></div>
                                <div><dt class="text-[11px] font-bold uppercase text-[#667085]">Ocupación</dt><dd class="mt-0.5 text-[#131B2E]">{{ patient.occupation || '—' }}</dd></div>
                                <div><dt class="text-[11px] font-bold uppercase text-[#667085]">Nivel educacional</dt><dd class="mt-0.5 text-[#131B2E]">{{ patient.education_level || '—' }}</dd></div>
                                <div><dt class="text-[11px] font-bold uppercase text-[#667085]">Etnia</dt><dd class="mt-0.5 text-[#131B2E]">{{ patient.ethnicity || '—' }}</dd></div>
                                <div><dt class="text-[11px] font-bold uppercase text-[#667085]">Celular / Teléfono</dt><dd class="mt-0.5 text-[#131B2E]">{{ patient.phone || '—' }}<span v-if="patient.secondary_phone"> · {{ patient.secondary_phone }}</span></dd></div>
                                <div class="sm:col-span-2"><dt class="text-[11px] font-bold uppercase text-[#667085]">Dirección / Barrio / Ciudad</dt><dd class="mt-0.5 text-[#131B2E]">{{ [patient.address, patient.neighborhood, patient.city].filter(Boolean).join(', ') || '—' }}</dd></div>
                                <div><dt class="text-[11px] font-bold uppercase text-[#667085]">Contacto de emergencia</dt><dd class="mt-0.5 text-[#131B2E]">{{ [patient.emergency_contact_name, patient.emergency_contact_phone, patient.emergency_contact_relationship ? `(${patient.emergency_contact_relationship})` : null].filter(Boolean).join(' · ') || '—' }}</dd></div>
                                <div v-if="patient.chief_complaint" class="sm:col-span-2 lg:col-span-3 border-t border-[#E4E7EC] pt-3"><dt class="text-[11px] font-bold uppercase text-primary-container">Motivo de consulta inicial</dt><dd class="mt-1 text-sm font-medium text-[#131B2E]">{{ patient.chief_complaint }}</dd></div>
                            </dl>
                        </article>

                        <article class="border border-[#BDC9C6] bg-white p-5">
                            <div class="flex items-center justify-between border-b border-[#E4E7EC] pb-3">
                                <h2 class="flex items-center gap-2 text-lg font-semibold text-[#131B2E]"><ImageIcon class="h-5 w-5 text-primary-container" /> Galería clínica</h2>
                                <button type="button" class="text-xs font-bold text-primary-container hover:underline" @click="activeTab = 'files'">Ver todo ({{ imageFiles.length }}) →</button>
                            </div>
                            <div v-if="imageFiles.length" class="mt-4 grid grid-cols-2 gap-2">
                                <button v-for="img in imageFiles.slice(0, 4)" :key="img.id" type="button" class="group relative aspect-square overflow-hidden border border-[#D8E0DE] bg-[#F1F5F9]" @click="openLightboxById(img.id)">
                                    <img :src="appUrl(`/patient-files/${img.id}/thumbnail?v=${fileVersionParam(img)}`)" :alt="img.original_name" loading="lazy" class="h-full w-full object-cover transition group-hover:scale-105" />
                                    <span class="absolute inset-x-0 bottom-0 truncate bg-black/55 px-2 py-1 text-[10px] font-medium text-white">{{ img.notes || categoryLabel(img.category) }}</span>
                                </button>
                            </div>
                            <div v-else class="mt-4 text-center py-6">
                                <p class="text-sm text-[#667085]">Sin fotografías clínicas cargadas.</p>
                                <button type="button" class="mt-3 inline-flex h-9 items-center gap-2 border border-primary-container px-3 text-xs font-semibold text-primary-container" @click="activeTab = 'files'"><Upload class="h-3.5 w-3.5" /> Subir fotos</button>
                            </div>
                        </article>
                    </div>

                    <div class="grid gap-4 xl:grid-cols-[2fr_1fr]">
                        <article class="border border-[#BDC9C6] bg-[#FAF8FF] p-4"><div class="flex items-center justify-between"><h2 class="flex items-center gap-2 text-lg font-semibold text-[#131B2E]"><CheckCircle2 class="h-5 w-5 text-primary-container" /> Plan de tratamiento activo</h2><span v-if="summary.active_treatment_plan" class="bg-[#E5E9FF] px-2 py-1 text-xs font-semibold">{{ Math.round(summary.active_treatment_plan.progress_percentage) }}%</span></div><template v-if="summary.active_treatment_plan"><div class="mt-4 flex items-center justify-between gap-3"><p class="text-sm text-[#52615E]">{{ summary.active_treatment_plan.title }}</p><Link :href="`/treatment-plans/${summary.active_treatment_plan.id}`" class="shrink-0 text-xs font-bold text-primary-container">Abrir plan →</Link></div><div class="mt-2 h-2 overflow-hidden rounded-full bg-[#E5E9FF]"><div class="h-full bg-primary-container" :style="{ width: `${summary.active_treatment_plan.progress_percentage}%` }"></div></div><div class="mt-4 overflow-hidden border border-[#BDC9C6]"><div v-for="item in summary.active_treatment_plan.items.slice(0, 4)" :key="item.id" class="grid grid-cols-[1fr_100px_110px] border-b border-[#D8E0DE] px-3 py-2 text-sm last:border-0"><span>{{ item.procedure?.name || 'Procedimiento clínico' }}</span><span class="text-center font-mono">{{ item.tooth_number || '—' }}</span><span class="text-right font-semibold text-primary-container">{{ statusLabel(item.status) }}</span></div></div></template><p v-else class="mt-4 text-sm text-[#667085]">Sin plan activo. Crea un presupuesto para iniciar el tratamiento.</p></article>
                        <article class="border border-[#BDC9C6] bg-[#FAF8FF] p-4"><h2 class="flex items-center gap-2 text-lg font-semibold text-[#131B2E]"><FileHeart class="h-5 w-5 text-[#455A73]" /> Última evolución</h2><div v-if="summary.latest_encounter" class="mt-4 border-l-4 border-[#A7B6C8] bg-white p-3"><p class="text-xs font-bold text-[#52615E]">{{ formatDate(summary.latest_encounter.encounter_date) }}</p><p class="mt-2 line-clamp-5 text-sm leading-5 text-[#263633]">{{ summary.latest_encounter.evolution?.treatment_performed || summary.latest_encounter.evolution?.assessment || summary.latest_encounter.chief_complaint || 'Evolución clínica registrada.' }}</p><p class="mt-3 text-xs font-semibold text-[#52615E]">{{ summary.latest_encounter.professional?.full_name }}</p></div><p v-else class="mt-4 text-sm text-[#667085]">Aún no hay evoluciones clínicas.</p><Link v-if="summary.latest_encounter" :href="`/encounters/${summary.latest_encounter.id}`" class="mt-3 block text-right text-xs font-bold text-primary-container">Abrir evolución completa →</Link></article>
                    </div>
                </template>

                <section v-else-if="activeTab === 'history'" class="space-y-4"><div class="flex items-center justify-between"><div><h2 class="text-xl font-bold text-[#131B2E]">Historia clínica y evoluciones</h2><p class="text-sm text-[#667085]">Registro cronológico SOAP e inmutable.</p></div><Link :href="`/patients/${patient.id}/encounters/create`" class="inline-flex h-10 items-center gap-2 bg-primary px-4 text-sm font-semibold text-white"><Plus class="h-4 w-4" /> Nueva evolución</Link></div><Link v-for="encounter in patient.clinical_encounters" :key="encounter.id" :href="`/encounters/${encounter.id}`" class="block border border-[#BDC9C6] bg-white p-5 transition hover:border-primary-container"><div class="flex flex-wrap items-start justify-between gap-2"><div><p class="font-mono text-xs font-bold text-primary-container">{{ formatDate(encounter.encounter_date, true) }}</p><h3 class="mt-1 font-semibold text-[#131B2E]">{{ encounter.chief_complaint || 'Atención odontológica' }}</h3><p class="text-xs text-[#667085]">{{ encounter.professional?.full_name }}</p></div><span class="bg-primary-selected px-2 py-1 text-xs font-semibold text-primary-container">{{ statusLabel(encounter.status) }}</span></div><div class="mt-4 grid gap-3 md:grid-cols-2"><div v-for="field in [{ label: 'S', value: encounter.evolution?.subjective }, { label: 'O', value: encounter.evolution?.objective }, { label: 'A', value: encounter.evolution?.assessment }, { label: 'P', value: encounter.evolution?.plan }]" :key="field.label" class="border-l-2 border-[#9AAEAA] pl-3"><p class="text-xs font-bold text-primary-container">{{ field.label }}</p><p class="mt-1 text-sm text-[#455653]">{{ field.value || 'Sin registro' }}</p></div></div></Link><p v-if="!patient.clinical_encounters.length" class="border border-[#BDC9C6] bg-white p-10 text-center text-[#667085]">No hay evoluciones registradas.</p></section>

                <section v-else-if="activeTab === 'odontogram'" class="space-y-4"><div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"><div><h2 class="text-xl font-bold text-[#131B2E]">Odontograma FDI</h2><p class="text-sm text-[#667085]">Estado vigente de las 32 piezas permanentes.</p></div><Link :href="appUrl(`/patients/${patient.id}/odontogram`)" class="inline-flex h-10 items-center justify-center bg-primary px-4 text-sm font-semibold text-white">Abrir odontograma interactivo</Link></div><div class="overflow-x-auto border border-[#BDC9C6] bg-white p-4 sm:p-6"><OdontogramChart :matrix="odontogramMatrix" dentition="permanent" /></div></section>

                <section v-else-if="activeTab === 'appointments'" class="space-y-4"><div class="flex items-end justify-between gap-3"><div><h2 class="text-xl font-bold text-[#131B2E]">Citas</h2><p class="text-sm text-[#667085]">Historial y próximos compromisos.</p></div><Link :href="`/appointments?create=1&patient_id=${patient.id}`" class="bg-primary px-4 py-2 text-sm font-semibold text-white">Nueva cita</Link></div><div class="overflow-hidden border border-[#BDC9C6] bg-white"><Link v-for="appointment in patient.appointments" :key="appointment.id" :href="`/appointments?date=${appointment.start_time.slice(0, 10)}&view=day&branch_id=${appointment.branch_id}&appointment_id=${appointment.id}`" class="grid gap-3 border-b border-[#D8E0DE] p-4 transition hover:bg-[#F7FAF9] md:grid-cols-[180px_1fr_180px_120px]"><span class="font-mono text-sm font-semibold">{{ formatDate(appointment.start_time, true) }}</span><div><p class="font-semibold text-[#131B2E]">{{ appointment.appointment_type?.name || appointment.reason || 'Consulta' }}</p><p class="text-xs text-[#667085]">{{ appointment.professional?.full_name }}</p></div><span class="text-sm text-[#52615E]">{{ appointment.reason }}</span><span class="text-xs font-bold text-primary-container">{{ statusLabel(appointment.status) }}</span></Link></div></section>

                <section v-else-if="activeTab === 'treatments'" class="space-y-4"><h2 class="text-xl font-bold text-[#131B2E]">Planes de tratamiento</h2><Link v-for="plan in patient.treatment_plans" :key="plan.id" :href="`/treatment-plans/${plan.id}`" class="block border border-[#BDC9C6] bg-white p-5 transition hover:border-primary-container"><div class="flex justify-between"><div><h3 class="font-bold text-[#131B2E]">{{ plan.title }}</h3><p class="text-xs text-[#667085]">{{ statusLabel(plan.status) }} · {{ plan.items.length }} procedimientos</p></div><p class="font-mono font-bold">{{ formatMoney(plan.total_estimated) }}</p></div><div class="mt-4 h-2 rounded-full bg-[#E5E9FF]"><div class="h-full rounded-full bg-primary-container" :style="{ width: `${plan.progress_percentage}%` }"></div></div></Link></section>

                <section v-else-if="activeTab === 'quotes'" class="space-y-4"><div class="flex justify-between"><h2 class="text-xl font-bold text-[#131B2E]">Presupuestos</h2><Link :href="`/patients/${patient.id}/quotes/create`" class="bg-primary px-4 py-2 text-sm font-semibold text-white">Nuevo presupuesto</Link></div><div class="overflow-hidden border border-[#BDC9C6] bg-white"><Link v-for="quote in patient.quotes" :key="quote.id" :href="`/quotes/${quote.id}`" class="grid gap-3 border-b border-[#D8E0DE] p-4 md:grid-cols-[140px_1fr_140px_120px]"><span class="font-mono font-bold text-primary-container">{{ quote.quote_number }}</span><span>{{ quote.alternative_name }}</span><span class="font-mono text-right">{{ formatMoney(quote.grand_total) }}</span><span class="text-right text-xs font-bold">{{ statusLabel(quote.status) }}</span></Link></div></section>

                <section v-else-if="activeTab === 'payments'" class="grid gap-5 xl:grid-cols-2"><div><div class="mb-3 flex items-center justify-between"><h2 class="text-xl font-bold text-[#131B2E]">Cargos</h2><Link :href="`/patients/${patient.id}/billing`" class="text-sm font-bold text-primary-container">Abrir facturación →</Link></div><div class="border border-[#BDC9C6] bg-white"><Link v-for="charge in patient.charges" :key="charge.id" :href="`/charges/${charge.id}`" class="block border-b border-[#D8E0DE] p-4 transition hover:bg-primary-subtle"><div class="flex justify-between"><p class="font-semibold">{{ charge.concept }}</p><p class="font-mono font-bold text-[#B42318]">{{ formatMoney(charge.balance_due) }}</p></div><p class="mt-1 text-xs text-[#667085]">{{ charge.charge_number }} · {{ statusLabel(charge.status) }}</p><p class="mt-1 text-xs font-bold text-primary-container">Ver detalle →</p></Link></div></div><div><h2 class="mb-3 text-xl font-bold text-[#131B2E]">Pagos recibidos</h2><div class="border border-[#BDC9C6] bg-white"><Link v-for="payment in patient.payments" :key="payment.id" :href="`/payments/${payment.id}`" class="flex justify-between border-b border-[#D8E0DE] p-4 transition hover:bg-primary-subtle"><div><p class="font-mono font-semibold text-primary-container">{{ payment.payment_number }}</p><p class="text-xs text-[#667085]">{{ formatDate(payment.paid_at, true) }}</p><p class="mt-1 text-xs font-bold text-primary-container">Ver recibo →</p></div><p class="font-mono font-bold">{{ formatMoney(payment.total_amount) }}</p></Link></div></div></section>

                <section v-else-if="activeTab === 'files'" class="space-y-5">
                    <div class="flex flex-wrap items-end justify-between gap-3">
                        <div>
                            <h2 class="text-xl font-bold text-[#131B2E]">Fotos clínicas, radiografías y documentos</h2>
                            <p class="text-sm text-[#667085]">Subida múltiple con compresión automática a WebP, miniaturas rápidas y almacenamiento privado aislado.</p>
                        </div>
                        <Link :href="`/patients/${patient.id}/consents`" class="inline-flex h-10 items-center gap-2 border border-primary-container px-4 text-sm font-semibold text-primary-container"><ShieldAlert class="h-4 w-4" /> Gestionar consentimientos</Link>
                    </div>

                    <form class="space-y-3 border border-[#BDC9C6] bg-white p-4" @submit.prevent="uploadFiles">
                        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            <label class="flex flex-col gap-1 text-xs font-semibold text-[#455653]">
                                Categoría
                                <select v-model="fileForm.category" class="h-10 border border-[#BDC9C6] px-3 text-sm font-normal text-[#131B2E]">
                                    <option value="photo">Fotografía clínica</option>
                                    <option value="radiography">Radiografía</option>
                                    <option value="document">Documento</option>
                                    <option value="lab_result">Laboratorio</option>
                                    <option value="consent">Consentimiento</option>
                                </select>
                            </label>
                            <label class="flex flex-col gap-1 text-xs font-semibold text-[#455653]">
                                Pieza dental (opcional)
                                <select v-model="fileForm.tooth_number" class="h-10 border border-[#BDC9C6] px-3 text-sm font-normal text-[#131B2E]">
                                    <option :value="null">Sin pieza específica</option>
                                    <option v-for="tooth in teeth" :key="tooth" :value="tooth">Pieza {{ tooth }}</option>
                                </select>
                            </label>
                            <label class="flex flex-col gap-1 text-xs font-semibold text-[#455653] sm:col-span-2 lg:col-span-1">
                                Nota / descripción (opcional)
                                <input v-model="fileForm.notes" type="text" placeholder="Ej. Foto intraoral frontal, evolución..." class="h-10 border border-[#BDC9C6] px-3 text-sm font-normal text-[#131B2E]" />
                            </label>
                        </div>

                        <div
                            class="flex flex-col items-center justify-center gap-2 border-2 border-dashed p-5 text-center transition"
                            :class="isDragging ? 'border-primary-container bg-primary-subtle' : 'border-[#BDC9C6] bg-[#F8FAFC]'"
                            @dragover.prevent="isDragging = true"
                            @dragleave.prevent="isDragging = false"
                            @drop.prevent="onDropFiles"
                        >
                            <Upload class="h-6 w-6 text-primary-container" />
                            <p class="text-sm font-semibold text-[#131B2E]">Arrastra hasta 20 fotos o documentos aquí, o selecciónalos</p>
                            <p class="text-xs text-[#667085]">Las imágenes JPG/PNG se optimizan automáticamente a WebP (máx. 1920px) antes de subir.</p>
                            <input
                                ref="fileInputRef"
                                type="file"
                                multiple
                                accept="image/jpeg,image/png,image/webp,application/pdf,.dcm"
                                class="mt-1 text-xs text-[#344054] file:mr-3 file:border-0 file:bg-primary file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-white"
                                @change="handleFilesSelected(($event.target as HTMLInputElement).files)"
                            />
                        </div>

                        <div v-if="selectedFiles.length" class="space-y-3 border-t border-[#E4E7EC] pt-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p class="text-xs font-semibold text-[#344054]">{{ selectedFiles.length }} archivo{{ selectedFiles.length > 1 ? 's' : '' }} listo{{ selectedFiles.length > 1 ? 's' : '' }} para subir (puedes quitar cualquiera antes de enviar):</p>
                                <button type="button" class="text-xs font-semibold text-[#B42318] hover:underline" @click="clearSelectedFiles">Quitar todos</button>
                            </div>
                            <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5">
                                <div v-for="item in selectedFiles" :key="item.key" class="relative overflow-hidden border border-[#D8E0DE] bg-[#F8FAFC]">
                                    <button type="button" class="absolute right-1.5 top-1.5 z-10 grid h-7 w-7 place-items-center rounded-full bg-black/75 text-white hover:bg-[#B42318]" :aria-label="`Quitar ${item.file.name}`" @click="removeSelectedFile(item.key)">
                                        <X class="h-3.5 w-3.5" />
                                    </button>
                                    <div class="aspect-[4/3] w-full bg-[#0F172A]/10">
                                        <img v-if="item.previewUrl" :src="item.previewUrl" :alt="item.file.name" class="h-full w-full object-cover" />
                                        <div v-else class="grid h-full w-full place-items-center text-[#52615E]"><FileText class="h-7 w-7" /></div>
                                    </div>
                                    <div class="p-2">
                                        <p class="truncate text-[11px] font-semibold text-[#131B2E]" :title="item.file.name">{{ item.file.name }}</p>
                                        <p class="text-[10px] text-[#667085]">{{ formatBytes(item.file.size) }}</p>
                                    </div>
                                </div>
                            </div>
                            <div class="flex justify-end">
                                <button type="submit" :disabled="fileForm.processing || optimizingFiles" class="inline-flex h-10 shrink-0 items-center gap-2 bg-primary px-5 text-sm font-semibold text-white disabled:opacity-50">
                                    <LoaderCircle v-if="fileForm.processing || optimizingFiles" class="h-4 w-4 animate-spin" />
                                    <Upload v-else class="h-4 w-4" />
                                    {{ optimizingFiles ? 'Optimizando WebP…' : fileForm.processing ? 'Subiendo…' : `Subir ${selectedFiles.length} archivo${selectedFiles.length > 1 ? 's' : ''}` }}
                                </button>
                            </div>
                        </div>
                        <template v-for="(error, field) in fileForm.errors" :key="field">
                            <p v-if="['file', 'files'].includes(field) || field.startsWith('files.')" class="text-xs font-semibold text-[#B42318]">{{ error }}</p>
                        </template>
                    </form>

                    <div class="flex flex-wrap gap-2">
                        <button v-for="filter in [{ id: 'all', label: `Todos (${clinicalFiles.length})` }, { id: 'photo', label: `Fotografías (${clinicalFiles.filter((f) => f.category === 'photo').length})` }, { id: 'radiography', label: `Radiografías (${clinicalFiles.filter((f) => f.category === 'radiography').length})` }, { id: 'document', label: `Documentos (${clinicalFiles.filter((f) => !['photo', 'radiography'].includes(f.category)).length})` }]" :key="filter.id" type="button" class="border px-3 py-1.5 text-xs font-semibold transition" :class="fileFilter === filter.id ? 'border-primary-container bg-primary-selected text-primary-container' : 'border-[#BDC9C6] bg-white text-[#52615E] hover:border-primary-container'" @click="fileFilter = filter.id as any">
                            {{ filter.label }}
                        </button>
                    </div>

                    <div v-if="filteredImageFiles.length" class="space-y-2">
                        <h3 class="text-sm font-bold uppercase tracking-wide text-[#52615E]">Galería de imágenes ({{ filteredImageFiles.length }})</h3>
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                            <article v-for="file in filteredImageFiles" :key="file.id" class="group overflow-hidden border border-[#BDC9C6] bg-white">
                                <button type="button" class="relative block aspect-[4/3] w-full overflow-hidden bg-[#0F172A]" @click="openLightboxById(file.id)">
                                    <img :src="appUrl(`/patient-files/${file.id}/thumbnail?v=${fileVersionParam(file)}`)" :alt="file.original_name" loading="lazy" class="h-full w-full object-cover transition duration-200 group-hover:scale-105" />
                                    <span class="absolute left-2 top-2 bg-black/65 px-2 py-0.5 text-[10px] font-bold uppercase text-white">{{ categoryLabel(file.category) }}</span>
                                    <span v-if="file.tooth_number" class="absolute right-2 top-2 bg-primary px-2 py-0.5 font-mono text-[10px] font-bold text-white">P{{ file.tooth_number }}</span>
                                </button>
                                <div class="p-3">
                                    <p class="truncate text-xs font-semibold text-[#131B2E]" :title="file.original_name">{{ file.notes || file.original_name }}</p>
                                    <p class="mt-0.5 text-[11px] text-[#667085]">
                                        {{ formatBytes(file.size_bytes) }}
                                        <span v-if="file.metadata?.width && file.metadata?.height"> · {{ file.metadata.width }}×{{ file.metadata.height }}</span>
                                        <span v-if="file.metadata?.optimized" class="font-semibold text-primary-container"> · WebP</span>
                                    </p>
                                    <div class="mt-2.5 flex items-center justify-between border-t border-[#E4E7EC] pt-2">
                                        <span class="text-[10px] text-[#667085]">{{ formatDate(file.created_at) }}</span>
                                        <div class="flex gap-1.5">
                                            <button type="button" class="grid h-9 w-9 place-items-center border border-[#9AAEAA] text-primary-container hover:bg-primary-subtle" aria-label="Ver foto" @click="openLightboxById(file.id)"><Eye class="h-4 w-4" /></button>
                                            <button type="button" class="grid h-9 w-9 place-items-center border border-[#9AAEAA] text-[#344054] hover:bg-[#F1F5F9]" aria-label="Editar o reemplazar foto" @click="openEditFile(file)"><Pencil class="h-4 w-4" /></button>
                                            <a :href="appUrl(`/patient-files/${file.id}/download`)" class="grid h-9 w-9 place-items-center border border-[#9AAEAA] text-primary-container hover:bg-primary-subtle" aria-label="Descargar"><Download class="h-4 w-4" /></a>
                                            <button type="button" class="grid h-9 w-9 place-items-center border border-[#F5A3A0] text-[#B42318] hover:bg-[#FFF1F0]" aria-label="Eliminar" @click="deleteFile(file)"><Trash2 class="h-4 w-4" /></button>
                                        </div>
                                    </div>
                                </div>
                            </article>
                        </div>
                    </div>

                    <div v-if="filteredNonImageFiles.length || patient.consents.length" class="space-y-2">
                        <h3 class="text-sm font-bold uppercase tracking-wide text-[#52615E]">Documentos y consentimientos</h3>
                        <div class="grid gap-3 md:grid-cols-2">
                            <article v-for="file in filteredNonImageFiles" :key="file.id" class="flex items-center gap-3 border border-[#BDC9C6] bg-white p-4">
                                <FileText class="h-7 w-7 shrink-0 text-primary-container" />
                                <div class="min-w-0 flex-1">
                                    <p class="truncate font-semibold text-[#131B2E]">{{ file.original_name }}</p>
                                    <p class="text-xs text-[#667085]">{{ categoryLabel(file.category) }} · {{ formatBytes(file.size_bytes) }}<span v-if="file.tooth_number"> · Pieza {{ file.tooth_number }}</span></p>
                                    <p v-if="file.notes" class="mt-1 line-clamp-2 text-xs text-[#52615E]">{{ file.notes }}</p>
                                </div>
                                <div class="flex shrink-0 gap-1">
                                    <a v-if="file.mime_type === 'application/pdf'" :href="appUrl(`/patient-files/${file.id}/view`)" target="_blank" rel="noopener" class="grid h-9 w-9 place-items-center border border-[#9AAEAA] text-primary-container" aria-label="Ver archivo"><Eye class="h-4 w-4" /></a>
                                    <button type="button" class="grid h-9 w-9 place-items-center border border-[#9AAEAA] text-[#344054]" aria-label="Editar o reemplazar archivo" @click="openEditFile(file)"><Pencil class="h-4 w-4" /></button>
                                    <a :href="appUrl(`/patient-files/${file.id}/download`)" class="grid h-9 w-9 place-items-center border border-[#9AAEAA] text-primary-container" aria-label="Descargar archivo"><Download class="h-4 w-4" /></a>
                                    <button type="button" class="grid h-9 w-9 place-items-center border border-[#F5A3A0] text-[#B42318]" aria-label="Eliminar archivo" @click="deleteFile(file)"><Trash2 class="h-4 w-4" /></button>
                                </div>
                            </article>
                            <Link v-for="consent in patient.consents" :key="consent.id" :href="`/patients/${patient.id}/consents?consent_id=${consent.id}`" class="flex items-center gap-3 border border-primary-border bg-primary-subtle p-4 transition hover:border-primary-container"><ShieldAlert class="h-7 w-7 shrink-0 text-primary-container" /><div><p class="font-semibold">{{ consent.title }}</p><p class="text-xs text-[#52615E]">Firmado por {{ consent.signed_by_name }} · {{ formatDate(consent.signed_at) }}</p><p class="mt-1 text-xs font-bold text-primary-container">Abrir documento sellado →</p></div></Link>
                        </div>
                    </div>

                    <p v-if="!filteredFiles.length && !patient.consents.length" class="border border-[#BDC9C6] bg-white p-10 text-center text-sm text-[#667085]">No hay archivos en esta categoría todavía.</p>
                </section>
            </div>
        </div>

        <!-- Clinical Photo Lightbox Modal -->
        <div v-if="currentLightboxFile" role="dialog" aria-modal="true" aria-label="Visor de imagen clínica" class="fixed inset-0 z-50 flex flex-col bg-black/90 text-white" @click.self="closeLightbox">
            <header class="flex flex-wrap items-center justify-between gap-3 border-b border-white/15 px-4 py-3">
                <div class="min-w-0">
                    <p class="truncate text-sm font-semibold">{{ currentLightboxFile.notes || currentLightboxFile.original_name }}</p>
                    <p class="text-xs text-white/70">
                        {{ (lightboxIndex ?? 0) + 1 }} / {{ imageFiles.length }} · {{ categoryLabel(currentLightboxFile.category) }} · {{ formatBytes(currentLightboxFile.size_bytes) }}
                        <span v-if="currentLightboxFile.metadata?.width"> · {{ currentLightboxFile.metadata.width }}×{{ currentLightboxFile.metadata.height }}px</span>
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" class="grid h-9 w-9 place-items-center rounded border border-white/25 hover:bg-white/15" aria-label="Editar o reemplazar" @click="openEditFile(currentLightboxFile)"><Pencil class="h-4 w-4" /></button>
                    <button type="button" class="grid h-9 w-9 place-items-center rounded border border-white/25 hover:bg-white/15" aria-label="Rotar 90 grados" @click="lightboxRotation = (lightboxRotation + 90) % 360"><RotateCw class="h-4 w-4" /></button>
                    <button type="button" class="grid h-9 w-9 place-items-center rounded border border-white/25 hover:bg-white/15" aria-label="Alejar" @click="lightboxZoom = Math.max(1, Number((lightboxZoom - 0.5).toFixed(1)))"><ZoomOut class="h-4 w-4" /></button>
                    <button type="button" class="grid h-9 w-9 place-items-center rounded border border-white/25 hover:bg-white/15" aria-label="Acercar" @click="lightboxZoom = Math.min(2.5, Number((lightboxZoom + 0.5).toFixed(1)))"><ZoomIn class="h-4 w-4" /></button>
                    <a :href="appUrl(`/patient-files/${currentLightboxFile.id}/download`)" class="grid h-9 w-9 place-items-center rounded border border-white/25 hover:bg-white/15" aria-label="Descargar"><Download class="h-4 w-4" /></a>
                    <button type="button" class="grid h-9 w-9 place-items-center rounded border border-red-400/50 text-red-300 hover:bg-red-500/20" aria-label="Eliminar" @click="deleteFile(currentLightboxFile)"><Trash2 class="h-4 w-4" /></button>
                    <button type="button" class="grid h-9 w-9 place-items-center rounded border border-white/25 hover:bg-white/15" aria-label="Cerrar" @click="closeLightbox"><X class="h-5 w-5" /></button>
                </div>
            </header>

            <div class="relative flex flex-1 items-center justify-center overflow-auto p-6">
                <button v-if="imageFiles.length > 1" type="button" class="fixed left-4 top-1/2 z-10 grid h-11 w-11 -translate-y-1/2 place-items-center rounded-full bg-black/60 text-white hover:bg-black/85" aria-label="Foto anterior" @click="stepLightbox(-1)"><ChevronLeft class="h-6 w-6" /></button>
                <img
                    :src="appUrl(`/patient-files/${currentLightboxFile.id}/view?v=${fileVersionParam(currentLightboxFile)}`)"
                    :alt="currentLightboxFile.original_name"
                    class="max-h-[80dvh] max-w-[90vw] object-contain transition-transform duration-200"
                    :style="{ transform: `rotate(${lightboxRotation}deg) scale(${lightboxZoom})` }"
                />
                <button v-if="imageFiles.length > 1" type="button" class="fixed right-4 top-1/2 z-10 grid h-11 w-11 -translate-y-1/2 place-items-center rounded-full bg-black/60 text-white hover:bg-black/85" aria-label="Foto siguiente" @click="stepLightbox(1)"><ChevronRight class="h-6 w-6" /></button>
            </div>
        </div>

        <!-- Edit / Replace File Modal -->
        <div v-if="editingFile" role="dialog" aria-modal="true" aria-label="Editar o reemplazar archivo clínico" class="fixed inset-0 z-[60] grid place-items-center overflow-y-auto bg-[#0F172A]/60 p-4 backdrop-blur-xs" @click.self="closeEditFile">
            <form class="w-full max-w-lg max-h-[90dvh] overflow-y-auto border border-[#BDC9C6] bg-white p-5 shadow-xl space-y-4" @submit.prevent="submitEditFile">
                <div class="flex items-center justify-between border-b border-[#E4E7EC] pb-3">
                    <div>
                        <h3 class="text-base font-bold text-[#131B2E]">Editar o reemplazar archivo</h3>
                        <p class="text-xs text-[#667085] truncate">{{ editingFile.original_name }}</p>
                    </div>
                    <button type="button" class="grid h-8 w-8 place-items-center border border-[#D8E0DE] text-[#52615E] hover:bg-[#F1F5F9]" aria-label="Cerrar" @click="closeEditFile"><X class="h-4 w-4" /></button>
                </div>

                <div v-if="editingFile.mime_type.startsWith('image/') || editingFilePreview" class="overflow-hidden border border-[#D8E0DE] bg-[#0F172A]">
                    <img :src="editingFilePreview || appUrl(`/patient-files/${editingFile.id}/thumbnail?v=${fileVersionParam(editingFile)}`)" :alt="editingFile.original_name" class="mx-auto max-h-48 object-contain" />
                </div>

                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="flex flex-col gap-1 text-xs font-semibold text-[#455653]">
                        Categoría
                        <select v-model="editFileForm.category" class="h-10 border border-[#BDC9C6] px-3 text-sm font-normal text-[#131B2E]">
                            <option value="photo">Fotografía clínica</option>
                            <option value="radiography">Radiografía</option>
                            <option value="document">Documento</option>
                            <option value="lab_result">Laboratorio</option>
                            <option value="consent">Consentimiento</option>
                        </select>
                    </label>
                    <label class="flex flex-col gap-1 text-xs font-semibold text-[#455653]">
                        Pieza dental (opcional)
                        <select v-model="editFileForm.tooth_number" class="h-10 border border-[#BDC9C6] px-3 text-sm font-normal text-[#131B2E]">
                            <option :value="null">Sin pieza específica</option>
                            <option v-for="tooth in teeth" :key="tooth" :value="tooth">Pieza {{ tooth }}</option>
                        </select>
                    </label>
                </div>

                <label class="flex flex-col gap-1 text-xs font-semibold text-[#455653]">
                    Nota / descripción
                    <input v-model="editFileForm.notes" type="text" maxlength="500" placeholder="Descripción clínica de la foto o documento" class="h-10 border border-[#BDC9C6] px-3 text-sm font-normal text-[#131B2E]" />
                </label>

                <label class="flex flex-col gap-1 text-xs font-semibold text-[#455653]">
                    Reemplazar foto o archivo (opcional)
                    <input type="file" accept="image/jpeg,image/png,image/webp,application/pdf,.dcm" class="border border-[#BDC9C6] bg-[#F8FAFC] p-2 text-xs font-normal text-[#344054] file:mr-3 file:border-0 file:bg-primary file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-white" @change="handleReplacementFile" />
                    <span class="text-[11px] font-normal text-[#667085]">Si seleccionas un nuevo archivo, reemplazará al anterior optimizándolo a WebP automáticamente.</span>
                </label>

                <p v-if="editFileForm.errors.file || editFileForm.errors.category" class="text-xs font-semibold text-[#B42318]">{{ editFileForm.errors.file || editFileForm.errors.category }}</p>

                <div class="flex flex-col-reverse gap-2 border-t border-[#E4E7EC] pt-3 sm:flex-row sm:justify-end">
                    <button type="button" class="inline-flex h-10 items-center justify-center border border-[#9AAEAA] bg-white px-4 text-sm font-semibold text-[#344054]" @click="closeEditFile">Cancelar</button>
                    <button type="submit" :disabled="editFileForm.processing || optimizingReplacement" class="inline-flex h-10 items-center justify-center gap-2 bg-primary px-5 text-sm font-semibold text-white disabled:opacity-50">
                        <LoaderCircle v-if="editFileForm.processing || optimizingReplacement" class="h-4 w-4 animate-spin" />
                        {{ optimizingReplacement ? 'Optimizando…' : editFileForm.processing ? 'Guardando…' : 'Guardar cambios' }}
                    </button>
                </div>
            </form>
        </div>
    </ClinicLayout>
</template>
