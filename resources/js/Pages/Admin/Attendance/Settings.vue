<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

const props = defineProps({
    settings: Object,
    timezones: Array,
});

const isDetectingGps = ref(false);
const gpsNotice = ref('');
const searchQuery = ref('');
const isSearching = ref(false);
const searchNotice = ref('');

const form = useForm({
    company_name: props.settings.company_name,
    latitude: Number(props.settings.latitude) || 9.0300000,
    longitude: Number(props.settings.longitude) || 38.7400000,
    allowed_radius: Number(props.settings.allowed_radius) || 100,
    max_gps_accuracy: Number(props.settings.max_gps_accuracy) || 2500,
    working_start_time: props.settings.working_start_time,
    working_end_time: props.settings.working_end_time,
    late_grace_period: props.settings.late_grace_period,
    timezone: props.settings.timezone,
    qr_expiration_seconds: props.settings.qr_expiration_seconds,
    require_gps: props.settings.require_gps,
    require_network: props.settings.require_network,
    is_active: props.settings.is_active,
});

// ─────────────────────────────────────────────────────────────
// Interactive Leaflet Map Setup
// ─────────────────────────────────────────────────────────────
let map = null;
let marker = null;
let circle = null;

function createPinIcon() {
    return L.divIcon({
        className: 'custom-office-pin',
        html: `
            <div style="position: relative; display: flex; align-items: center; justify-content: center; width: 40px; height: 40px;">
                <div style="position: absolute; width: 36px; height: 36px; border-radius: 9999px; background: rgba(16, 185, 129, 0.25); animation: ping 2s cubic-bezier(0, 0, 0.2, 1) infinite;"></div>
                <div style="width: 34px; height: 34px; border-radius: 12px; background: #059669; border: 2.5px solid #ffffff; box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.25); display: flex; align-items: center; justify-content: center; color: white;">
                    <svg style="width: 18px; height: 18px;" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                    </svg>
                </div>
            </div>
        `,
        iconSize: [40, 40],
        iconAnchor: [20, 20],
    });
}

function initMap() {
    const container = document.getElementById('office-map');
    if (!container || map) return;

    const initialLat = form.latitude || 9.0300000;
    const initialLng = form.longitude || 38.7400000;

    map = L.map('office-map', {
        scrollWheelZoom: false,
    }).setView([initialLat, initialLng], 16);

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; OpenStreetMap contributors',
    }).addTo(map);

    // Draggable Marker
    marker = L.marker([initialLat, initialLng], {
        draggable: true,
        icon: createPinIcon(),
    }).addTo(map);

    marker.bindPopup(`<b>${form.company_name || 'Office Location'}</b><br>Drag pin or click anywhere to reposition.`).openPopup();

    // Circular Geofence Perimeter
    circle = L.circle([initialLat, initialLng], {
        radius: form.allowed_radius || 100,
        color: '#059669',
        fillColor: '#10b981',
        fillOpacity: 0.18,
        weight: 2,
    }).addTo(map);

    // Marker Drag event
    marker.on('dragend', (e) => {
        const pos = e.target.getLatLng();
        form.latitude = Number(pos.lat.toFixed(7));
        form.longitude = Number(pos.lng.toFixed(7));
        circle.setLatLng(pos);
        gpsNotice.value = `Office pin moved to: ${form.latitude}, ${form.longitude}`;
    });

    // Map Click event
    map.on('click', (e) => {
        const pos = e.latlng;
        form.latitude = Number(pos.lat.toFixed(7));
        form.longitude = Number(pos.lng.toFixed(7));
        marker.setLatLng(pos);
        circle.setLatLng(pos);
        gpsNotice.value = `Office pin moved to: ${form.latitude}, ${form.longitude}`;
    });
}

// Watch radius changes and resize the circle
watch(() => form.allowed_radius, (newRadius) => {
    if (circle) {
        circle.setRadius(Number(newRadius) || 100);
    }
});

// Watch manual coordinate inputs and reposition the marker
watch([() => form.latitude, () => form.longitude], ([newLat, newLon]) => {
    if (!map || !marker || !circle) return;
    const lat = Number(newLat);
    const lon = Number(newLon);
    if (!isNaN(lat) && !isNaN(lon)) {
        const latLng = [lat, lon];
        marker.setLatLng(latLng);
        circle.setLatLng(latLng);
    }
});

