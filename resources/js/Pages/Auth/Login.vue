<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3'
import { ref } from 'vue'
import {
    AlertCircle,
    ArrowRight,
    ClipboardList,
    Eye,
    EyeOff,
    Images,
    Lock,
    Mail,
    ShieldCheck,
} from 'lucide-vue-next'

interface Props {
    status?: string | null
    clinic?: {
        name: string
        trade_name: string
    } | null
}

defineProps<Props>()

const showPassword = ref(false)

const form = useForm({
    email: '',
    password: '',
    remember: false,
})

const submit = () => {
    form.post('login', {
        onFinish: () => {
            form.reset('password')
        },
    })
}

const highlights = [
    {
        icon: ClipboardList,
        title: 'Historia Clínica 360° y Odontograma FDI',
    },
    {
        icon: Images,
        title: 'Galería Fotográfica y Radiografías',
    },
    {
        icon: ShieldCheck,
        title: 'Entorno Privado Aislado por Clínica',
    },
]
</script>

<template>
    <Head :title="`${clinic?.trade_name ?? 'BSDental'} — Acceso al sistema`" />

    <div class="grid min-h-dvh grid-cols-1 bg-[#F8FAFC] font-sans antialiased selection:bg-[#005C55] selection:text-white lg:grid-cols-2">
        <!-- Left Brand Panel (Desktop) -->
        <aside class="login-brand-panel relative hidden flex-col justify-between overflow-hidden bg-gradient-to-br from-[#005C55] via-[#044540] to-[#052E2B] p-12 text-white lg:flex xl:p-16">
            <!-- GPU-composited ambient clinical background (aurora + precision grid + orbital rings) -->
            <div class="pointer-events-none absolute inset-0 overflow-hidden" aria-hidden="true">
                <!-- Precision architectural grid -->
                <div class="login-grid absolute inset-0 opacity-[0.07]"></div>

                <!-- Drifting aurora light orbs -->
                <div class="login-orb-1 absolute -left-24 -top-24 h-[28rem] w-[28rem] rounded-full bg-[#2DD4BF]/25 blur-3xl"></div>
                <div class="login-orb-2 absolute -bottom-28 -right-24 h-[30rem] w-[30rem] rounded-full bg-[#10B981]/20 blur-3xl"></div>
                <div class="login-orb-3 absolute left-1/3 top-1/2 h-72 w-72 rounded-full bg-[#5EEAD4]/15 blur-3xl"></div>

                <!-- Slow sweeping clinical light beam -->
                <div class="login-shimmer absolute -inset-y-1/2 -left-1/2 w-[200%] rotate-12 bg-gradient-to-r from-transparent via-white/[0.06] to-transparent"></div>

                <!-- Precision orbital SVG rings -->
                <svg class="login-orbit absolute -right-24 -top-16 h-[34rem] w-[34rem] text-white/[0.09]" viewBox="0 0 400 400" fill="none">
                    <circle cx="200" cy="200" r="180" stroke="currentColor" stroke-width="1" stroke-dasharray="6 10" />
                    <circle cx="200" cy="200" r="135" stroke="currentColor" stroke-width="1" />
                    <circle cx="200" cy="200" r="90" stroke="currentColor" stroke-width="1" stroke-dasharray="3 8" />
                    <circle cx="200" cy="20" r="4" fill="#5EEAD4" fill-opacity="0.7" />
                    <circle cx="335" cy="200" r="3.5" fill="#A7F3D0" fill-opacity="0.6" />
                </svg>
            </div>

            <!-- Brand Logo -->
            <div class="relative z-10 flex items-center gap-3">
                <div class="grid h-11 w-11 place-items-center rounded-xl bg-white/10 ring-1 ring-white/20 backdrop-blur-xs">
                    <svg class="h-6 w-6 text-white" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M7.5 3.5C5.2 3.5 3.5 5.4 3.5 8c0 2.6 1.2 4.6 1.9 7.2.6 2.1 1.2 5.3 2.8 5.3 1.2 0 1.7-2.2 2.3-4.1.3-.9.8-1.4 1.5-1.4s1.2.5 1.5 1.4c.6 1.9 1.1 4.1 2.3 4.1 1.6 0 2.2-3.2 2.8-5.3.7-2.6 1.9-4.6 1.9-7.2 0-2.6-1.7-4.5-4-4.5-1.7 0-2.9.9-4.5.9s-2.8-.9-4.5-.9Z" />
                    </svg>
                </div>
                <span class="text-2xl font-bold tracking-tight text-white">BSDental</span>
            </div>

            <!-- Hero Copy & Glassmorphism Highlights -->
            <div class="relative z-10 my-auto max-w-lg py-10">
                <h1 class="text-4xl font-bold leading-tight tracking-tight text-white xl:text-[2.65rem]">
                    Gestión odontológica de alta precisión
                </h1>
                <p class="mt-4 text-base leading-relaxed text-teal-100/85">
                    Control integral de pacientes, diagnósticos e imágenes clínicas en un solo lugar.
                </p>

                <ul class="mt-9 space-y-3.5">
                    <li
                        v-for="item in highlights"
                        :key="item.title"
                        class="flex items-center gap-4 rounded-xl border border-white/15 bg-white/[0.07] px-4 py-3.5 backdrop-blur-sm transition duration-300 hover:translate-x-1 hover:border-white/30 hover:bg-white/[0.12]"
                    >
                        <div class="grid h-10 w-10 shrink-0 place-items-center rounded-lg border border-white/15 bg-white/10 text-teal-100">
                            <component :is="item.icon" class="h-5 w-5" />
                        </div>
                        <span class="text-sm font-medium text-white/95">{{ item.title }}</span>
                    </li>
                </ul>
            </div>

            <!-- Footer Brand -->
            <p class="relative z-10 text-xs font-medium tracking-wide text-teal-100/65">
                BSolutions · Plataforma Clínica SaaS
            </p>
        </aside>

        <!-- Right Form Panel -->
        <main class="flex flex-col justify-between bg-[#F8FAFC] px-6 py-8 sm:px-10 lg:px-16">
            <!-- Mobile / Tablet Compact Brand Header -->
            <div class="flex items-center justify-center gap-2.5 pt-2 lg:hidden">
                <div class="grid h-10 w-10 place-items-center rounded-xl bg-[#005C55] text-white shadow-xs">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M7.5 3.5C5.2 3.5 3.5 5.4 3.5 8c0 2.6 1.2 4.6 1.9 7.2.6 2.1 1.2 5.3 2.8 5.3 1.2 0 1.7-2.2 2.3-4.1.3-.9.8-1.4 1.5-1.4s1.2.5 1.5 1.4c.6 1.9 1.1 4.1 2.3 4.1 1.6 0 2.2-3.2 2.8-5.3.7-2.6 1.9-4.6 1.9-7.2 0-2.6-1.7-4.5-4-4.5-1.7 0-2.9.9-4.5.9s-2.8-.9-4.5-.9Z" />
                    </svg>
                </div>
                <span class="text-xl font-bold tracking-tight text-[#005C55]">BSDental</span>
            </div>

            <!-- Centered Login Form -->
            <div class="mx-auto my-auto w-full max-w-[400px] py-8">
                <div class="text-center">
                    <span
                        v-if="clinic?.trade_name"
                        class="mb-3 inline-flex items-center rounded-full border border-[#005C55]/20 bg-[#005C55]/8 px-3 py-1 text-xs font-semibold text-[#005C55]"
                    >
                        {{ clinic.trade_name }}
                    </span>
                    <h2 class="text-3xl font-bold tracking-tight text-[#131B2E]">Iniciar sesión</h2>
                    <p class="mt-2 text-sm text-[#505F76]">
                        Ingresa tus credenciales para acceder a tu clínica
                    </p>
                </div>

                <div v-if="status" class="mt-6 rounded-xl border border-emerald-200 bg-emerald-50 p-3.5 text-xs font-medium text-emerald-800">
                    {{ status }}
                </div>

                <div v-if="form.errors.email" class="mt-6 flex items-center gap-2.5 rounded-xl border border-rose-200 bg-rose-50 p-3.5 text-xs font-medium text-rose-800">
                    <AlertCircle class="h-4 w-4 shrink-0 text-rose-600" />
                    <span>{{ form.errors.email }}</span>
                </div>

                <form class="mt-8 space-y-5" @submit.prevent="submit">
                    <!-- Email field -->
                    <div class="space-y-1.5">
                        <label class="block text-sm font-medium text-[#131B2E]" for="email">
                            Correo electrónico
                        </label>
                        <div class="relative">
                            <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-[#64748B]">
                                <Mail class="h-4 w-4" />
                            </div>
                            <input
                                id="email"
                                v-model="form.email"
                                type="email"
                                required
                                autofocus
                                autocomplete="email"
                                placeholder="doctor@clinica.com"
                                class="h-11 w-full rounded-xl border border-[#CBD5E1] bg-white pl-10 pr-3.5 text-sm text-[#131B2E] placeholder:text-[#94A3B8] transition focus:border-[#005C55] focus:outline-none focus:ring-2 focus:ring-[#005C55]/20"
                            />
                        </div>
                    </div>

                    <!-- Password field -->
                    <div class="space-y-1.5">
                        <label class="block text-sm font-medium text-[#131B2E]" for="password">
                            Contraseña
                        </label>
                        <div class="relative">
                            <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-[#64748B]">
                                <Lock class="h-4 w-4" />
                            </div>
                            <input
                                id="password"
                                v-model="form.password"
                                :type="showPassword ? 'text' : 'password'"
                                required
                                autocomplete="current-password"
                                placeholder="••••••••••••"
                                class="h-11 w-full rounded-xl border border-[#CBD5E1] bg-white pl-10 pr-11 text-sm text-[#131B2E] placeholder:text-[#94A3B8] transition focus:border-[#005C55] focus:outline-none focus:ring-2 focus:ring-[#005C55]/20"
                            />
                            <button
                                type="button"
                                class="absolute inset-y-0 right-0 flex items-center pr-3.5 text-[#64748B] transition hover:text-[#005C55] focus:outline-none"
                                :aria-label="showPassword ? 'Ocultar contraseña' : 'Mostrar contraseña'"
                                @click="showPassword = !showPassword"
                            >
                                <EyeOff v-if="showPassword" class="h-4 w-4" />
                                <Eye v-else class="h-4 w-4" />
                            </button>
                        </div>
                    </div>

                    <!-- Remember & Forgot Password -->
                    <div class="flex items-center justify-between pt-0.5">
                        <label class="flex cursor-pointer select-none items-center gap-2">
                            <input
                                id="remember"
                                v-model="form.remember"
                                type="checkbox"
                                class="h-4 w-4 rounded border-[#CBD5E1] text-[#005C55] accent-[#005C55] focus:ring-[#005C55]"
                            />
                            <span class="text-xs font-medium text-[#475569]">Recordarme</span>
                        </label>
                        <Link href="forgot-password" class="text-xs font-semibold text-[#005C55] hover:underline">
                            ¿Olvidaste tu contraseña?
                        </Link>
                    </div>

                    <!-- Submit Button -->
                    <div class="pt-1">
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="flex h-11 w-full items-center justify-center gap-2 rounded-xl bg-[#005C55] text-sm font-semibold text-white shadow-[0_4px_12px_rgba(0,92,85,0.22)] transition hover:bg-[#004C47] focus:outline-none focus:ring-2 focus:ring-[#005C55] focus:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            <span>{{ form.processing ? 'Accediendo…' : 'Iniciar sesión' }}</span>
                            <ArrowRight class="h-4 w-4" />
                        </button>
                    </div>
                </form>

                <!-- Security Note -->
                <p class="mt-6 flex items-center justify-center gap-1.5 text-xs text-[#64748B]">
                    <ShieldCheck class="h-4 w-4 text-[#005C55]" />
                    <span>Conexión segura · Datos aislados por clínica</span>
                </p>
            </div>

            <!-- Mobile Footer -->
            <p class="text-center text-xs text-[#94A3B8] lg:hidden">
                BSolutions · Plataforma Clínica SaaS
            </p>
        </main>
    </div>
</template>

<style scoped>
.login-grid {
    background-image:
        linear-gradient(to right, rgba(255, 255, 255, 0.45) 1px, transparent 1px),
        linear-gradient(to bottom, rgba(255, 255, 255, 0.45) 1px, transparent 1px);
    background-size: 44px 44px;
    mask-image: radial-gradient(circle at 35% 45%, black 30%, transparent 85%);
}

.login-orb-1 {
    animation: login-float-1 18s ease-in-out infinite;
    will-change: transform;
}

.login-orb-2 {
    animation: login-float-2 22s ease-in-out infinite;
    will-change: transform;
}

.login-orb-3 {
    animation: login-float-3 15s ease-in-out infinite;
    will-change: transform;
}

.login-shimmer {
    animation: login-sweep 14s ease-in-out infinite;
    will-change: transform;
}

.login-orbit {
    animation: login-spin 75s linear infinite;
    will-change: transform;
}

@keyframes login-float-1 {
    0%, 100% { transform: translate3d(0, 0, 0) scale(1); }
    50% { transform: translate3d(48px, 34px, 0) scale(1.08); }
}

@keyframes login-float-2 {
    0%, 100% { transform: translate3d(0, 0, 0) scale(1); }
    50% { transform: translate3d(-44px, -36px, 0) scale(1.1); }
}

@keyframes login-float-3 {
    0%, 100% { transform: translate3d(0, 0, 0) scale(0.96); opacity: 0.65; }
    50% { transform: translate3d(-28px, 32px, 0) scale(1.12); opacity: 1; }
}

@keyframes login-sweep {
    0% { transform: translate3d(-65%, 0, 0) rotate(12deg); }
    50% { transform: translate3d(35%, 0, 0) rotate(12deg); }
    100% { transform: translate3d(-65%, 0, 0) rotate(12deg); }
}

@keyframes login-spin {
    from { transform: rotate(0deg); }
    to { transform: rotate(360deg); }
}

@media (prefers-reduced-motion: reduce) {
    .login-orb-1,
    .login-orb-2,
    .login-orb-3,
    .login-shimmer,
    .login-orbit {
        animation: none;
    }
}
</style>
