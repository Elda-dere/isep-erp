<script setup>
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';

const props = defineProps({
    stats: Object,
    recentActivity: Array,
    companySettings: Object,
    today: String,
});

const onTimeRate = computed(() => {
    if (!props.stats?.present_today || props.stats.present_today === 0) return 0;
    const onTime = props.stats.present_today - (props.stats.late_today || 0);
    return Math.round((onTime / props.stats.present_today) * 100);
});
</script>

<template>
    <Head title="Attendance Management Dashboard" />

    <div class="space-y-6">
        <!-- Header & Action Toolbar -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-ink">Attendance Management</h1>
                <p class="text-sm text-ink-muted mt-1">
                    Live overview of company workforce presence for <strong class="text-ink">{{ today }}</strong>.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <Link
                    href="/admin/attendance/qr-display"
                    class="inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-emerald-600 to-teal-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:from-emerald-700 hover:to-teal-700 transition-all"
                >
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"/></svg>
                    Reception QR Display
                </Link>

                <Link
                    href="/admin/attendance/records"
                    class="inline-flex items-center gap-2 rounded-xl border border-border bg-white px-4 py-2.5 text-sm font-medium text-ink hover:bg-stone transition-colors shadow-xs"
                >
                    <svg class="h-4 w-4 text-ink-muted" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                    View All Records
                </Link>

                <Link
                    href="/admin/attendance/settings"
                    class="inline-flex items-center gap-2 rounded-xl border border-border bg-white px-4 py-2.5 text-sm font-medium text-ink hover:bg-stone transition-colors shadow-xs"
                >
                    <svg class="h-4 w-4 text-ink-muted" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    Location & Rules
                </Link>
            </div>
        </div>

        <!-- Metric KPI Cards -->
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-4">
            <!-- Total Active Employees -->
            <div class="rounded-2xl border border-border bg-white p-5 shadow-xs">
                <div class="text-xs font-medium text-ink-muted uppercase tracking-wider">Total Staff</div>
                <div class="text-3xl font-extrabold text-ink mt-2">{{ stats?.total_employees || 0 }}</div>
                <div class="text-xs text-ink-muted mt-1">Active workforce</div>
            </div>

            <!-- Present Today -->
            <div class="rounded-2xl border border-emerald-200 bg-emerald-50/50 p-5 shadow-xs">
                <div class="text-xs font-semibold text-emerald-800 uppercase tracking-wider">Present Today</div>
                <div class="text-3xl font-extrabold text-emerald-700 mt-2">{{ stats?.present_today || 0 }}</div>
                <div class="text-xs text-emerald-600 mt-1 font-medium">{{ onTimeRate }}% on-time arrival</div>
            </div>

            <!-- Absent Today -->
            <div class="rounded-2xl border border-rose-200 bg-rose-50/50 p-5 shadow-xs">
                <div class="text-xs font-semibold text-rose-800 uppercase tracking-wider">Not Yet In</div>
                <div class="text-3xl font-extrabold text-rose-700 mt-2">{{ stats?.absent_today || 0 }}</div>
                <div class="text-xs text-rose-600 mt-1">Awaiting check-in</div>
            </div>

            <!-- Late Arrivals -->
            <div class="rounded-2xl border border-amber-200 bg-amber-50/50 p-5 shadow-xs">
                <div class="text-xs font-semibold text-amber-800 uppercase tracking-wider">Late Arrivals</div>
                <div class="text-3xl font-extrabold text-amber-700 mt-2">{{ stats?.late_today || 0 }}</div>
                <div class="text-xs text-amber-600 mt-1">After {{ companySettings?.working_start_time }}</div>
            </div>

            <!-- Checked Out -->
            <div class="rounded-2xl border border-blue-200 bg-blue-50/50 p-5 shadow-xs">
                <div class="text-xs font-semibold text-blue-800 uppercase tracking-wider">Checked Out</div>
                <div class="text-3xl font-extrabold text-blue-700 mt-2">{{ stats?.checked_out || 0 }}</div>
                <div class="text-xs text-blue-600 mt-1">Completed day</div>
            </div>

            <!-- Incomplete / Working Now -->
            <div class="rounded-2xl border border-indigo-200 bg-indigo-50/50 p-5 shadow-xs">
                <div class="text-xs font-semibold text-indigo-800 uppercase tracking-wider">In Office Now</div>
                <div class="text-3xl font-extrabold text-indigo-700 mt-2">{{ stats?.incomplete || 0 }}</div>
                <div class="text-xs text-indigo-600 mt-1">Currently working</div>
            </div>
        </div>

        <!-- Office Policy Banner -->
        <div class="rounded-2xl border border-border bg-white p-5 shadow-xs flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div class="flex items-center gap-4">
                <div class="h-12 w-12 rounded-xl bg-emerald-100 text-emerald-700 flex items-center justify-center">
                    <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                </div>
                <div>
                    <h3 class="font-bold text-ink">{{ companySettings?.company_name }} Perimeter</h3>
                    <p class="text-xs text-ink-muted mt-0.5">
                        Allowed Geofence Radius: <strong class="text-ink">{{ companySettings?.allowed_radius }}m</strong> •
                        Working Hours: <strong class="text-ink">{{ companySettings?.working_start_time }} - {{ companySettings?.working_end_time }}</strong> •
                        Grace Period: <strong class="text-ink">{{ companySettings?.late_grace_period }} mins</strong>
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-2">
                <Link
                    href="/admin/attendance/reports"
                    class="rounded-xl border border-border px-3.5 py-2 text-xs font-semibold text-ink hover:bg-stone transition-colors"
                >
                    Attendance Reports & Exports
                </Link>
                <Link
                    href="/admin/attendance/settings"
                    class="rounded-xl bg-forest px-3.5 py-2 text-xs font-semibold text-white hover:bg-forest/90 transition-colors"
                >
                    Edit Location
                </Link>
            </div>
        </div>

        <!-- Live Activity Feed Table -->
        <div class="rounded-2xl border border-border bg-white shadow-xs overflow-hidden">
            <div class="p-5 border-b border-border flex items-center justify-between">
                <div>
                    <h2 class="text-base font-bold text-ink">Recent Attendance Activity</h2>
                    <p class="text-xs text-ink-muted mt-0.5">Latest employee check-ins and check-outs recorded today</p>
                </div>

                <Link
                    href="/admin/attendance/records"
                    class="text-xs font-semibold text-emerald-700 hover:text-emerald-800"
                >
                    View All →
                </Link>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-stone border-b border-border text-xs font-semibold text-ink-muted uppercase tracking-wider">
                        <tr>
                            <th class="px-5 py-3">Employee</th>
                            <th class="px-5 py-3">Department</th>
                            <th class="px-5 py-3">Check-In</th>
                            <th class="px-5 py-3">Check-Out</th>
                            <th class="px-5 py-3">Duration</th>
                            <th class="px-5 py-3">Status</th>
                            <th class="px-5 py-3">Verification</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr v-for="act in recentActivity" :key="act.id" class="hover:bg-stone/50 transition-colors">
                            <td class="px-5 py-3.5">
                                <div class="font-semibold text-ink">{{ act.employee_name }}</div>
                                <div class="text-xs text-ink-muted font-mono">{{ act.employee_number }}</div>
                            </td>
                            <td class="px-5 py-3.5 text-ink-muted">
                                {{ act.department }}
                            </td>
                            <td class="px-5 py-3.5 font-medium text-ink">
                                {{ act.check_in }}
                            </td>
                            <td class="px-5 py-3.5 font-medium text-ink">
                                {{ act.check_out || '—' }}
                            </td>
                            <td class="px-5 py-3.5 text-ink-muted">
                                {{ act.duration }}
                            </td>
                            <td class="px-5 py-3.5">
                                <span
                                    class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold"
                                    :class="act.status === 'late' ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800'"
                                >
                                    {{ act.status === 'late' ? 'Late Arrival' : 'On Time' }}
                                </span>
                            </td>
                            <td class="px-5 py-3.5">
                                <span class="inline-flex items-center gap-1.5 text-xs text-ink-muted">
                                    <svg class="h-3.5 w-3.5 text-emerald-600" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                    GPS Verified
                                </span>
                            </td>
                        </tr>

                        <tr v-if="!recentActivity?.length">
                            <td colspan="7" class="px-5 py-10 text-center text-sm text-ink-muted">
                                No attendance records logged yet today.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>
