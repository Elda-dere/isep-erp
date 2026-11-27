<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import QRCode from 'qrcode';

const props = defineProps({
    session: Object,
    company: Object,
    localIp: String,
    availableIps: Array,
});

const token = ref(props.session?.token || '');
const sessionId = ref(props.session?.session_id || 0);
const secondsLeft = ref(props.session?.seconds_remaining || 30);
const maxSeconds = ref(props.company?.expiration_seconds || 30);
const isActive = ref(props.session?.is_active ?? true);
const isRotating = ref(false);
const qrDataUrl = ref('');
const drawError = ref(false);
const isFullscreen = ref(false);
const displayContainer = ref(null);
const currentServerClock = ref('');

// Host selection: default to secure HTTPS local IP so phone camera scans open in secure context
const selectedHost = ref(props.localIp ? `https://${props.localIp}` : (typeof window !== 'undefined' ? `${window.location.protocol}//${window.location.host}` : 'https://isep-erp.test'));

const checkInUrl = computed(() => {
    const base = selectedHost.value.replace(/\/+$/, '');
    return `${base}/attendance/check-in?token=${token.value}`;
});

let timerInterval = null;
let clockInterval = null;

function updateClock() {
    const d = new Date();
    currentServerClock.value = d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: true });
}

async function renderQrCode() {
    if (!token.value) return;
    try {
        qrDataUrl.value = await QRCode.toDataURL(checkInUrl.value, {
            width: 380,
            margin: 2,
            errorCorrectionLevel: 'H',
            color: {
                dark: '#0F172A',
                light: '#FFFFFF',
            },
        });
        drawError.value = false;
    } catch (e) {
        drawError.value = true;
    }
}

async function fetchNextSession() {
    if (isRotating.value) return;
    isRotating.value = true;

    try {
        const response = await fetch('/admin/attendance/qr-new', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
            },
        });

        if (response.ok) {
            const data = await response.json();
            token.value = data.token;
            sessionId.value = data.session_id;
            secondsLeft.value = data.seconds_remaining;
            maxSeconds.value = data.seconds_remaining;
            isActive.value = true;
            await renderQrCode();
        }
    } catch (err) {
        console.error('Failed to rotate QR session:', err);
    } finally {
        isRotating.value = false;
    }
}

async function deactivateSession() {
    if (!sessionId.value) return;
    try {
        const response = await fetch('/admin/attendance/qr-deactivate', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
            },
            body: JSON.stringify({ session_id: sessionId.value }),
        });

        if (response.ok) {
            isActive.value = false;
            qrDataUrl.value = '';
        }
    } catch (err) {
        console.error('Failed to deactivate QR session:', err);
    }
}

function startCountdown() {
    if (timerInterval) clearInterval(timerInterval);

    timerInterval = setInterval(() => {
        if (!isActive.value) return;

        if (secondsLeft.value > 1) {
            secondsLeft.value--;
        } else {
            secondsLeft.value = 0;
            fetchNextSession();
        }
    }, 1000);
}

function toggleFullscreen() {
    if (!document.fullscreenElement) {
        displayContainer.value?.requestFullscreen().catch(err => {
            console.error('Fullscreen request error:', err);
        });
        isFullscreen.value = true;
    } else {
        document.exitFullscreen();
        isFullscreen.value = false;
    }
}

onMounted(async () => {
    updateClock();
    clockInterval = setInterval(updateClock, 1000);

    // Initial fetch if token wasn't provided directly in SSR
    if (!token.value) {
        await fetchNextSession();
    } else {
        await renderQrCode();
    }

    startCountdown();

    document.addEventListener('fullscreenchange', () => {
        isFullscreen.value = !!document.fullscreenElement;
    });
});

onBeforeUnmount(() => {
    if (timerInterval) clearInterval(timerInterval);
    if (clockInterval) clearInterval(clockInterval);
});

watch(selectedHost, renderQrCode);

const progressPercent = computed(() => {
    if (!maxSeconds.value) return 0;
    return Math.round((secondsLeft.value / maxSeconds.value) * 100);
});
</script>

