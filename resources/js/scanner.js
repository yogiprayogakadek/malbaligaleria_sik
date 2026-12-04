import jsQR from 'jsqr';
import '../css/scanner.css';

const config = window.scannerConfig ?? {};
const tokenPattern = /^[A-Za-z0-9]{64}$/;

const permissionGate = document.getElementById('permissionGate');
const scannerShell = document.getElementById('scannerShell');
const startCameraButton = document.getElementById('startCameraButton');
const cameraMessage = document.getElementById('cameraMessage');
const video = document.getElementById('cameraFeed');
const canvas = document.getElementById('scanCanvas');
const context = canvas?.getContext('2d', { willReadFrequently: true });
const scanFrame = document.getElementById('scanFrame');
const scannerHint = document.getElementById('scannerHint');
const resultPanel = document.getElementById('resultPanel');
const resultStatus = document.getElementById('resultStatus');
const resultFields = document.getElementById('resultFields');
const scanAgainButton = document.getElementById('scanAgainButton');
const torchButton = document.getElementById('torchButton');
const locationNotice = document.getElementById('locationNotice');
const locationMessage = document.getElementById('locationMessage');
const gateActions = document.getElementById('gateActions');
const checkInButton = document.getElementById('checkInButton');
const checkOutButton = document.getElementById('checkOutButton');
const gateActionMessage = document.getElementById('gateActionMessage');
const evidenceCapture = document.getElementById('evidenceCapture');
const scannerDock = document.querySelector('.scanner-dock');
const evidenceCanvas = document.getElementById('evidenceCanvas');
const evidencePreview = document.getElementById('evidencePreview');
const captureEvidenceButton = document.getElementById('captureEvidenceButton');
const retakeEvidenceButton = document.getElementById('retakeEvidenceButton');
const evidenceCameraMode = document.getElementById('evidenceCameraMode');
const evidenceCameraMessage = document.getElementById('evidenceCameraMessage');
const confirmEvidenceButton = document.getElementById('confirmEvidenceButton');
const cancelEvidenceButton = document.getElementById('cancelEvidenceButton');
const gateHistory = document.getElementById('gateHistory');
const gateHistoryCarousel = document.getElementById('gateHistoryCarousel');
const gateHistoryPosition = document.getElementById('gateHistoryPosition');
const gateHistoryPrevious = document.getElementById('gateHistoryPrevious');
const gateHistoryNext = document.getElementById('gateHistoryNext');
const itemQuantityField = document.getElementById('itemQuantityField');
const itemQuantityInput = document.getElementById('itemQuantityInput');
const itemQuantityHelp = document.getElementById('itemQuantityHelp');
const securityNoteInput = document.getElementById('securityNoteInput');
const codeEntryButton = document.getElementById('codeEntryButton');
const letterCodeForm = document.getElementById('letterCodeForm');
const letterCodeInput = document.getElementById('letterCodeInput');
const letterCodeMessage = document.getElementById('letterCodeMessage');
const evidenceTypeChoice = document.getElementById('evidenceTypeChoice');
const chooseCheckInButton = document.getElementById('chooseCheckInButton');
const chooseCheckOutButton = document.getElementById('chooseCheckOutButton');
const evidenceFileInput = document.getElementById('evidenceFileInput');
const evidenceHeading = document.getElementById('evidenceHeading');
const evidenceHelp = document.getElementById('evidenceHelp');
const downloadOfficialLetterLink = document.getElementById('downloadOfficialLetterLink');
const downloadOfficialLetterMessage = document.getElementById('downloadOfficialLetterMessage');
const identityPreviewButton = document.getElementById('identityPreviewButton');
const identityPreviewDialog = document.getElementById('identityPreviewDialog');
const identityPreviewImage = document.getElementById('identityPreviewImage');
const identityPreviewStatus = document.getElementById('identityPreviewStatus');
const identityUnavailable = document.getElementById('identityUnavailable');

let stream = null;
let videoTrack = null;
let animationFrame = null;
let scanning = false;
let lastToken = null;
let torchEnabled = false;
let currentPosition = null;
let currentVerification = null;
let currentGateChallenge = null;
let selectedGateEvent = null;
let evidenceBlob = null;
let evidencePreviewUrl = null;
let evidenceCameraActive = false;
let evidenceCaptureReadyAt = 0;
let evidenceCaptureArmTimer = null;
let evidenceShutterGesture = false;
let evidenceShutterGestureStartedAt = 0;
let evidenceCameraOpening = false;
let currentPermitData = null;
let currentGateHistory = [];
const initialToken = extractToken(config.initialToken);
const initialLetterCode = normalizeLetterCode(config.initialLetterCode);

if (window.isSecureContext && 'serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(() => {});
    });
}

function setChildren(element, ...children) {
    element.replaceChildren(...children);
}

