<script setup>
import { ref } from 'vue'
import CompanyFilter from './components/CompanyFilter.vue'
import NewEntriesTab from './components/NewEntriesTab.vue'
import HistoryTab from './components/HistoryTab.vue'

const selectedCompany = ref(null)
const activeTab = ref('history')
</script>

<template>
    <div class="min-h-screen flex flex-col">
        <!-- Header -->
        <header class="bg-white border-b border-gray-200 shadow-sm">
            <div class="max-w-7xl mx-auto px-6 py-4 flex flex-wrap items-center gap-4">
                <h1 class="text-lg font-bold text-gray-800 mr-4">Time Entry</h1>
                <CompanyFilter v-model="selectedCompany" />
            </div>
        </header>

        <!-- Tabs -->
        <div class="bg-white border-b border-gray-200">
            <div class="max-w-7xl mx-auto px-6 flex gap-0">
                <button
                    v-for="tab in [{ key: 'new', label: 'New Entries' }, { key: 'history', label: 'History' }]"
                    :key="tab.key"
                    :class="[
                        'px-5 py-3 text-sm font-medium border-b-2 transition-colors',
                        activeTab === tab.key
                            ? 'border-blue-600 text-blue-600'
                            : 'border-transparent text-gray-500 hover:text-gray-700',
                    ]"
                    @click="activeTab = tab.key"
                >
                    {{ tab.label }}
                </button>
            </div>
        </div>

        <!-- Content -->
        <main class="flex-1 max-w-7xl w-full mx-auto px-6 py-6">
            <NewEntriesTab
                v-if="activeTab === 'new'"
                :selected-company="selectedCompany"
            />
            <HistoryTab
                v-if="activeTab === 'history'"
                :selected-company="selectedCompany"
            />
        </main>
    </div>
</template>
