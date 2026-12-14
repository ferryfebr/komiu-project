import { startPrintFlow } from './print-flow';

const root = document.getElementById('pos-menu-data');
const grid = document.getElementById('menu-grid');
const empty = document.getElementById('menu-empty');
const cartWrap = document.getElementById('cart-items');
const cartEmpty = document.getElementById('cart-empty');
const subtotalEl = document.getElementById('cart-subtotal');
const totalEl = document.getElementById('cart-total');
const countEl = document.getElementById('cart-count');
const countMobileEl = document.getElementById('cart-count-mobile');
const totalMobileEl = document.getElementById('cart-total-mobile');
const cartPanel = document.getElementById('cart-panel');
const cartTitle = document.getElementById('cart-title');
const cartTitleMobile = document.getElementById('cart-title-mobile');
const cartToggle = document.getElementById('cart-toggle');
const cartChevron = document.getElementById('cart-chevron');
const saveBtn = document.getElementById('save-btn');
const payBtn = document.getElementById('pay-btn');
const searchInput = document.getElementById('menu-search');
const typeSelect = document.getElementById('order-type');
const labelInput = document.getElementById('order-label');
const labelText = document.getElementById('order-label-text');
const customerInput = document.getElementById('customer-name');
const csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
const outletData = document.getElementById('pos-outlet-data');
const outlet = outletData ? JSON.parse(outletData.textContent) : { name: 'NARA RESTO', address: '' };
const activeOrderData = document.getElementById('pos-active-order-data');
const activeOrderBanner = document.getElementById('active-order-banner');
const activeOrderNoEl = document.getElementById('active-order-no');
const activeOrderMetaEl = document.getElementById('active-order-meta');
const activeOrderTotalEl = document.getElementById('active-order-total');

cartToggle?.addEventListener('click', () => {
    const open = cartPanel?.classList.toggle('is-open') ?? false;
    cartToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    cartChevron?.classList.toggle('rotate-180', open);
});

const menu = root ? JSON.parse(root.textContent) : [];
const itemsById = new Map();
menu.forEach((category) => category.items.forEach((item) => itemsById.set(item.id, { ...item, category: category.name })));

const cart = new Map();
let activeOrder = activeOrderData ? JSON.parse(activeOrderData.textContent || 'null') : null;
let isEditing = !!activeOrder;
let activeCategory = 'all';
let searchTerm = '';
let idempotencyKey = window.crypto?.randomUUID ? window.crypto.randomUUID() : String(Date.now()) + Math.random();
let payState = { method: 'cash', cash: null };

function hydrateCartFromOrder() {
    cart.clear();

    if (!activeOrder?.lines?.length) return;

    activeOrder.lines.forEach((line) => {
        const key = lineKey(line.menu_item_id, line.variant_id);
        const isTanpa = line.portion === 'tanpa_nasi';
        const existing = cart.get(key);

        if (existing) {
            existing.qty += Number(line.qty || 1);
            if (isTanpa) {
                existing.tanpaNasi += Number(line.qty || 1);
                existing.existingTanpaId = line.id;
            } else {
                existing.existingNormalId = line.id;
            }
            return;
        }

        cart.set(key, {
            key,
            menu_item_id: line.menu_item_id,
            variant_id: line.variant_id,
            name: line.name.replace(' - TANPA NASI', ''),
            qty: Number(line.qty || 1),
            tanpaNasi: isTanpa ? Number(line.qty || 1) : 0,
            note: line.note || '',
            existingNormalId: isTanpa ? null : line.id,
            existingTanpaId: isTanpa ? line.id : null,
        });
    });
}

hydrateCartFromOrder();

function requireOrderLabel() {
    if (activeOrder) return true;

    if ((labelInput?.value ?? '').trim() === '') {
        const isTakeaway = typeSelect?.value === 'takeaway';
        toast((isTakeaway ? 'Nomor antrian' : 'Nomor meja') + ' wajib diisi.', 'danger');
        labelInput?.focus();
        return false;
    }

    if ((customerInput?.value ?? '').trim() === '') {
        toast('Nama pelanggan wajib diisi.', 'danger');
        customerInput?.focus();
        return false;
    }

    return true;
}

const rupiah = (value) => 'Rp' + Number(value || 0).toLocaleString('id-ID');
const escapeHtml = (value) => String(value).replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[char]));
const cartTotal = () => [...cart.values()].reduce((sum, line) => sum + lineTotal(line), 0);
const combinedTotal = () => (isEditing ? 0 : (activeOrder ? Number(activeOrder.total || 0) : 0)) + cartTotal();

document.querySelectorAll('[data-cat]').forEach((button) => {
    button.addEventListener('click', () => {
        activeCategory = button.dataset.cat;
        document.querySelectorAll('[data-cat]').forEach((other) => {
            const active = other === button;
            other.classList.toggle('bg-walnut', active);
            other.classList.toggle('text-white', active);
            other.classList.toggle('border-walnut', active);
            other.classList.toggle('border-caramel', !active);
            other.classList.toggle('bg-white', !active);
            other.classList.toggle('text-espresso', !active);
        });
        renderGrid();
    });
});

searchInput?.addEventListener('input', () => {
    searchTerm = searchInput.value.trim().toLowerCase();
    renderGrid();
});