function createIcon(type) {
    const wrapper = document.createElement('span');
    wrapper.className = `result-status-icon result-status-icon--${type}`;
    const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    svg.setAttribute('viewBox', '0 0 24 24');

    const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
    if (type === 'valid') {
        path.setAttribute('d', 'm5 12 4 4L19 6');
    } else if (type === 'loading') {
        path.setAttribute('d', 'M12 3v3m0 12v3M3 12h3m12 0h3M5.6 5.6l2.1 2.1m8.6 8.6 2.1 2.1m0-12.8-2.1 2.1m-8.6 8.6-2.1 2.1');
    } else if (type === 'expired') {
        path.setAttribute('d', 'M12 7v5l3 2m6-2a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z');
    } else {
        path.setAttribute('d', 'M6 6l12 12M18 6 6 18');
    }

    svg.append(path);
    wrapper.append(svg);
    return wrapper;
}

function createStatus(type, title, message) {
    resultStatus.dataset.state = type;
    const copy = document.createElement('span');
    copy.className = 'result-status-copy';

    const strong = document.createElement('strong');
    strong.textContent = title;
    const detail = document.createElement('span');
    detail.textContent = message;
    copy.append(strong, detail);

    setChildren(resultStatus, createIcon(type), copy);
}

function addField(label, value, tone = '') {
    const row = document.createElement('div');
    row.className = 'result-field';
    const term = document.createElement('dt');
    term.textContent = label;
    const description = document.createElement('dd');
    description.textContent = String(value);
    if (tone) description.classList.add(`result-field-value--${tone}`);
    row.append(term, description);
    resultFields.append(row);
}

function updateHistoryPosition() {
    if (!gateHistoryCarousel || !gateHistoryPosition) return;
    const total = gateHistoryCarousel.children.length;
    const width = gateHistoryCarousel.clientWidth || 1;
    const current = total ? Math.min(total, Math.max(1, Math.round(gateHistoryCarousel.scrollLeft / width) + 1)) : 0;
    gateHistoryPosition.textContent = total ? `${current} dari ${total}` : '';
    gateHistoryPrevious.disabled = current <= 1;
    gateHistoryNext.disabled = current >= total;
}

function renderGateHistory(events) {
    currentGateHistory = Array.isArray(events) ? events : [];
    gateHistoryCarousel.replaceChildren();
    gateHistory.hidden = currentGateHistory.length === 0;
    if (!currentGateHistory.length) return;

    currentGateHistory.forEach(event => {
        const card = document.createElement('article');
        card.className = 'gate-history-card';

        if (event.evidence_url) {
            const image = document.createElement('img');
            image.src = event.evidence_url;
            image.alt = `Foto bukti ${event.event_label.toLowerCase()}`;
            image.loading = 'lazy';
            image.addEventListener('error', () => {
                const fallback = document.createElement('div');
                fallback.className = 'gate-history-photo-missing';
                fallback.textContent = 'Foto tidak dapat dimuat. Pindai ulang surat untuk memperbarui akses foto.';
                image.replaceWith(fallback);
            });
            card.append(image);
        } else {
            const fallback = document.createElement('div');
            fallback.className = 'gate-history-photo-missing';
            fallback.textContent = 'Foto tidak tersedia.';
            card.append(fallback);
        }

        const copy = document.createElement('div');
        copy.className = 'gate-history-copy';
        const header = document.createElement('header');
        const title = document.createElement('strong');
        title.textContent = event.event_label;
        const time = document.createElement('time');
        time.textContent = event.is_supplemental ? `Diunggah ${event.occurred_at}` : event.occurred_at;
        header.append(title, time);

        const details = document.createElement('dl');
        const rows = [['Petugas', event.officer_name]];
        if (event.item_quantity) rows.unshift(['Jumlah', `${event.item_quantity} ${event.item_unit}`]);
        rows.forEach(([label, value]) => {
            const row = document.createElement('div');
            const term = document.createElement('dt');
            const description = document.createElement('dd');
            term.textContent = label;
            description.textContent = value;
            row.append(term, description);
            details.append(row);
        });
        copy.append(header, details);
        if (event.security_note) {
            const note = document.createElement('p');
            note.className = 'gate-history-note';
            note.textContent = `Catatan untuk TR: ${event.security_note}`;
            copy.append(note);
        }
        card.append(copy);
        gateHistoryCarousel.append(card);
    });

    gateHistoryCarousel.scrollLeft = 0;
    requestAnimationFrame(updateHistoryPosition);
}

function openScanner(cameraAvailable = true) {
    permissionGate.hidden = true;
    scannerShell.hidden = false;
    scannerShell.classList.toggle('camera-unavailable', !cameraAvailable);
}

function cameraErrorMessage(error) {
    if (!window.isSecureContext) {
        return 'Kamera hanya dapat digunakan melalui HTTPS atau localhost.';
    }
    if (error?.name === 'NotAllowedError') {
        return 'Izin kamera ditolak. Aktifkan izin kamera untuk situs ini.';
    }
    if (error?.name === 'NotFoundError') {
        return 'Kamera tidak ditemukan pada perangkat ini.';
    }
    return 'Kamera tidak dapat digunakan. Periksa izin browser perangkat.';
}

function locationErrorMessage(error) {
    if (!window.isSecureContext) {
        return 'Lokasi memerlukan HTTPS. Buka scanner melalui koneksi HTTPS.';
    }
    if (error?.code === 1) {
        return 'Izin lokasi ditolak. Aktifkan lokasi presisi untuk situs ini.';
    }
    if (error?.code === 3) {
        return 'Lokasi belum ditemukan. Berada di area terbuka lalu coba kembali.';
    }
    return 'Lokasi perangkat tidak tersedia. Periksa layanan lokasi lalu coba kembali.';
}