// Search Address or Landmark via OpenStreetMap Nominatim
async function searchAddress() {
    const q = searchQuery.value.trim();
    if (!q) return;

    isSearching.value = true;
    searchNotice.value = '';

    try {
        const response = await fetch(`https://nominatim.openstreetmap.org/search?format=json&q=${encodeURIComponent(q)}&limit=1`);
        const data = await response.json();

        if (data && data.length > 0) {
            const lat = Number(parseFloat(data[0].lat).toFixed(7));
            const lon = Number(parseFloat(data[0].lon).toFixed(7));
            form.latitude = lat;
            form.longitude = lon;

            if (map && marker && circle) {
                map.setView([lat, lon], 17);
                marker.setLatLng([lat, lon]);
                circle.setLatLng([lat, lon]);
            }
            searchNotice.value = `Found: ${data[0].display_name}`;
        } else {
            searchNotice.value = 'Location not found. Try searching a city, street, or nearby landmark.';
        }
    } catch (err) {
        searchNotice.value = 'Search failed. Please check your internet connection.';
    } finally {
        isSearching.value = false;
    }
}

// Acquire Device GPS for Admin
function detectCurrentLocation() {
    if (!navigator.geolocation) {
        gpsNotice.value = 'Geolocation is not supported by your browser.';
        return;
    }

    isDetectingGps.value = true;
    gpsNotice.value = 'Acquiring device GPS coordinates...';

    navigator.geolocation.getCurrentPosition(
        (pos) => {
            const lat = Number(pos.coords.latitude.toFixed(7));
            const lon = Number(pos.coords.longitude.toFixed(7));
            form.latitude = lat;
            form.longitude = lon;
            gpsNotice.value = `Office location set to your current device coordinates (±${Math.round(pos.coords.accuracy)}m accuracy)`;
            isDetectingGps.value = false;

            if (map && marker && circle) {
                map.setView([lat, lon], 17);
                marker.setLatLng([lat, lon]);
                circle.setLatLng([lat, lon]);
                marker.openPopup();
            }
        },
        (err) => {
            gpsNotice.value = `GPS Error: ${err.message}`;
            isDetectingGps.value = false;
        },
        { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 }
    );
}

function setRadiusPreset(radius) {
    form.allowed_radius = radius;
}

function setAccuracyPreset(acc) {
    form.max_gps_accuracy = acc;
}

function saveSettings() {
    form.post('/admin/attendance/settings', {
        preserveScroll: true,
    });
}

onMounted(() => {
    nextTick(() => {
        initMap();
    });
});

onBeforeUnmount(() => {
    if (map) {
        map.remove();
        map = null;
    }
});
</script>

