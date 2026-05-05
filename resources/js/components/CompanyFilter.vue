<script setup>
import { ref, computed, onMounted } from 'vue'
import { useApi } from '../composables/useApi.js'

const props = defineProps({
    modelValue: { default: null },
})

const emit = defineEmits(['update:modelValue'])

const { get } = useApi()
const companies = ref([])

onMounted(async () => {
    const data = await get('/api/companies')
    companies.value = data.data ?? data
})

const selectValue = computed({
    get: () => props.modelValue ?? '',
    set: (val) => emit('update:modelValue', val === '' ? null : Number(val)),
})
</script>

<template>
    <div class="flex items-center gap-2">
        <label for="company-filter" class="text-sm font-medium text-gray-600">Company:</label>
        <select
            id="company-filter"
            v-model="selectValue"
            class="rounded border border-gray-300 px-3 py-1.5 text-sm text-gray-700 focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white"
        >
            <option value="">All</option>
            <option v-for="company in companies" :key="company.id" :value="company.id">
                {{ company.name }}
            </option>
        </select>
    </div>
</template>
