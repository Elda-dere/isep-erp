<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { Html5Qrcode } from 'html5-qrcode';

const props = defineProps({
    employee: Object,
    todayRecord: Object,
    recentRecords: Array,
    companyLocation: Object,
    todayDate: String,
});

// Reactive local state for today's record (updates immediately on scan success)
const todayRecordState = ref(props.todayRecord ? { ...props.todayRecord } : null);

// Secure Context & HTTPS detection
const isHttps = ref(typeof window !== 'undefined' ? window.location.protocol === 'https:' : true);
const isSecureContextAvailable = ref(
    typeof window !== 'undefined'
        ? window.isSecureContext || window.location.protocol === 'https:' || window.location.hostname === 'localhost' || window.location.hostname === '127.0.0.1'
        : true
);

const httpsUrl = computed(() => {
    if (typeof window === 'undefined') return '';
    return `https://${window.location.hostname}${window.location.pathname}${window.location.search}`;
});

// Scanner & Camera State
const html5QrCode = ref(null);
const isCameraActive = ref(false);
const isCameraStarting = ref(false);
const cameraError = ref('');
const activeCameraLabel = ref('');
const isProcessing = ref(false);
const processingStatusText = ref('Verifying token...');
const modalErrorMessage = ref('');
const modalSuccessMessage = ref('');
const manualToken = ref('');
const isManualInput = ref(false);
const resultMessage = ref('');
const resultType = ref('');

function getCsrfToken() {
    const meta = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
    if (meta) return meta;
    const match = document.cookie.match(/XSRF-TOKEN=([^;]+)/);
    if (match) return decodeURIComponent(match[1]);
    return '';
}

// ─────────────────────────────────────────────────────────────
// GPS Geolocation Management (Parallel, Non-blocking, 35s Timeout)
// ─────────────────────────────────────────────────────────────
const employeeGps = ref(null);
const gpsAccuracy = ref(null);
const isGpsLoading = ref(false);
const gpsError = ref('');
const distanceMeters = ref(null);
let gpsWatchId = null;

const GPS_TIMEOUT_MS = 35000; // 35 seconds timeout
const GPS_MAX_AGE_MS = 180000; // 3 minutes cache allowed

function calculateHaversine(lat1, lon1, lat2, lon2) {
    const R = 6371000;
    const dLat = (lat2 - lat1) * Math.PI / 180;
    const dLon = (lon2 - lon1) * Math.PI / 180;
    const a =
        Math.sin(dLat / 2) * Math.sin(dLat / 2) +
        Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) *
        Math.sin(dLon / 2) * Math.sin(dLon / 2);
    const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    return Math.round(R * c);
}

function saveGpsPosition(coords, accuracy) {
    const roundedAcc = accuracy ? Math.round(accuracy) : null;

    // If we already have an accurate fix (<= 250m), avoid replacing it with a coarse cellular estimate (> 250m)
    if (employeeGps.value && gpsAccuracy.value !== null && roundedAcc !== null) {
        if (roundedAcc > 250 && gpsAccuracy.value <= 250) {
            return;
        }
    }

    employeeGps.value = {
        latitude: coords.latitude,
        longitude: coords.longitude,
    };
    gpsAccuracy.value = roundedAcc;

    if (props.companyLocation?.latitude && props.companyLocation?.longitude) {
        distanceMeters.value = calculateHaversine(
            coords.latitude,
            coords.longitude,
            props.companyLocation.latitude,
            props.companyLocation.longitude
        );
    }
    isGpsLoading.value = false;
    gpsError.value = '';
}

function queryPosition(options) {
    return new Promise((resolve, reject) => {
        navigator.geolocation.getCurrentPosition(resolve, reject, options);
    });
}

