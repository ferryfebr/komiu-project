import { startPrintFlow } from './print-flow';

const receiptModal = document.getElementById('order-receipt-modal');
const payModal = document.getElementById('order-pay-modal');

if (receiptModal && payModal) {
    const previewEl = document.getElementById('order-receipt-preview');
    const confirmEl = document.getElementById('order-receipt-confirm');
    const logo = document.getElementById('order-receipt-logo');
    const outletRoot = document.getElementById('order-outlet-data');
    const outlet = outletRoot ? JSON.parse(outletRoot.textContent) : {};

    const payTotalEl = document.getElementById('order-pay-total');
    const payErrorEl = document.getElementById('order-pay-error');
    const cashSection = document.getElementById('order-cash-section');
    const qrisSection = document.getElementById('order-qris-section');
    const cashInput = document.getElementById('order-cash-input');
    const changeEl = document.getElementById('order-change-value');
    const payPreviewEl = document.getElementById('order-pay-preview');
    const methodButtons = [...document.querySelectorAll('[data-order-method]')];

    let activeForm = null;
    let activeData = null;
    let payMethod = 'cash';

    const money = (value) => Number(value || 0).toLocaleString('id-ID');
    const rupiah = (value) => 'Rp' + money(value);
    const readCash = () => Number(String(cashInput?.value ?? '').replace(/[^\d]/g, '')) || 0;

    function helpers(width) {
        const W = Math.max(32, Number(width) || 48);
        const sep = '-'.repeat(W);
        const twoCol = (left, right) => {
            left = String(left);
            right = String(right);
            if (left.length + right.length + 1 > W) {
                left = left.slice(0, Math.max(0, W - right.length - 1));
            }
            const gap = Math.max(1, W - left.length - right.length);
            return left + ' '.repeat(gap) + right;
        };
        const center = (text) => {
            const t = String(text).slice(0, W);
            const pad = Math.max(0, Math.floor((W - t.length) / 2));
            return ' '.repeat(pad) + t;
        };
        const wrap = (text) => {
            const words = String(text || '').split(/\s+/);
            const out = [];
            let cur = '';
            words.forEach((word) => {
                if (!cur) cur = word;
                else if ((cur + ' ' + word).length <= W) cur += ' ' + word;
                else { out.push(cur); cur = word; }
            });
            if (cur) out.push(cur);
            return out.length ? out : [''];
        };
        const wrapFirst = (text, firstLimit, restLimit) => {
            const words = String(text).trim().split(/\s+/).filter(Boolean);
            const out = [];
            let cur = '';
            let limit = firstLimit;
            words.forEach((word) => {
                let w = word;
                while (w.length > limit) {
                    if (cur) { out.push(cur); cur = ''; limit = restLimit; }
                    out.push(w.slice(0, limit));
                    w = w.slice(limit);
                    limit = restLimit;
                }
                if (!cur) cur = w;
                else if (cur.length + 1 + w.length <= limit) cur += ' ' + w;
                else { out.push(cur); cur = w; limit = restLimit; }
            });
            if (cur) out.push(cur);
            return out.length ? out : [''];
        };
        const itemLines = (left, right) => {
            const firstLimit = Math.max(8, W - right.length - 1);
            const chunks = wrapFirst(left, firstLimit, W - 2);
            const first = chunks.shift() ?? '';
            const out = [twoCol(first, right)];
            chunks.forEach((chunk) => out.push('  ' + chunk));
            return out;
        };

        return { W, sep, twoCol, center, wrap, itemLines };
    }

    function buildReceiptRows(data) {
        const { sep, twoCol, center, wrap, itemLines } = helpers(outlet.width);
        const methodLabels = { cash: 'Tunai', qris: 'QRIS', debit: 'Debit', card: 'Kartu', transfer: 'Transfer' };
        const methodLabel = methodLabels[data.method] || String(data.method || 'cash').toUpperCase();
        const total = Number(data.total || 0);
        const cash = Number(data.cash || 0);
        const lines = data.lines || [];
        const mixedService = new Set(lines.map((line) => line.service_type || data.type)).size > 1;
        const rows = [];

        if ((outlet.name || '').trim() !== '') {
            rows.push(center(String(outlet.name).toUpperCase()));
        }
        wrap(outlet.address || '').forEach((line) => {
            if (line) rows.push(center(line));
        });
        rows.push(sep);
        rows.push('No. Pesanan : ' + data.order_no);
        rows.push('Tanggal     : ' + (data.opened_at || ''));
        rows.push('Customer    : ' + (data.customer || '-'));
        if (data.type === 'dine-in' && data.label) {
            rows.push('Meja        : ' + data.label);
        } else if (data.type === 'takeaway' && data.label) {
            rows.push('Antrian     : ' + data.label);
        }
        rows.push(sep);
        lines.forEach((line) => {
            let name = line.name;
            if (mixedService) {
                name += ' [' + ((line.service_type || data.type) === 'takeaway' ? 'TAKE AWAY' : 'DINE IN') + ']';
            }
            itemLines(line.qty + ' x ' + name, money(line.price * line.qty)).forEach((row) => rows.push(row));
            if (line.note) rows.push('   * ' + line.note);
        });
        rows.push(sep);
        rows.push(twoCol('Total Qty', String(data.qty_total || 0)));
        const discountAmount = Number(data.discount_amount || 0);
        const subtotal = Number(data.subtotal (total + discountAmount));
        rows.push(twoCol('Sub Total', money(subtotal)));
        if (discountAmount > 0) {
            rows.push(twoCol('Diskon', '-' + money(discountAmount)));
            if (data.discount_reason) wrap('  ' + data.discount_reason).forEach((line) => rows.push(line));
        }
        rows.push(twoCol('TOTAL', money(total)));
        rows.push(twoCol('Pembayaran', methodLabel));
        rows.push(twoCol('Bayar', money(data.paid && data.method === 'cash' && cash > 0 ? cash : total)));
        if (data.paid && data.method === 'cash' && cash > total) {
            rows.push(twoCol('Kembali', money(cash - total)));
        }
        rows.push('Status: ' + (data.paid ? 'LUNAS' : 'TERBUKA'));
        rows.push(sep);
        if ((outlet.footer || '').trim() !== '') rows.push(center(outlet.footer));
        rows.push(center('Kasir: ' + (data.cashier || '-')));
        rows.push(center('created by MasakSeni'));

        return rows;
    }

    function openModal(modal) {
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        document.body.classList.add('overflow-hidden');
    }

    function closeModal(modal) {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        if (receiptModal.classList.contains('hidden') && payModal.classList.contains('hidden')) {
            document.body.classList.remove('overflow-hidden');
        }
    }

    function setMethod() {
        methodButtons.forEach((button) => {
            const active = button.dataset.orderMethod === payMethod;
            button.classList.toggle('border-walnut', active);
            button.classList.toggle('bg-sand', active);
            button.classList.toggle('border-line', !active);
            button.classList.toggle('bg-paper', !active);
        });
        if (cashSection) cashSection.hidden = payMethod !== 'cash';
        if (qrisSection) qrisSection.hidden = payMethod !== 'qris';
    }

    function updateChange() {
        const total = Number(activeData?.total || 0);
        if (changeEl) changeEl.textContent = rupiah(Math.max(0, readCash() - total));
    }

    function openPay(button) {
        const form = button.closest('form');
        const dataEl = form?.querySelector('.order-preview-data');

        if (!form || !dataEl) return;

        let data;

        try {
            data = JSON.parse(dataEl.textContent);
        } catch (error) {
            return;
        }

        activeForm = form;
        activeData = data;
        payMethod = 'cash';
        payTotalEl.textContent = rupiah(data.total);
        cashInput.value = '';
        cashInput.dataset.raw = '';
        changeEl.textContent = rupiah(0);
        payErrorEl.textContent = '';
        payErrorEl.classList.add('hidden');
        setMethod();
        openModal(payModal);
        cashInput.focus();
    }

    function openReceipt(data) {
        previewEl.textContent = buildReceiptRows(data).join('\n');
        if (logo) {
            logo.classList.remove('hidden');
            logo.onerror = () => logo.classList.add('hidden');
        }
        openModal(receiptModal);
    }

    document.querySelectorAll('[data-order-pay-open]').forEach((button) => {
        button.addEventListener('click', () => openPay(button));
    });

    methodButtons.forEach((button) => {
        button.addEventListener('click', () => {
            payMethod = button.dataset.orderMethod;
            payErrorEl.textContent = '';
            payErrorEl.classList.add('hidden');
            setMethod();
            updateChange();
        });
    });

    document.querySelectorAll('[data-order-cash]').forEach((button) => {
        button.addEventListener('click', () => {
            cashInput.value = button.dataset.orderCash;
            window.formatRupiahInput?.(cashInput);
            payErrorEl.textContent = '';
            payErrorEl.classList.add('hidden');
            updateChange();
        });
    });

    cashInput.addEventListener('input', () => {
        payErrorEl.textContent = '';
        payErrorEl.classList.add('hidden');
        updateChange();
    });

    cashInput.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            payPreviewEl.click();
        }
    });

    payPreviewEl.addEventListener('click', () => {
        if (!activeForm || !activeData) return;

        const total = Number(activeData.total || 0);
        const cash = payMethod === 'cash' ? readCash() : 0;

        if (payMethod === 'cash' && cash < total) {
            payErrorEl.textContent = 'Uang tunai kurang dari total.';
            payErrorEl.classList.remove('hidden');
            return;
        }

        const methodInput = activeForm.querySelector('[data-order-pay-method]');
        const cashField = activeForm.querySelector('[data-order-pay-cash]');

        if (methodInput) methodInput.value = payMethod;
        if (cashField) cashField.value = payMethod === 'cash' ? String(cash) : '';

        closeModal(payModal);
        openReceipt({ ...activeData, paid: true, method: payMethod, cash });
    });

    document.querySelectorAll('[data-order-pay-close]').forEach((button) => {
        button.addEventListener('click', () => closeModal(payModal));
    });

    document.querySelectorAll('[data-order-preview-close]').forEach((button) => {
        button.addEventListener('click', () => closeModal(receiptModal));
    });

    confirmEl?.addEventListener('click', () => {
        if (!activeForm) return;

        const form = activeForm;
        closeModal(receiptModal);

        if (form.requestSubmit) {
            form.requestSubmit();
        } else {
            form.submit();
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') return;

        if (!receiptModal.classList.contains('hidden')) {
            closeModal(receiptModal);
            return;
        }

        if (!payModal.classList.contains('hidden')) {
            closeModal(payModal);
        }
    });
}

