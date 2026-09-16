import { ref } from 'vue';

export const clinicThemes = [
    { id: 'green', label: 'Verde', color: '#005c55' },
    { id: 'pink', label: 'Rosado', color: '#a83268' },
    { id: 'blue', label: 'Azul', color: '#245bb2' },
] as const;

export type ClinicTheme = typeof clinicThemes[number]['id'];
export const activeClinicTheme = ref<ClinicTheme>(normalizeTheme(document.documentElement.dataset.theme));

export function normalizeTheme(value: unknown): ClinicTheme {
    return clinicThemes.find(theme => theme.id === value)?.id ?? 'green';
}

export function applyTheme(value: unknown): void {
    document.documentElement.dataset.theme = normalizeTheme(value);
    activeClinicTheme.value = normalizeTheme(value);
}