async function updateGpsPosition(forceRefresh = false) {
    if (!navigator.geolocation) {
        gpsError.value = 'Geolocation is not supported by your mobile browser.';
        return Promise.reject(new Error(gpsError.value));
    }

    if (!forceRefresh && employeeGps.value && (gpsAccuracy.value === null || gpsAccuracy.value <= 250)) {
        return employeeGps.value;
    }

    isGpsLoading.value = true;
    gpsError.value = '';

    // Strategy 1: High accuracy GPS attempt (12s window)
    try {
        const pos = await queryPosition({
            enableHighAccuracy: true,
            timeout: 12000,
            maximumAge: forceRefresh ? 0 : GPS_MAX_AGE_MS,
        });
        saveGpsPosition(pos.coords, pos.coords.accuracy);
        return employeeGps.value;
    } catch (e1) {
        console.warn('High-accuracy GNSS fix took too long or was weak indoors. Trying fused network query:', e1);
    }

    // Strategy 2: High accuracy retry with shorter cached age
    try {
        const pos2 = await queryPosition({
            enableHighAccuracy: true,
            timeout: 15000,
            maximumAge: 60000,
        });
        saveGpsPosition(pos2.coords, pos2.coords.accuracy);
        return employeeGps.value;
    } catch (e2) {
        // Strategy 3: Fused fallback with enableHighAccuracy: false
        try {
            const pos3 = await queryPosition({
                enableHighAccuracy: false,
                timeout: 10000,
                maximumAge: 300000,
            });
            saveGpsPosition(pos3.coords, pos3.coords.accuracy);
            return employeeGps.value;
        } catch (e3) {
            isGpsLoading.value = false;
            let msg = 'Failed to acquire location.';
            if (e3.code === 1 || e2.code === 1) {
                msg = 'Location permission was denied. Tap the lock/tune icon in the browser address bar and enable "Precise Location".';
            } else if (e3.code === 2 || e2.code === 2) {
                msg = 'Location unavailable. Please make sure "Location" is turned ON in your phone quick settings.';
            } else if (e3.code === 3 || e2.code === 3) {
                msg = 'GPS acquisition timed out. Please ensure phone Location (GPS) is turned ON and tap Retry GPS.';
            }
            gpsError.value = msg;
            throw new Error(msg);
        }
    }
}

function startGpsWatch() {
    if (!navigator.geolocation) return;
    try {
        gpsWatchId = navigator.geolocation.watchPosition(
            (pos) => saveGpsPosition(pos.coords, pos.coords.accuracy),
            (err) => console.warn('Background GPS watch notice:', err.message),
            {
                enableHighAccuracy: true,
                maximumAge: 10000,
                timeout: 20000,
            }
        );
    } catch (e) {
        console.warn('Could not start watchPosition:', e);
    }
}

function stopGpsWatch() {
    if (gpsWatchId !== null && navigator.geolocation) {
        try {
            navigator.geolocation.clearWatch(gpsWatchId);
        } catch (e) {}
        gpsWatchId = null;
    }
}

const isWithinGeofence = computed(() => {
    if (distanceMeters.value === null || !props.companyLocation?.allowed_radius) return true;
    return distanceMeters.value <= props.companyLocation.allowed_radius + 20;
});

