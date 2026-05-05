<script setup>
import { ref, computed, watch, onMounted, nextTick } from 'vue'
import Combobox from './Combobox.vue'
import { useApi } from '../composables/useApi.js'
import { onHoursMaskInput } from '../composables/useHoursMask.js'

const props = defineProps({
    selectedCompany: { default: null },
})

const { get, post } = useApi()

const allCompanies = ref([])
const successMessage = ref('')
const submitting = ref(false)

onMounted(async () => {
    const data = await get('/api/companies')
    allCompanies.value = data.data ?? data
})

function makeRow() {
    return {
        company_id: props.selectedCompany,
        entry_date: new Date().toISOString().slice(0, 10),
        employee_id: null,
        project_id: null,
        task_id: null,
        hours: '',
        employees: [],
        projects: [],
        tasks: [],
        errors: {},
        loadingEmployees: false,
        loadingProjects: false,
        loadingTasks: false,
    }
}

const rows = ref([makeRow()])

// Track refs per row for focus management
const firstFieldRefs = ref([])
const hoursFieldRefs = ref([])

watch(() => props.selectedCompany, async (companyId) => {
    for (const row of rows.value) {
        await applyCompany(row, companyId)
    }
})

async function applyCompany(row, companyId) {
    row.company_id = companyId
    row.employee_id = null
    row.project_id = null
    row.task_id = null
    row.employees = []
    row.projects = []
    row.tasks = []
    row.errors = {}

    if (companyId) {
        row.loadingEmployees = true
        row.loadingTasks = true
        const [empData, taskData] = await Promise.all([
            get(`/api/companies/${companyId}/employees`),
            get(`/api/companies/${companyId}/tasks`),
        ])
        row.employees = empData.data ?? empData
        row.tasks = taskData.data ?? taskData
        row.loadingEmployees = false
        row.loadingTasks = false
    }
}

async function onCompanyChange(i, companyId) {
    const row = rows.value[i]
    await applyCompany(row, companyId)
}

async function onEmployeeChange(i, employeeId) {
    const row = rows.value[i]
    row.employee_id = employeeId
    row.project_id = null
    row.projects = []
    delete row.errors.project_id

    if (!employeeId || !row.company_id) return

    row.loadingProjects = true
    const data = await get(`/api/companies/${row.company_id}/employees/${employeeId}/projects`)
    row.projects = data.data ?? data
    row.loadingProjects = false
}

function cloneRow(source) {
    return {
        company_id: source.company_id,
        entry_date: source.entry_date,
        employee_id: source.employee_id,
        project_id: source.project_id,
        task_id: source.task_id,
        hours: '',
        employees: source.employees,
        projects: source.projects,
        tasks: source.tasks,
        errors: {},
        loadingEmployees: false,
        loadingProjects: false,
        loadingTasks: false,
    }
}

function addRow() {
    const prev = rows.value.length > 0 ? rows.value[rows.value.length - 1] : null
    const newRow = prev ? cloneRow(prev) : makeRow()

    rows.value.push(newRow)

    nextTick(() => {
        const idx = rows.value.length - 1
        // If all fields pre-filled, focus Hours directly; otherwise focus first field
        if (newRow.task_id) {
            hoursFieldRefs.value[idx]?.focus()
        } else {
            firstFieldRefs.value[idx]?.focus()
        }
    })
}

function duplicateRow(i) {
    const newRow = cloneRow(rows.value[i])
    rows.value.splice(i + 1, 0, newRow)

    nextTick(() => {
        hoursFieldRefs.value[i + 1]?.focus()
    })
}

function removeRow(i) {
    if (rows.value.length === 1) {
        rows.value[0] = makeRow()
        return
    }
    rows.value.splice(i, 1)
}


async function submit() {
    if (submitting.value || !canSubmit.value) return
    submitting.value = true
    successMessage.value = ''
    rows.value.forEach(r => { r.errors = {} })

    const entries = rows.value.map(r => ({
        company_id: r.company_id,
        entry_date: r.entry_date,
        employee_id: r.employee_id,
        project_id: r.project_id,
        task_id: r.task_id,
        hours: r.hours,
    }))

    try {
        await post('/api/time-entries', { entries })
        rows.value = [makeRow()]
        successMessage.value = 'Entries saved successfully.'
        setTimeout(() => { successMessage.value = '' }, 4000)
    } catch (err) {
        if (err.status === 422 && err.data?.errors) {
            Object.entries(err.data.errors).forEach(([key, messages]) => {
                const match = key.match(/^entries\.(\d+)\.(.+)$/)
                if (match) {
                    const idx = parseInt(match[1])
                    const field = match[2]
                    if (rows.value[idx]) {
                        rows.value[idx].errors[field] = Array.isArray(messages) ? messages[0] : messages
                    }
                }
            })
        }
    } finally {
        submitting.value = false
    }
}

const canSubmit = computed(() =>
    rows.value.length > 0 &&
    rows.value.every(r =>
        r.company_id && r.entry_date && r.employee_id && r.project_id && r.task_id && r.hours.trim()
    )
)

function onGlobalKeydown(e) {
    if (e.ctrlKey && e.key === 'Enter') {
        submit()
    }
}
</script>

