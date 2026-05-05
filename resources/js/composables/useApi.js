export function useApi() {
    const baseHeaders = {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
    }

    async function get(url, params = {}) {
        const qs = new URLSearchParams(
            Object.fromEntries(Object.entries(params).filter(([, v]) => v !== null && v !== undefined && v !== ''))
        ).toString()

        const fullUrl = qs ? `${url}?${qs}` : url
        const res = await fetch(fullUrl, { headers: baseHeaders })

        if (!res.ok) {
            const data = await res.json().catch(() => ({}))
            throw { status: res.status, data }
        }

        return res.json()
    }

    async function post(url, body) {
        const res = await fetch(url, {
            method: 'POST',
            headers: baseHeaders,
            body: JSON.stringify(body),
        })

        const data = await res.json().catch(() => ({}))

        if (!res.ok) {
            throw { status: res.status, data }
        }

        return data
    }

    return { get, post }
}
