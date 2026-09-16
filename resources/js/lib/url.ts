export const appBasePath = () => {
    if (typeof window === 'undefined') {
        return ''
    }

    return window.location.pathname.match(/^(.*?\/public)(?:\/index\.php)?(?:\/|$)/)?.[1] ?? ''
}

export const appUrl = (path: string) => {
    if (!path.startsWith('/')) {
        return path
    }

    const base = appBasePath()

    if (base === '') {
        return path
    }

    let route = path
    const indexBase = `${base}/index.php`

    while (route === indexBase || route.startsWith(`${indexBase}/`) || route === base || route.startsWith(`${base}/`)) {
        route = route.startsWith(indexBase) ? route.slice(indexBase.length) : route.slice(base.length)
        route = route || '/'
    }

    return `${indexBase}${route}`
}

export const normalizeAppPath = (path: string) => {
    const base = appBasePath()
    const indexBase = `${base}/index.php`

    let normalized = path

    while (base !== '' && (normalized === indexBase || normalized.startsWith(`${indexBase}/`) || normalized === base || normalized.startsWith(`${base}/`))) {
        normalized = normalized.startsWith(indexBase) ? normalized.slice(indexBase.length) : normalized.slice(base.length)
        normalized = normalized || '/'
    }

    return normalized
}