// ─────────────────────────────────────────────────────────────
// Camera Auto-Initialization & Scanner Control (Instant, Independent)
// ─────────────────────────────────────────────────────────────
async function initAndStartCamera() {
    if (isCameraStarting.value || isCameraActive.value) return;

    // Check secure context
    if (!isSecureContextAvailable.value && window.location.protocol !== 'https:') {
        cameraError.value = 'Android Chrome blocks camera access over unencrypted HTTP. Please switch to the secure HTTPS connection above to use your camera.';
        isManualInput.value = true;
        return;
    }

    isCameraStarting.value = true;
    cameraError.value = '';
    modalErrorMessage.value = '';

    await nextTick();

    const container = document.getElementById('qr-reader');
    if (!container) {
        isCameraStarting.value = false;
        return;
    }

    try {
        if (!html5QrCode.value) {
            html5QrCode.value = new Html5Qrcode('qr-reader');
        }

        const config = {
            fps: 15,
            qrbox: { width: 250, height: 250 },
            aspectRatio: 1.0,
            experimentalFeatures: {
                useBarCodeDetectorIfSupported: true,
            },
        };

        // Pass facingMode constraint directly to open rear camera immediately without enumeration delays
        await html5QrCode.value.start(
            { facingMode: 'environment' },
            config,
            onScanSuccess,
            onScanFailure
        );

        isCameraActive.value = true;
        isCameraStarting.value = false;
        activeCameraLabel.value = 'Rear Camera Active';
    } catch (err) {
        console.error('Camera startup error:', err);
        isCameraStarting.value = false;
        isCameraActive.value = false;

        const errMsg = err?.message || err?.toString() || '';
        if (err?.name === 'NotAllowedError' || errMsg.includes('Permission')) {
            cameraError.value = 'Camera permission was denied. Tap the lock/tune icon in the browser address bar and enable Camera access.';
        } else if (err?.name === 'NotFoundError' || errMsg.includes('NotFound')) {
            cameraError.value = 'No rear camera device detected on this smartphone.';
        } else if (err?.name === 'NotReadableError' || errMsg.includes('NotReadable') || err?.name === 'TrackStartError') {
            cameraError.value = 'Camera is locked by another app. Please close other camera apps and tap "Retry Camera".';
        } else {
            cameraError.value = 'Could not access device camera. Please allow camera permissions or enter the token manually.';
        }
    }
}

async function stopScanner() {
    if (html5QrCode.value && html5QrCode.value.isScanning) {
        try {
            await html5QrCode.value.stop();
        } catch (e) {
            console.error('Stop scanner error:', e);
        }
    }
    isCameraActive.value = false;
}

async function resumeScanner() {
    modalErrorMessage.value = '';
    isProcessing.value = false;
    if (html5QrCode.value) {
        try {
            await html5QrCode.value.resume();
        } catch (e) {
            console.warn('Resume error:', e);
            // If resume fails, restart camera cleanly
            initAndStartCamera();
        }
    } else {
        initAndStartCamera();
    }
}

function onScanFailure() {
    // Routine scan frame without QR code
}

// ─────────────────────────────────────────────────────────────
// QR Detection & Submission Workflow
// ─────────────────────────────────────────────────────────────
async function onScanSuccess(decodedText) {
    if (isProcessing.value || modalSuccessMessage.value) return;

    // Immediately pause scanner so it doesn't process continuous frames
    if (html5QrCode.value && html5QrCode.value.isScanning) {
        try {
            await html5QrCode.value.pause(true);
        } catch (e) {
            console.warn('Pause error:', e);
        }
    }

    let token = decodedText.trim();
    if (token.includes('token=')) {
        try {
            const urlObj = new URL(token, window.location.origin);
            token = urlObj.searchParams.get('token') || token;
        } catch (e) {}
    }
    const match = token.match(/([0-9a-f]{64})/i);
    if (match) {
        token = match[1];
    }

    await submitAttendanceToken(token);
}

