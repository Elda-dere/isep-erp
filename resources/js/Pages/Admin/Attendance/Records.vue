<script setup>
import { reactive, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import PagerLinks from '../../../Components/PagerLinks.vue';

const props = defineProps({
    records: Object,
    departments: Array,
    filters: Object,
    today: String,
});

const filterForm = reactive({
    date: props.filters?.date || props.today,
    search: props.filters?.search || '',
    department: props.filters?.department || '',
    status: props.filters?.status || 'all',
});

function applyFilters() {
    router.get('/admin/attendance/records', filterForm, {
        preserveState: true,
        replace: true,
    });
}

function resetFilters() {
    filterForm.date = props.today;
    filterForm.search = '';
    filterForm.department = '';
    filterForm.status = 'all';
    applyFilters();
}

// Manual Correction Modal State
const isModalOpen = ref(false);
const activeRecord = ref(null);

const adjustForm = useForm({
    record_id: null,
    check_in_time: '',
    check_out_time: '',
    status: 'present',
    reason: '',
});

function openAdjustmentModal(record) {
    activeRecord.value = record;
    adjustForm.record_id = record.id;
    adjustForm.check_in_time = record.check_in_raw || '';
    adjustForm.check_out_time = record.check_out_raw || '';
    adjustForm.status = record.status || 'present';
    adjustForm.reason = '';
    isModalOpen.value = true;
}

function submitAdjustment() {
    adjustForm.post('/admin/attendance/adjustments', {
        preserveScroll: true,
        onSuccess: () => {
            isModalOpen.value = false;
        },
    });
}
</script>

<template>
    <Head title="Attendance Records" />

    <div class="space-y-6">
        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-ink">Attendance Records</h1>
                <p class="text-sm text-ink-muted mt-1">Detailed daily verification logs and manual audit adjustments.</p>
            </div>

            <div class="flex items-center gap-3">
                <a
                    :href="`/admin/attendance/export?start_date=${filterForm.date}&end_date=${filterForm.date}&department=${filterForm.department}`"
                    class="inline-flex items-center gap-2 rounded-xl border border-border bg-white px-4 py-2.5 text-sm font-semibold text-ink hover:bg-stone transition-colors shadow-xs"
                >
                    <svg class="h-4 w-4 text-ink-muted" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    Export Day to CSV
                </a>
            </div>
        </div>

        <!-- Filter Toolbar -->
        <div class="rounded-2xl border border-border bg-white p-5 shadow-xs">
            <form @submit.prevent="applyFilters" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
                <!-- Date Filter -->
                <div>
                    <label class="block text-xs font-semibold text-ink-muted mb-1.5 uppercase">Date</label>
                    <input
                        v-model="filterForm.date"
                        type="date"
                        class="w-full rounded-xl border border-border bg-stone px-3.5 py-2 text-sm text-ink focus:border-forest focus:ring-1 focus:ring-forest outline-none"
                    />
                </div>

                <!-- Employee Search -->
                <div>
                    <label class="block text-xs font-semibold text-ink-muted mb-1.5 uppercase">Employee</label>
                    <input
                        v-model="filterForm.search"
                        type="text"
                        placeholder="Search name or ID..."
                        class="w-full rounded-xl border border-border bg-stone px-3.5 py-2 text-sm text-ink focus:border-forest focus:ring-1 focus:ring-forest outline-none"
                    />
                </div>

                <!-- Department -->
                <div>
                    <label class="block text-xs font-semibold text-ink-muted mb-1.5 uppercase">Department</label>
                    <select
                        v-model="filterForm.department"
                        class="w-full rounded-xl border border-border bg-stone px-3.5 py-2 text-sm text-ink focus:border-forest focus:ring-1 focus:ring-forest outline-none"
                    >
                        <option value="">All Departments</option>
                        <option v-for="dept in departments" :key="dept.id" :value="dept.id">
                            {{ dept.name }}
                        </option>
                    </select>
                </div>

                <!-- Status -->
                <div>
                    <label class="block text-xs font-semibold text-ink-muted mb-1.5 uppercase">Status</label>
                    <select
                        v-model="filterForm.status"
                        class="w-full rounded-xl border border-border bg-stone px-3.5 py-2 text-sm text-ink focus:border-forest focus:ring-1 focus:ring-forest outline-none"
                    >
                        <option value="all">All Statuses</option>
                        <option value="present">Present (On-time)</option>
                        <option value="late">Late Arrival</option>
                        <option value="incomplete">Incomplete (No checkout)</option>
                    </select>
                </div>

                <!-- Filter Actions -->
                <div class="flex items-end gap-2">
                    <button
                        type="submit"
                        class="flex-1 rounded-xl bg-forest px-4 py-2 text-sm font-semibold text-white hover:bg-forest/90 transition-colors"
                    >
                        Filter
                    </button>
                    <button
                        type="button"
                        class="rounded-xl border border-border px-3 py-2 text-sm font-medium text-ink-muted hover:text-ink hover:bg-stone transition-colors"
                        @click="resetFilters"
                    >
                        Reset
                    </button>
                </div>
            </form>
        </div>

        <!-- Attendance Records Table -->
        <div class="rounded-2xl border border-border bg-white shadow-xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-stone border-b border-border text-xs font-semibold text-ink-muted uppercase tracking-wider">
                        <tr>
                            <th class="px-5 py-3.5">Employee</th>
                            <th class="px-5 py-3.5">Department</th>
                            <th class="px-5 py-3.5">Check-In</th>
                            <th class="px-5 py-3.5">Check-Out</th>
                            <th class="px-5 py-3.5">Duration</th>
                            <th class="px-5 py-3.5">Status</th>
                            <th class="px-5 py-3.5">Verification</th>
                            <th class="px-5 py-3.5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr v-for="record in records.data" :key="record.id" class="hover:bg-stone/50 transition-colors">
                            <td class="px-5 py-4">
                                <div class="font-semibold text-ink">{{ record.employee_name }}</div>
                                <div class="text-xs text-ink-muted font-mono">{{ record.employee_number }} • {{ record.position }}</div>
                            </td>
                            <td class="px-5 py-4 text-ink-muted">
                                {{ record.department }}
                            </td>
                            <td class="px-5 py-4 font-medium text-ink">
                                {{ record.check_in }}
                            </td>
                            <td class="px-5 py-4 font-medium text-ink">
                                {{ record.check_out }}
                            </td>
                            <td class="px-5 py-4 text-ink-muted">
                                {{ record.duration }}
                            </td>
                            <td class="px-5 py-4">
                                <span
                                    class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold"
                                    :class="record.status === 'late' ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800'"
                                >
                                    {{ record.status === 'late' ? 'Late' : 'Present' }}
                                </span>
                            </td>
                            <td class="px-5 py-4">
                                <div v-if="record.gps_verified" class="inline-flex items-center gap-1.5 text-xs text-emerald-700 bg-emerald-50 px-2.5 py-1 rounded-lg border border-emerald-200">
                                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/></svg>
                                    GPS (±{{ record.accuracy || '10m' }})
                                </div>
                                <div v-else class="text-xs text-ink-muted font-mono">
                                    {{ record.verification_method }}
                                </div>
                                <div v-if="record.adjustments_count > 0" class="text-[11px] text-amber-700 font-medium mt-1">
                                    {{ record.adjustments_count }} manual adjustment(s)
                                </div>
                            </td>
                            <td class="px-5 py-4 text-right">
                                <button
                                    type="button"
                                    class="rounded-lg border border-border px-3 py-1.5 text-xs font-medium text-ink hover:bg-stone transition-colors shadow-2xs"
                                    @click="openAdjustmentModal(record)"
                                >
                                    Correct Record
                                </button>
                            </td>
                        </tr>

                        <tr v-if="!records.data?.length">
                            <td colspan="8" class="px-5 py-12 text-center text-ink-muted">
                                No attendance records found matching this filter criteria.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <div class="p-4 border-t border-border bg-stone/30">
                <PagerLinks :links="records.links" />
            </div>
        </div>

        <!-- Manual Correction Modal -->
        <div v-if="isModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs">
            <div class="bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl border border-border">
                <div class="flex items-center justify-between pb-4 border-b border-border">
                    <h3 class="text-lg font-bold text-ink">Correct Attendance Record</h3>
                    <button
                        type="button"
                        class="text-ink-muted hover:text-ink text-xl font-bold"
                        @click="isModalOpen = false"
                    >
                        ×
                    </button>
                </div>

                <form @submit.prevent="submitAdjustment" class="mt-4 space-y-4">
                    <div class="bg-stone/50 p-3.5 rounded-xl text-xs space-y-1">
                        <div>Employee: <strong class="text-ink">{{ activeRecord?.employee_name }} ({{ activeRecord?.employee_number }})</strong></div>
                        <div>Date: <strong class="text-ink">{{ activeRecord?.date }}</strong></div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-ink-muted mb-1 uppercase">Check-In Time (HH:MM)</label>
                            <input
                                v-model="adjustForm.check_in_time"
                                type="time"
                                class="w-full rounded-xl border border-border bg-stone px-3.5 py-2 text-sm text-ink outline-none"
                            />
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-ink-muted mb-1 uppercase">Check-Out Time (HH:MM)</label>
                            <input
                                v-model="adjustForm.check_out_time"
                                type="time"
                                class="w-full rounded-xl border border-border bg-stone px-3.5 py-2 text-sm text-ink outline-none"
                            />
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-ink-muted mb-1 uppercase">Attendance Status</label>
                        <select
                            v-model="adjustForm.status"
                            class="w-full rounded-xl border border-border bg-stone px-3.5 py-2 text-sm text-ink outline-none"
                        >
                            <option value="present">Present (On-time)</option>
                            <option value="late">Late Arrival</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-ink-muted mb-1 uppercase">Reason for Correction (Required for Audit Trail)</label>
                        <textarea
                            v-model="adjustForm.reason"
                            rows="3"
                            required
                            placeholder="e.g. Employee forgot to scan on phone during client reception arrival; verified by HR."
                            class="w-full rounded-xl border border-border bg-stone p-3 text-sm text-ink outline-none"
                        />
                        <div v-if="adjustForm.errors.reason" class="text-xs text-rose-600 mt-1">
                            {{ adjustForm.errors.reason }}
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-3 pt-4 border-t border-border">
                        <button
                            type="button"
                            class="rounded-xl border border-border px-4 py-2 text-sm font-medium text-ink-muted hover:bg-stone"
                            @click="isModalOpen = false"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            :disabled="adjustForm.processing"
                            class="rounded-xl bg-forest px-4 py-2 text-sm font-semibold text-white hover:bg-forest/90 disabled:opacity-50"
                        >
                            Save Audit Correction
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>
