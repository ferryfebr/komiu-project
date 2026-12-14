const config = window.__naraRawbt;
const isAndroid = /Android/i.test(navigator.userAgent);
const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
const POLL_MS = 3000;

let busy = false;

async function ack(uuid, status = 'printed') {
    try {
        await fetch(`${config.ackBase}/${encodeURIComponent(uuid)}/ack`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf,
            },
            body: JSON.stringify({ status }),
        });
    } catch (e) {
        // abaikan, job tetap claimed sampai lease habis
    }
}

async function pullJob() {
    if (!config || !isAndroid || busy || document.hidden) return;

    busy = true;

    try {
        const res = await fetch(config.pull, { headers: { 'Accept': 'application/json' } });
        if (!res.ok) return;

        const data = await res.json();
        const job = Array.isArray(data.jobs) ? data.jobs[0] : null;
        if (!job?.rawbt_intent) return;

        await ack(job.uuid);
        window.location.href = job.rawbt_intent;
    } catch (e) {
        // diam, coba lagi pada putaran berikutnya
    } finally {
        busy = false;
    }
}

if (config && isAndroid) {
    window.naraRawbtPrint = pullJob;

    window.setTimeout(pullJob, 1200);
    window.setInterval(pullJob, POLL_MS);
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) pullJob();
    });
}