typeSelect?.addEventListener('change', () => {
    const takeaway = typeSelect.value === 'takeaway';
    labelText.textContent = takeaway ? 'Nomor antrian' : 'Nomor meja';
    labelInput.placeholder = takeaway ? 'Contoh: 7' : 'Contoh: 12';
});

function renderGrid() {
    if (!grid) return;
    grid.innerHTML = '';
    let shown = 0;

    menu.forEach((category) => {
        if (activeCategory !== 'all' && String(category.id) !== String(activeCategory)) return;

        const items = category.items.filter((item) => !searchTerm || item.name.toLowerCase().includes(searchTerm));
        if (!items.length) return;

        const section = document.createElement('div');
        section.className = 'mt-2';

        const heading = document.createElement('div');
        heading.className = 'mb-2 flex items-center gap-2 text-[13px] font-semibold uppercase tracking-wide text-ink-soft';
        heading.innerHTML = '<span>' + escapeHtml(category.name) + '</span><span class="h-px flex-1 bg-line"></span>';
        section.appendChild(heading);

        const row = document.createElement('div');
        row.className = 'flex flex-col gap-2';

        items.forEach((item) => {
            shown++;
            const inCart = [...cart.values()].filter((line) => line.menu_item_id === item.id).reduce((sum, line) => sum + line.qty, 0);
            const button = document.createElement('button');
            button.type = 'button';
            button.dataset.itemId = item.id;
            button.className = 'card group flex w-full items-center justify-between gap-3 border-caramel px-4 py-3 text-left transition hover:bg-sand/40 focus:outline-none focus-visible:ring-2 focus-visible:ring-caramel disabled:cursor-not-allowed disabled:opacity-50';
            button.disabled = !item.available;

            const meta = !item.available
                ? `<span class="badge badge-danger">${escapeHtml(item.sold_out_reason || 'Habis')}</span>`
                : (item.variants.length ? '<span class="text-[11px] font-medium text-caramel">Pilih varian</span>' : '');

            button.innerHTML = `
                <div class="flex min-w-0 items-center gap-3">
                    <span class="flex h-9 min-w-9 items-center justify-center rounded-full bg-sand text-sm font-semibold text-espresso">${inCart > 0 ? inCart : '+'}</span>
                    <div class="min-w-0">
                        <p class="truncate text-[15px] font-semibold leading-snug text-espresso">${escapeHtml(item.name)}</p>
                        <p class="tnum text-sm text-ink-soft">${rupiah(item.price)}</p>
                    </div>
                </div>
                <div class="flex shrink-0 items-center gap-2">${meta}</div>
            `;

            button.addEventListener('click', () => {
                if (!item.available) return;
                if (item.variants.length) {
                    openVariantModal(item);
                } else {
                    addToCart(item, null);
                }
            });

            row.appendChild(button);
        });

        section.appendChild(row);
        grid.appendChild(section);
    });

    if (empty) empty.hidden = shown > 0;
}

function lineKey(menuItemId, variantId) {
    return menuItemId + ':' + (variantId || '');
}

function variantOf(line) {
    const item = itemsById.get(line.menu_item_id);
    if (!item || !line.variant_id) return null;
    return (item.variants || []).find((v) => String(v.id) === String(line.variant_id)) || null;
}

function lineBasePrice(line) {
    const item = itemsById.get(line.menu_item_id);
    if (!item) return Number(line.price || 0);

    const variant = variantOf(line);
    if (variant) return Number(variant.price || 0);

    return Number(item.price || 0);
}

function lineTanpaNasiPrice(line) {
    const item = itemsById.get(line.menu_item_id);
    if (item && item.price_tanpa_nasi !== null && item.price_tanpa_nasi !== undefined) {
        return Number(item.price_tanpa_nasi);
    }

    return Math.max(0, lineBasePrice(line) - 5000);
}

const lineNormalCount = (line) => Math.max(0, Number(line.qty || 0) - Number(line.tanpaNasi || 0));

function lineTotal(line) {
    const normal = lineNormalCount(line);
    const tanpa = Number(line.tanpaNasi || 0);
    return normal * lineBasePrice(line) + tanpa * lineTanpaNasiPrice(line);
}

function expandLine(line) {
    const normal = lineNormalCount(line);
    const tanpa = Number(line.tanpaNasi || 0);
    const out = [];

    if (normal > 0) out.push({ qty: normal, name: line.name, price: lineBasePrice(line), note: line.note });
    if (tanpa > 0) out.push({ qty: tanpa, name: line.name + ' - TANPA NASI', price: lineTanpaNasiPrice(line), note: line.note });
    if (!out.length) out.push({ qty: line.qty, name: line.name, price: lineBasePrice(line), note: line.note });

    return out;
}

function addToCart(item, variant) {
    const key = lineKey(item.id, variant ? variant.id : null);
    const existing = cart.get(key);

    if (existing) {
        existing.qty += 1;
    } else {
        cart.set(key, {
            key,
            menu_item_id: item.id,
            variant_id: variant ? variant.id : null,
            name: item.name + (variant ? ' - ' + variant.name : ''),
            qty: 1,
            tanpaNasi: 0,
            note: '',
            existingNormalId: null,
            existingTanpaId: null,
            addedAt: Date.now(),
        });
    }

    renderCart();
    renderGrid();
}