function setLocationState(message, state = '') {
    if (!locationNotice || !locationMessage) return;
    locationMessage.textContent = message;
    locationNotice.dataset.state = state;
}

async function acquireLocation(force = false) {
    if (!config.requiresLocation) return null;

    const isFresh = currentPosition && (Date.now() - currentPosition.timestamp) < 60000;
    if (!force && isFresh) return currentPosition;

    if (!navigator.geolocation) {
        setLocationState('Perangkat ini tidak mendukung layanan lokasi.', 'error');
        return null;
    }

    setLocationState('Memeriksa lokasi perangkat...', 'loading');

    try {
        currentPosition = await new Promise((resolve, reject) => {
            navigator.geolocation.getCurrentPosition(resolve, reject, {
                enableHighAccuracy: true,
                timeout: 12000,
                maximumAge: 30000,
            });
        });
        setLocationState('Lokasi ditemukan. Scanner siap digunakan.', 'ready');
        return currentPosition;
    } catch (error) {
        setLocationState(locationErrorMessage(error), 'error');
        return null;
    }
}

async function startCamera() {
    if (stream) {
        openScanner(true);
        resumeScanning();
        return;
    }

    startCameraButton.disabled = true;
    cameraMessage.textContent = 'Menyiapkan kamera...';
    let locationBlocked = false;
    let cameraStarted = false;

    try {
        if (config.requiresLocation && !await acquireLocation(true)) {
            locationBlocked = true;
            cameraMessage.textContent = 'Scanner belum dapat digunakan karena lokasi perangkat tidak tersedia.';
            return;
        }

        if (!navigator.mediaDevices?.getUserMedia) {
            throw new DOMException('Camera API unavailable', 'NotSupportedError');
        }

        stream = await navigator.mediaDevices.getUserMedia({
            video: {
                facingMode: { ideal: 'environment' },
                width: { ideal: 1280 },
                height: { ideal: 720 },
            },
            audio: false,
        });

        videoTrack = stream.getVideoTracks()[0] ?? null;
        video.srcObject = stream;
        await video.play();
        cameraStarted = true;
        openScanner(true);
        configureTorch();
        if (initialToken) {
            await verifyToken(initialToken);
        } else if (initialLetterCode) {
            await verifyLetterCode(initialLetterCode);
        } else {
            resumeScanning();
        }
    } catch (error) {
        stream?.getTracks().forEach(track => track.stop());
        stream = null;
        videoTrack = null;
        video.srcObject = null;
        const message = cameraErrorMessage(error);
        cameraMessage.textContent = `${message} Gunakan Kode Surat di bawah ini.`;
        letterCodeMessage.textContent = message;
    } finally {
        startCameraButton.disabled = false;
        if (!locationBlocked && cameraStarted) {
            cameraMessage.textContent = 'Pindai QR pada surat izin menggunakan kamera perangkat.';
        }
    }
}

function configureTorch() {
    const capabilities = videoTrack?.getCapabilities?.();
    const torchAvailable = Boolean(capabilities && 'torch' in capabilities && capabilities.torch);
    torchButton.hidden = !torchAvailable;
}

function extractToken(value) {
    const rawValue = String(value ?? '').trim();
    if (tokenPattern.test(rawValue)) return rawValue;

    try {
        const url = new URL(rawValue);
        const token = url.searchParams.get('token') ?? '';
        return tokenPattern.test(token) ? token : null;
    } catch {
        return null;
    }
}

function normalizeLetterCode(value) {
    const code = String(value ?? '').trim().toUpperCase().replace(/-/g, '');
    return /^[A-HJ-NP-Z2-9]{8}$/.test(code) ? code : null;
}

function scanCameraFrame() {
    if (!scanning || !context || video.readyState < HTMLMediaElement.HAVE_ENOUGH_DATA) {
        if (scanning) animationFrame = requestAnimationFrame(scanCameraFrame);
        return;
    }

    canvas.width = video.videoWidth;
    canvas.height = video.videoHeight;
    context.drawImage(video, 0, 0, canvas.width, canvas.height);
    const imageData = context.getImageData(0, 0, canvas.width, canvas.height);
    const code = jsQR(imageData.data, imageData.width, imageData.height, { inversionAttempts: 'attemptBoth' });
    const token = code ? extractToken(code.data) : null;

    if (token && token !== lastToken) {
        lastToken = token;
        pauseScanning();
        navigator.vibrate?.([80, 45, 80]);
        verifyToken(token);
        return;
    }

    animationFrame = requestAnimationFrame(scanCameraFrame);
}

function resumeScanning() {
    if (!stream) return;
    scanning = true;
    scanFrame.classList.add('scanning');
    scannerHint.textContent = 'Arahkan QR ke dalam bingkai';
    cancelAnimationFrame(animationFrame);
    animationFrame = requestAnimationFrame(scanCameraFrame);
}

function pauseScanning() {
    scanning = false;
    scanFrame.classList.remove('scanning');
    cancelAnimationFrame(animationFrame);
}

