const INTENT_QUEUE_KEY = 'komiu.print.intent.queue';
const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';

function readIntentQueue() {
    try {
        const raw = localStorage.getItem(INTENT_QUEUE_KEY);
        const parsed = raw ? JSON.parse(raw) : [];
        return Array.isArray(parsed) ? parsed : [];
    } catch (error) {
        return [];
    }
}

function writeIntentQueue(queue) {
    try {
        if (Array.isArray(queue) && queue.length) {
            localStorage.setItem(INTENT_QUEUE_KEY, JSON.stringify(queue));
        } else {
            localStorage.removeItem(INTENT_QUEUE_KEY);
        }
    } catch (error) {
        // abaikan
    }
}

function intentUrl(job) {
    const pkg = job.package || 'ru.a402d.rawbtprinter';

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
    if (job.printer) params.set('printer', String(job.printer));
    if (job.format) params.set('format', String(job.format));

    const res = await fetch(`${base}/print?${params.toString()}`, {
        method: 'POST',
        headers: { 'Content-Type': bridge.content_type || 'application/octet-stream' },
        body: base64ToBlob(job.payload),
    });

    if (!res.ok) throw new Error(`HTTP ${res.status}`);
    ackJob(job, bridge);
}

export function payloadPreview(job) {
    const base64 = job?.payload || '';
    if (!base64) return '';

    try {
        return atob(base64).replace(/[^\x20-\x7E\n]/g, '');
    } catch (error) {
        return '';
    }
}

function flushQueuedIntent() {
    const queue = readIntentQueue();
    if (!queue.length) return;

    const next = queue.shift();
    writeIntentQueue(queue);

    if (next?.url) {
        window.location.href = next.url;
    }
}

if (typeof window !== 'undefined') {
    window.addEventListener('pageshow', flushQueuedIntent);
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) flushQueuedIntent();
    });
}

/**
 * Cetak otomatis semua job tanpa preview:
 * 1) Tiket kitchen/bar dikirim ke PrintBridge (HTTP) lebih dulu.
 * 2) Struk/tiket printer kasir dikirim berurutan lewat intent RawBT.
 */
export function startPrintFlow(printbridge) {
    const jobs = Array.isArray(printbridge?.jobs) ? printbridge.jobs : [];
    if (!jobs.length) return false;

    const bridge = {
        url: printbridge.url,
        content_type: printbridge.content_type,
        ack_base: printbridge.ack_base,
    };

    const ordered = [...jobs].sort((a, b) => {
        const rank = (job) => (job?.type === 'receipt' ? 2 : 1);
        return rank(a) - rank(b);
    });

    const httpJobs = ordered.filter((job) => job.transport && job.transport !== 'intent');
    const intentJobs = ordered.filter((job) => !job.transport || job.transport === 'intent');

    (async () => {
        for (const job of httpJobs) {
            try {
                await sendHttp(job, bridge);
            } catch (error) {
                console.warn('PrintBridge gagal:', error);
            }
        }

        if (intentJobs.length) {
            intentJobs.forEach((job) => ackJob(job, bridge));
            const queue = intentJobs.map((job) => ({ url: intentUrl(job) }));
            const first = queue.shift();
            writeIntentQueue(queue);

            if (first?.url) {
                window.location.href = first.url;
            }
        }

        window.dispatchEvent(new CustomEvent('nara:print-finished'));
    })();

    return true;
}

export function initPrintFlow() {
    // Preview cetak dimatikan: cetak berjalan otomatis setelah transaksi.
}

export function confirmPrintFlow() {}
export function nextPrintFlow() {}
export function cancelPrintFlow() {}
export function activePrintFlow() { return false; }
export function resumePrintFlow() {}
export function stepLabel() { return 'Print'; }