function changeQty(key, delta) {
    const line = cart.get(key);
    if (!line) return;
    line.qty += delta;

    if (line.qty <= 0) {
        cart.delete(key);
    } else {
        line.tanpaNasi = Math.min(line.tanpaNasi || 0, line.qty);

        const options = ['Pedas', 'Sedang', 'Tidak Pedas'];
        const parts = (line.note || '').split(',').map((part) => part.trim()).filter(Boolean);
        const spices = parts.filter((part) => options.includes(part));
        const others = parts.filter((part) => !options.includes(part));

        while (spices.length > line.qty) spices.shift();

        line.note = [...others, ...spices].join(', ').slice(0, 120);
    }
    renderCart();
    renderGrid();
}

function renderCart() {
    if (!cartWrap) return;
    cartWrap.innerHTML = '';

const lines = [...cart.values()].sort((a, b) => (b.addedAt || 0) - (a.addedAt || 0));
    const subtotal = cartTotal();
    const total = combinedTotal();
    const qtyTotal = lines.reduce((sum, line) => sum + line.qty, 0);
    if (countEl) countEl.textContent = qtyTotal;
    if (countMobileEl) countMobileEl.textContent = qtyTotal + ' item';
    if (totalMobileEl) totalMobileEl.textContent = rupiah(total);
    if (subtotalEl) subtotalEl.textContent = rupiah(subtotal);
    if (totalEl) totalEl.textContent = rupiah(total);
if (cartEmpty) cartEmpty.hidden = lines.length > 0;
    const cartLabel = isEditing ? 'Edit pesanan' : 'Pesanan baru';
    if (cartTitle) cartTitle.textContent = cartLabel;
    if (cartTitleMobile) cartTitleMobile.textContent = cartLabel;
    if (saveBtn) {
        saveBtn.textContent = isEditing ? 'Simpan Perubahan' : 'Open Bill';
        saveBtn.disabled = lines.length === 0;
    }
    payBtn.disabled = lines.length === 0;

    lines.forEach((line) => {
        const categoryName = (itemsById.get(line.menu_item_id)?.category || '').toLowerCase();
        const isFood = categoryName.includes('makanan');
        const spiceOptions = ['Pedas', 'Sedang', 'Tidak Pedas'];
        const noteParts = (line.note || '').split(',').map((part) => part.trim()).filter(Boolean);
        const spiceCounts = { Pedas: 0, Sedang: 0, 'Tidak Pedas': 0 };
        noteParts.filter((part) => spiceOptions.includes(part)).forEach((part) => { spiceCounts[part] += 1; });
        const spiceTotal = spiceOptions.reduce((sum, option) => sum + spiceCounts[option], 0);
        const noteChips = spiceOptions
            .map((option) => {
                const count = spiceCounts[option];
                return `
                    <div class="flex items-center justify-between gap-2 rounded-lg border border-line bg-ivory px-3 py-1.5">
                        <span class="text-[13px] font-medium text-espresso">${option}</span>
                        <div class="flex items-center gap-1">
                            <button type="button" data-spice-minus="${option}" ${count === 0 ? 'disabled' : ''} class="flex h-8 w-8 items-center justify-center rounded-md border border-line bg-white text-base font-semibold text-espresso transition hover:bg-sand disabled:cursor-not-allowed disabled:opacity-40" aria-label="Kurangi ${option}">-</button>
                            <span class="tnum w-7 text-center text-sm font-semibold text-espresso">${count}</span>
                            <button type="button" data-spice-plus="${option}" ${spiceTotal >= line.qty ? 'disabled' : ''} class="flex h-8 w-8 items-center justify-center rounded-md border border-line bg-white text-base font-semibold text-espresso transition hover:bg-sand disabled:cursor-not-allowed disabled:opacity-40" aria-label="Tambah ${option}">+</button>
                        </div>
                    </div>
                `;
            })
            .join('');

        const tanpaCount = Number(line.tanpaNasi || 0);
        const normalCount = Math.max(0, line.qty - tanpaCount);
        const portionBlock = isFood ? `
            <div class="mt-2">
                <p class="mb-1 text-[11px] font-medium uppercase tracking-wide text-ink-soft">Porsi</p>
                <div class="flex items-center justify-between gap-2 rounded-lg border border-line bg-ivory px-3 py-1.5">
                    <span class="text-[13px] font-medium text-espresso">Tanpa Nasi</span>
                    <div class="flex items-center gap-1">
                        <button type="button" data-portion-minus ${tanpaCount === 0 ? 'disabled' : ''} class="flex h-8 w-8 items-center justify-center rounded-md border border-line bg-white text-base font-semibold text-espresso transition hover:bg-sand disabled:cursor-not-allowed disabled:opacity-40" aria-label="Kurangi tanpa nasi">-</button>
                        <span class="tnum w-7 text-center text-sm font-semibold text-espresso">${tanpaCount}</span>
                        <button type="button" data-portion-plus ${tanpaCount >= line.qty ? 'disabled' : ''} class="flex h-8 w-8 items-center justify-center rounded-md border border-line bg-white text-base font-semibold text-espresso transition hover:bg-sand disabled:cursor-not-allowed disabled:opacity-40" aria-label="Tambah tanpa nasi">+</button>
                    </div>
                </div>
                <p class="mt-1 text-[11px] text-ink-soft">${normalCount} pakai nasi · ${tanpaCount} tanpa nasi</p>
            </div>
        ` : '';

        const row = document.createElement('div');
        row.className = 'rounded-xl border-2 border-caramel/40 bg-white p-3 shadow-sm';
        row.innerHTML = `
            <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                    <p class="truncate text-sm font-semibold text-espresso">${escapeHtml(line.name)}</p>
                    <p class="tnum mt-0.5 text-[13px] text-ink-soft">${rupiah(lineBasePrice(line))}${tanpaCount > 0 ? ' · tanpa nasi ' + rupiah(lineTanpaNasiPrice(line)) : ''}</p>
                </div>
                <button type="button" data-remove class="text-ink-soft hover:text-danger" aria-label="Hapus item">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18"/></svg>
                </button>
            </div>
            <label class="mt-2 block">
                <span class="mb-1 block text-[11px] font-medium uppercase tracking-wide text-ink-soft">Keterangan (opsional)</span>
                <input type="text" data-note-input maxlength="120" value="${escapeHtml(line.note || '')}"
                    class="w-full rounded-md border border-line bg-ivory px-2.5 py-1.5 text-[13px] text-espresso placeholder:text-ink-soft/70 focus:border-caramel focus:outline-none focus:ring-2 focus:ring-caramel/30"
                    placeholder="Contoh: tanpa pedas, extra sambal">
            </label>
            ${portionBlock}
            ${isFood ? `<div class="mt-2"><p class="mb-1 text-[11px] font-medium uppercase tracking-wide text-ink-soft">Rasa / Level</p><div class="space-y-1.5">${noteChips}</div></div>` : ''}
            <div class="mt-2 flex items-center justify-between">
                <div class="flex items-center gap-1">
                    <button type="button" data-minus class="flex h-8 w-8 items-center justify-center rounded-md border border-line text-espresso hover:bg-sand" aria-label="Kurangi">-</button>
                    <span class="tnum w-8 text-center text-sm font-semibold">${line.qty}</span>
                    <button type="button" data-plus class="flex h-8 w-8 items-center justify-center rounded-md border border-line text-espresso hover:bg-sand" aria-label="Tambah">+</button>
                </div>
                <span class="tnum text-sm font-semibold text-espresso">${rupiah(lineTotal(line))}</span>
            </div>
        `;

        row.querySelector('[data-minus]').addEventListener('click', () => changeQty(line.key, -1));
        row.querySelector('[data-plus]').addEventListener('click', () => changeQty(line.key, 1));
        row.querySelector('[data-remove]').addEventListener('click', () => {
            cart.delete(line.key);
            renderCart();
            renderGrid();
        });
        const noteInput = row.querySelector('[data-note-input]');
        noteInput.addEventListener('input', () => {
            line.note = noteInput.value.slice(0, 120);
        });

        const flushNote = () => {
            renderCart();
            renderGrid();
        };
        noteInput.addEventListener('blur', flushNote);

        const applySpice = (option, delta) => {
            const options = ['Pedas', 'Sedang', 'Tidak Pedas'];
            const parts = (line.note || '').split(',').map((part) => part.trim()).filter(Boolean);
            const others = parts.filter((part) => !options.includes(part));
            const counts = { Pedas: 0, Sedang: 0, 'Tidak Pedas': 0 };
            parts.filter((part) => options.includes(part)).forEach((part) => { counts[part] += 1; });

            counts[option] = Math.max(0, counts[option] + delta);

            const total = options.reduce((sum, opt) => sum + counts[opt], 0);
            if (total > line.qty) {
                toast(`Maksimal ${line.qty} pintasan rasa (sesuai jumlah item).`, 'danger');
                return;
            }

            const tokens = [];
            options.forEach((opt) => { for (let i = 0; i < counts[opt]; i += 1) tokens.push(opt); });
            line.note = [...others, ...tokens].join(', ').slice(0, 120);
            renderCart();
            renderGrid();
        };

        row.querySelectorAll('[data-spice-plus]').forEach((btn) => {
            btn.addEventListener('click', () => applySpice(btn.dataset.spicePlus, 1));
        });
        row.querySelectorAll('[data-spice-minus]').forEach((btn) => {
            btn.addEventListener('click', () => applySpice(btn.dataset.spiceMinus, -1));
        });

        const applyPortion = (delta) => {
            const next = Math.max(0, Math.min(line.qty, Number(line.tanpaNasi || 0) + delta));
            if (next === Number(line.tanpaNasi || 0)) return;
            line.tanpaNasi = next;
            renderCart();
            renderGrid();
        };

        row.querySelector('[data-portion-plus]')?.addEventListener('click', () => applyPortion(1));
        row.querySelector('[data-portion-minus]')?.addEventListener('click', () => applyPortion(-1));

cartWrap.appendChild(row);
    });
}

