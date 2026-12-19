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
const repeatBtn = document.getElementById('repeat-btn');
const searchInput = document.getElementById('menu-search');
const typeSelect = document.getElementById('order-type');
const labelInput = document.getElementById('order-label');
const labelText = document.getElementById('order-label-text');
const orderLabelGroup = document.getElementById('order-label-group');
const orderTypeGroup = document.getElementById('order-type-group');
const customerInput = document.getElementById('customer-name');
const csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
const outletData = document.getElementById('pos-outlet-data');
const outlet = outletData ? JSON.parse(outletData.textContent) : { name: 'Komiu Project', address: '' };
const activeOrderData = document.getElementById('pos-active-order-data');
const activeOrderBanner = document.getElementById('active-order-banner');
const activeOrderNoEl = document.getElementById('active-order-no');
const activeOrderMetaEl = document.getElementById('active-order-meta');
const activeOrderTotalEl = document.getElementById('active-order-total');
const discountPanel = document.getElementById('discount-panel');
const discountType = document.getElementById('discount-type');
const discountValue = document.getElementById('discount-value');
const discountReason = document.getElementById('discount-reason');
const cartDiscountRow = document.getElementById('cart-discount-row');
const cartDiscountEl = document.getElementById('cart-discount');
const cartDiscountLabel = document.getElementById('cart-discount-label');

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
        const optionIds = (line.option_ids || []).map(Number).sort((a, b) => a - b);
        const serviceType = line.service_type || activeOrder.type || 'dine-in';
        const key = lineKey(line.menu_item_id, line.variant_id, optionIds, line.note || '', serviceType);
        const existing = cart.get(key);

        if (existing) {
            existing.qty += Number(line.qty || 1);
            return;
        }

        cart.set(key, {
            key,
            menu_item_id: line.menu_item_id,
            variant_id: line.variant_id,
            option_ids: optionIds,
            name: line.name,
            qty: Number(line.qty || 1),
            service_type: serviceType,
            type_custom: serviceType !== (activeOrder.type || 'dine-in'),
            note: line.note || '',
            existingId: line.id,
            price: Number(line.price || 0),
            addedAt: Date.now(),
        });
    });
}

function hydrateDiscountFromOrder() {
    if (!discountPanel) return;

    const type = activeOrder?.discount_type || '';
    const value = activeOrder?.discount_value ?? '';
    discountType.value = type;
    discountValue.value = type ? value : '';
    discountReason.value = activeOrder?.discount_reason || '';
    syncDiscountInputs();
}

function syncDiscountInputs() {
    if (!discountPanel) return;

    const type = discountType.value;
    discountValue.disabled = !type;
    discountReason.disabled = !type;
    discountValue.max = type === 'percent' ? '100' : '';
    discountValue.placeholder = type === 'percent' ? '0-100 (%)' : (type === 'nominal' ? 'Nominal Rp' : 'Nilai');

    if (!type) {
        discountValue.value = '';
        discountReason.value = '';
    }
}

function resetDiscountUi() {
    if (!discountPanel) return;
    discountType.value = '';
    discountValue.value = '';
    discountReason.value = '';
    syncDiscountInputs();
}

hydrateCartFromOrder();
hydrateDiscountFromOrder();

function requireOrderLabel() {
    if (activeOrder) return true;

    const isTakeaway = typeSelect?.value === 'takeaway';

    if (isTakeaway && (labelInput?.value ?? '').trim() === '') {
        toast('Nomor antrian wajib diisi.', 'danger');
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

function syncTypeUi() {
    const takeaway = typeSelect?.value === 'takeaway';
    if (labelText) labelText.textContent = 'Nomor antrian';
    if (labelInput) labelInput.placeholder = 'Contoh: 7';
    if (orderLabelGroup) {
        orderLabelGroup.classList.toggle('hidden', !takeaway);
    }
    if (orderTypeGroup) {
        orderTypeGroup.classList.toggle('col-span-2', !takeaway);
    }
}

const rupiah = (value) => 'Rp' + Number(value || 0).toLocaleString('id-ID');
const escapeHtml = (value) => String(value).replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[char]));
const cartTotal = () => [...cart.values()].reduce((sum, line) => sum + lineTotal(line), 0);

function discountState() {
    if (!discountPanel) {
        if (activeOrder?.discount_type) {
            return {
                type: activeOrder.discount_type,
                value: Number(activeOrder.discount_value || 0),
                reason: activeOrder.discount_reason || null,
            };
        }

        return { type: null, value: 0, reason: null };
    }
    const type = discountType.value || null;
    const value = Math.max(0, Math.floor(Number(discountValue.value || 0)));
    const reason = (discountReason.value || '').trim();

    return { type, value: type ? value : 0, reason };
}

