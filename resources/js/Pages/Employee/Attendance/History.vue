<script setup>
import { Head, Link } from '@inertiajs/vue3';
import PagerLinks from '../../../Components/PagerLinks.vue';

const props = defineProps({
    records: Object,
    employee: Object,
});
</script>

<template>
    <Head title="My Attendance History" />

    <div class="max-w-3xl mx-auto space-y-6">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-ink">My Attendance History</h1>
                <p class="text-sm text-ink-muted mt-1">
                    Personal attendance verification log for {{ employee?.name }}.
                </p>
            </div>

            <Link
                href="/employee/attendance"
                class="inline-flex items-center gap-1.5 text-sm font-semibold text-emerald-700 hover:text-emerald-800"
            >
                ← Back to Mobile Check-In
            </Link>
        </div>

        <div class="rounded-3xl border border-border bg-white shadow-xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-stone border-b border-border text-xs font-semibold text-ink-muted uppercase tracking-wider">
                        <tr>
                            <th class="px-5 py-3.5">Date</th>
                            <th class="px-5 py-3.5">Check-In</th>
                            <th class="px-5 py-3.5">Check-Out</th>
                            <th class="px-5 py-3.5">Duration</th>
                            <th class="px-5 py-3.5">Status</th>
                            <th class="px-5 py-3.5 text-right">Verification</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr v-for="r in records.data" :key="r.id" class="hover:bg-stone/50 transition-colors">
                            <td class="px-5 py-4">
                                <div class="font-bold text-ink">{{ r.date }}</div>
                                <div class="text-xs text-ink-muted">{{ r.day }}</div>
                            </td>
                            <td class="px-5 py-4 font-medium text-ink">
                                {{ r.check_in }}
                            </td>
                            <td class="px-5 py-4 font-medium text-ink">
                                {{ r.check_out }}
                            </td>
                            <td class="px-5 py-4 text-ink-muted">
                                {{ r.duration }}
                            </td>
                            <td class="px-5 py-4">
                                <span
                                    class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold"
                                    :class="r.status === 'late' ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800'"
                                >
                                    {{ r.status === 'late' ? 'Late Arrival' : 'On Time' }}
                                </span>
                            </td>
                            <td class="px-5 py-4 text-right">
                                <span class="text-xs text-ink-muted">
                                    {{ r.method === 'reception_qr_gps' ? 'Reception QR + GPS' : r.method }}
                                </span>
                            </td>
                        </tr>

                        <tr v-if="!records.data?.length">
                            <td colspan="6" class="px-5 py-12 text-center text-ink-muted">
                                No attendance records found.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="p-4 border-t border-border bg-stone/30">
                <PagerLinks :links="records.links" />
            </div>
        </div>
    </div>
</template>