function showLoading() {
    resultPanel.hidden = false;
    scanAgainButton.hidden = true;
    resetOfficialLetterDownload();
    resetIdentityPreview();
    createStatus('loading', 'Memverifikasi surat', 'Mencocokkan identitas surat dengan data permohonan.');
    resultFields.replaceChildren();
}

function resetOfficialLetterDownload() {
    if (!downloadOfficialLetterLink) return;
    downloadOfficialLetterLink.hidden = true;
    downloadOfficialLetterLink.removeAttribute('href');
    downloadOfficialLetterLink.removeAttribute('aria-busy');
    downloadOfficialLetterLink.textContent = 'Unduh Surat Izin';
    if (downloadOfficialLetterMessage) downloadOfficialLetterMessage.textContent = '';
}

function configureOfficialLetterDownload(data) {
    resetOfficialLetterDownload();
    if (!data.valid || !data.official_letter_download_url || !downloadOfficialLetterLink) return;
    downloadOfficialLetterLink.href = data.official_letter_download_url;
    downloadOfficialLetterLink.hidden = false;
}

function clearIdentityImage() {
    identityPreviewImage.hidden = true;
    identityPreviewImage.removeAttribute('src');
    identityPreviewStatus.textContent = '';
}

function resetIdentityPreview() {
    if (identityPreviewDialog.open) identityPreviewDialog.close();
    clearIdentityImage();
    identityPreviewButton.hidden = true;
    delete identityPreviewButton.dataset.url;
    identityUnavailable.hidden = true;
}

function showResult(data) {
    leaveEvidenceCamera(false);
    const isValid = data.valid === true;
    const isExpired = data.status === 'expired';
    const isRevoked = data.status === 'revoked';
    const isCompleted = data.status === 'completed';
    const type = isValid ? 'valid' : (isExpired ? 'expired' : (isRevoked ? 'revoked' : 'invalid'));
    const title = isValid
        ? (isCompleted ? 'Jumlah barang keluar selesai' : 'Surat izin valid')
        : ({
            expired: 'Masa berlaku berakhir',
            revoked: 'Surat izin dicabut',
            work_completed: 'Pekerjaan Selesai',
            integrity_error: 'Integritas dokumen bermasalah',
            not_found: 'Surat tidak ditemukan',
        }[data.status] ?? (data.status?.startsWith('location_') ? 'Akses lokasi ditolak' : 'Surat tidak valid'));

    resultPanel.hidden = false;
    scanAgainButton.hidden = false;
    createStatus(type, title, data.message ?? 'Verifikasi tidak dapat diselesaikan.');
    resultFields.replaceChildren();

    const isWorkOrEvent = data.permit_type === 'work' || data.permit_type === 'event';
    if (data.permit_number) addField('Nomor surat', data.permit_number, isValid ? 'valid' : 'invalid');
    if (data.permit_type_label) addField('Jenis surat', data.permit_type_label);
    if (isCompleted) addField('Status Surat', 'Selesai — seluruh barang keluar telah tercatat.', 'invalid');
    if (data.tenant_name) addField(isWorkOrEvent ? (data.permit_type === 'event' ? 'EO / Tenant' : 'Kontraktor / Vendor') : 'Tenant', data.tenant_name);
    if (data.tenant_unit_name) addField('Tenant', data.tenant_unit_name);
    if (data.direction) addField(isWorkOrEvent ? 'Kategori pekerjaan' : 'Arah', data.direction);
    if (data.work_location) addField('Lokasi pekerjaan', data.work_location);
    if (data.work_description) addField('Uraian pekerjaan', data.work_description);
    if (data.work_details) addField('Rincian pekerjaan', data.work_details);
    if (data.item_description) addField('Deskripsi barang', data.item_description);
    if (data.item_count) addField('Jumlah barang', `${data.item_count} ${data.item_unit || ''}`.trim());
    if (data.start_date) addField('Tanggal mulai', data.start_date);
    if (data.end_date) addField('Tanggal selesai', data.end_date);
    if (data.movement_time) addField(data.movement_label || 'Waktu loading / unloading', data.movement_time);
    if (data.expires_at) addField('Berlaku hingga', data.expires_at);
    if (data.expired_at) addField('Kedaluwarsa', data.expired_at, 'invalid');
    if (data.outbound_progress) {
        addField('Jumlah diajukan', `${data.outbound_progress.requested} ${data.outbound_progress.unit}`);
        addField('Sudah keluar', `${data.outbound_progress.recorded} ${data.outbound_progress.unit}`);
        addField('Sisa', `${data.outbound_progress.remaining} ${data.outbound_progress.unit}`, data.outbound_progress.completed ? 'valid' : '');
    }

    currentPermitData = data;
    renderGateHistory(data.gate_history);
    configureOfficialLetterDownload(data);
    resetIdentityPreview();
    if (isValid && data.status === 'active') {
        if (data.identity_preview_url) {
            identityPreviewButton.dataset.url = data.identity_preview_url;
            identityPreviewButton.hidden = false;
        } else if (data.identity_preview_url === null) {
            identityUnavailable.hidden = false;
        }
    }

    resetEvidence();
    currentGateChallenge = data.gate_challenge ?? null;
    const canSupplement = data.can_add_inbound_supplement === true;
    const needsEvidence = isValid && (!isCompleted || canSupplement) && data.permit_type === 'loading' && Boolean(currentGateChallenge);
    captureEvidenceButton.hidden = !needsEvidence;
    captureEvidenceButton.textContent = canSupplement ? 'Tambahkan Foto Masuk Pelengkap' : 'Tambahkan Bukti';
    evidenceCapture.hidden = true;
    evidenceTypeChoice.hidden = true;
    gateActions.hidden = true;
    selectedGateEvent = null;
    securityNoteInput.value = '';
    if (needsEvidence) {
        checkInButton.hidden = true;
        checkOutButton.hidden = true;
        itemQuantityField.hidden = true;
        itemQuantityInput.required = false;
        itemQuantityInput.value = '';
        gateActionMessage.textContent = 'Tambahkan foto bukti sesuai pergerakan barang.';
    }
}