function discountAmountFor(subtotal) {
    const { type, value } = discountState();
    if (!type || value <= 0) return 0;
    if (type === 'percent') return Math.min(subtotal, Math.round(subtotal * Math.min(100, value) / 100));

    return Math.min(subtotal, value);
}

function combinedTotal() {
    const subtotal = cartTotal();

    return Math.max(0, subtotal - discountAmountFor(subtotal));
}

document.querySelectorAll('[data-cat]').forEach((button) => {
    button.addEventListener('click', () => {
        activeCategory = button.dataset.cat;
        document.querySelectorAll('[data-cat]').forEach((other) => {
            const active = other === button;
            other.classList.toggle('bg-walnut', active);
            other.classList.toggle('text-white', active);
            other.classList.toggle('border-walnut', active);
            other.classList.toggle('border-caramel', !active);
            other.classList.toggle('bg-paper', !active);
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
    syncTypeUi();

    cart.forEach((line) => {
        if (!line.type_custom) {
            line.service_type = typeSelect.value;
        }
    });
    rekeyCart();
    renderCart();
    renderGrid();
});

function rekeyCart() {
    const next = new Map();

    cart.forEach((line) => {
        const ids = (line.option_ids || []).map(Number).sort((a, b) => a - b);
        line.option_ids = ids;
        const key = lineKey(line.menu_item_id, line.variant_id, ids, line.note || '', line.service_type || typeSelect?.value || 'dine-in');
        line.key = key;
        const existing = next.get(key);

        if (existing) {
            existing.qty += line.qty;
            if (line.existingId && !existing.existingId) existing.existingId = line.existingId;
        } else {
            next.set(key, line);
        }
    });

    cart.clear();
    next.forEach((line, key) => cart.set(key, line));
}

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
        row.className = 'grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-4';

        items.forEach((item) => {
            shown++;
            const inCart = [...cart.values()].filter((line) => line.menu_item_id === item.id).reduce((sum, line) => sum + line.qty, 0);
            const button = document.createElement('button');
            button.type = 'button';
            button.dataset.itemId = item.id;
            button.className = 'group relative min-h-[176px] overflow-hidden rounded-2xl border border-line bg-sand text-left shadow-[0_18px_40px_-28px_rgba(0,0,0,0.95)] transition active:scale-[0.98] focus:outline-none focus-visible:ring-2 focus-visible:ring-caramel disabled:cursor-not-allowed disabled:opacity-60';
            button.disabled = !item.available;

            const hasDiscount = item.original_price && Number(item.original_price) > Number(item.price);
            const backdrop = item.image_url
                ? `<div class="absolute inset-0 bg-cover bg-center" style="background-image:url('${escapeHtml(item.image_url)}')"></div>`
                : `<div class="absolute inset-0 bg-gradient-to-br from-walnut/40 via-sand to-night"><span class="flex h-full w-full items-center justify-center text-5xl font-black text-white/10">${escapeHtml((item.name || '?').slice(0, 1).toUpperCase())}</span></div>`;

            button.innerHTML = `
                ${backdrop}
                <div class="absolute inset-0 bg-gradient-to-t from-black/90 via-black/35 to-black/10"></div>
                <div class="relative flex h-full min-h-[176px] flex-col justify-between gap-3 p-3.5">
                    <div class="flex items-start justify-between gap-1.5">
                        <div class="flex flex-wrap gap-1">
                            ${item.discount_label ? `<span class="badge bg-danger text-white">${escapeHtml(item.discount_label)}</span>` : ''}
                            ${item.is_dummy ? '<span class="badge badge-warning">Dummy</span>' : ''}
                            ${!item.available ? `<span class="badge badge-danger">${escapeHtml(item.sold_out_reason || 'Habis')}</span>` : ''}
                        </div>
                        ${inCart > 0 ? `<span class="badge bg-walnut text-white">${inCart}</span>` : ''}
                    </div>
                    <div>
                        <p class="line-clamp-2 text-[18px] font-bold leading-tight text-white drop-shadow">${escapeHtml(item.name)}</p>
                        <div class="mt-1.5 flex flex-wrap items-baseline gap-2">
                            ${hasDiscount ? `<span class="tnum text-[13px] text-white/60 line-through">${rupiah(item.original_price)}</span>` : ''}
                            <span class="tnum text-[18px] font-extrabold text-white">${rupiah(item.price)}</span>
                        </div>
                        ${item.variants.length ? '<span class="mt-1 inline-block text-[13px] font-semibold text-white/85">Pilih varian</span>' : ''}
                    </div>
                </div>
            `;

            button.addEventListener('click', () => {
                if (!item.available) return;

                const hasChoices = item.variants.length || (item.modifier_groups || []).length;

                if (hasChoices) {
                    openItemPanel(item);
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

function lineKey(menuItemId, variantId, optionIds, note, serviceType) {
    return [menuItemId, variantId || '', (optionIds || []).join(','), (note || '').trim(), serviceType || ''].join(':');
}

function variantOf(line) {
    const item = itemsById.get(line.menu_item_id);
    if (!item || !line.variant_id) return null;
    return (item.variants || []).find((v) => String(v.id) === String(line.variant_id)) || null;
}

function groupsForItem(item, variantId) {
    return (item?.modifier_groups || [])
        .filter((group) => {
            const ids = group.variant_ids || [];
            return ids.length === 0 || (variantId !== null && variantId !== undefined && ids.includes(Number(variantId)));
        })
        .map((group) => ({
            ...group,
            options: (group.options || []).filter((option) => option.is_active !== false),
        }))
        .filter((group) => group.options.length > 0)
        .sort((a, b) => Number(a.sort_order || 0) - Number(b.sort_order || 0));
}

function optionOf(item, optionId) {
    for (const group of item?.modifier_groups || []) {
        const option = (group.options || []).find((row) => Number(row.id) === Number(optionId));
        if (option) return { ...option, group };
    }
    return null;
}

function optionsOfLine(line) {
    const item = itemsById.get(line.menu_item_id);
    if (!item) return [];

    return (line.option_ids || [])
        .map((id) => optionOf(item, id))
        .filter(Boolean)
        .sort((a, b) => Number(a.group.sort_order || 0) - Number(b.group.sort_order || 0) || Number(a.sort_order || 0) - Number(b.sort_order || 0));
}

function defaultOptionIds(item, variantId) {
    const ids = [];

    groupsForItem(item, variantId).forEach((group) => {
        const defaults = group.options.filter((option) => option.is_default);
        const selected = group.selection === 'single' ? defaults.slice(0, 1) : defaults;
        selected.forEach((option) => ids.push(Number(option.id)));
    });

    return ids;
}

function lineBasePrice(line) {
    const item = itemsById.get(line.menu_item_id);
    if (!item) return Number(line.price || 0);

    const variant = variantOf(line);
    const base = variant ? Number(variant.price || 0) : Number(item.price || 0);
    const delta = (line.option_ids || []).reduce((sum, id) => {
        const option = optionOf(item, id);
        return sum + Number(option?.price_delta || 0);
    }, 0);

    return base + delta;
}

function lineTotal(line) {
    return Number(line.qty || 0) * lineBasePrice(line);
}

function expandLine(line) {
    return [{
        qty: Number(line.qty || 0),
        name: line.name,
        price: lineBasePrice(line),
        service_type: line.service_type || typeSelect?.value || 'dine-in',
        note: line.note,
        menu_item_id: line.menu_item_id,
        modifiers: optionsOfLine(line),
    }];
}

let lastLineKey = null;

function addToCart(item, variant, optionIds = [], qty = 1, note = '', serviceType = null) {
    const ids = [...new Set((optionIds || []).map(Number))].sort((a, b) => a - b);
    const type = serviceType || typeSelect?.value || 'dine-in';
    const key = lineKey(item.id, variant ? variant.id : null, ids, note, type);
    const existing = cart.get(key);

    if (existing) {
        existing.qty += qty;
        existing.addedAt = Date.now();
    } else {
        cart.set(key, {
            key,
            menu_item_id: item.id,
            variant_id: variant ? variant.id : null,
            option_ids: ids,
            name: item.name + (variant ? ' - ' + variant.name : ''),
            qty,
            service_type: type,
            type_custom: false,
            note,
            existingId: null,
            addedAt: Date.now(),
        });
    }

    lastLineKey = key;
    renderCart();
    renderGrid();
}

function savePanelLine(item, variant, optionIds, qty, note, editingKey, serviceType = null) {
    const ids = [...new Set((optionIds || []).map(Number))].sort((a, b) => a - b);
    const oldLine = editingKey ? cart.get(editingKey) : null;
    const type = serviceType || oldLine?.service_type || typeSelect?.value || 'dine-in';
    const key = lineKey(item.id, variant ? variant.id : null, ids, note, type);

    if (editingKey) {
        cart.delete(editingKey);
    }

    if (qty <= 0) {
        renderCart();
        renderGrid();
        return;
    }

    const existing = cart.get(key);

    if (existing) {
        existing.qty += qty;
        existing.existingId = existing.existingId || oldLine?.existingId || null;
        existing.addedAt = Date.now();
    } else {
        cart.set(key, {
            key,
            menu_item_id: item.id,
            variant_id: variant ? variant.id : null,
            option_ids: ids,
            name: item.name + (variant ? ' - ' + variant.name : ''),
            qty,
            service_type: type,
            type_custom: oldLine?.type_custom || false,
            note,
            existingId: oldLine?.existingId || null,
            addedAt: Date.now(),
        });
    }

    lastLineKey = key;
    renderCart();
    renderGrid();
}

function changeQty(key, delta) {
    const line = cart.get(key);
    if (!line) return;
    line.qty += delta;

    if (line.qty <= 0) {
        cart.delete(key);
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
    const discountAmount = discountAmountFor(subtotal);
    if (totalMobileEl) totalMobileEl.textContent = rupiah(total);
    if (subtotalEl) subtotalEl.textContent = rupiah(subtotal);
    if (totalEl) totalEl.textContent = rupiah(total);
    if (cartDiscountRow) {
        cartDiscountRow.classList.toggle('hidden', discountAmount <= 0);
        cartDiscountRow.classList.toggle('flex', discountAmount > 0);
    }
    if (cartDiscountEl) cartDiscountEl.textContent = '-' + rupiah(discountAmount);
    if (cartDiscountLabel) {
        const state = discountState();
        cartDiscountLabel.textContent = state.type === 'percent' ? `Diskon (${state.value}%)` : 'Diskon';
    }
    if (cartEmpty) cartEmpty.hidden = lines.length > 0;
    const cartLabel = isEditing ? 'Edit pesanan' : 'Pesanan baru';
    if (cartTitle) cartTitle.textContent = cartLabel;
    if (cartTitleMobile) cartTitleMobile.textContent = cartLabel;
    if (saveBtn) {
        saveBtn.textContent = isEditing ? 'Simpan Perubahan' : 'Open Bill';
        saveBtn.disabled = lines.length === 0;
    }
    if (payBtn) payBtn.disabled = lines.length === 0;
    if (repeatBtn) repeatBtn.disabled = lines.length === 0;

    lines.forEach((line) => {
        const item = itemsById.get(line.menu_item_id);
        const defaultIds = item ? defaultOptionIds(item, line.variant_id) : [];
        const nonDefault = optionsOfLine(line).filter((option) => !defaultIds.includes(Number(option.id)));

        const row = document.createElement('div');
        row.className = 'rounded-xl border-2 border-caramel/40 bg-paper p-3 shadow-sm';
        const serviceLabel = line.service_type === 'takeaway' ? 'Take Away' : 'Dine In';
        row.innerHTML = `
            <div class="flex items-start justify-between gap-2">
                <div class="min-w-0 cursor-pointer" data-edit-line>
                    <p class="truncate text-sm font-semibold text-espresso">${escapeHtml(line.name)}</p>
                    <p class="tnum mt-0.5 text-[13px] text-ink-soft">${rupiah(lineBasePrice(line))}</p>
                    <div class="mt-1 flex flex-wrap items-center gap-1.5">
                        <button type="button" data-line-type class="badge ${line.service_type === 'takeaway' ? 'badge-warning' : 'badge-neutral'}" title="Ketuk untuk ubah Dine In / Take Away">${serviceLabel}</button>
                        ${nonDefault.length ? `<span class="text-[12px] text-ink-soft">${nonDefault.map((option) => escapeHtml(option.short_label)).join(', ')}</span>` : ''}
                    </div>
                </div>
                <button type="button" data-remove class="text-ink-soft active:text-danger" aria-label="Hapus item">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18"/></svg>
                </button>
            </div>
            <label class="mt-2 block">
                <span class="mb-1 block text-[11px] font-medium uppercase tracking-wide text-ink-soft">Keterangan (opsional)</span>
                <input type="text" data-note-input maxlength="120" value="${escapeHtml(line.note || '')}"
                    class="w-full rounded-md border border-line bg-ivory px-2.5 py-1.5 text-[13px] text-espresso placeholder:text-ink-soft/70 focus:border-caramel focus:outline-none focus:ring-2 focus:ring-caramel/30"
                    placeholder="Contoh: tanpa pedas, extra sambal">
            </label>
            <div class="mt-2 flex items-center justify-between">
                <div class="flex items-center gap-1">
                    <button type="button" data-minus class="flex h-8 w-8 items-center justify-center rounded-md border border-line text-espresso active:bg-sand" aria-label="Kurangi">-</button>
                    <span class="tnum w-8 text-center text-sm font-semibold">${line.qty}</span>
                    <button type="button" data-plus class="flex h-8 w-8 items-center justify-center rounded-md border border-line text-espresso active:bg-sand" aria-label="Tambah">+</button>
                </div>
                <span class="tnum text-sm font-semibold text-espresso">${rupiah(lineTotal(line))}</span>
            </div>
        `;

        row.querySelector('[data-edit-line]').addEventListener('click', () => {
            if (item) openItemPanel(item, line);
        });
        row.querySelector('[data-minus]').addEventListener('click', () => changeQty(line.key, -1));
        row.querySelector('[data-plus]').addEventListener('click', () => changeQty(line.key, 1));
        row.querySelector('[data-remove]').addEventListener('click', () => {
            cart.delete(line.key);
            renderCart();
            renderGrid();
        });
        row.querySelector('[data-line-type]')?.addEventListener('click', (event) => {
            event.stopPropagation();
            const oldKey = line.key;
            cart.delete(oldKey);
            line.service_type = line.service_type === 'takeaway' ? 'dine-in' : 'takeaway';
            line.type_custom = true;
            const ids = (line.option_ids || []).map(Number).sort((a, b) => a - b);
            const key = lineKey(line.menu_item_id, line.variant_id, ids, line.note || '', line.service_type);
            line.key = key;
            const existing = cart.get(key);
            if (existing) {
                existing.qty += line.qty;
                if (line.existingId && !existing.existingId) existing.existingId = line.existingId;
                lastLineKey = key;
            } else {
                cart.set(key, line);
                lastLineKey = key;
            }
            renderCart();
        });
        const noteInput = row.querySelector('[data-note-input]');
        noteInput.addEventListener('input', () => {
            line.note = noteInput.value.slice(0, 120);
        });
        noteInput.addEventListener('blur', () => {
            renderCart();
            renderGrid();
        });

        cartWrap.appendChild(row);
    });
}

function syncActiveOrderUi() {
    if (!activeOrder) {
        activeOrderBanner?.classList.add('hidden');
        [typeSelect, labelInput, customerInput].forEach((field) => {
            if (field) field.disabled = false;
        });
        syncTypeUi();
        return;
    }

    activeOrderBanner?.classList.remove('hidden');
    if (activeOrderNoEl) {
        activeOrderNoEl.textContent = (activeOrder.customer_name ? activeOrder.customer_name + ' - ' : '') + activeOrder.order_no;
    }
    if (activeOrderMetaEl) {
        const typeLabel = activeOrder.type === 'takeaway' ? 'Takeaway' : 'Dine-in';
        const label = activeOrder.label
            ? (activeOrder.type === 'takeaway' ? 'Antrian ' : 'Meja ') + activeOrder.label
            : '';
        activeOrderMetaEl.textContent = [typeLabel, label].filter(Boolean).join(' - ');
    }
    if (activeOrderTotalEl) activeOrderTotalEl.textContent = rupiah(activeOrder.total);

    if (typeSelect) {
        typeSelect.value = activeOrder.type;
        typeSelect.disabled = true;
    }
    if (labelInput) {
        labelInput.value = activeOrder.type === 'takeaway' ? (activeOrder.label || '') : '';
        labelInput.disabled = true;
        labelInput.placeholder = 'Contoh: 7';
    }
    syncTypeUi();
    if (customerInput) {
        customerInput.value = activeOrder.customer_name || '';
        customerInput.disabled = true;
    }
}

const variantModal = document.getElementById('variant-modal');
const variantOptions = document.getElementById('variant-options');
const variantTitle = document.getElementById('variant-title');

let panelState = null;

function optionCheckIcon() {
    return '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 4 4L19 6"/></svg>';
}

function openItemPanel(item, line = null) {
    if (!variantModal || !variantOptions) return;

    const hasVariants = item.variants.length > 0;
    const hasGroups = (item.modifier_groups || []).length > 0;

    if (!hasVariants && !hasGroups) {
        addToCart(item, null);
        return;
    }

    const variantId = line?.variant_id ? Number(line.variant_id) : null;
    const optionIds = new Set(
        (line?.option_ids || defaultOptionIds(item, variantId)).map(Number)
    );

    panelState = {
        item,
        editingKey: line?.key || null,
        variantId,
        optionIds,
        qty: line?.qty || 1,
        note: line?.note || '',
        serviceType: line?.service_type || typeSelect?.value || 'dine-in',
    };

    renderItemPanel();
    openModal(variantModal);
}

function renderItemPanel() {
    if (!panelState || !variantOptions) return;

    const { item } = panelState;
    variantTitle.textContent = item.name;
    variantOptions.innerHTML = '';

    if (item.variants.length) {
        const variantWrap = document.createElement('div');
        variantWrap.className = 'space-y-2';
        variantWrap.innerHTML = '<p class="text-[11px] font-medium uppercase tracking-wide text-ink-soft">Varian / Ukuran</p>';

        const grid = document.createElement('div');
        grid.className = 'grid gap-2 sm:grid-cols-2';

        item.variants.forEach((variant) => {
            const selected = Number(panelState.variantId) === Number(variant.id);
            const button = document.createElement('button');
            button.type = 'button';
            button.disabled = !variant.available;
            button.className = `flex min-h-[48px] items-center justify-between gap-2 rounded-lg border px-3 py-2 text-left active:bg-sand disabled:cursor-not-allowed disabled:opacity-40 ${selected ? 'border-walnut bg-gold-soft' : 'border-line bg-paper'}`;
            button.innerHTML = `<span class="text-sm font-medium text-espresso">${escapeHtml(variant.name)}</span><span class="tnum text-sm text-ink-soft">${rupiah(variant.price)}</span>`;
            button.addEventListener('click', () => {
                panelState.variantId = Number(variant.id);
                panelState.optionIds = new Set(defaultOptionIds(item, panelState.variantId));
                renderItemPanel();
            });
            grid.appendChild(button);
        });

        variantWrap.appendChild(grid);
        variantOptions.appendChild(variantWrap);
    }

    const groups = groupsForItem(item, panelState.variantId);

    groups.forEach((group) => {
        const wrap = document.createElement('div');
        wrap.className = 'mt-3 space-y-2';

        const selectedInGroup = group.options
            .filter((option) => panelState.optionIds.has(Number(option.id)))
            .map((option) => Number(option.id));

        const hint = group.selection === 'single'
            ? 'Pilih satu'
            : `Bisa lebih dari satu${group.max_select ? ' (maks '+group.max_select+')' : ''}`;

        wrap.innerHTML = `
            <div class="flex items-center justify-between gap-2">
                <p class="text-[11px] font-medium uppercase tracking-wide text-ink-soft">${escapeHtml(group.name)}</p>
                <span class="text-[11px] text-ink-soft">${group.is_required ? 'Wajib' : hint}</span>
            </div>
        `;

        const grid = document.createElement('div');
        grid.className = 'grid gap-2 sm:grid-cols-2';

        group.options.forEach((option) => {
            const selected = panelState.optionIds.has(Number(option.id));
            const button = document.createElement('button');
            button.type = 'button';
            button.className = `flex min-h-[48px] items-center justify-between gap-2 rounded-lg border px-3 py-2 text-left active:bg-sand ${selected ? 'border-walnut bg-gold-soft' : 'border-line bg-paper'}`;
            button.innerHTML = `
                <span class="flex min-w-0 items-center gap-2">
                    <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full border ${selected ? 'border-walnut bg-walnut text-white' : 'border-line text-transparent'}">${optionCheckIcon()}</span>
                    <span class="truncate text-sm font-medium text-espresso">${escapeHtml(option.name)}</span>
                </span>
                <span class="tnum shrink-0 text-[12px] text-ink-soft">${Number(option.price_delta) === 0 ? '' : '+ ' + rupiah(option.price_delta)}</span>
            `;
            button.addEventListener('click', () => {
                const id = Number(option.id);
                const groupIds = group.options.map((row) => Number(row.id));

                if (group.selection === 'single') {
                    if (panelState.optionIds.has(id) && !group.is_required) {
                        panelState.optionIds.delete(id);
                    } else {
                        groupIds.forEach((groupId) => panelState.optionIds.delete(groupId));
                        panelState.optionIds.add(id);
                    }
                } else if (panelState.optionIds.has(id)) {
                    panelState.optionIds.delete(id);
                } else {
                    const count = groupIds.filter((groupId) => panelState.optionIds.has(groupId)).length;

                    if (group.max_select && count >= Number(group.max_select)) {
                        toast(`${group.name} maksimal ${group.max_select} pilihan.`, 'danger');
                        return;
                    }

                    panelState.optionIds.add(id);
                }

                renderItemPanel();
            });

            grid.appendChild(button);
        });

        wrap.appendChild(grid);
        variantOptions.appendChild(wrap);
    });

    const footer = document.createElement('div');
    footer.className = 'sticky bottom-0 -mx-1 mt-4 space-y-3 border-t border-line bg-paper px-1 pt-3';
    footer.innerHTML = `
        <div class="flex items-center justify-between gap-3">
            <span class="text-sm font-medium text-espresso">Jumlah</span>
            <div class="flex items-center gap-2">
                <button type="button" data-panel-minus class="flex h-10 w-10 items-center justify-center rounded-md border border-line text-espresso active:bg-sand" aria-label="Kurangi jumlah">-</button>
                <span class="tnum w-8 text-center text-base font-semibold text-espresso">${panelState.qty}</span>
                <button type="button" data-panel-plus class="flex h-10 w-10 items-center justify-center rounded-md border border-line text-espresso active:bg-sand" aria-label="Tambah jumlah">+</button>
            </div>
        </div>
        <label class="block">
            <span class="mb-1 block text-[11px] font-medium uppercase tracking-wide text-ink-soft">Catatan (opsional)</span>
            <input type="text" data-panel-note maxlength="120" value="${escapeHtml(panelState.note || '')}" class="w-full rounded-md border border-line bg-ivory px-2.5 py-2 text-[13px] text-espresso focus:border-caramel focus:outline-none focus:ring-2 focus:ring-caramel/30" placeholder="Contoh: tanpa es, extra shot">
        </label>
        <button type="button" data-panel-add class="btn btn-primary w-full"></button>
    `;

    footer.querySelector('[data-panel-minus]').addEventListener('click', () => {
        panelState.qty = Math.max(1, panelState.qty - 1);
        renderItemPanel();
    });
    footer.querySelector('[data-panel-plus]').addEventListener('click', () => {
        panelState.qty = Math.min(99, panelState.qty + 1);
        renderItemPanel();
    });
    const noteInput = footer.querySelector('[data-panel-note]');
    noteInput.addEventListener('input', () => {
        panelState.note = noteInput.value.slice(0, 120);
    });

    const variant = item.variants.find((row) => Number(row.id) === Number(panelState.variantId)) || null;
    const requiresVariant = item.variants.length > 0 && !variant;
    const missingRequired = groups.some((group) => {
        if (!group.is_required) return false;

        return !group.options.some((option) => panelState.optionIds.has(Number(option.id)));
    });
    const addButton = footer.querySelector('[data-panel-add]');
    addButton.disabled = requiresVariant || missingRequired;

    const selectedOptions = [...panelState.optionIds]
        .map((id) => optionOf(item, id))
        .filter(Boolean);
    const basePrice = variant ? Number(variant.price || 0) : Number(item.price || 0);
    const unitPrice = basePrice + selectedOptions.reduce((sum, option) => sum + Number(option.price_delta || 0), 0);
    const label = requiresVariant
        ? 'Pilih varian dulu'
        : (missingRequired ? 'Lengkapi pilihan wajib' : `${panelState.editingKey ? 'Simpan perubahan' : 'Tambah ke pesanan'} - ${rupiah(unitPrice * panelState.qty)}`);

    addButton.textContent = label;
    addButton.addEventListener('click', () => {
        if (addButton.disabled) return;

        savePanelLine(item, variant, [...panelState.optionIds], panelState.qty, panelState.note, panelState.editingKey, panelState.serviceType);
        closeModal(variantModal);
    });

    variantOptions.appendChild(footer);
}

repeatBtn?.addEventListener('click', () => {
    if (!cart.size) return;

    const line = lastLineKey ? cart.get(lastLineKey) : [...cart.values()].sort((a, b) => (b.addedAt || 0) - (a.addedAt || 0))[0];

    if (!line) return;

    line.qty += 1;
    lastLineKey = line.key;
    renderCart();
    renderGrid();
});

const payModal = document.getElementById('pay-modal');
const payTotal = document.getElementById('pay-total');
const cashSection = document.getElementById('cash-section');
const qrisSection = document.getElementById('qris-section');
const cashInput = document.getElementById('cash-input');
const changeEl = document.getElementById('change-value');
const payConfirm = document.getElementById('pay-confirm');
const payPreview = document.getElementById('pay-preview');

discountType?.addEventListener('change', () => {
    syncDiscountInputs();
    renderCart();
});
discountValue?.addEventListener('input', renderCart);
discountReason?.addEventListener('input', renderCart);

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
    const { orderNo, method, paid, cash, customer, type, label, lines, total, qtyTotal, subtotal, discountAmount, discountReason } = options;
    const { dd, mm, yyyy, hh, mi } = nowParts();
    const methodLabels = { cash: 'Tunai', qris: 'QRIS', debit: 'Debit', card: 'Kartu', transfer: 'Transfer' };
    const methodLabel = methodLabels[method] || String(method).toUpperCase();
    const mixedService = new Set(lines.map((line) => line.service_type || type)).size > 1;

    const rows = [];
    if ((outlet.name || '').trim() !== '') rows.push(center(String(outlet.name).toUpperCase()));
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
        let name = line.name;
        if (mixedService) {
            name += ' [' + ((line.service_type || type) === 'takeaway' ? 'TAKE AWAY' : 'DINE IN') + ']';
        }
        itemLines(line.qty + ' x ' + name, money(line.price * line.qty)).forEach((row) => rows.push(row));
        if (line.note) rows.push('   * ' + line.note);
        (line.modifiers || []).forEach((modifier) => {
            const delta = Number(modifier.price_delta || 0);
            if (delta === 0) return;
            rows.push('   ' + (delta > 0 ? '+' : '-') + ' ' + modifier.short_label + ' ' + money(Math.abs(delta)));
        });
    });
    rows.push(sep);
    rows.push(twoCol('Total Qty', String(qtyTotal)));
    const baseSubtotal = Number(subtotal ?? total + Number(discountAmount || 0));
    rows.push(twoCol('Sub Total', money(baseSubtotal)));
    if (Number(discountAmount || 0) > 0) {
        rows.push(twoCol('Diskon', '-' + money(discountAmount)));
        if (discountReason) wrap('  ' + discountReason).forEach((reasonLine) => rows.push(reasonLine));
    }
    rows.push(twoCol('TOTAL', money(total)));
    rows.push(twoCol('Pembayaran', methodLabel));
    rows.push(twoCol('Bayar', money(paid && method === 'cash' && cash > 0 ? cash : total)));
    if (paid && method === 'cash' && cash > total) {
        rows.push(twoCol('Kembali', money(cash - total)));
    }
    rows.push('Status: ' + (paid ? 'LUNAS' : 'TERBUKA'));
    rows.push(sep);
    if ((outlet.footer || '').trim() !== '') rows.push(center(outlet.footer));
    rows.push(center('Kasir: ' + (outlet.cashier || '-')));
    rows.push(center('created by MasakSeni'));

    return rows;
}

function buildKitchenRows(options, H) {
    const { sep, line, twoCol, wrap } = H;
    const { orderNo, type, label, customer, lines, kitchenLines, kitchenAddition } = options;
    const { dd, mm, hh, mi } = nowParts();
    const items = Array.isArray(kitchenLines) ? kitchenLines : lines;
    const mixedService = new Set(items.map((item) => item.service_type || type)).size > 1;

    const rows = [];
    rows.push(line);
    rows.push(twoCol(kitchenAddition ? '*** TAMBAHAN ***' : 'DAPUR', dd + '/' + mm + ' ' + hh + ':' + mi));
    const labelHeading = label ? ((type === 'takeaway' ? 'ANTRIAN ' : 'MEJA ') + label) : 'ORDER';
    rows.push(twoCol(labelHeading, (mixedService ? 'CAMPURAN' : (type === 'dine-in' ? 'DINE-IN' : 'TAKEAWAY')) + '   ' + orderNo));
    if (customer) rows.push('PELANGGAN: ' + customer.toUpperCase());
    rows.push(line);
    items.forEach((lineItem) => {
        const serviceLabel = (lineItem.service_type || type) === 'takeaway' ? 'TAKE AWAY' : 'DINE IN';
        const itemName = (lineItem.qty + '   ' + lineItem.name + (mixedService ? ' [' + serviceLabel + ']' : '')).toUpperCase();
        wrap(itemName).forEach((row) => rows.push(row));
        if (lineItem.note) rows.push('      >> ' + lineItem.note.toUpperCase());
        (lineItem.modifiers || []).forEach((modifier) => {
            const option = lineItem.menu_item_id ? optionOf(itemsById.get(lineItem.menu_item_id), modifier.option_id) : null;
            const isDefault = option?.is_default ?? modifier.is_default ?? false;
            if (!isDefault) rows.push('      + ' + String(modifier.short_label || '').toUpperCase());
        });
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
        button.classList.toggle('bg-paper', !active);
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
            service_type: line.service_type || activeOrder.type,
            note: line.note,
            menu_item_id: line.menu_item_id,
            modifiers: line.modifiers || [],
        })) : []);
    const lines = [...existingLines, ...newLines];
    const kitchenLines = newLines;
    const subtotal = lines.reduce((sum, line) => sum + Number(line.price || 0) * Number(line.qty || 0), 0);
    const discountAmount = discountAmountFor(subtotal);
    const discount = discountState();
    const total = Math.max(0, subtotal - discountAmount);

    previewOptions = {
        orderNo: activeOrder ? activeOrder.order_no : (options.orderNo || '(draft)'),
        method,
        paid,
        cash: Number(options.cash || 0),
        customer: activeOrder?.customer_name || customerInput?.value?.trim() || '',
        type: activeOrder?.type || typeSelect.value,
        label: activeOrder?.label || (typeSelect?.value === 'takeaway' ? labelInput?.value?.trim() || '' : ''),
        lines,
        kitchenLines,
        kitchenAddition: !!activeOrder,
        subtotal,
        discountAmount,
        discountReason: discount.type ? discount.reason : null,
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
    const items = [...cart.values()].map((line) => ({
        id: line.existingId || null,
        menu_item_id: line.menu_item_id,
        variant_id: line.variant_id,
        qty: line.qty,
        service_type: line.service_type || type,
        note: line.note || null,
        option_ids: line.option_ids || [],
    }));

    const payload = {
        idempotency_key: idempotencyKey,
        items,
        pay: withPayment,
        method: withPayment ? payState.method : null,
        cash_received: withPayment && payState.method === 'cash' ? readCash() : null,
    };

    if (discountPanel) {
        const discount = discountState();
        payload.discount_type = discount.type;
        payload.discount_value = discount.type ? discount.value : 0;
        payload.discount_reason = discount.type ? discount.reason : null;
    }

    if (activeOrder) {
        payload.order_id = activeOrder.id;
    } else {
        const labelValue = labelInput?.value?.trim() || null;
        const anyTakeaway = items.some((item) => item.service_type === 'takeaway');
        payload.type = type;
        payload.table_label = null;
        payload.queue_no = type === 'takeaway' && anyTakeaway ? labelValue : null;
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
            if (wasActiveOrder && typeSelect) {
                typeSelect.value = 'dine-in';
            }
            if (labelInput) labelInput.value = '';
            if (customerInput) customerInput.value = '';
            syncTypeUi();
            resetDiscountUi();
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