function syncActiveOrderUi() {
    if (!activeOrder) {
        activeOrderBanner?.classList.add('hidden');
        [typeSelect, labelInput, customerInput].forEach((field) => {
            if (field) field.disabled = false;
        });
        return;
    }

    activeOrderBanner?.classList.remove('hidden');
    if (activeOrderNoEl) {
        activeOrderNoEl.textContent = (activeOrder.customer_name ? activeOrder.customer_name + ' · ' : '') + activeOrder.order_no;
    }
    if (activeOrderMetaEl) {
        const typeLabel = activeOrder.type === 'takeaway' ? 'Takeaway' : 'Dine-in';
        const label = activeOrder.label
            ? (activeOrder.type === 'takeaway' ? 'Antrian ' : 'Meja ') + activeOrder.label
            : '';
        activeOrderMetaEl.textContent = [typeLabel, label].filter(Boolean).join(' · ');
    }
    if (activeOrderTotalEl) activeOrderTotalEl.textContent = rupiah(activeOrder.total);

    if (typeSelect) {
        typeSelect.value = activeOrder.type;
        typeSelect.disabled = true;
    }
    if (labelInput) {
        labelInput.value = activeOrder.label || '';
        labelInput.disabled = true;
        labelInput.placeholder = activeOrder.type === 'takeaway' ? 'Contoh: 7' : 'Contoh: 12';
    }
    if (labelText) {
        labelText.textContent = activeOrder.type === 'takeaway' ? 'Nomor antrian' : 'Nomor meja';
    }
    if (customerInput) {
        customerInput.value = activeOrder.customer_name || '';
        customerInput.disabled = true;
    }
}

