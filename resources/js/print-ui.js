import { initPrintFlow, confirmPrintFlow, nextPrintFlow, cancelPrintFlow, payloadPreview } from './print-flow';

const previewModal = document.getElementById('print-preview-modal');
const previewTitle = document.getElementById('print-preview-title');
const previewBody = document.getElementById('print-preview-body');
const previewLogo = document.getElementById('print-preview-logo');
const previewCut = document.getElementById('print-preview-cut');
const previewConfirm = document.getElementById('print-preview-confirm');
const previewCancel = document.getElementById('print-preview-cancel');
const previewCancelBtn = document.getElementById('print-preview-cancel-btn');

const successModal = document.getElementById('print-success-modal');
const successTitle = document.getElementById('print-success-title');
const successMessage = document.getElementById('print-success-message');
const successNext = document.getElementById('print-success-next');

function show(modal) {
    if (!modal) return;
    modal.classList.remove('hidden');
    modal.classList.add('flex');
    document.body.classList.add('overflow-hidden');
}

function hide(modal) {
    if (!modal) return;
    modal.classList.add('hidden');
    modal.classList.remove('flex');
}

function hideAll() {
    hide(previewModal);
    hide(successModal);

    if (!document.querySelector('.fixed.inset-0.flex')) {
        document.body.classList.remove('overflow-hidden');
    }
}

function toast(message) {
    const wrap = document.getElementById('toast');
    if (!wrap) return;

    const el = document.createElement('div');
    el.className = 'pointer-events-auto flex w-full max-w-md items-start gap-2 rounded-lg bg-danger px-4 py-3 text-sm font-medium text-white shadow-lg';
    el.setAttribute('role', 'alert');
    el.textContent = message;
    wrap.appendChild(el);

    window.setTimeout(() => {
        el.style.transition = 'opacity .25s ease';
        el.style.opacity = '0';
        window.setTimeout(() => el.remove(), 250);
    }, 5000);
}

if (previewModal && successModal) {
    initPrintFlow({
        openPreview(job, label) {
            hide(successModal);
            const isReceipt = job?.type === 'receipt';

            if (previewTitle) previewTitle.textContent = label;
            if (previewBody) {
                previewBody.textContent = payloadPreview(job) || '(pratinjau tidak tersedia)';
                // Tiket dapur dicetak font 2x, jadi pratinjaunya juga 2x agar lebar blok sama seperti struk kasir.
                previewBody.style.fontSize = isReceipt ? '' : '22px';
                previewBody.style.lineHeight = isReceipt ? '' : '1.25';
            }
            if (previewLogo) {
                previewLogo.classList.toggle('hidden', !isReceipt);
                previewLogo.onerror = () => previewLogo.classList.add('hidden');
            }
            if (previewCut) previewCut.classList.toggle('hidden', !isReceipt);

            show(previewModal);
        },
        openSuccess(job, label) {
            hide(previewModal);
            if (successTitle) successTitle.textContent = label + ' berhasil';
            if (successMessage) {
                successMessage.textContent = label === 'Print Struk Kasir'
                    ? 'Struk kasir berhasil dikirim ke printer.'
                    : 'Struk dapur berhasil dikirim ke printer.';
            }
            if (successNext) successNext.textContent = 'Lanjut';
            show(successModal);
        },
        onFinish() {
            hideAll();
            window.dispatchEvent(new CustomEvent('nara:print-finished'));
        },
        onError(error) {
            hide(previewModal);
            hide(successModal);
            toast('Print gagal: ' + (error?.message || 'periksa koneksi printer'));
        },
    });

    previewConfirm?.addEventListener('click', () => confirmPrintFlow());
    previewCancel?.addEventListener('click', () => cancelPrintFlow());
    previewCancelBtn?.addEventListener('click', () => cancelPrintFlow());
    successNext?.addEventListener('click', () => nextPrintFlow());
}