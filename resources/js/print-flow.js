const KEY = 'nara.print.flow.v1';

let handlers = null;
let state = null;

const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';

const rank = (job) => (job?.type === 'receipt' ? 0 : 1);

const labelFor = (job) => (job?.type === 'receipt' ? 'Print Struk Kasir' : 'Print Struk Dapur');

function readState() {
    try {
        const raw = localStorage.getItem(KEY);
        return raw ? JSON.parse(raw) : null;
    } catch (error) {
        return null;
    }
}

function writeState() {
    try {
        if (state) {
            localStorage.setItem(KEY, JSON.stringify(state));
        } else {
            localStorage.removeItem(KEY);
        }
    } catch (error) {
        // abaikan
    }
}

function currentStep() {
    return state?.steps?.[state.index] ?? null;
}

export function stepLabel(job) {
    return labelFor(job);
}

export function payloadPreview(job) {
    const base64 = job?.payload || '';
    if (!base64) return '';

    let bin = '';
    try {
        bin = atob(base64);
    } catch (error) {
        return '';
    }

    const bytes = [];
    for (let k = 0; k < bin.length; k += 1) bytes.push(bin.charCodeAt(k));

    let out = '';
    let i = 0;
    const n = bytes.length;

    while (i < n) {
        const b = bytes[i];

        if (b === 0x1B) {
            const c = bytes[i + 1];
            if (c === 0x40) { i += 2; continue; }
            if (c === 0x61 || c === 0x45 || c === 0x2D || c === 0x64) { i += 3; continue; }
            i += 2; continue;
        }

        if (b === 0x1D) {
            const c = bytes[i + 1];
            if (c === 0x56) { i += 3; continue; }
            if (c === 0x76 && bytes[i + 2] === 0x30) {
                const xL = bytes[i + 4] || 0;
                const xH = bytes[i + 5] || 0;
                const yL = bytes[i + 6] || 0;
                const yH = bytes[i + 7] || 0;
                const width = xL + xH * 256;
                const height = yL + yH * 256;
                i += 8 + width * height;
                continue;
            }
            i += 2; continue;
        }

        if (b === 0x0A) { out += '\n'; i += 1; continue; }
        if (b === 0x0D || b === 0x09) { i += 1; continue; }
        if (b >= 0x20 && b < 0x7F) { out += String.fromCharCode(b); i += 1; continue; }

        i += 1;
    }

    return out
        .replace(/[ \t]+\n/g, '\n')
        .replace(/\n{3,}/g, '\n\n')
        .trim();
}

function intentUrl(job) {
    const pkg = job.package
        || (job.type === 'receipt' ? 'ru.a402d.rawbtprinter' : 'hr.exebot.printbridge');

    return `intent:base64,${job.payload}#Intent;scheme=rawbt;package=${pkg};end;`;
}

function ackJob(job, bridge) {
    if (!bridge?.ack_base) return;

    fetch(`${bridge.ack_base}/${encodeURIComponent(job.uuid)}/ack`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': csrf(),
        },
        body: JSON.stringify({ status: 'printed' }),
        keepalive: true,
    }).catch(() => {});
}

function base64ToBlob(base64) {
    const binary = atob(base64);
    const bytes = new Uint8Array(binary.length);
    for (let i = 0; i < binary.length; i += 1) bytes[i] = binary.charCodeAt(i);
    return new Blob([bytes], { type: 'application/octet-stream' });
}

async function sendHttp(job, bridge) {
    const base = String(bridge.url || '').replace(/\/$/, '');
    const params = new URLSearchParams();
    if (job.format) params.set('format', String(job.format));
    else params.set('printer', job.printer);

    const res = await fetch(`${base}/print?${params.toString()}`, {
        method: 'POST',
        headers: { 'Content-Type': bridge.content_type || 'application/octet-stream' },
        body: base64ToBlob(job.payload),
    });

    if (!res.ok) throw new Error(`HTTP ${res.status}`);
    ackJob(job, bridge);
}

async function sendCurrentStep() {
    const step = currentStep();
    if (!step) {
        finishFlow();
        return;
    }

    const { job, bridge } = step;

    try {
        if (job.transport && job.transport !== 'intent') {
            await sendHttp(job, bridge);
        } else {
            ackJob(job, bridge);
            const win = window.open(intentUrl(job), '_blank');
            if (!win) {
                window.location.href = intentUrl(job);
                state.phase = 'success';
                writeState();
                return;
            }
        }
    } catch (error) {
        handlers?.onError?.(error, job);
    }

    state.phase = 'success';
    writeState();
    handlers?.openSuccess?.(job, labelFor(job));
}

function presentFlow() {
    const step = currentStep();

    if (!step) {
        finishFlow();
        return;
    }

    if (state.phase === 'success') {
        handlers?.openSuccess?.(step.job, labelFor(step.job));
    } else {
        handlers?.openPreview?.(step.job, labelFor(step.job));
    }
}

function finishFlow() {
    state = null;
    writeState();
    handlers?.onFinish?.();
}

export function initPrintFlow(newHandlers) {
    handlers = newHandlers;
    state = readState();
    if (state) presentFlow();
}

export function startPrintFlow(printbridge, options = {}) {
    const jobs = Array.isArray(printbridge?.jobs) ? printbridge.jobs : [];
    if (!jobs.length) return false;

    const bridge = {
        url: printbridge.url,
        content_type: printbridge.content_type,
        ack_base: printbridge.ack_base,
    };

    const steps = [...jobs]
        .sort((a, b) => rank(a) - rank(b))
        .map((job) => ({ job, bridge }));

    state = {
        steps,
        index: 0,
        phase: options.skipFirstPreview ? 'sending' : 'preview',
    };
    writeState();

    if (state.phase === 'sending') {
        sendCurrentStep();
    } else {
        handlers?.openPreview?.(steps[0].job, labelFor(steps[0].job));
    }

    return true;
}

export function confirmPrintFlow() {
    if (!state) return;
    sendCurrentStep();
}

export function nextPrintFlow() {
    if (!state) return;

    state.index += 1;

    if (state.index >= state.steps.length) {
        finishFlow();
        return;
    }

    state.phase = 'preview';
    writeState();
    handlers?.openPreview?.(currentStep().job, labelFor(currentStep().job));
}

export function cancelPrintFlow() {
    if (!state) return;
    finishFlow();
}

export function activePrintFlow() {
    return !!state;
}

export function resumePrintFlow() {
    if (!state) state = readState();
    if (state) presentFlow();
}

if (typeof window !== 'undefined') {
    window.addEventListener('pageshow', resumePrintFlow);
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) resumePrintFlow();
    });
}