<template>
    <Head :title="`${company?.name || 'Company'} — Reception Attendance QR`" />

    <div
        ref="displayContainer"
        class="min-h-screen bg-slate-950 text-slate-100 flex flex-col justify-between p-6 sm:p-10 select-none transition-colors"
    >
        <!-- Top Reception Header -->
        <header class="flex flex-wrap items-center justify-between gap-4 border-b border-slate-800/80 pb-6">
            <div class="flex items-center gap-4">
                <div class="h-14 w-14 rounded-2xl bg-gradient-to-br from-emerald-500 to-teal-700 flex items-center justify-center text-white font-bold text-2xl shadow-lg shadow-emerald-500/20">
                    ERP
                </div>
                <div>
                    <div class="flex items-center gap-2">
                        <span class="inline-block h-2.5 w-2.5 rounded-full" :class="isActive ? 'bg-emerald-400 animate-pulse' : 'bg-rose-500'" />
                        <span class="text-xs font-semibold tracking-wider uppercase text-emerald-400">Reception Kiosk Mode</span>
                    </div>
                    <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight text-white">
                        {{ company?.name || 'Company Headquarters' }}
                    </h1>
                </div>
            </div>

            <!-- Real-time Clock & Fullscreen -->
            <div class="flex items-center gap-4">
                <div class="text-right">
                    <div class="text-xs font-medium text-slate-400 uppercase tracking-widest">Office Time ({{ company?.timezone }})</div>
                    <div class="font-mono text-xl sm:text-2xl font-bold text-emerald-400">{{ currentServerClock }}</div>
                </div>

                <button
                    type="button"
                    class="rounded-xl border border-slate-700 bg-slate-900/80 hover:bg-slate-800 p-3 text-slate-300 hover:text-white transition-colors"
                    title="Toggle Fullscreen (F11)"
                    @click="toggleFullscreen"
                >
                    <svg v-if="!isFullscreen" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5v-4m0 4h-4m4 0l-5-5"/></svg>
                    <svg v-else class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
        </header>

        <!-- Center Stage: The Live Rotating QR Code -->
        <main class="my-auto flex flex-col items-center justify-center text-center py-6">
            <div class="max-w-md w-full bg-slate-900/90 border border-slate-800 rounded-3xl p-8 shadow-2xl shadow-emerald-950/30 backdrop-blur-sm relative overflow-hidden">
                <!-- Rotating Progress Bar -->
                <div class="absolute top-0 left-0 right-0 h-1.5 bg-slate-800">
                    <div
                        class="h-full bg-gradient-to-r from-emerald-500 to-teal-400 transition-all duration-1000 ease-linear"
                        :style="{ width: `${progressPercent}%` }"
                    />
                </div>

                <div class="mb-5">
                    <h2 class="text-xl font-bold text-white tracking-tight">Employee Attendance Check-In</h2>
                    <p class="text-sm text-slate-400 mt-1">Scan using your smartphone camera within office grounds</p>
                </div>

                <!-- QR Display Container -->
                <div class="relative flex items-center justify-center p-3 bg-white rounded-2xl shadow-inner mx-auto max-w-[320px] aspect-square">
                    <img
                        v-if="qrDataUrl && isActive"
                        :src="qrDataUrl"
                        alt="Attendance QR Code"
                        class="w-full h-full object-contain rounded-lg transition-opacity duration-300"
                        :class="isRotating ? 'opacity-50' : 'opacity-100'"
                    />

                    <div v-else-if="!isActive" class="text-slate-800 p-6 flex flex-col items-center justify-center">
                        <svg class="h-14 w-14 text-rose-500 mb-2" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                        <div class="font-bold text-slate-900">Session Inactive</div>
                        <p class="text-xs text-slate-500 mt-1">Click below to generate a new active token</p>
                    </div>

                    <div v-else class="text-slate-500 text-sm flex items-center gap-2">
                        <svg class="h-6 w-6 animate-spin text-emerald-600" viewBox="0 0 24 24" fill="none"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"/></svg>
                        Loading secure QR...
                    </div>
                </div>

                <!-- Countdown and Status Ring -->
                <div class="mt-6 flex items-center justify-between text-sm">
                    <div class="flex items-center gap-2">
                        <span class="inline-block h-2 w-2 rounded-full" :class="secondsLeft > 5 ? 'bg-emerald-400' : 'bg-amber-400 animate-ping'" />
                        <span class="text-slate-300 font-mono text-xs">
                            Rotates in <strong class="text-emerald-400 text-sm">{{ secondsLeft }}s</strong>
                        </span>
                    </div>

                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            class="text-xs text-slate-400 hover:text-white underline decoration-slate-600 hover:decoration-white transition-colors"
                            :disabled="isRotating"
                            @click="fetchNextSession"
                        >
                            Rotate Now
                        </button>
                        <span class="text-slate-700">|</span>
                        <button
                            type="button"
                            class="text-xs text-rose-400 hover:text-rose-300 transition-colors"
                            @click="deactivateSession"
                        >
                            Invalidate
                        </button>
                    </div>
                </div>
            </div>

            <!-- Steps for employees -->
            <div class="mt-8 grid grid-cols-1 sm:grid-cols-3 gap-4 max-w-2xl text-left">
                <div class="bg-slate-900/60 border border-slate-800/80 rounded-2xl p-4">
                    <div class="flex items-center gap-2 text-emerald-400 font-semibold text-sm mb-1">
                        <span class="h-5 w-5 rounded-full bg-emerald-500/20 text-emerald-400 flex items-center justify-center text-xs font-bold">1</span>
                        Scan with Phone
                    </div>
                    <p class="text-xs text-slate-400">Open your mobile camera or ERP attendance page to scan.</p>
                </div>

                <div class="bg-slate-900/60 border border-slate-800/80 rounded-2xl p-4">
                    <div class="flex items-center gap-2 text-emerald-400 font-semibold text-sm mb-1">
                        <span class="h-5 w-5 rounded-full bg-emerald-500/20 text-emerald-400 flex items-center justify-center text-xs font-bold">2</span>
                        GPS Verification
                    </div>
                    <p class="text-xs text-slate-400">Browser verifies you are within {{ company?.allowed_radius }}m of the registered office.</p>
                </div>

                <div class="bg-slate-900/60 border border-slate-800/80 rounded-2xl p-4">
                    <div class="flex items-center gap-2 text-emerald-400 font-semibold text-sm mb-1">
                        <span class="h-5 w-5 rounded-full bg-emerald-500/20 text-emerald-400 flex items-center justify-center text-xs font-bold">3</span>
                        Instant Confirmation
                    </div>
                    <p class="text-xs text-slate-400">Check-in and check-out times are recorded immediately to the ERP.</p>
                </div>
            </div>
        </main>

        <!-- Reception Footer: Host Selector & Navigation -->
        <footer class="flex flex-wrap items-center justify-between gap-4 border-t border-slate-800/80 pt-4 text-xs text-slate-400">
            <div class="flex items-center gap-2">
                <span>QR Target IP:</span>
                <select
                    v-model="selectedHost"
                    class="bg-slate-900 text-slate-200 border border-slate-700 rounded-lg px-2.5 py-1 text-xs focus:ring-1 focus:ring-emerald-500 outline-none"
                >
                    <option v-for="ip in availableIps" :key="`https-${ip}`" :value="`https://${ip}`">
                        🔒 Secure HTTPS: https://{{ ip }} (Recommended)
                    </option>
                    <option v-for="ip in availableIps" :key="`http-${ip}`" :value="`http://${ip}`">
                        HTTP: http://{{ ip }}
                    </option>
                    <option value="https://isep-erp.test">Domain HTTPS: https://isep-erp.test</option>
                    <option value="http://isep-erp.test">Domain HTTP: http://isep-erp.test</option>
                </select>
            </div>

            <div class="flex items-center gap-4">
                <Link
                    href="/admin/attendance"
                    class="hover:text-emerald-400 transition-colors"
                >
                    Attendance Dashboard
                </Link>
                <span>•</span>
                <Link
                    href="/admin/attendance/settings"
                    class="hover:text-emerald-400 transition-colors"
                >
                    Office Location Settings
                </Link>
                <span>•</span>
                <Link
                    href="/dashboard"
                    class="hover:text-emerald-400 transition-colors"
                >
                    Exit Kiosk
                </Link>
            </div>
        </footer>
    </div>
</template>
