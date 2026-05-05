<script setup>
import { ref, watch, onMounted, computed } from 'vue'
import Combobox from './Combobox.vue'
import { useApi } from '../composables/useApi.js'
import { onHoursMaskInput } from '../composables/useHoursMask.js'

const props = defineProps({
    selectedCompany: { default: null },
})

const { get } = useApi()

// ── List state ────────────────────────────────────────────────────────────────
const entries = ref([])
const meta = ref(null)
const loading = ref(false)
const sortCol = ref('date')
const sortDir = ref('desc')
const searchQuery = ref('')
const perPage = ref(15)
const page = ref(1)

let debounceTimer = null

const columns = [
    { key: 'company', label: 'Company' },
    { key: 'date', label: 'Date' },
    { key: 'employee', label: 'Employee' },
    { key: 'project', label: 'Project' },
    { key: 'task', label: 'Task' },
    { key: 'hours', label: 'Hours' },
]

async function fetchEntries() {
    loading.value = true
    try {
        const data = await get('/api/time-entries', {
            company_id: props.selectedCompany,
            q: searchQuery.value || undefined,
            sort: sortCol.value,
            direction: sortDir.value,
            per_page: perPage.value,
            page: page.value,
        })
        entries.value = data.data ?? []
        meta.value = data.meta ?? null
    } catch {
        entries.value = []
        meta.value = null
    } finally {
        loading.value = false
    }
}

function sort(col) {
    if (sortCol.value === col) {
        sortDir.value = sortDir.value === 'asc' ? 'desc' : 'asc'
    } else {
        sortCol.value = col
        sortDir.value = 'desc'
    }
    page.value = 1
    fetchEntries()
}

function onSearch() {
    clearTimeout(debounceTimer)
    debounceTimer = setTimeout(() => {
        page.value = 1
        fetchEntries()
    }, 300)
}

function goToPage(p) {
    page.value = p
    fetchEntries()
}

watch(() => props.selectedCompany, () => {
    page.value = 1
    fetchEntries()
})

watch(perPage, () => {
    page.value = 1
    fetchEntries()
})

onMounted(fetchEntries)

const pages = computed(() => {
    if (!meta.value) return []
    return Array.from({ length: meta.value.last_page }, (_, i) => i + 1)
})

// ── Inline edit state ─────────────────────────────────────────────────────────
const editingId = ref(null)
const editRow = ref(null)
const editSaving = ref(false)
const updateSuccess = ref(false)

let successTimer = null

function showSuccessAlert() {
    updateSuccess.value = true
    clearTimeout(successTimer)
    successTimer = setTimeout(() => { updateSuccess.value = false }, 4000)
}

function makeEditRow(entry) {
    return {
        company_id: entry.company_id,
        entry_date: entry.entry_date,
        employee_id: entry.employee_id,
        project_id: entry.project_id,
        task_id: entry.task_id,
        hours: entry.formatted_hours,
        employees: [],
        projects: [],
        tasks: [],
        errors: {},
        loadingEmployees: false,
        loadingProjects: false,
        loadingTasks: false,
    }
}

async function startEdit(entry) {
    editingId.value = entry.id
    editRow.value = makeEditRow(entry)

    const row = editRow.value
    row.loadingEmployees = true
    row.loadingTasks = true

    const [empData, taskData] = await Promise.all([
        get(`/api/companies/${row.company_id}/employees`),
        get(`/api/companies/${row.company_id}/tasks`),
    ])
    row.employees = empData.data ?? empData
    row.tasks = taskData.data ?? taskData
    row.loadingEmployees = false
    row.loadingTasks = false

    row.loadingProjects = true
    const projData = await get(`/api/companies/${row.company_id}/employees/${row.employee_id}/projects`)
    row.projects = projData.data ?? projData
    row.loadingProjects = false
}

function cancelEdit() {
    editingId.value = null
    editRow.value = null
}

