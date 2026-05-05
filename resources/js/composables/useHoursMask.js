export function maskHours(raw) {
    const digits = raw.replace(/\D/g, '').slice(0, 4)

    if (digits.length <= 2) return digits
    return digits.slice(0, 2) + ':' + digits.slice(2)
}

export function onHoursMaskInput(event, row) {
    const masked = maskHours(event.target.value)
    row.hours = masked
    event.target.value = masked
}