async function verifyToken(token) {
    return verifyPermit('token', token);
}

async function verifyLetterCode(letterCode) {
    return verifyPermit('letter_code', letterCode);
}

async function verifyPermit(type, value) {
    pauseScanning();

    const position = await acquireLocation();
    if (config.requiresLocation && !position) {
        if (!permissionGate.hidden) return;
        showResult({ valid: false, status: 'location_required', message: locationMessage?.textContent });
        return;
    }

    if (!permissionGate.hidden) openScanner(Boolean(stream));
    showLoading();
    currentVerification = { type, value };

    try {
        const url = new URL(config.verifyUrl, window.location.origin);
        url.searchParams.set(type, value);
        if (position) {
            url.searchParams.set('latitude', position.coords.latitude.toFixed(7));
            url.searchParams.set('longitude', position.coords.longitude.toFixed(7));
            url.searchParams.set('accuracy', Math.ceil(position.coords.accuracy));
        }
        const response = await fetch(url, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
            cache: 'no-store',
        });
        const data = await response.json();
        showResult(data);
    } catch {
        showResult({ valid: false, status: 'error', message: 'Server tidak dapat dijangkau. Periksa koneksi lalu coba kembali.' });
    }
}

async function downloadOfficialLetter(event) {
    const url = downloadOfficialLetterLink?.href;
    if (!url) return;

    event.preventDefault();
    if (downloadOfficialLetterLink.getAttribute('aria-busy') === 'true') return;
    downloadOfficialLetterLink.setAttribute('aria-busy', 'true');
    downloadOfficialLetterLink.textContent = 'Menyiapkan unduhan...';
    downloadOfficialLetterMessage.textContent = 'Memeriksa surat resmi.';

    try {
        const response = await fetch(url, {
            headers: { Accept: 'application/pdf' },
            credentials: 'same-origin',
            cache: 'no-store',
        });
        if (!response.ok) throw new Error('download_rejected');

        const disposition = response.headers.get('Content-Disposition') ?? '';
        const filename = disposition.match(/filename="?([^";]+)"?/i)?.[1] ?? 'surat-izin.pdf';
        const blobUrl = URL.createObjectURL(await response.blob());
        const anchor = document.createElement('a');
        anchor.href = blobUrl;
        anchor.download = filename;
        document.body.append(anchor);
        anchor.click();
        anchor.remove();
        window.setTimeout(() => URL.revokeObjectURL(blobUrl), 1000);
        downloadOfficialLetterMessage.textContent = 'Surat izin berhasil diunduh.';
    } catch {
        downloadOfficialLetterLink.hidden = true;
        downloadOfficialLetterLink.removeAttribute('href');
        downloadOfficialLetterMessage.textContent = 'Tautan unduhan sudah tidak berlaku. Pindai kembali surat untuk mengunduh.';
    } finally {
        downloadOfficialLetterLink.removeAttribute('aria-busy');
        downloadOfficialLetterLink.textContent = 'Unduh Surat Izin';
    }
}

async function recordGateEvent(event) {
    if (!currentVerification || !currentGateChallenge || !evidenceBlob || event !== selectedGateEvent) return;
    if (!itemQuantityField.hidden && !itemQuantityInput.reportValidity()) return;
    const position = await acquireLocation();
    if (config.requiresLocation && !position) return;

    checkInButton.disabled = true;
    checkOutButton.disabled = true;
    gateActionMessage.textContent = 'Menyimpan aktivitas...';
    try {
        const payload = new FormData();
        payload.append(currentVerification.type, currentVerification.value);
        payload.append('event', event);
        if (currentPermitData?.can_add_inbound_supplement) payload.append('is_supplemental', '1');
        payload.append('challenge', currentGateChallenge);
        payload.append('evidence_photo', evidenceBlob, 'bukti-loading.jpg');
        if (!itemQuantityField.hidden) payload.append('item_quantity', itemQuantityInput.value);
        if (securityNoteInput.value.trim()) payload.append('security_note', securityNoteInput.value.trim());
        if (position) {
            payload.append('latitude', position.coords.latitude);
            payload.append('longitude', position.coords.longitude);
            payload.append('accuracy', position.coords.accuracy);
        }
        const response = await fetch(config.gateEventUrl, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
            },
            credentials: 'same-origin',
            body: payload,
        });
        const data = await response.json();
        if (!response.ok) throw new Error(data.message || 'Aktivitas tidak dapat disimpan.');
        currentGateHistory.push(data.gate_event);
        const completed = Boolean(data.outbound_progress?.completed);
        const message = completed && !data.gate_event.is_supplemental
            ? (data.inbound_evidence_missing
                ? 'Seluruh barang keluar telah tercatat. Pindai ulang jika ada foto masuk yang ingin ditambahkan.'
                : 'Seluruh jumlah barang keluar telah tercatat. Surat hanya dapat dilihat.')
            : `${data.message} ${data.occurred_at}`;
        currentPermitData = {
            ...currentPermitData,
            status: completed ? 'completed' : 'active',
            message,
            gate_status: data.gate_status,
            gate_challenge: null,
            outbound_progress: data.outbound_progress,
            can_add_inbound_supplement: false,
            gate_history: currentGateHistory,
        };
        currentGateChallenge = null;
        showResult(currentPermitData);
    } catch (error) {
        gateActionMessage.textContent = error.message || 'Aktivitas tidak dapat disimpan.';
    } finally {
        checkInButton.disabled = false;
        checkOutButton.disabled = false;
    }
}