const variantModal = document.getElementById('variant-modal');
const variantOptions = document.getElementById('variant-options');
const variantTitle = document.getElementById('variant-title');

function openVariantModal(item) {
    if (!variantModal) return;
    variantTitle.textContent = item.name;
    variantOptions.innerHTML = '';

    item.variants.forEach((variant) => {
        const button = document.createElement('button');
        button.type = 'button';
        button.disabled = !variant.available;
        button.className = 'flex w-full items-center justify-between rounded-lg border border-line bg-white px-4 py-3 text-left hover:border-caramel disabled:opacity-50';
        button.innerHTML = `<span class="text-sm font-medium text-espresso">${escapeHtml(variant.name)}</span><span class="tnum text-sm text-ink-soft">${rupiah(variant.price)}</span>`;
        button.addEventListener('click', () => {
            addToCart(item, variant);
            closeModal(variantModal);
        });
        variantOptions.appendChild(button);
    });

    openModal(variantModal);
}

const payModal = document.getElementById('pay-modal');
const payTotal = document.getElementById('pay-total');
const cashSection = document.getElementById('cash-section');
const qrisSection = document.getElementById('qris-section');
const cashInput = document.getElementById('cash-input');
const changeEl = document.getElementById('change-value');
const payConfirm = document.getElementById('pay-confirm');
const payPreview = document.getElementById('pay-preview');

payBtn?.addEventListener('click', () => {
    if (!cart.size) return;
    if (!requireOrderLabel()) return;
    payTotal.textContent = rupiah(combinedTotal());
    payState = { method: 'cash', cash: null };
    document.querySelectorAll('[data-method]').forEach((button) => {
        const active = button.dataset.method === 'cash';
        button.classList.toggle('border-walnut', active);
        button.classList.toggle('bg-sand', active);
    });
cashSection.hidden = false;
    if (qrisSection) qrisSection.hidden = true;
    cashInput.value = '';
    changeEl.textContent = rupiah(0);
    openModal(payModal);
    cashInput.focus();
});

document.querySelectorAll('[data-method]').forEach((button) => {
    button.addEventListener('click', () => {
        payState.method = button.dataset.method;
        document.querySelectorAll('[data-method]').forEach((other) => {
            const active = other === button;
            other.classList.toggle('border-walnut', active);
            other.classList.toggle('bg-sand', active);
        });
cashSection.hidden = payState.method !== 'cash';
        if (qrisSection) qrisSection.hidden = payState.method !== 'qris';
    });
});

document.querySelectorAll('[data-cash]').forEach((button) => {
    button.addEventListener('click', () => {
        cashInput.value = button.dataset.cash;
        window.formatRupiahInput?.(cashInput);
        updateChange();
    });
});

cashInput?.addEventListener('input', updateChange);
cashInput?.addEventListener('keydown', (event) => {
    if (event.key === 'Enter') {
        event.preventDefault();
        payConfirm.click();
    }
});

function readCash() {
    return Number(String(cashInput?.value ?? '').replace(/[^\d]/g, '')) || 0;
}

function updateChange() {
    const total = combinedTotal();
    const cash = readCash();
    payState.cash = cash;
    changeEl.textContent = rupiah(Math.max(0, cash - total));
}

function openModal(modal) {
    modal.classList.remove('hidden');
    modal.classList.add('flex');
    document.body.classList.add('overflow-hidden');
}

function closeModal(modal) {
    modal.classList.add('hidden');
    modal.classList.remove('flex');
    document.body.classList.remove('overflow-hidden');
}

document.querySelectorAll('[data-close]').forEach((button) => {
    button.addEventListener('click', () => {
        const modal = button.closest('[data-modal]');
        if (modal) closeModal(modal);
    });
});

async function fetchNextOrderNo() {
    try {
        const res = await fetch('/pos/next-number', { headers: { 'Accept': 'application/json' } });
        if (res.ok) {
            const data = await res.json();
            if (data.order_no) return data.order_no;
        }
    } catch (e) {
        // biarkan fallback draft
    }
    return '(draft)';
}

saveBtn?.addEventListener('click', () => {
    if (!cart.size) return;
    if (!requireOrderLabel()) return;
    submitOrder(false);
});

const receiptModal = document.getElementById('receipt-modal');
const receiptPreview = document.getElementById('receipt-preview');
const receiptConfirm = document.getElementById('receipt-confirm');
const previewTitle = document.getElementById('preview-title');
const previewLogo = document.getElementById('receipt-logo');
const previewCut = document.getElementById('receipt-cut');
let receiptMode = 'save';
let previewOptions = null;
let previewTab = 'receipt';

