const rows = document.getElementById('variant-rows');
const addButton = document.getElementById('add-variant');
const template = document.getElementById('variant-template');

if (rows && addButton && template) {
    let index = 0;

    const addRow = () => {
        const html = template.innerHTML.replaceAll('__INDEX__', String(index++));
        const wrapper = document.createElement('div');
        wrapper.innerHTML = html.trim();
        const row = wrapper.firstElementChild;
        row.querySelector('[data-remove-variant]').addEventListener('click', () => row.remove());
        rows.appendChild(row);
    };

    addButton.addEventListener('click', addRow);

    // Varian opsional: buang baris yang masih kosong sebelum form dikirim
    // agar tidak memicu validasi "name/price wajib diisi".
    addButton.closest('form')?.addEventListener('submit', () => {
        rows.querySelectorAll('[data-variant-row]').forEach((row) => {
            const name = row.querySelector('input[name$="[name]"]');
            if (!name || name.value.trim() === '') {
                row.remove();
            }
        });
    });
}

document.querySelectorAll('select[name="category_id"]').forEach((select) => {
    const form = select.closest('form');
    const fields = form?.querySelector('[data-tanpa-nasi-fields]');
    if (!fields) return;

    const sync = () => {
        const option = select.options[select.selectedIndex];
        const isFood = option?.dataset.food === '1';
        fields.hidden = !isFood;
        fields.querySelectorAll('input').forEach((input) => {
            input.disabled = !isFood;
        });
    };

    select.addEventListener('change', sync);
    sync();
});

document.querySelectorAll('[data-variant-editor]').forEach((form) => {
    const container = form.querySelector('[data-variant-rows]');
    const addBtn = form.querySelector('[data-add-variant]');
    if (!container || !addBtn) return;

    let next = Number(form.dataset.nextIndex || container.querySelectorAll('[data-variant-row]').length);

    const wire = (row) => {
        row.querySelector('[data-remove-variant]')?.addEventListener('click', () => row.remove());
    };

    container.querySelectorAll('[data-variant-row]').forEach(wire);

    addBtn.addEventListener('click', () => {
        const row = document.createElement('div');
        row.className = 'flex gap-2';
        row.dataset.variantRow = '';
        row.innerHTML = `
            <input name="variants[${next}][name]" class="input input-sm flex-1" placeholder="Nama varian" maxlength="40">
            <input name="variants[${next}][price]" type="text" inputmode="numeric" data-rupiah class="input input-sm w-24 tnum" placeholder="Harga">
            <input name="variants[${next}][hpp]" type="text" inputmode="numeric" data-rupiah class="input input-sm w-24 tnum" placeholder="HPP">
            <button type="button" data-remove-variant class="btn btn-danger btn-sm" aria-label="Hapus varian">Hapus</button>
        `;
        next++;
        wire(row);
        container.appendChild(row);
    });
});
