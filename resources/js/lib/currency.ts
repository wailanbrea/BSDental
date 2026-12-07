import { usePage } from '@inertiajs/vue3'

export function getClinicCurrency(): string {
    try {
        const page = usePage()
        const clinic = page.props.clinic as { currency?: string } | null | undefined
        return clinic?.currency || 'DOP'
    } catch {
        return 'DOP'
    }
}

export function formatClinicMoney(value: number | string | null | undefined, currencyOverride?: string): string {
    const currency = currencyOverride || getClinicCurrency()
    return new Intl.NumberFormat('es-DO', {
        style: 'currency',
        currency,
        minimumFractionDigits: 2,
    }).format(Number(value || 0))
}
