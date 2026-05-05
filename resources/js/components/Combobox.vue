<script setup>
import { ref, computed, nextTick } from 'vue'

const props = defineProps({
    options: { type: Array, default: () => [] },
    modelValue: { default: null },
    disabled: { type: Boolean, default: false },
    loading: { type: Boolean, default: false },
    placeholder: { type: String, default: 'Select...' },
})

const emit = defineEmits(['update:modelValue'])

const inputRef = ref(null)
const query = ref('')
const isOpen = ref(false)
const highlightIndex = ref(-1)

const selectedOption = computed(() =>
    props.options.find(o => o.id === props.modelValue) ?? null
)

const displayValue = computed(() =>
    isOpen.value ? query.value : (selectedOption.value?.name ?? '')
)

const filtered = computed(() => {
    if (!query.value) return props.options
    const lower = query.value.toLowerCase()
    return props.options.filter(o => o.name.toLowerCase().includes(lower))
})

function open() {
    if (props.disabled) return
    isOpen.value = true
    query.value = ''
    highlightIndex.value = -1
}

function close() {
    isOpen.value = false
    query.value = ''
}

function select(option) {
    emit('update:modelValue', option.id)
    close()
}

function clear() {
    emit('update:modelValue', null)
    query.value = ''
}

function onInputEvent(e) {
    query.value = e.target.value
    isOpen.value = true
    highlightIndex.value = -1
}

function onKeydown(e) {
    if (!isOpen.value && (e.key === 'ArrowDown' || e.key === 'Enter')) {
        open()
        return
    }

    if (e.key === 'ArrowDown') {
        e.preventDefault()
        highlightIndex.value = Math.min(highlightIndex.value + 1, filtered.value.length - 1)
    } else if (e.key === 'ArrowUp') {
        e.preventDefault()
        highlightIndex.value = Math.max(highlightIndex.value - 1, 0)
    } else if (e.key === 'Enter' || e.key === 'Tab') {
        if (isOpen.value && highlightIndex.value >= 0 && filtered.value[highlightIndex.value]) {
            if (e.key === 'Enter') e.preventDefault()
            select(filtered.value[highlightIndex.value])
        } else if (e.key === 'Enter' && filtered.value.length === 1) {
            e.preventDefault()
            select(filtered.value[0])
        } else {
            close()
        }
    } else if (e.key === 'Escape') {
        close()
        inputRef.value?.blur()
    }
}

function onBlur() {
    // Small delay so click on option fires first
    setTimeout(close, 150)
}

function onFocus() {
    open()
}

function focus() {
    inputRef.value?.focus()
}

defineExpose({ focus })
</script>

<template>
    <div class="relative w-full">
        <input
            ref="inputRef"
            type="text"
            role="combobox"
            :aria-expanded="isOpen"
            aria-autocomplete="list"
            :disabled="disabled || loading"
            :placeholder="loading ? 'Loading…' : placeholder"
            :value="displayValue"
            class="w-full rounded border border-gray-300 px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 disabled:bg-gray-100 disabled:cursor-not-allowed"
            :class="{ 'text-gray-400 italic': loading }"
            @input="onInputEvent"
            @keydown="onKeydown"
            @focus="onFocus"
            @blur="onBlur"
        />
        <span
            v-if="loading"
            class="pointer-events-none absolute right-2 top-1/2 -translate-y-1/2 text-gray-400"
            aria-hidden="true"
        >
            <svg class="h-3.5 w-3.5 animate-spin" viewBox="0 0 24 24" fill="none">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"/>
            </svg>
        </span>

        <ul
            v-if="isOpen && filtered.length > 0"
            role="listbox"
            class="absolute z-50 mt-1 max-h-60 w-full overflow-auto rounded border border-gray-200 bg-white shadow-lg text-sm"
        >
            <li
                v-for="(option, i) in filtered"
                :key="option.id"
                role="option"
                :aria-selected="option.id === modelValue"
                :class="[
                    'cursor-pointer px-3 py-2',
                    i === highlightIndex ? 'bg-blue-100 text-blue-900' : 'hover:bg-gray-50',
                    option.id === modelValue ? 'font-semibold' : '',
                ]"
                @mousedown.prevent="select(option)"
            >
                {{ option.name }}
            </li>
        </ul>

        <p v-if="isOpen && filtered.length === 0" class="absolute z-50 mt-1 w-full rounded border border-gray-200 bg-white px-3 py-2 text-sm text-gray-400 shadow-lg">
            No options found
        </p>
    </div>
</template>
