<script setup>
import { reactive } from 'vue';
import { Head, router } from '@inertiajs/vue3';

const props = defineProps({
    metrics: Object,
    departmentSummaries: Array,
    departments: Array,
    filters: Object,
});

const filterForm = reactive({
    start_date: props.filters?.start_date,
    end_date: props.filters?.end_date,
    department: props.filters?.department || '',
});

function applyFilter() {
    router.get('/admin/attendance/reports', filterForm, {
        preserveState: true,
        replace: true,
    });
}
</script>

<template>
    <Head title="Attendance Reports & Summary" />

    <div class="space-y-6">
        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-ink">Attendance Reports & Analysis</h1>
                <p class="text-sm text-ink-muted mt-1">Aggregated statistics, department presence, and exportable logs.</p>
            </div>

            <div>
                <a
                    :href="`/admin/attendance/export?start_date=${filterForm.start_date}&end_date=${filterForm.end_date}&department=${filterForm.department}`"
                    class="inline-flex items-center gap-2 rounded-xl bg-forest px-4 py-2.5 text-sm font-semibold text-white hover:bg-forest/90 transition-colors shadow-xs"
                >
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    Export Full Report (CSV)
                </a>
            </div>
        </div>

        <!-- Filter Bar -->
        <div class="rounded-2xl border border-border bg-white p-5 shadow-xs">
            <form @submit.prevent="applyFilter" class="grid grid-cols-1 sm:grid-cols-4 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-ink-muted mb-1.5 uppercase">From Date</label>
                    <input
                        v-model="filterForm.start_date"
                        type="date"
                        class="w-full rounded-xl border border-border bg-stone px-3.5 py-2 text-sm text-ink outline-none"
                    />
                </div>

                <div>
                    <label class="block text-xs font-semibold text-ink-muted mb-1.5 uppercase">To Date</label>
                    <input
                        v-model="filterForm.end_date"
                        type="date"
                        class="w-full rounded-xl border border-border bg-stone px-3.5 py-2 text-sm text-ink outline-none"
                    />
                </div>

                <div>
                    <label class="block text-xs font-semibold text-ink-muted mb-1.5 uppercase">Department</label>
                    <select
                        v-model="filterForm.department"
                        class="w-full rounded-xl border border-border bg-stone px-3.5 py-2 text-sm text-ink outline-none"
                    >
                        <option value="">All Departments</option>
                        <option v-for="d in departments" :key="d.id" :value="d.id">{{ d.name }}</option>
                    </select>
                </div>

                <div class="flex items-end">
                    <button
                        type="submit"
                        class="w-full rounded-xl bg-forest px-4 py-2 text-sm font-semibold text-white hover:bg-forest/90 transition-colors"
                    >
                        Update Report
                    </button>
                </div>
            </form>
        </div>

        <!-- Aggregate Metrics -->
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-4">
            <div class="rounded-2xl border border-border bg-white p-5 shadow-xs">
                <div class="text-xs font-semibold text-ink-muted uppercase">Total Attendances</div>
                <div class="text-3xl font-extrabold text-ink mt-2">{{ metrics?.total_records || 0 }}</div>
                <div class="text-xs text-ink-muted mt-1">{{ metrics?.unique_days || 0 }} tracked working days</div>
            </div>

            <div class="rounded-2xl border border-emerald-200 bg-emerald-50/50 p-5 shadow-xs">
                <div class="text-xs font-semibold text-emerald-800 uppercase">On-Time Arrivals</div>
                <div class="text-3xl font-extrabold text-emerald-700 mt-2">{{ metrics?.total_on_time || 0 }}</div>
                <div class="text-xs text-emerald-600 mt-1">Standard shift check-ins</div>
            </div>

            <div class="rounded-2xl border border-amber-200 bg-amber-50/50 p-5 shadow-xs">
                <div class="text-xs font-semibold text-amber-800 uppercase">Late Arrivals</div>
                <div class="text-3xl font-extrabold text-amber-700 mt-2">{{ metrics?.total_late || 0 }}</div>
                <div class="text-xs text-amber-600 mt-1">Beyond grace period</div>
            </div>

            <div class="rounded-2xl border border-rose-200 bg-rose-50/50 p-5 shadow-xs">
                <div class="text-xs font-semibold text-rose-800 uppercase">Missing Check-Outs</div>
                <div class="text-3xl font-extrabold text-rose-700 mt-2">{{ metrics?.missing_check_outs || 0 }}</div>
                <div class="text-xs text-rose-600 mt-1">Incomplete day records</div>
            </div>

            <div class="rounded-2xl border border-blue-200 bg-blue-50/50 p-5 shadow-xs">
                <div class="text-xs font-semibold text-blue-800 uppercase">Total Hours Worked</div>
                <div class="text-3xl font-extrabold text-blue-700 mt-2">{{ metrics?.total_hours_worked || 0 }}h</div>
                <div class="text-xs text-blue-600 mt-1">Cumulative duration</div>
            </div>
        </div>

        <!-- Department Breakdown Table -->
        <div class="rounded-2xl border border-border bg-white shadow-xs overflow-hidden">
            <div class="p-5 border-b border-border">
                <h2 class="text-base font-bold text-ink">Department Breakdown Summary</h2>
                <p class="text-xs text-ink-muted mt-0.5">Comparative workforce performance by organizational department</p>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-stone border-b border-border text-xs font-semibold text-ink-muted uppercase tracking-wider">
                        <tr>
                            <th class="px-5 py-3.5">Department</th>
                            <th class="px-5 py-3.5">Recorded Days</th>
                            <th class="px-5 py-3.5">On-Time</th>
                            <th class="px-5 py-3.5">Late</th>
                            <th class="px-5 py-3.5">Missing Check-Out</th>
                            <th class="px-5 py-3.5 text-right">Hours Logged</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr v-for="d in departmentSummaries" :key="d.department" class="hover:bg-stone/50 transition-colors">
                            <td class="px-5 py-4 font-semibold text-ink">{{ d.department }}</td>
                            <td class="px-5 py-4 text-ink-muted">{{ d.total_records }}</td>
                            <td class="px-5 py-4 text-emerald-700 font-medium">{{ d.on_time }}</td>
                            <td class="px-5 py-4 text-amber-700 font-medium">{{ d.late }}</td>
                            <td class="px-5 py-4 text-rose-700 font-medium">{{ d.missing_out }}</td>
                            <td class="px-5 py-4 text-right font-mono font-semibold text-ink">{{ d.hours_worked }}h</td>
                        </tr>

                        <tr v-if="!departmentSummaries?.length">
                            <td colspan="6" class="px-5 py-10 text-center text-ink-muted">
                                No records found for the selected period.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