function resetEvidence() {
    evidenceBlob = null;
    if (evidencePreviewUrl) URL.revokeObjectURL(evidencePreviewUrl);
    evidencePreviewUrl = null;
    if (evidencePreview) {
        evidencePreview.hidden = true;
        evidencePreview.removeAttribute('src');
    }
    if (retakeEvidenceButton) retakeEvidenceButton.hidden = true;
}

function configureEvidenceEvent(event) {
    selectedGateEvent = event;
    evidenceTypeChoice.hidden = true;
    const isCheckout = event === 'check_out';
    const quantityRequired = isCheckout && Boolean(currentPermitData?.outbound_progress);
    itemQuantityField.hidden = !quantityRequired;
    itemQuantityInput.required = quantityRequired;
    itemQuantityInput.value = '';
    itemQuantityInput.max = quantityRequired ? String(currentPermitData.outbound_progress.remaining) : '';
    itemQuantityHelp.textContent = quantityRequired
        ? `Maksimal ${currentPermitData.outbound_progress.remaining} ${currentPermitData.outbound_progress.unit}.`
        : '';
    checkInButton.hidden = event !== 'check_in';
    checkOutButton.hidden = event !== 'check_out';
    evidenceCameraMessage.textContent = `Ambil foto untuk ${isCheckout ? 'Bukti Keluar' : 'Bukti Masuk'}.`;
}

function beginEvidence(event) {
    configureEvidenceEvent(event);
    const supplemental = currentPermitData?.can_add_inbound_supplement === true;
    evidenceHeading.textContent = supplemental ? 'Foto masuk pelengkap' : 'Foto bukti loading / unloading';
    evidenceHelp.textContent = supplemental
        ? 'Pilih foto asli saat barang masuk. Waktu unggah akan dicatat pada riwayat.'
        : 'Arahkan kamera ke barang atau kendaraan, lalu ambil foto.';
    checkInButton.textContent = supplemental ? 'Simpan Foto Masuk Pelengkap' : 'Simpan Bukti Masuk';
    retakeEvidenceButton.textContent = supplemental ? 'Pilih Foto Lain' : 'Ambil ulang';
    if (supplemental) {
        evidenceFileInput.removeAttribute('capture');
        evidenceFileInput.click();
    } else if (stream) {
        enterEvidenceCamera();
    } else {
        evidenceFileInput.setAttribute('capture', 'environment');
        evidenceFileInput.click();
    }
}

function enterEvidenceCamera() {
    if (!stream || !evidenceCameraMode || !currentGateChallenge) return;
    window.clearTimeout(evidenceCaptureArmTimer);
    evidenceCameraOpening = false;
    evidenceCameraActive = true;
    evidenceShutterGesture = false;
    evidenceShutterGestureStartedAt = 0;
    evidenceCaptureReadyAt = Number.POSITIVE_INFINITY;
    pauseScanning();
    resultPanel.hidden = true;
    if (scannerDock) {
        scannerDock.hidden = true;
        scannerDock.inert = true;
    }
    scanFrame.hidden = true;
    scannerHint.hidden = true;
    scannerShell.classList.add('evidence-camera-active');
    evidenceCameraMode.hidden = false;
    evidenceCameraMessage.textContent = `Kamera dibuka untuk ${selectedGateEvent === 'check_out' ? 'Bukti Keluar' : 'Bukti Masuk'}.`;
    if (confirmEvidenceButton) confirmEvidenceButton.disabled = true;

    // Keep the shutter unavailable until Safari has completed the opening gesture.
    evidenceCaptureArmTimer = window.setTimeout(() => {
        if (!evidenceCameraActive) return;
        evidenceCaptureReadyAt = performance.now();
        if (confirmEvidenceButton) confirmEvidenceButton.disabled = false;
        evidenceCameraMessage.textContent = 'Tekan tombol putih untuk mengambil foto.';
    }, 650);
}