async function submitAttendanceToken(token) {
    if (!token) {
        modalErrorMessage.value = 'Please provide a valid attendance QR token.';
        await resumeScanner();
        return;
    }

    isProcessing.value = true;
    modalErrorMessage.value = '';
    modalSuccessMessage.value = '';
    processingStatusText.value = 'Verifying QR token & GPS location...';

    try {
        // Step 1: Ensure GPS coordinates are present and refined
        let coords = employeeGps.value;
        if (!coords || (props.companyLocation?.require_gps && gpsAccuracy.value !== null && gpsAccuracy.value > 250)) {
            processingStatusText.value = 'Refining high-accuracy GPS location...';
            try {
                const pos = await updateGpsPosition(true);
                coords = { latitude: pos.latitude, longitude: pos.longitude };
            } catch (gpsErr) {
                console.warn('GPS acquire error:', gpsErr);
                if (props.companyLocation?.require_gps && !coords) {
                    throw new Error(gpsErr.message || 'GPS location is required to verify physical presence. Please enable Precise Location.');
                }
                coords = coords || {
                    latitude: props.companyLocation?.latitude || 0,
                    longitude: props.companyLocation?.longitude || 0,
                };
            }
        }

        processingStatusText.value = 'Recording attendance at ERP server...';

        // Step 2: Submit to server
        const response = await fetch('/employee/attendance/record', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': getCsrfToken(),
            },
            body: JSON.stringify({
                token: token,
                latitude: coords.latitude,
                longitude: coords.longitude,
                accuracy: gpsAccuracy.value,
            }),
        });

        let data;
        const contentType = response.headers.get('content-type') || '';
        if (contentType.includes('application/json')) {
            data = await response.json();
        } else {
            const text = await response.text();
            if (response.status === 419) {
                throw new Error('Your session expired (CSRF token mismatch). Please reload the page.');
            }
            throw new Error(`Server returned error (${response.status}): ${text.slice(0, 100)}`);
        }

        if (response.ok && data.ok) {
            modalSuccessMessage.value = data.message;
            resultType.value = 'success';
            resultMessage.value = data.message;

            // Reactively update today's record in place
            if (data.type === 'check_in') {
                todayRecordState.value = {
                    id: data.record_id,
                    is_checked_in: true,
                    is_checked_out: false,
                    check_in: data.time,
                    check_out: null,
                    duration: null,
                    duration_minutes: null,
                    status: data.status,
                };
            } else if (data.type === 'check_out') {
                todayRecordState.value = {
                    ...todayRecordState.value,
                    is_checked_in: true,
                    is_checked_out: true,
                    check_out: data.time,
                    duration: data.duration,
                    duration_minutes: data.duration_minutes,
                };
                // Stop camera once entire day's shift is complete
                await stopScanner();
            }

            // Also reload Inertia state in background after 2.5s for clean sync
            setTimeout(() => {
                window.location.reload();
            }, 2500);
        } else {
            modalErrorMessage.value = data.message || 'Verification rejected by server.';
            resultType.value = 'error';
            resultMessage.value = modalErrorMessage.value;
        }
    } catch (err) {
        modalErrorMessage.value = err.message || 'Network error occurred while connecting to server.';
        resultType.value = 'error';
        resultMessage.value = modalErrorMessage.value;
    } finally {
        isProcessing.value = false;
    }
}

// ─────────────────────────────────────────────────────────────
// Lifecycle
// ─────────────────────────────────────────────────────────────
onMounted(async () => {
    // 1. If accessed over plain HTTP on remote IP, automatically redirect to HTTPS
    if (
        typeof window !== 'undefined' &&
        window.location.protocol === 'http:' &&
        window.location.hostname !== 'localhost' &&
        window.location.hostname !== '127.0.0.1'
    ) {
        window.location.href = `https://${window.location.hostname}${window.location.pathname}${window.location.search}`;
        return;
    }

    isHttps.value = window.location.protocol === 'https:';
    isSecureContextAvailable.value =
        window.isSecureContext ||
        window.location.protocol === 'https:' ||
        window.location.hostname === 'localhost' ||
        window.location.hostname === '127.0.0.1';

    // 2. Start GPS in background (parallel, non-blocking)
    startGpsWatch();
    updateGpsPosition().catch(() => {});

    // 3. Start camera immediately if not already completed for today
    if (!todayRecordState.value?.is_checked_out) {
        await initAndStartCamera();
    }
});

onBeforeUnmount(() => {
    stopScanner();
    stopGpsWatch();
});
</script>