<template>
    <div @keydown="onGlobalKeydown">
        <div v-if="successMessage" class="mb-4 rounded bg-green-50 border border-green-200 px-4 py-3 text-sm text-green-800">
            {{ successMessage }}
        </div>

        <div class="rounded border border-gray-200 bg-white">
            <table class="w-full text-sm border-collapse">
                <thead>
                    <tr class="border-b bg-gray-50 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">
                        <th class="px-3 py-2">Company</th>
                        <th class="px-3 py-2">Date</th>
                        <th class="px-3 py-2">Employee</th>
                        <th class="px-3 py-2">Project</th>
                        <th class="px-3 py-2">Task</th>
                        <th class="px-3 py-2">Hours</th>
                        <th class="px-3 py-2 w-8"></th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="(row, i) in rows"
                        :key="i"
                        :class="Object.keys(row.errors).length > 0 ? 'bg-red-50' : 'hover:bg-gray-50/50'"
                        class="border-b last:border-b-0"
                    >
                        <!-- Company -->
                        <td class="px-2 py-1.5 min-w-[175px]">
                            <Combobox
                                :ref="el => { if (el) firstFieldRefs[i] = el }"
                                :options="allCompanies"
                                :model-value="row.company_id"
                                :disabled="!!selectedCompany"
                                placeholder="Company"
                                @update:model-value="val => onCompanyChange(i, val)"
                            />
                            <p v-if="row.errors.company_id" class="mt-0.5 text-xs text-red-600">{{ row.errors.company_id }}</p>
                        </td>

                        <!-- Date -->
                        <td class="px-2 py-1.5 min-w-[140px]">
                            <input
                                type="date"
                                v-model="row.entry_date"
                                class="w-full rounded border border-gray-300 px-2 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                            />
                            <p v-if="row.errors.entry_date" class="mt-0.5 text-xs text-red-600">{{ row.errors.entry_date }}</p>
                        </td>

                        <!-- Employee -->
                        <td class="px-2 py-1.5 min-w-[175px]">
                            <Combobox
                                :options="row.employees"
                                :model-value="row.employee_id"
                                :disabled="!row.company_id"
                                :loading="row.loadingEmployees"
                                placeholder="Employee"
                                @update:model-value="val => onEmployeeChange(i, val)"
                            />
                            <p v-if="row.errors.employee_id" class="mt-0.5 text-xs text-red-600">{{ row.errors.employee_id }}</p>
                        </td>

                        <!-- Project -->
                        <td class="px-2 py-1.5 min-w-[175px]">
                            <Combobox
                                :options="row.projects"
                                :model-value="row.project_id"
                                :disabled="!row.employee_id"
                                :loading="row.loadingProjects"
                                placeholder="Project"
                                @update:model-value="val => { row.project_id = val }"
                            />
                            <p v-if="row.errors.project_id" class="mt-0.5 text-xs text-red-600">{{ row.errors.project_id }}</p>
                        </td>

                        <!-- Task -->
                        <td class="px-2 py-1.5 min-w-[175px]">
                            <Combobox
                                :options="row.tasks"
                                :model-value="row.task_id"
                                :disabled="!row.company_id"
                                :loading="row.loadingTasks"
                                placeholder="Task"
                                @update:model-value="val => { row.task_id = val }"
                            />
                            <p v-if="row.errors.task_id" class="mt-0.5 text-xs text-red-600">{{ row.errors.task_id }}</p>
                        </td>

                        <!-- Hours -->
                        <td class="px-2 py-1.5 min-w-[90px]">
                            <input
                                :ref="el => { if (el) hoursFieldRefs[i] = el }"
                                type="text"
                                :value="row.hours"
                                placeholder="HH:MM"
                                maxlength="5"
                                class="w-full rounded border border-gray-300 px-2 py-1.5 text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500"
                                :class="{ 'border-red-400 bg-red-50': row.errors.hours }"
                                @input="onHoursMaskInput($event, row)"
                            />
                            <p v-if="row.errors.hours" class="mt-0.5 text-xs text-red-600">{{ row.errors.hours }}</p>
                        </td>

                        <!-- Actions -->
                        <td class="px-2 py-1.5 text-center">
                            <div class="flex items-center justify-center gap-1">
                                <button
                                    tabindex="-1"
                                    class="text-gray-400 hover:text-blue-500 text-base leading-none"
                                    title="Duplicate row"
                                    aria-label="Duplicate row"
                                    @click="duplicateRow(i)"
                                >⊕</button>
                                <button
                                    tabindex="-1"
                                    class="text-gray-400 hover:text-red-500 text-xl leading-none"
                                    title="Remove row"
                                    aria-label="Remove row"
                                    @click="removeRow(i)"
                                >×</button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div v-if="rows.length === 0 || (rows.length === 1 && !rows[0].company_id)" class="mt-3 text-center text-sm text-gray-400">
            Select a company above or pick one per row to start logging time.
        </div>

        <div class="mt-4 flex items-center gap-3">
            <button
                class="rounded bg-gray-100 px-4 py-2 text-sm font-medium text-gray-700 border border-gray-300 hover:bg-gray-200"
                @click="addRow"
            >
                + Add Row
            </button>

            <button
                class="rounded bg-blue-600 px-5 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:opacity-50 disabled:cursor-not-allowed"
                :disabled="submitting || !canSubmit"
                @click="submit"
            >
                {{ submitting ? 'Saving…' : 'Submit' }}
            </button>

            <span class="text-xs text-gray-400">Ctrl+Enter to submit · ⊕ duplicates a row · + Add Row copies last row</span>
        </div>
    </div>
</template>