function leaveEvidenceCamera(showResultPanel = true) {
    if (!evidenceCameraMode) return;
    window.clearTimeout(evidenceCaptureArmTimer);
    evidenceCameraActive = false;
    evidenceShutterGesture = false;
    evidenceShutterGestureStartedAt = 0;
    evidenceCaptureReadyAt = 0;
    evidenceCameraMode.hidden = true;
    scannerShell.classList.remove('evidence-camera-active');
    if (scannerDock) {
        scannerDock.hidden = false;
        scannerDock.inert = false;
    }
    scanFrame.hidden = false;
    scannerHint.hidden = false;
    if (showResultPanel) {
        resultPanel.hidden = false;
        captureEvidenceButton?.focus();
    }
}

async function captureEvidence() {
    if (!evidenceCameraActive || performance.now() < evidenceCaptureReadyAt) return;
    if (!evidenceShutterGesture) return;
    evidenceShutterGesture = false;
    evidenceShutterGestureStartedAt = 0;
    if (!video.videoWidth || !video.videoHeight || !evidenceCanvas) return;
    confirmEvidenceButton.disabled = true;
    evidenceCameraMessage.textContent = 'Memproses foto...';
    const maxEdge = 1920;
    const scale = Math.min(1, maxEdge / Math.max(video.videoWidth, video.videoHeight));
    evidenceCanvas.width = Math.round(video.videoWidth * scale);
    evidenceCanvas.height = Math.round(video.videoHeight * scale);
    evidenceCanvas.getContext('2d').drawImage(video, 0, 0, evidenceCanvas.width, evidenceCanvas.height);
    evidenceBlob = await new Promise((resolve) => evidenceCanvas.toBlob(resolve, 'image/jpeg', .86));
    if (!evidenceBlob) {
        evidenceCameraMessage.textContent = 'Foto tidak dapat diproses. Silakan coba kembali.';
        confirmEvidenceButton.disabled = false;
        return;
    }
    evidencePreviewUrl = URL.createObjectURL(evidenceBlob);
    evidencePreview.src = evidencePreviewUrl;
    evidencePreview.hidden = false;
    evidenceCapture.hidden = false;
    retakeEvidenceButton.hidden = false;
    gateActions.hidden = false;
    gateActionMessage.textContent = 'Periksa foto sebelum menyimpan aktivitas.';
    confirmEvidenceButton.disabled = false;
    leaveEvidenceCamera(true);
}

startCameraButton?.addEventListener('click', startCamera);
codeEntryButton?.addEventListener('click', () => {
    pauseScanning();
    stream?.getTracks().forEach(track => track.stop());
    stream = null;
    videoTrack = null;
    video.srcObject = null;
    scannerShell.hidden = true;
    permissionGate.hidden = false;
    letterCodeMessage.textContent = '';
    letterCodeInput?.focus();
});

torchButton?.addEventListener('click', async () => {
    if (!videoTrack) return;
    try {
        torchEnabled = !torchEnabled;
        await videoTrack.applyConstraints({ advanced: [{ torch: torchEnabled }] });
        torchButton.classList.toggle('is-active', torchEnabled);
        torchButton.setAttribute('aria-pressed', String(torchEnabled));
        torchButton.setAttribute('aria-label', torchEnabled ? 'Matikan lampu' : 'Nyalakan lampu');
    } catch {
        torchButton.hidden = true;
    }
});

scanAgainButton?.addEventListener('click', () => {
    lastToken = null;
    leaveEvidenceCamera(false);
    resultPanel.hidden = true;
    resetEvidence();
    renderGateHistory([]);
    currentPermitData = null;
    currentVerification = null;
    resetOfficialLetterDownload();
    resetIdentityPreview();
    if (stream) {
        resumeScanning();
    } else {
        scannerShell.hidden = true;
        permissionGate.hidden = false;
        letterCodeInput?.focus();
    }
});

downloadOfficialLetterLink?.addEventListener('click', downloadOfficialLetter);
identityPreviewButton.addEventListener('click', () => {
    if (!identityPreviewButton.dataset.url || identityPreviewDialog.open) return;
    clearIdentityImage();
    identityPreviewStatus.textContent = 'Memuat dokumen identitas…';
    identityPreviewDialog.showModal();
    identityPreviewImage.src = identityPreviewButton.dataset.url;
});
identityPreviewImage.addEventListener('load', () => {
    if (!identityPreviewDialog.open) return;
    identityPreviewImage.hidden = false;
    identityPreviewStatus.textContent = '';
});
identityPreviewImage.addEventListener('error', () => {
    if (!identityPreviewDialog.open) return;
    clearIdentityImage();
    identityPreviewStatus.textContent = 'Dokumen identitas tidak dapat dibuka. Pindai ulang surat untuk mencoba lagi.';
});
identityPreviewDialog.addEventListener('close', clearIdentityImage);
window.addEventListener('pagehide', resetIdentityPreview);