<template>
    <Head title="Employee Mobile Attendance" />

    <div class="max-w-xl mx-auto space-y-4 pb-12">
        <!-- HTTPS Security Notice Banner (shown if visited on HTTP) -->
        <div
            v-if="!isHttps"
            class="rounded-3xl border border-amber-300 bg-amber-50 p-4 shadow-sm flex items-start gap-3.5"
        >
            <div class="h-9 w-9 rounded-xl bg-amber-500/20 text-amber-800 flex items-center justify-center shrink-0 mt-0.5">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
            </div>
            <div class="flex-1">
                <h2 class="text-sm font-bold text-amber-900">Switch to Secure HTTPS Connection</h2>
                <p class="text-xs text-amber-800 mt-0.5">
                    Android Chrome strictly requires HTTPS for camera and GPS geolocation access.
                </p>
                <a
                    :href="httpsUrl"
                    class="mt-2.5 inline-flex items-center gap-1.5 rounded-xl bg-amber-600 px-3.5 py-1.5 text-xs font-bold text-white shadow-xs hover:bg-amber-700 transition-colors"
                >
                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                    Switch to HTTPS
                </a>
            </div>
        </div>

        <!-- Top Profile Greeting Card -->
        <div class="rounded-3xl border border-border bg-white p-4 sm:p-5 shadow-xs flex items-center justify-between">
            <div class="flex items-center gap-3">
                <div class="h-11 w-11 rounded-2xl bg-gradient-to-tr from-emerald-600 to-teal-500 text-white font-bold text-base flex items-center justify-center shadow-sm">
                    {{ employee?.name?.split(' ').map(w => w[0]).join('').slice(0, 2).toUpperCase() || 'EM' }}
                </div>
                <div>
                    <div class="flex items-center gap-2">
                        <span class="text-[11px] font-semibold text-emerald-700 uppercase tracking-wider">Employee Portal</span>
                        <span v-if="isHttps" class="inline-flex items-center gap-1 px-1.5 py-0.2 rounded text-[10px] font-semibold bg-emerald-100 text-emerald-800">
                            <svg class="h-2.5 w-2.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                            HTTPS
                        </span>
                    </div>
                    <h1 class="text-base font-bold text-ink">{{ employee?.name }}</h1>
                    <div class="text-xs text-ink-muted">{{ employee?.number }} • {{ employee?.position }}</div>
                </div>
            </div>

            <div class="text-right">
                <div class="text-[11px] font-medium text-ink-muted">{{ todayDate }}</div>
                <div class="text-xs font-bold text-ink mt-0.5">{{ companyLocation?.name || 'Office HQ' }}</div>
            </div>
        </div>

        <!-- Today's Status & Summary Card -->
        <div class="rounded-3xl border border-border bg-white p-4 sm:p-5 shadow-xs space-y-3">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold uppercase tracking-wider text-ink-muted">Today's Attendance</span>

                <!-- Status Badge -->
                <span
                    v-if="todayRecordState?.is_checked_out"
                    class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-blue-100 text-blue-800 border border-blue-200"
                >
                    <span class="h-2 w-2 rounded-full bg-blue-600" />
                    Completed for Today
                </span>
                <span
                    v-else-if="todayRecordState?.is_checked_in"
                    class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800 border border-emerald-200"
                >
                    <span class="h-2 w-2 rounded-full bg-emerald-600 animate-pulse" />
                    Checked In (Working Now)
                </span>
                <span
                    v-else
                    class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-stone text-ink-muted border border-border"
                >
                    <span class="h-2 w-2 rounded-full bg-amber-500" />
                    Not Checked In Yet
                </span>
            </div>

            <!-- Times Grid (Check-In, Check-Out, Duration) -->
            <div class="grid grid-cols-3 gap-2 bg-stone/50 p-3 rounded-2xl border border-border/60 text-center">
                <div>
                    <div class="text-[10px] text-ink-muted uppercase font-semibold">Check-In</div>
                    <div class="text-sm font-bold text-ink mt-0.5">
                        {{ todayRecordState?.check_in || '—' }}
                    </div>
                </div>
                <div>
                    <div class="text-[10px] text-ink-muted uppercase font-semibold">Check-Out</div>
                    <div class="text-sm font-bold text-ink mt-0.5">
                        {{ todayRecordState?.check_out || '—' }}
                    </div>
                </div>
                <div>
                    <div class="text-[10px] text-ink-muted uppercase font-semibold">Duration</div>
                    <div class="text-sm font-bold text-emerald-700 mt-0.5">
                        {{ todayRecordState?.duration || (todayRecordState?.is_checked_in ? 'In progress' : '—') }}
                    </div>
                </div>
            </div>

            <!-- GPS Geofence Radar Pill -->
            <div
                class="rounded-xl px-3 py-2 text-xs flex items-center justify-between border"
                :class="gpsAccuracy && gpsAccuracy > 250 ? 'bg-amber-50 border-amber-300 text-amber-900' : isWithinGeofence ? 'bg-emerald-50/70 border-emerald-200 text-emerald-800' : 'bg-rose-50 border-rose-200 text-rose-800'"
            >
                <div class="flex items-center gap-2">
                    <span v-if="gpsAccuracy && gpsAccuracy > 250" class="h-2 w-2 rounded-full bg-amber-500 shrink-0" />
                    <span v-else-if="distanceMeters !== null" class="h-2 w-2 rounded-full bg-emerald-500 shrink-0" />
                    <span v-else-if="isGpsLoading" class="h-2 w-2 rounded-full bg-amber-500 animate-ping shrink-0" />
                    <span v-else class="h-2 w-2 rounded-full bg-rose-500 shrink-0" />

                    <span v-if="gpsAccuracy && gpsAccuracy > 250">
                        GPS Coarse (±{{ gpsAccuracy }}m) • Ensure "Precise Location" is enabled
                    </span>
                    <span v-else-if="distanceMeters !== null">
                        GPS Ready ({{ distanceMeters }}m to office • ±{{ gpsAccuracy }}m accuracy)
                    </span>
                    <span v-else-if="isGpsLoading">Acquiring GPS fix in background...</span>
                    <span v-else-if="gpsError" class="line-clamp-1">{{ gpsError }}</span>
                    <span v-else>GPS Location Ready</span>
                </div>

                <button
                    type="button"
                    class="font-semibold underline text-xs shrink-0 ml-2"
                    @click="updateGpsPosition(true)"
                >
                    Retry GPS
                </button>
            </div>
        </div>

        <!-- ─────────────────────────────────────────────────────────────
             MAIN SCANNER SECTION (AUTO-INITIALIZED CAMERA)
             ───────────────────────────────────────────────────────────── -->
        <div class="rounded-3xl border border-border bg-slate-950 p-4 sm:p-5 shadow-lg text-white space-y-4">
            <!-- Header bar of scanner -->
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-base font-bold text-white flex items-center gap-2">
                        <span>{{ todayRecordState?.is_checked_in && !todayRecordState?.is_checked_out ? 'Scan to Check Out' : 'Scan to Check In' }}</span>
                        <span v-if="isCameraActive" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-500/20 text-emerald-300 border border-emerald-500/30">
                            <span class="h-1.5 w-1.5 rounded-full bg-emerald-400 animate-pulse" />
                            Live Camera
                        </span>
                    </h2>
                    <p class="text-xs text-slate-400 mt-0.5">Aim rear camera directly at the Reception QR display</p>
                </div>

                <div v-if="activeCameraLabel" class="text-[10px] text-slate-400 font-mono hidden sm:block">
                    {{ activeCameraLabel }}
                </div>
            </div>

            <!-- If user is already completely checked out for today -->
            <div
                v-if="todayRecordState?.is_checked_out && !isCameraActive"
                class="rounded-2xl border border-emerald-800/60 bg-emerald-950/40 p-6 text-center space-y-3"
            >
                <div class="h-14 w-14 rounded-full bg-emerald-500/20 text-emerald-400 mx-auto flex items-center justify-center">
                    <svg class="h-8 w-8" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                </div>
                <div>
                    <h3 class="text-base font-bold text-white">Shift Completed for Today</h3>
                    <p class="text-xs text-emerald-300 mt-1">
                        Checked in at {{ todayRecordState?.check_in }} • Checked out at {{ todayRecordState?.check_out }}
                    </p>
                    <p class="text-sm font-extrabold text-white mt-1">
                        Total working duration: {{ todayRecordState?.duration }} ({{ todayRecordState?.duration_minutes }} minutes)
                    </p>
                </div>
                <button
                    type="button"
                    class="mt-2 inline-flex items-center gap-2 rounded-xl bg-slate-800 hover:bg-slate-700 px-4 py-2 text-xs font-semibold text-slate-200 transition"
                    @click="initAndStartCamera"
                >
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    Re-open Scanner
                </button>
            </div>

            <!-- Embedded Live Viewfinder Container -->
            <div
                v-else
                class="relative aspect-square max-w-sm w-full mx-auto overflow-hidden rounded-3xl bg-black border-2 border-slate-800"
            >
                <!-- HTML5 QR Code Mount Div -->
                <div id="qr-reader" class="w-full h-full object-cover overflow-hidden" />

                <!-- HUD Corner Reticle Guides -->
                <div class="pointer-events-none absolute inset-6 border-2 border-emerald-400/40 rounded-2xl flex flex-col justify-between p-2">
                    <div class="flex justify-between">
                        <div class="w-5 h-5 border-t-2 border-l-2 border-emerald-400" />
                        <div class="w-5 h-5 border-t-2 border-r-2 border-emerald-400" />
                    </div>
                    <div class="flex justify-between">
                        <div class="w-5 h-5 border-b-2 border-l-2 border-emerald-400" />
                        <div class="w-5 h-5 border-b-2 border-r-2 border-emerald-400" />
                    </div>
                </div>

                <!-- Animated Laser Scanner Beam -->
                <div
                    v-if="isCameraActive && !isProcessing && !modalErrorMessage && !modalSuccessMessage"
                    class="pointer-events-none absolute left-6 right-6 h-0.5 bg-gradient-to-r from-transparent via-emerald-400 to-transparent animate-pulse shadow-[0_0_12px_#34d399]"
                    style="top: 50%;"
                />

                <!-- Camera Loading State (Powering Rear Camera) -->
                <div
                    v-if="isCameraStarting"
                    class="absolute inset-0 bg-slate-950/90 flex flex-col items-center justify-center gap-3 p-6 text-center z-10"
                >
                    <svg class="h-10 w-10 animate-spin text-emerald-400" viewBox="0 0 24 24" fill="none"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"/></svg>
                    <span class="text-sm font-semibold text-white">Starting rear camera...</span>
                    <span class="text-xs text-slate-400">Requesting device video feed</span>
                </div>

                <!-- Processing / Verifying Attendance State -->
                <div
                    v-else-if="isProcessing"
                    class="absolute inset-0 bg-slate-950/90 flex flex-col items-center justify-center gap-3 p-6 text-center z-20"
                >
                    <svg class="h-10 w-10 animate-spin text-emerald-400" viewBox="0 0 24 24" fill="none"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"/></svg>
                    <span class="text-sm font-semibold text-white">{{ processingStatusText }}</span>
                    <span class="text-xs text-slate-400">Communicating with ERP server</span>
                </div>

                <!-- Error State inside Viewfinder -->
                <div
                    v-else-if="modalErrorMessage"
                    class="absolute inset-0 bg-slate-950/95 flex flex-col items-center justify-center gap-3 p-6 text-center z-20"
                >
                    <div class="h-12 w-12 rounded-full bg-rose-500/20 text-rose-400 flex items-center justify-center">
                        <svg class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                    </div>
                    <div class="text-sm font-bold text-rose-300 leading-snug">{{ modalErrorMessage }}</div>
                    <div class="flex items-center justify-center gap-2 mt-2">
                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-4 py-2.5 text-xs font-bold text-white shadow-lg hover:bg-emerald-700 active:scale-95 transition"
                            @click="resumeScanner"
                        >
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                            Scan Again / Resume
                        </button>
                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-slate-800 border border-slate-700 px-3.5 py-2.5 text-xs font-bold text-slate-200 hover:bg-slate-700 transition"
                            @click="updateGpsPosition(true).then(() => resumeScanner()).catch(() => {})"
                        >
                            <svg class="h-4 w-4 text-emerald-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                            Retry GPS
                        </button>
                    </div>
                </div>

                <!-- Success State inside Viewfinder -->
                <div
                    v-else-if="modalSuccessMessage"
                    class="absolute inset-0 bg-emerald-950/95 flex flex-col items-center justify-center gap-3 p-6 text-center z-20"
                >
                    <div class="h-14 w-14 rounded-full bg-emerald-500/20 text-emerald-400 flex items-center justify-center">
                        <svg class="h-8 w-8" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                    </div>
                    <div class="text-base font-bold text-white">{{ modalSuccessMessage }}</div>
                    <div class="text-xs text-emerald-300">Attendance updated successfully</div>
                </div>

                <!-- Camera Error / Permission Denied State -->
                <div
                    v-else-if="cameraError && !isCameraActive"
                    class="absolute inset-0 bg-slate-950/95 flex flex-col items-center justify-center gap-3 p-6 text-center z-10"
                >
                    <div class="h-12 w-12 rounded-full bg-amber-500/20 text-amber-400 flex items-center justify-center">
                        <svg class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    </div>
                    <div class="text-xs text-amber-200 leading-relaxed">{{ cameraError }}</div>
                    <button
                        type="button"
                        class="mt-1 inline-flex items-center gap-2 rounded-xl bg-emerald-600 px-4 py-2 text-xs font-bold text-white hover:bg-emerald-700 transition"
                        @click="initAndStartCamera"
                    >
                        Allow Camera & Retry
                    </button>
                </div>
            </div>

            <!-- Manual Token Fallback & Options -->
            <div class="text-center space-y-2 pt-1">
                <button
                    type="button"
                    class="text-xs text-slate-400 hover:text-white underline font-medium"
                    @click="isManualInput = !isManualInput"
                >
                    {{ isManualInput ? 'Close Manual Input' : 'Trouble scanning? Enter Token Manually' }}
                </button>

                <div v-if="isManualInput" class="flex gap-2 max-w-sm mx-auto pt-1">
                    <input
                        v-model="manualToken"
                        type="text"
                        placeholder="Paste 64-character token..."
                        class="flex-1 bg-slate-900 border border-slate-700 rounded-xl px-3 py-2 text-xs text-white outline-none focus:border-emerald-500"
                    />
                    <button
                        type="button"
                        class="bg-emerald-600 hover:bg-emerald-700 px-4 py-2 rounded-xl text-xs font-semibold text-white transition"
                        @click="submitAttendanceToken(manualToken)"
                    >
                        Verify
                    </button>
                </div>
            </div>
        </div>

        <!-- Recent Attendance History Table -->
        <div class="rounded-3xl border border-border bg-white p-4 sm:p-5 shadow-xs">
            <div class="flex items-center justify-between pb-3 border-b border-border mb-3">
                <h2 class="text-sm font-bold text-ink">Recent Attendance History</h2>
                <Link
                    href="/employee/attendance/history"
                    class="text-xs font-semibold text-emerald-700 hover:text-emerald-800"
                >
                    Full History →
                </Link>
            </div>

            <div class="divide-y divide-border/60">
                <div v-for="rec in recentRecords" :key="rec.id" class="py-3 flex items-center justify-between text-xs">
                    <div>
                        <div class="font-bold text-ink">{{ rec.date }} ({{ rec.day }})</div>
                        <div class="text-ink-muted mt-0.5">
                            {{ rec.check_in }} - {{ rec.check_out }} ({{ rec.duration }})
                        </div>
                    </div>
                    <span
                        class="inline-flex px-2 py-0.5 rounded-full font-semibold"
                        :class="rec.status === 'late' ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800'"
                    >
                        {{ rec.status === 'late' ? 'Late' : 'Present' }}
                    </span>
                </div>

                <div v-if="!recentRecords?.length" class="py-6 text-center text-xs text-ink-muted">
                    No recent attendance records logged yet.
                </div>
            </div>
        </div>
    </div>
</template>