function previewHelpers(W) {
    const sep = '-'.repeat(W);
    const line = '='.repeat(W);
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
        words.forEach((w) => {
            if (!cur) cur = w;
            else if ((cur + ' ' + w).length <= W) cur += ' ' + w;
            else { out.push(cur); cur = w; }
        });
        if (cur) out.push(cur);
        return out.length ? out : [''];
    };
    const money = (n) => Number(n).toLocaleString('id-ID');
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
    return { W, sep, line, twoCol, center, wrap, money, wrapFirst, itemLines };
}

function nowParts() {
    const now = new Date();
    return {
        dd: String(now.getDate()).padStart(2, '0'),
        mm: String(now.getMonth() + 1).padStart(2, '0'),
        yyyy: now.getFullYear(),
        hh: String(now.getHours()).padStart(2, '0'),
        mi: String(now.getMinutes()).padStart(2, '0'),
    };
}

function buildReceiptRows(options, H) {
    const { sep, twoCol, center, wrap, money, itemLines } = H;
    const { orderNo, method, paid, cash, customer, type, label, lines, total, qtyTotal } = options;
    const { dd, mm, yyyy, hh, mi } = nowParts();
    const methodLabels = { cash: 'Tunai', qris: 'QRIS', card: 'Kartu', transfer: 'Transfer' };
    const methodLabel = methodLabels[method] || String(method).toUpperCase();

    const rows = [];
    wrap(outlet.address || '').forEach((l) => { if (l) rows.push(center(l)); });
    rows.push(sep);
    rows.push('No. Pesanan : ' + orderNo);
    rows.push('Tanggal     : ' + dd + '/' + mm + '/' + yyyy + ' ' + hh + ':' + mi);
rows.push('Customer    : ' + (customer || '-'));
    if (type === 'dine-in' && label) {
        rows.push('Meja        : ' + label);
    } else if (type === 'takeaway' && label) {
        rows.push('Antrian     : ' + label);
    }
    rows.push(sep);
    lines.forEach((line) => {
        itemLines(line.qty + ' x ' + line.name, money(line.price * line.qty)).forEach((row) => rows.push(row));
        if (line.note) rows.push('   * ' + line.note);
    });
    rows.push(sep);
    rows.push(twoCol('Total Qty', String(qtyTotal)));
    rows.push(twoCol('Sub Total', money(total)));
    rows.push(twoCol('TOTAL', money(total)));
rows.push(twoCol('Pembayaran', methodLabel));
    rows.push(twoCol('Bayar', money(paid && method === 'cash' && cash > 0 ? cash : total)));
    if (paid && method === 'cash' && cash > total) {
        rows.push(twoCol('Kembali', money(cash - total)));
    }
    rows.push('Status: ' + (paid ? 'LUNAS' : 'TERBUKA'));
    rows.push(sep);
rows.push(center(outlet.footer || 'Terima kasih'));
    rows.push(center('Kasir: ' + (outlet.cashier || '-')));
    rows.push(center('@narafitnessresto'));
    rows.push(center('created by MasakSeni'));

    return rows;
}

function buildKitchenRows(options, H) {
    const { sep, line, twoCol, wrap } = H;
    const { orderNo, type, label, customer, lines, kitchenLines, kitchenAddition } = options;
    const { dd, mm, hh, mi } = nowParts();
    const items = Array.isArray(kitchenLines) ? kitchenLines : lines;

    const rows = [];
    rows.push(line);
    rows.push(twoCol(kitchenAddition ? '*** TAMBAHAN ***' : 'DAPUR', dd + '/' + mm + ' ' + hh + ':' + mi));
    rows.push(twoCol('MEJA ' + (label || '-'), (type === 'dine-in' ? 'DINE-IN' : 'TAKEAWAY') + '   ' + orderNo));
    if (customer) rows.push('PELANGGAN: ' + customer.toUpperCase());
    rows.push(line);
    items.forEach((lineItem) => {
        wrap((lineItem.qty + '   ' + lineItem.name).toUpperCase()).forEach((row) => rows.push(row));
        if (lineItem.note) rows.push('      >> ' + lineItem.note.toUpperCase());
    });
    rows.push(sep);
    rows.push('Kasir: ' + (outlet.cashier || '-'));
    rows.push(line);

    return rows;
}

function renderPreview() {
    if (!previewOptions) return;

    const isKitchen = previewTab === 'kitchen';
    const width = isKitchen
        ? (Number(outlet.kitchen_width) || Number(outlet.width) || 48)
        : (Number(outlet.width) || 48);
    const helpers = previewHelpers(width);
    const rows = isKitchen ? buildKitchenRows(previewOptions, helpers) : buildReceiptRows(previewOptions, helpers);

    receiptPreview.textContent = rows.join('\n');

    previewLogo?.classList.toggle('hidden', isKitchen);
    previewCut?.classList.toggle('hidden', isKitchen);
    if (previewLogo && !isKitchen) {
        previewLogo.onerror = () => previewLogo.classList.add('hidden');
    }
    if (previewTitle) {
        previewTitle.textContent = isKitchen ? 'Pratinjau tiket dapur' : 'Pratinjau struk';
    }

    document.querySelectorAll('[data-preview-tab]').forEach((button) => {
        const active = button.dataset.previewTab === previewTab;
        button.classList.toggle('bg-walnut', active);
        button.classList.toggle('text-white', active);
        button.classList.toggle('border-walnut', active);
        button.classList.toggle('bg-white', !active);
        button.classList.toggle('text-espresso', !active);
        button.classList.toggle('border-line', !active);
    });
}