const printbridgeData = document.getElementById('order-printbridge-data');

if (printbridgeData) {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
    const PRINT_INTENT_QUEUE = 'nara.print.intent.queue';

    const base64ToBlob = (base64) => {
        const binary = atob(base64);
        const bytes = new Uint8Array(binary.length);
        for (let i = 0; i < binary.length; i += 1) {
            bytes[i] = binary.charCodeAt(i);
        }
        return new Blob([bytes], { type: 'application/octet-stream' });
    };

    const ackPrintJob = (printbridge, uuid) => {
        if (!printbridge.ack_base) return;

        fetch(`${printbridge.ack_base}/${encodeURIComponent(uuid)}/ack`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf,
            },
            body: JSON.stringify({ status: 'printed' }),
            keepalive: true,
        }).catch(() => {});
    };

    const printIntent = (job, printbridge) => {
        const pkg = job.package || (job.station === 'cashier'
            ? printbridge.cashier_package
            : printbridge.kitchen_package);

        return `intent:base64,${job.payload}#Intent;scheme=rawbt;package=${pkg};end;`;
    };

    const jobTransport = (job, printbridge) => {
        if (job.transport) return job.transport;

        return job.station === 'cashier'
            ? (printbridge.cashier_transport || 'intent')
            : (printbridge.kitchen_transport || printbridge.transport || 'http');
    };

    const flushPrintIntentQueue = () => {
        const raw = localStorage.getItem(PRINT_INTENT_QUEUE);

        if (!raw) return;

        let queue = [];

        try {
            queue = JSON.parse(raw);
        } catch (e) {
            queue = [];
        }

        if (!Array.isArray(queue) || !queue.length) {
            localStorage.removeItem(PRINT_INTENT_QUEUE);
            return;
        }

        const next = queue.shift();

        if (queue.length) {
            localStorage.setItem(PRINT_INTENT_QUEUE, JSON.stringify(queue));
        } else {
            localStorage.removeItem(PRINT_INTENT_QUEUE);
        }

        if (next) {
            window.location.href = next;
        }
    };

    const sendPrintBridge = async (printbridge, onlyJobs = null) => {
        const jobs = Array.isArray(onlyJobs) ? onlyJobs : (Array.isArray(printbridge?.jobs) ? printbridge.jobs : []);
        const isAndroid = /Android/i.test(navigator.userAgent);

        if (!jobs.length || !isAndroid) return;

        const base = String(printbridge.url || '').replace(/\/$/, '');
        const contentType = printbridge.content_type || 'application/octet-stream';

        await Promise.allSettled(jobs.map(async (job) => {
            const params = new URLSearchParams();

            if (job.printer) {
                params.set('printer', String(job.printer));
            }
            if (job.format) {
                params.set('format', String(job.format));
            }

            const res = await fetch(`${base}/print?${params.toString()}`, {
                method: 'POST',
                headers: { 'Content-Type': contentType },
                body: base64ToBlob(job.payload),
            });

            if (!res.ok) {
                throw new Error(`HTTP ${res.status}`);
            }

            ackPrintJob(printbridge, job.uuid);
        }));
    };

    const sendPrintIntents = (printbridge, onlyJobs = null) => {
        const jobs = Array.isArray(onlyJobs) ? onlyJobs : (Array.isArray(printbridge?.jobs) ? printbridge.jobs : []);
        const isAndroid = /Android/i.test(navigator.userAgent);

        if (!jobs.length || !isAndroid) return;

        const intents = jobs.map((job) => ({
            uuid: job.uuid,
            url: printIntent(job, printbridge),
        }));

        intents.forEach((intent) => ackPrintJob(printbridge, intent.uuid));

        let opened = 0;

        for (const intent of intents) {
            const win = window.open(intent.url, '_blank');
            if (!win) break;
            opened += 1;
        }

        const remaining = intents.slice(opened);

        if (!remaining.length) {
            return;
        }

        window.location.href = remaining[0].url;

        if (remaining.length > 1) {
            localStorage.setItem(
                PRINT_INTENT_QUEUE,
                JSON.stringify(remaining.slice(1).map((intent) => intent.url)),
            );
        }
    };

    const dispatchPrintJobs = async (bridge) => {
        const jobs = Array.isArray(bridge?.jobs) ? bridge.jobs : [];
        const isAndroid = /Android/i.test(navigator.userAgent);

        if (!jobs.length || !isAndroid) return;

        const httpJobs = jobs.filter((job) => jobTransport(job, bridge) !== 'intent');
        const intentJobs = jobs.filter((job) => jobTransport(job, bridge) === 'intent');

        if (httpJobs.length) {
            await sendPrintBridge(bridge, httpJobs);
        }

        if (intentJobs.length) {
            sendPrintIntents(bridge, intentJobs);
        }
    };

    let printbridge = null;

    try {
        printbridge = JSON.parse(printbridgeData.textContent);
    } catch (error) {
        printbridge = null;
    }

    if (printbridge?.jobs?.length) {
        window.addEventListener('pageshow', flushPrintIntentQueue);
        document.addEventListener('visibilitychange', () => {
            if (!document.hidden) flushPrintIntentQueue();
        });

        window.setTimeout(() => {
            startPrintFlow(printbridge);
        }, 300);
    }
}