<template>
    <Head title="Company Attendance Location & Rules" />

    <div class="max-w-4xl mx-auto space-y-6 pb-12">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-ink">Company Attendance Location & Rules</h1>
            <p class="text-sm text-ink-muted mt-1">
                Configure registered office coordinates, allowed check-in geofence, and GPS accuracy tolerances.
            </p>
        </div>

        <form @submit.prevent="saveSettings" class="space-y-6">
            <!-- 1. Registered Office Location & Geofence -->
            <div class="rounded-2xl border border-border bg-white p-6 shadow-xs space-y-5">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between border-b border-border pb-3 gap-3">
                    <div>
                        <h2 class="text-base font-bold text-ink">1. Physical Office Coordinates & Map</h2>
                        <p class="text-xs text-ink-muted">Click or drag the marker to position your office. Employees must be within this perimeter.</p>
                    </div>

                    <button
                        type="button"
                        class="inline-flex items-center gap-2 rounded-xl border border-border bg-stone px-3.5 py-1.5 text-xs font-semibold text-ink hover:bg-stone/80 transition-colors shrink-0"
                        :disabled="isDetectingGps"
                        @click="detectCurrentLocation"
                    >
                        <svg class="h-4 w-4 text-emerald-600" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                        Set Office to My Current Device GPS
                    </button>
                </div>

                <!-- Address Search Bar -->
                <div class="flex gap-2">
                    <div class="relative flex-1">
                        <input
                            v-model="searchQuery"
                            type="text"
                            placeholder="Search address, district or landmark (e.g. Bole, Addis Ababa)..."
                            class="w-full rounded-xl border border-border bg-stone px-3.5 py-2 text-xs text-ink outline-none focus:border-forest"
                            @keyup.enter.prevent="searchAddress"
                        />
                    </div>
                    <button
                        type="button"
                        class="rounded-xl bg-slate-900 hover:bg-slate-800 text-white px-4 py-2 text-xs font-semibold transition"
                        :disabled="isSearching"
                        @click="searchAddress"
                    >
                        {{ isSearching ? 'Searching...' : 'Search' }}
                    </button>
                </div>

                <div v-if="searchNotice" class="text-xs text-blue-800 bg-blue-50 p-2.5 rounded-lg border border-blue-200">
                    {{ searchNotice }}
                </div>

                <div v-if="gpsNotice" class="text-xs text-emerald-800 bg-emerald-50 p-2.5 rounded-lg border border-emerald-200">
                    {{ gpsNotice }}
                </div>

                <!-- 🗺️ Interactive Map Container -->
                <div class="rounded-2xl border-2 border-border overflow-hidden shadow-inner relative">
                    <div id="office-map" class="h-80 w-full z-0" />
                    
                    <div class="absolute bottom-3 left-3 right-3 bg-white/90 backdrop-blur-sm p-2.5 rounded-xl border border-border text-[11px] text-ink flex items-center justify-between pointer-events-none z-10 shadow-sm">
                        <div class="flex items-center gap-2">
                            <span class="h-2.5 w-2.5 rounded-full bg-emerald-500 animate-pulse" />
                            <span class="font-bold">Active Geofence:</span>
                            <span>{{ form.latitude }}, {{ form.longitude }}</span>
                        </div>
                        <div class="font-bold text-emerald-800">
                            Perimeter: {{ form.allowed_radius }}m Radius
                        </div>
                    </div>
                </div>

                <!-- Coordinates Inputs & Radius Presets -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-2">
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
                        <div class="flex items-center justify-between mb-1">
                            <label class="text-xs font-semibold text-ink-muted uppercase">Allowed Perimeter Radius</label>
                            <span class="text-xs font-bold text-emerald-700">{{ form.allowed_radius }} meters</span>
                        </div>
                        <input
                            v-model.number="form.allowed_radius"
                            type="number"
                            min="10"
                            max="5000"
                            required
                            class="w-full rounded-xl border border-border bg-stone px-3.5 py-2 text-sm text-ink outline-none focus:border-forest"
                        />
                        <!-- Radius Quick Presets -->
                        <div class="flex items-center gap-1.5 mt-2 flex-wrap">
                            <span class="text-[10px] text-ink-muted font-medium">Presets:</span>
                            <button
                                v-for="r in [50, 100, 250, 500, 1000, 2500]"
                                :key="r"
                                type="button"
                                class="px-2 py-0.5 rounded-md text-[11px] font-semibold border transition"
                                :class="form.allowed_radius === r ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-stone border-border text-ink hover:bg-stone/80'"
                                @click="setRadiusPreset(r)"
                            >
                                {{ r }}m
                            </button>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-ink-muted mb-1 uppercase">Office Latitude (Editable on Map)</label>
                        <input
                            v-model.number="form.latitude"
                            type="number"
                            step="0.0000001"
                            required
                            class="w-full rounded-xl border border-border bg-stone px-3.5 py-2 text-sm text-ink outline-none focus:border-forest font-mono"
                        />
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-ink-muted mb-1 uppercase">Office Longitude (Editable on Map)</label>
                        <input
                            v-model.number="form.longitude"
                            type="number"
                            step="0.0000001"
                            required
                            class="w-full rounded-xl border border-border bg-stone px-3.5 py-2 text-sm text-ink outline-none focus:border-forest font-mono"
                        />
                    </div>
                </div>

                <!-- 🎯 GPS Accuracy Tolerance (Solves Phone Approximation / Coarse Location) -->
                <div class="rounded-xl border border-amber-200 bg-amber-50/60 p-4 space-y-2 mt-2">
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="text-xs font-bold text-amber-900 uppercase tracking-wider">
                                GPS Accuracy Margin Tolerance
                            </h3>
                            <p class="text-xs text-amber-800 mt-0.5">
                                Smartphones indoors often provide approximate cell-tower / network locations (500m–2500m). Set the maximum margin of error to accept.
                            </p>
                        </div>
                        <span class="text-xs font-bold text-amber-900 font-mono bg-amber-100 px-2 py-1 rounded-lg border border-amber-300">
                            ±{{ form.max_gps_accuracy }}m
                        </span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                        <div>
                            <select
                                v-model.number="form.max_gps_accuracy"
                                class="w-full rounded-xl border border-amber-300 bg-white px-3 py-2 text-xs font-semibold text-ink outline-none focus:border-forest"
                            >
                                <option :value="2500">Permissive / Approximate (±2500m) — Recommended for Mobile Testing</option>
                                <option :value="1000">Standard Office (±1000m) — Balanced indoor tolerance</option>
                                <option :value="500">Enhanced Precision (±500m)</option>
                                <option :value="250">Strict High Precision (±250m) — Direct satellite GPS only</option>
                            </select>
                        </div>

                        <div class="flex items-center gap-1.5 flex-wrap">
                            <span class="text-[10px] text-amber-900 font-medium">Quick select:</span>
                            <button
                                v-for="acc in [250, 500, 1000, 2500, 3500]"
                                :key="acc"
                                type="button"
                                class="px-2 py-0.5 rounded-md text-[11px] font-semibold border transition"
                                :class="form.max_gps_accuracy === acc ? 'bg-amber-700 text-white border-amber-700' : 'bg-white border-amber-300 text-amber-900 hover:bg-amber-100'"
                                @click="setAccuracyPreset(acc)"
                            >
                                ±{{ acc }}m
                            </button>
                        </div>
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
                            <div class="text-xs text-ink-muted">Compare employee device location to the office geofence on the map and reject scans outside {{ form.allowed_radius }}m.</div>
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