document.querySelectorAll('[data-preview-tab]').forEach((button) => {
    button.addEventListener('click', () => {
        previewTab = button.dataset.previewTab;
        renderPreview();
    });
});

function openReceiptPreview(options = {}) {
    if (!cart.size || !receiptModal) return;

    const method = options.method || 'cash';
    const paid = !!options.paid;
    const cartLines = [...cart.values()];
    const newLines = cartLines.flatMap((line) => expandLine(line));
    const existingLines = isEditing
        ? []
        : (activeOrder ? (activeOrder.lines || []).map((line) => ({
            qty: Number(line.qty || 0),
            name: line.name,
            price: Number(line.price || 0),
            note: line.note,
        })) : []);
    const lines = [...existingLines, ...newLines];
    const kitchenLines = newLines;
    const total = combinedTotal();

    previewOptions = {
        orderNo: activeOrder ? activeOrder.order_no : (options.orderNo || '(draft)'),
        method,
        paid,
        cash: Number(options.cash || 0),
        customer: activeOrder?.customer_name || customerInput?.value?.trim() || '',
        type: activeOrder?.type || typeSelect.value,
        label: activeOrder?.label || labelInput.value.trim(),
        lines,
        kitchenLines,
        kitchenAddition: !!activeOrder,
        total,
        qtyTotal: lines.reduce((sum, line) => sum + line.qty, 0),
    };

    receiptMode = options.mode || (paid ? 'pay' : 'save');
    if (receiptConfirm) {
        receiptConfirm.textContent = receiptMode === 'save'
            ? (isEditing ? 'Simpan Perubahan' : 'Open Bill')
            : (receiptMode === 'pay' ? 'Bayar & Cetak' : 'Tutup');
    }

    document.querySelectorAll('[data-preview-tab]').forEach((button) => {
        if (button.dataset.previewTab === 'kitchen') {
            button.classList.add('hidden');
        }
    });

    previewTab = 'receipt';
    renderPreview();
    openModal(receiptModal);
}

receiptConfirm?.addEventListener('click', () => {
    const mode = receiptMode;
    closeModal(receiptModal);
    if (mode === 'preview') {
        return;
    }
    submitOrder(mode === 'pay');
});

payPreview?.addEventListener('click', async () => {
    if (!cart.size) return;
    const orderNo = activeOrder ? activeOrder.order_no : await fetchNextOrderNo();
    openReceiptPreview({
        orderNo,
        method: payState.method,
        paid: true,
        cash: readCash(),
        mode: 'preview',
    });
});

payConfirm?.addEventListener('click', async () => {
    if (!cart.size) return;
    if (payState.method === 'cash') {
        if (readCash() < combinedTotal()) {
            toast('Uang tunai kurang dari total.', 'danger');
            return;
        }
    }
    submitOrder(true);
});

function base64ToBlob(base64) {
    const binary = atob(base64);
    const bytes = new Uint8Array(binary.length);
    for (let i = 0; i < binary.length; i += 1) {
        bytes[i] = binary.charCodeAt(i);
    }
    return new Blob([bytes], { type: 'application/octet-stream' });
}

async function sendPrintBridge(printbridge, onlyJobs = null) {
    const jobs = Array.isArray(onlyJobs) ? onlyJobs : (Array.isArray(printbridge?.jobs) ? printbridge.jobs : []);
    const isAndroid = /Android/i.test(navigator.userAgent);

    if (!jobs.length || !isAndroid) {
        return { ok: true, failed: 0, total: jobs.length };
    }

    const base = String(printbridge.url || '').replace(/\/$/, '');
    const contentType = printbridge.content_type || 'application/octet-stream';
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

    const results = await Promise.allSettled(jobs.map(async (job) => {
        const params = new URLSearchParams();

        if (job.format) {
            params.set('format', String(job.format));
        } else {
            params.set('printer', job.printer);
        }

        const res = await fetch(`${base}/print?${params.toString()}`, {
            method: 'POST',
            headers: { 'Content-Type': contentType },
            body: base64ToBlob(job.payload),
        });

        if (!res.ok) {
            let detail = '';
            try {
                detail = (await res.text()).slice(0, 120);
            } catch (e) {
                // biarkan kosong
            }
            throw new Error(`HTTP ${res.status}${detail ? ': ' + detail : ''}`);
        }

        if (printbridge.ack_base) {
fetch(`${printbridge.ack_base}/${encodeURIComponent(job.uuid)}/ack`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                    },
                    body: JSON.stringify({ status: 'printed' }),
                    keepalive: true,
                }).catch(() => {});
        }

        return job;
    }));

    const failures = results.filter((result) => result.status === 'rejected');
    const reason = failures[0]?.reason?.message || 'tidak diketahui';

    failures.forEach((failure) => console.warn('PrintBridge gagal:', failure.reason));

    return { ok: failures.length === 0, failed: failures.length, total: jobs.length, reason };
}

function ackPrintJob(printbridge, uuid) {
    if (!printbridge.ack_base) return;

    const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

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
}