async function onEditCompanyChange(companyId) {
    const row = editRow.value
    row.company_id = companyId
    row.employee_id = null
    row.project_id = null
    row.task_id = null
    row.employees = []
    row.projects = []
    row.tasks = []
    row.errors = {}

    if (!companyId) return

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

async function onEditEmployeeChange(employeeId) {
    const row = editRow.value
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

const editCanSave = computed(() => {
    const r = editRow.value
    return r && r.company_id && r.entry_date && r.employee_id && r.project_id && r.task_id && r.hours?.trim()
})

async function patch(url, body) {
    const res = await fetch(url, {
        method: 'PATCH',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
        body: JSON.stringify(body),
    })
    const data = await res.json().catch(() => ({}))
    if (!res.ok) throw { status: res.status, data }
    return data
}

async function saveEditReal() {
    if (editSaving.value || !editCanSave.value) return
    editSaving.value = true
    editRow.value.errors = {}

    try {
        const data = await patch(`/api/time-entries/${editingId.value}`, {
            company_id: editRow.value.company_id,
            entry_date: editRow.value.entry_date,
            employee_id: editRow.value.employee_id,
            project_id: editRow.value.project_id,
            task_id: editRow.value.task_id,
            hours: editRow.value.hours,
        })

        const updated = data.data ?? data
        const idx = entries.value.findIndex(e => e.id === editingId.value)
        if (idx !== -1) entries.value[idx] = updated

        cancelEdit()
        showSuccessAlert()
    } catch (err) {
        if (err.status === 422 && err.data?.errors) {
            editRow.value.errors = Object.fromEntries(
                Object.entries(err.data.errors).map(([k, v]) => [k, Array.isArray(v) ? v[0] : v])
            )
        }
    } finally {
        editSaving.value = false
    }
}
</script>

<template>
    <div>
        <!-- Success alert -->
        <div
            v-if="updateSuccess"
            class="mb-4 rounded bg-green-50 border border-green-200 px-4 py-3 text-sm text-green-800"
        >
            Entry updated successfully.
        </div>

        <!-- Controls -->
        <div class="mb-4 flex flex-wrap items-center gap-3">
            <input
                v-model="searchQuery"
                type="text"
                placeholder="Search company, employee, project, task…"
                class="rounded border border-gray-300 px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500 w-72"
                @input="onSearch"
            />

            <div class="ml-auto flex items-center gap-2 text-sm">
                <label class="text-gray-500">Per page:</label>
                <select
                    v-model="perPage"
                    class="rounded border border-gray-300 px-2 py-1 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                >
                    <option :value="15">15</option>
                    <option :value="50">50</option>
                    <option :value="100">100</option>
                </select>
            </div>
        </div>

        <!-- Table -->
        <div class="overflow-x-auto rounded border border-gray-200 bg-white">
            <table class="w-full text-sm border-collapse">
                <thead>
                    <tr class="border-b bg-gray-50 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">
                        <th
                            v-for="col in columns"
                            :key="col.key"
                            class="px-4 py-2.5 cursor-pointer select-none hover:text-gray-800"
                            @click="sort(col.key)"
                        >
                            {{ col.label }}
                            <span v-if="sortCol === col.key" class="ml-1">
                                {{ sortDir === 'asc' ? '↑' : '↓' }}
                            </span>
                        </th>
                        <th class="px-4 py-2.5 w-28"></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-if="loading">
                        <td colspan="7" class="px-4 py-8 text-center text-gray-400 text-sm">Loading…</td>
                    </tr>
                    <tr v-else-if="entries.length === 0">
                        <td colspan="7" class="px-4 py-12 text-center">
                            <p class="text-gray-400 text-sm">No time entries found.</p>
                            <p class="text-gray-300 text-xs mt-1">Try adjusting your search or company filter.</p>
                        </td>
                    </tr>

                    <template v-for="entry in entries" :key="entry.id">
                        <!-- ── View row ───────────────────────────────────── -->
                        <tr
                            v-if="entry.id !== editingId"
                            class="border-b last:border-b-0 hover:bg-gray-50/50"
                        >
                            <td class="px-4 py-2.5 text-gray-700">{{ entry.company?.name }}</td>
                            <td class="px-4 py-2.5 text-gray-700 font-mono text-xs">{{ entry.entry_date }}</td>
                            <td class="px-4 py-2.5 text-gray-700">{{ entry.employee?.name }}</td>
                            <td class="px-4 py-2.5 text-gray-700">{{ entry.project?.name }}</td>
                            <td class="px-4 py-2.5 text-gray-700">{{ entry.task?.name }}</td>
                            <td class="px-4 py-2.5 text-gray-700 font-mono">{{ entry.formatted_hours }}</td>
                            <td class="px-4 py-2.5 text-right">
                                <button
                                    tabindex="-1"
                                    class="rounded border border-gray-300 px-2.5 py-1 text-xs text-gray-600 hover:bg-gray-100"
                                    @click="startEdit(entry)"
                                >
                                    Edit
                                </button>
                            </td>
                        </tr>

                        <!-- ── Edit row ───────────────────────────────────── -->
                        <tr
                            v-else-if="editRow"
                            class="border-b last:border-b-0 bg-blue-50"
                        >
                            <!-- Company -->
                            <td class="px-2 py-1.5 min-w-[160px]">
                                <Combobox
                                    :options="[]"
                                    :model-value="editRow.company_id"
                                    disabled
                                    placeholder="Company"
                                />
                                <p v-if="editRow.errors.company_id" class="mt-0.5 text-xs text-red-600">{{ editRow.errors.company_id }}</p>
                            </td>

                            <!-- Date -->
                            <td class="px-2 py-1.5 min-w-[130px]">
                                <input
                                    type="date"
                                    v-model="editRow.entry_date"
                                    class="w-full rounded border border-gray-300 px-2 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
                                />
                                <p v-if="editRow.errors.entry_date" class="mt-0.5 text-xs text-red-600">{{ editRow.errors.entry_date }}</p>
                            </td>

                            <!-- Employee -->
                            <td class="px-2 py-1.5 min-w-[160px]">
                                <Combobox
                                    :options="editRow.employees"
                                    :model-value="editRow.employee_id"
                                    :loading="editRow.loadingEmployees"
                                    placeholder="Employee"
                                    @update:model-value="onEditEmployeeChange"
                                />
                                <p v-if="editRow.errors.employee_id" class="mt-0.5 text-xs text-red-600">{{ editRow.errors.employee_id }}</p>
                            </td>

                            <!-- Project -->
                            <td class="px-2 py-1.5 min-w-[160px]">
                                <Combobox
                                    :options="editRow.projects"
                                    :model-value="editRow.project_id"
                                    :disabled="!editRow.employee_id"
                                    :loading="editRow.loadingProjects"
                                    placeholder="Project"
                                    @update:model-value="val => { editRow.project_id = val }"
                                />
                                <p v-if="editRow.errors.project_id" class="mt-0.5 text-xs text-red-600">{{ editRow.errors.project_id }}</p>
                            </td>

                            <!-- Task -->
                            <td class="px-2 py-1.5 min-w-[160px]">
                                <Combobox
                                    :options="editRow.tasks"
                                    :model-value="editRow.task_id"
                                    :loading="editRow.loadingTasks"
                                    placeholder="Task"
                                    @update:model-value="val => { editRow.task_id = val }"
                                />
                                <p v-if="editRow.errors.task_id" class="mt-0.5 text-xs text-red-600">{{ editRow.errors.task_id }}</p>
                            </td>

                            <!-- Hours -->
                            <td class="px-2 py-1.5 min-w-[90px]">
                                <input
                                    type="text"
                                    :value="editRow.hours"
                                    placeholder="HH:MM"
                                    maxlength="5"
                                    class="w-full rounded border border-gray-300 px-2 py-1.5 text-sm font-mono focus:outline-none focus:ring-2 focus:ring-blue-500"
                                    :class="{ 'border-red-400 bg-red-50': editRow.errors.hours }"
                                    @input="onHoursMaskInput($event, editRow)"
                                />
                                <p v-if="editRow.errors.hours" class="mt-0.5 text-xs text-red-600">{{ editRow.errors.hours }}</p>
                            </td>

                            <!-- Actions -->
                            <td class="px-2 py-1.5 text-right">
                                <div class="flex justify-end gap-1.5">
                                    <button
                                        class="rounded bg-blue-600 px-2.5 py-1 text-xs font-semibold text-white hover:bg-blue-700 disabled:opacity-50 disabled:cursor-not-allowed"
                                        :disabled="editSaving || !editCanSave"
                                        @click="saveEditReal"
                                    >
                                        {{ editSaving ? '…' : 'Save' }}
                                    </button>
                                    <button
                                        class="rounded border border-gray-300 px-2.5 py-1 text-xs text-gray-600 hover:bg-gray-100"
                                        :disabled="editSaving"
                                        @click="cancelEdit"
                                    >
                                        Cancel
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <div v-if="meta && meta.last_page > 1" class="mt-4 flex items-center justify-between text-sm">
            <p class="text-gray-500">
                Showing {{ meta.from }}–{{ meta.to }} of {{ meta.total }} entries
            </p>
            <div class="flex items-center gap-1">
                <button
                    :disabled="page === 1"
                    class="rounded px-2.5 py-1 border border-gray-300 text-gray-600 hover:bg-gray-50 disabled:opacity-40 disabled:cursor-not-allowed"
                    @click="goToPage(page - 1)"
                >
                    ‹ Prev
                </button>
                <button
                    v-for="p in pages"
                    :key="p"
                    :class="[
                        'rounded px-2.5 py-1 border text-sm',
                        p === page
                            ? 'bg-blue-600 text-white border-blue-600'
                            : 'border-gray-300 text-gray-600 hover:bg-gray-50',
                    ]"
                    @click="goToPage(p)"
                >
                    {{ p }}
                </button>
                <button
                    :disabled="page === meta.last_page"
                    class="rounded px-2.5 py-1 border border-gray-300 text-gray-600 hover:bg-gray-50 disabled:opacity-40 disabled:cursor-not-allowed"
                    @click="goToPage(page + 1)"
                >
                    Next ›
                </button>
            </div>
        </div>
        <p v-else-if="meta" class="mt-3 text-xs text-gray-400 text-right">
            {{ meta.total }} {{ meta.total === 1 ? 'entry' : 'entries' }}
        </p>
    </div>
</template>
