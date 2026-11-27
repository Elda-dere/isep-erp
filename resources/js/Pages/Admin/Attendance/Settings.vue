<script setup>
import { reactive, ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';

const props = defineProps({
    settings: Object,
    timezones: Array,
});

const isDetectingGps = ref(false);
const gpsNotice = ref('');

const form = useForm({
    company_name: props.settings.company_name,
    latitude: props.settings.latitude,
    longitude: props.settings.longitude,
    allowed_radius: props.settings.allowed_radius,
    working_start_time: props.settings.working_start_time,
    working_end_time: props.settings.working_end_time,
    late_grace_period: props.settings.late_grace_period,
    timezone: props.settings.timezone,
    qr_expiration_seconds: props.settings.qr_expiration_seconds,
    require_gps: props.settings.require_gps,
    require_network: props.settings.require_network,
    is_active: props.settings.is_active,
});

function detectCurrentLocation() {
    if (!navigator.geolocation) {
        gpsNotice.value = 'Geolocation is not supported by your browser.';
        return;
    }

    isDetectingGps.value = true;
    gpsNotice.value = 'Acquiring GPS fix...';

    navigator.geolocation.getCurrentPosition(
        (pos) => {
            form.latitude = Number(pos.coords.latitude.toFixed(7));
            form.longitude = Number(pos.coords.longitude.toFixed(7));
            gpsNotice.value = `Location captured (accuracy ±${Math.round(pos.coords.accuracy)}m)`;
            isDetectingGps.value = false;
        },
        (err) => {
            gpsNotice.value = `GPS Error: ${err.message}`;
            isDetectingGps.value = false;
        },
        { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 }
    );
}

function saveSettings() {
    form.post('/admin/attendance/settings', {
        preserveScroll: true,
    });
}
</script>

<template>
    <Head title="Company Attendance Location & Rules" />

    <div class="max-w-4xl mx-auto space-y-6">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-ink">Company Attendance Location & Rules</h1>
            <p class="text-sm text-ink-muted mt-1">
                Configure registered office coordinates, allowed check-in geofence, and working hours.
            </p>
        </div>

        <form @submit.prevent="saveSettings" class="space-y-6">
            <!-- 1. Registered Office Location & Geofence -->
            <div class="rounded-2xl border border-border bg-white p-6 shadow-xs space-y-5">
                <div class="flex items-center justify-between border-b border-border pb-3">
                    <div>
                        <h2 class="text-base font-bold text-ink">1. Physical Office Coordinates</h2>
                        <p class="text-xs text-ink-muted">Employees must be within this perimeter to check in.</p>
                    </div>

                    <button
                        type="button"
                        class="inline-flex items-center gap-2 rounded-xl border border-border bg-stone px-3.5 py-1.5 text-xs font-semibold text-ink hover:bg-stone/80 transition-colors"
                        :disabled="isDetectingGps"
                        @click="detectCurrentLocation"
                    >
                        <svg class="h-4 w-4 text-emerald-600" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                        Use My Current Device GPS
                    </button>
                </div>

                <div v-if="gpsNotice" class="text-xs text-emerald-700 bg-emerald-50 p-2.5 rounded-lg border border-emerald-200">
                    {{ gpsNotice }}
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-ink-muted mb-1 uppercase">Location Name</label>
                        <input
                            v-model="form.company_name"
                            type="text"
                            required
                            class="w-full rounded-xl border border-border bg-stone px-3.5 py-2 text-sm text-ink outline-none focus:border-forest"
                        />
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-ink-muted mb-1 uppercase">Allowed Radius (Meters)</label>
                        <input
                            v-model.number="form.allowed_radius"
                            type="number"
                            min="10"
                            max="5000"
                            required
                            class="w-full rounded-xl border border-border bg-stone px-3.5 py-2 text-sm text-ink outline-none focus:border-forest"
                        />
                        <span class="text-[11px] text-ink-muted mt-1 block">Default 100m. Accounts for indoor reception positioning.</span>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-ink-muted mb-1 uppercase">Office Latitude</label>
                        <input
                            v-model.number="form.latitude"
                            type="number"
                            step="0.0000001"
                            required
                            class="w-full rounded-xl border border-border bg-stone px-3.5 py-2 text-sm text-ink outline-none focus:border-forest font-mono"
                        />
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-ink-muted mb-1 uppercase">Office Longitude</label>
                        <input
                            v-model.number="form.longitude"
                            type="number"
                            step="0.0000001"
                            required
                            class="w-full rounded-xl border border-border bg-stone px-3.5 py-2 text-sm text-ink outline-none focus:border-forest font-mono"
                        />
                    </div>
                </div>
            </div>

            <!-- 2. Working Hours & Late Thresholds -->
            <div class="rounded-2xl border border-border bg-white p-6 shadow-xs space-y-5">
                <div class="border-b border-border pb-3">
                    <h2 class="text-base font-bold text-ink">2. Working Hours & Attendance Rules</h2>
                    <p class="text-xs text-ink-muted">Define company shift schedules and grace intervals for late marking.</p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-ink-muted mb-1 uppercase">Workday Start (HH:MM)</label>
                        <input
                            v-model="form.working_start_time"
                            type="time"
                            required
                            class="w-full rounded-xl border border-border bg-stone px-3.5 py-2 text-sm text-ink outline-none focus:border-forest"
                        />
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-ink-muted mb-1 uppercase">Workday End (HH:MM)</label>
                        <input
                            v-model="form.working_end_time"
                            type="time"
                            required
                            class="w-full rounded-xl border border-border bg-stone px-3.5 py-2 text-sm text-ink outline-none focus:border-forest"
                        />
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-ink-muted mb-1 uppercase">Late Grace Period (Mins)</label>
                        <input
                            v-model.number="form.late_grace_period"
                            type="number"
                            min="0"
                            max="120"
                            required
                            class="w-full rounded-xl border border-border bg-stone px-3.5 py-2 text-sm text-ink outline-none focus:border-forest"
                        />
                        <span class="text-[11px] text-ink-muted mt-1 block">Late marked after start time + grace period.</span>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-ink-muted mb-1 uppercase">QR Rotation Window (Seconds)</label>
                        <input
                            v-model.number="form.qr_expiration_seconds"
                            type="number"
                            min="10"
                            max="300"
                            required
                            class="w-full rounded-xl border border-border bg-stone px-3.5 py-2 text-sm text-ink outline-none focus:border-forest"
                        />
                        <span class="text-[11px] text-ink-muted mt-1 block">Default 30 seconds for anti-photo replay protection.</span>
                    </div>

                    <div class="sm:col-span-2">
                        <label class="block text-xs font-semibold text-ink-muted mb-1 uppercase">Company Timezone</label>
                        <select
                            v-model="form.timezone"
                            class="w-full rounded-xl border border-border bg-stone px-3.5 py-2 text-sm text-ink outline-none focus:border-forest"
                        >
                            <option v-for="tz in timezones" :key="tz" :value="tz">{{ tz }}</option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- 3. Policy Toggles -->
            <div class="rounded-2xl border border-border bg-white p-6 shadow-xs space-y-4">
                <div class="border-b border-border pb-3">
                    <h2 class="text-base font-bold text-ink">3. Verification Security Controls</h2>
                    <p class="text-xs text-ink-muted">Activate or enforce required check-in checks.</p>
                </div>

                <div class="space-y-4">
                    <label class="flex items-center gap-3 cursor-pointer">
                        <input
                            v-model="form.require_gps"
                            type="checkbox"
                            class="h-5 w-5 rounded-md border-border text-forest focus:ring-forest"
                        />
                        <div>
                            <div class="text-sm font-semibold text-ink">Enforce Smartphone GPS Location Verification</div>
                            <div class="text-xs text-ink-muted">Reject any check-in submitted outside the {{ form.allowed_radius }}m perimeter.</div>
                        </div>
                    </label>

                    <label class="flex items-center gap-3 cursor-pointer">
                        <input
                            v-model="form.require_network"
                            type="checkbox"
                            class="h-5 w-5 rounded-md border-border text-forest focus:ring-forest"
                        />
                        <div>
                            <div class="text-sm font-semibold text-ink">Enforce Approved Office Wi-Fi Network Check</div>
                            <div class="text-xs text-ink-muted">Require connection through approved office subnet IP ranges.</div>
                        </div>
                    </label>

                    <label class="flex items-center gap-3 cursor-pointer">
                        <input
                            v-model="form.is_active"
                            type="checkbox"
                            class="h-5 w-5 rounded-md border-border text-forest focus:ring-forest"
                        />
                        <div>
                            <div class="text-sm font-semibold text-ink">Enable Attendance Check-In Module</div>
                            <div class="text-xs text-ink-muted">When disabled, all new check-ins are temporarily rejected.</div>
                        </div>
                    </label>
                </div>
            </div>

            <div class="flex items-center justify-end gap-4">
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="rounded-xl bg-forest px-6 py-2.5 text-sm font-bold text-white shadow-xs hover:bg-forest/90 transition-all disabled:opacity-50"
                >
                    Save All Location & Rules Settings
                </button>
            </div>
        </form>
    </div>
</template>