checkInButton?.addEventListener('click', () => recordGateEvent('check_in'));
checkOutButton?.addEventListener('click', () => recordGateEvent('check_out'));
captureEvidenceButton?.addEventListener('click', event => {
    event.preventDefault();
    event.stopPropagation();
    if (evidenceCameraOpening || evidenceCameraActive) return;
    if (currentPermitData?.can_add_inbound_supplement) {
        beginEvidence('check_in');
        return;
    }
    if (currentPermitData?.direction_code === 'both') {
        evidenceTypeChoice.hidden = false;
        chooseCheckInButton?.focus();
        return;
    }
    const gateEvent = currentPermitData?.direction_code === 'out' ? 'check_out' : 'check_in';
    evidenceCameraOpening = true;
    captureEvidenceButton.disabled = true;

    window.setTimeout(() => {
        evidenceCameraOpening = false;
        captureEvidenceButton.disabled = false;
        beginEvidence(gateEvent);
    }, 0);
});
chooseCheckInButton?.addEventListener('click', () => beginEvidence('check_in'));
chooseCheckOutButton?.addEventListener('click', () => beginEvidence('check_out'));
letterCodeForm?.addEventListener('submit', async event => {
    event.preventDefault();
    const code = normalizeLetterCode(letterCodeInput.value);
    if (!code) {
        letterCodeMessage.textContent = 'Masukkan delapan karakter Kode Surat yang valid.';
        letterCodeInput.focus();
        return;
    }
    letterCodeMessage.textContent = 'Memverifikasi Kode Surat...';
    await verifyLetterCode(code);
});
evidenceFileInput?.addEventListener('change', () => {
    const file = evidenceFileInput.files?.[0];
    if (!file) return;
    resetEvidence();
    evidenceBlob = file;
    evidencePreviewUrl = URL.createObjectURL(file);
    evidencePreview.src = evidencePreviewUrl;
    evidencePreview.hidden = false;
    evidenceCapture.hidden = false;
    retakeEvidenceButton.hidden = false;
    gateActions.hidden = false;
    gateActionMessage.textContent = 'Periksa foto sebelum menyimpan bukti.';
    resultPanel.hidden = false;
    evidenceFileInput.value = '';
});
const armEvidenceShutter = () => {
    evidenceShutterGesture = evidenceCameraActive
        && performance.now() >= evidenceCaptureReadyAt
        && !confirmEvidenceButton.disabled;
    evidenceShutterGestureStartedAt = evidenceShutterGesture ? performance.now() : 0;
};

const releaseEvidenceShutter = event => {
    event.preventDefault();
    event.stopPropagation();
    const gestureAge = performance.now() - evidenceShutterGestureStartedAt;
    if (!evidenceShutterGesture || gestureAge < 0 || gestureAge > 2000) {
        evidenceShutterGesture = false;
        evidenceShutterGestureStartedAt = 0;
        return;
    }
    captureEvidence();
};

const cancelEvidenceShutter = () => {
    evidenceShutterGesture = false;
    evidenceShutterGestureStartedAt = 0;
};

if (confirmEvidenceButton && 'PointerEvent' in window) {
    confirmEvidenceButton.addEventListener('pointerdown', armEvidenceShutter);
    confirmEvidenceButton.addEventListener('pointerup', releaseEvidenceShutter);
    confirmEvidenceButton.addEventListener('pointercancel', cancelEvidenceShutter);
} else if (confirmEvidenceButton) {
    confirmEvidenceButton.addEventListener('touchstart', armEvidenceShutter, { passive: true });
    confirmEvidenceButton.addEventListener('touchend', releaseEvidenceShutter);
    confirmEvidenceButton.addEventListener('touchcancel', cancelEvidenceShutter);
    confirmEvidenceButton.addEventListener('mousedown', armEvidenceShutter);
    confirmEvidenceButton.addEventListener('mouseup', releaseEvidenceShutter);
    confirmEvidenceButton.addEventListener('mouseleave', cancelEvidenceShutter);
}

confirmEvidenceButton?.addEventListener('keydown', event => {
    if (!['Enter', ' '].includes(event.key)) return;
    event.preventDefault();
    armEvidenceShutter();
    captureEvidence();
});
confirmEvidenceButton?.addEventListener('click', event => {
    event.preventDefault();
    event.stopPropagation();
});
cancelEvidenceButton?.addEventListener('click', () => leaveEvidenceCamera(true));
retakeEvidenceButton?.addEventListener('click', () => {
    resetEvidence();
    if (selectedGateEvent) beginEvidence(selectedGateEvent);
});

gateHistoryCarousel?.addEventListener('scroll', updateHistoryPosition, { passive: true });
gateHistoryPrevious?.addEventListener('click', () => gateHistoryCarousel.scrollBy({ left: -gateHistoryCarousel.clientWidth, behavior: 'smooth' }));
gateHistoryNext?.addEventListener('click', () => gateHistoryCarousel.scrollBy({ left: gateHistoryCarousel.clientWidth, behavior: 'smooth' }));
gateHistoryCarousel?.addEventListener('keydown', event => {
    if (!['ArrowLeft', 'ArrowRight'].includes(event.key)) return;
    event.preventDefault();
    gateHistoryCarousel.scrollBy({
        left: (event.key === 'ArrowLeft' ? -1 : 1) * gateHistoryCarousel.clientWidth,
        behavior: 'smooth',
    });
});

document.addEventListener('visibilitychange', () => {
    if (document.hidden) {
        pauseScanning();
    } else if (stream && resultPanel.hidden && !evidenceCameraActive) {
        resumeScanning();
    }
});

window.addEventListener('pagehide', () => {
    pauseScanning();
    stream?.getTracks().forEach((track) => track.stop());
});