function printIntent(job, printbridge) {
    const pkg = job.package || (job.station === 'cashier'
        ? printbridge.cashier_package
        : printbridge.kitchen_package);

    return `intent:base64,${job.payload}#Intent;scheme=rawbt;package=${pkg};end;`;
}

function jobTransport(job, printbridge) {
    if (job.transport) return job.transport;

    return job.station === 'cashier'
        ? (printbridge.cashier_transport || 'intent')
        : (printbridge.kitchen_transport || printbridge.transport || 'http');
}

const PRINT_INTENT_QUEUE = 'nara.print.intent.queue';

function flushPrintIntentQueue() {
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
}

window.addEventListener('pageshow', flushPrintIntentQueue);
document.addEventListener('visibilitychange', () => {
    if (!document.hidden) flushPrintIntentQueue();
});

function sendPrintIntents(printbridge, onlyJobs = null) {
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
}

async function submitOrder(withPayment) {
    if (!cart.size) {
        toast('Keranjang masih kosong.', 'danger');
        return;
    }
    if (!requireOrderLabel()) return;

const type = typeSelect.value;
    const items = [];
    [...cart.values()].forEach((line) => {
        const normal = lineNormalCount(line);
        const tanpa = Number(line.tanpaNasi || 0);

        if (normal > 0 || tanpa === 0) {
            items.push({
                id: line.existingNormalId || null,
                menu_item_id: line.menu_item_id,
                variant_id: line.variant_id,
                qty: normal > 0 ? normal : line.qty,
                note: line.note || null,
                portion: null,
            });
        }

        if (tanpa > 0) {
            items.push({
                id: line.existingTanpaId || null,
                menu_item_id: line.menu_item_id,
                variant_id: line.variant_id,
                qty: tanpa,
                note: line.note || null,
                portion: 'tanpa_nasi',
            });
        }
    });

    const payload = {
        idempotency_key: idempotencyKey,
        items,
        pay: withPayment,
        method: withPayment ? payState.method : null,
        cash_received: withPayment && payState.method === 'cash' ? readCash() : null,
    };

    if (activeOrder) {
        payload.order_id = activeOrder.id;
    } else {
        payload.type = type;
        payload.table_label = type === 'dine-in' ? (labelInput.value || null) : null;
        payload.queue_no = type === 'takeaway' ? (labelInput.value || null) : null;
        payload.customer_name = customerInput?.value?.trim() || null;
    }

    const endpoint = activeOrder ? `/pos/order/${activeOrder.id}` : '/pos/order';
    const verb = activeOrder ? 'PUT' : 'POST';

    setBusy(true);

    try {
        const response = await fetch(endpoint, {
            method: verb,
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf,
            },
            body: JSON.stringify(payload),
        });

        const data = await response.json().catch(() => ({}));

        if (!response.ok) {
            const message = data.message || Object.values(data.errors || {}).flat()[0] || 'Pesanan gagal disimpan.';
            toast(message, 'danger');
            return;
        }

        toast(data.message, 'success');

        if (data.printbridge?.jobs?.length) {
            startPrintFlow(data.printbridge);
        } else {
            window.naraRawbtPrint?.();
        }

        const wasActiveOrder = !!activeOrder;
        idempotencyKey = window.crypto?.randomUUID ? window.crypto.randomUUID() : String(Date.now()) + Math.random();

        if (wasActiveOrder) {
            if (data.order?.status === 'paid') {
                activeOrder = null;
                isEditing = false;
                cart.clear();
                syncActiveOrderUi();
            } else if (data.order) {
                activeOrder = {
                    ...activeOrder,
                    ...data.order,
                    lines: data.order.lines || [],
                    total: Number(data.order.total || 0),
                };
                isEditing = true;
                hydrateCartFromOrder();
                syncActiveOrderUi();
            }
        } else {
            cart.clear();
        }

        if (!activeOrder) {
            if (wasActiveOrder) {
                if (typeSelect) typeSelect.value = 'dine-in';
                if (labelText) labelText.textContent = 'Nomor meja';
                if (labelInput) labelInput.placeholder = 'Contoh: 12';
            }
            labelInput.value = '';
            if (customerInput) customerInput.value = '';
        }

        closeModal(payModal);
        renderCart();
        renderGrid();
    } catch (error) {
        toast('Tidak bisa menghubungi server. Coba lagi.', 'danger');
    } finally {
        setBusy(false);
    }
}

function setBusy(busy) {
    [saveBtn, payBtn, payConfirm].forEach((button) => {
        if (button) button.disabled = busy;
    });
    if (saveBtn) saveBtn.textContent = busy ? 'Menyimpan...' : 'Open Bill';
}

function toast(message, tone = 'success') {
    const wrap = document.getElementById('toast');
    if (!wrap) return;
    const el = document.createElement('div');
    el.className = 'pointer-events-auto flex w-full max-w-md items-start gap-2 rounded-lg px-4 py-3 text-sm font-medium shadow-lg ' +
        (tone === 'danger' ? 'bg-danger text-white' : 'bg-success text-white');
    el.setAttribute('role', tone === 'danger' ? 'alert' : 'status');
    el.textContent = message;
    wrap.appendChild(el);
    window.setTimeout(() => {
        el.style.transition = 'opacity .25s ease';
        el.style.opacity = '0';
        window.setTimeout(() => el.remove(), 250);
    }, 5000);
}

syncActiveOrderUi();
renderGrid();
renderCart();
