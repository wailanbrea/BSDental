<script setup lang="ts">
import { computed } from 'vue'

const props = defineProps<{ modelValue: number[] }>()
const emit = defineEmits<{ 'update:modelValue': [value: number[]] }>()

const groups = [
    { label: 'Superior permanente', teeth: [18, 17, 16, 15, 14, 13, 12, 11, 21, 22, 23, 24, 25, 26, 27, 28] },
    { label: 'Inferior permanente', teeth: [48, 47, 46, 45, 44, 43, 42, 41, 31, 32, 33, 34, 35, 36, 37, 38] },
]

const pediatricGroups = [
    { label: 'Superior temporal', teeth: [55, 54, 53, 52, 51, 61, 62, 63, 64, 65] },
    { label: 'Inferior temporal', teeth: [85, 84, 83, 82, 81, 71, 72, 73, 74, 75] },
]

const selected = computed(() => new Set(props.modelValue))

function toggle(tooth: number) {
    const next = new Set(props.modelValue)
    if (next.has(tooth)) {
        next.delete(tooth)
    } else {
        next.add(tooth)
    }
    emit('update:modelValue', [...next].sort((a, b) => a - b))
}
</script>

<template>
    <fieldset class="space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <legend class="text-xs font-bold uppercase tracking-[0.08em] text-[#455653]">Piezas FDI</legend>
            <button
                type="button"
                class="h-8 border px-3 text-xs font-semibold"
                :class="modelValue.length === 0 ? 'border-primary-container bg-primary-selected text-primary' : 'border-[#9AAEAA] bg-white text-[#455653]'"
                @click="emit('update:modelValue', [])"
            >
                General
            </button>
        </div>

        <div v-for="group in groups" :key="group.label" class="grid grid-cols-[92px_1fr] items-center gap-2">
            <span class="text-xs text-[#667085]">{{ group.label }}</span>
            <div class="grid grid-cols-8 gap-1 sm:grid-cols-16">
                <button
                    v-for="tooth in group.teeth"
                    :key="tooth"
                    type="button"
                    class="h-8 min-w-0 border font-mono text-xs font-bold"
                    :class="selected.has(tooth) ? 'border-primary-container bg-primary-container text-white' : 'border-[#CBD5E1] bg-white text-[#344054] hover:border-primary-container'"
                    :aria-pressed="selected.has(tooth)"
                    :aria-label="`Pieza ${tooth}`"
                    @click="toggle(tooth)"
                >
                    {{ tooth }}
                </button>
            </div>
        </div>

        <details class="border-t border-[#D8E0DE] pt-2">
            <summary class="cursor-pointer text-xs font-semibold text-primary-container">Dentición temporal</summary>
            <div class="mt-2 space-y-2">
                <div v-for="group in pediatricGroups" :key="group.label" class="grid grid-cols-[92px_1fr] items-center gap-2">
                    <span class="text-xs text-[#667085]">{{ group.label }}</span>
                    <div class="grid grid-cols-5 gap-1 sm:grid-cols-10">
                        <button
                            v-for="tooth in group.teeth"
                            :key="tooth"
                            type="button"
                            class="h-8 min-w-0 border font-mono text-xs font-bold"
                            :class="selected.has(tooth) ? 'border-primary-container bg-primary-container text-white' : 'border-[#CBD5E1] bg-white text-[#344054] hover:border-primary-container'"
                            :aria-pressed="selected.has(tooth)"
                            :aria-label="`Pieza ${tooth}`"
                            @click="toggle(tooth)"
                        >
                            {{ tooth }}
                        </button>
                    </div>
                </div>
            </div>
        </details>

        <p v-if="modelValue.length" class="text-xs font-semibold text-primary">
            {{ modelValue.length }} {{ modelValue.length === 1 ? 'pieza seleccionada' : 'piezas seleccionadas' }}:
            <span class="font-mono">{{ modelValue.join(', ') }}</span>
        </p>
    </fieldset>
</template>
