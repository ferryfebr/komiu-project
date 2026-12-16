const ingredientTemplate = document.getElementById('ingredient-row-template');
const costTemplate = document.getElementById('cost-row-template');

let ingredientIndex = 10000;
let costIndex = 10000;

function wireRemove(row) {
    row.querySelectorAll('[data-remove-row]').forEach((button) => {
        button.addEventListener('click', () => row.remove());
    });
}

function appendRow(template, containerSelector, prefix, index) {
    const container = document.querySelector(containerSelector);
    if (!template || !container) return;

    const html = template.innerHTML
        .replaceAll('__PREFIX__', prefix)
        .replaceAll('__INDEX__', String(index));
    const wrapper = document.createElement('div');
    wrapper.innerHTML = html.trim();
    const row = wrapper.firstElementChild;

    wireRemove(row);
    container.appendChild(row);
}

document.querySelectorAll('[data-remove-row]').forEach((button) => {
    button.addEventListener('click', () => button.closest('div.flex')?.remove());
});

document.querySelectorAll('[data-add-ingredient]').forEach((button) => {
    button.addEventListener('click', () => {
        const prefix = button.dataset.prefix;
        appendRow(ingredientTemplate, '[data-ingredient-rows="'+prefix+'"]', prefix, ingredientIndex++);
    });
});

document.querySelectorAll('[data-add-cost]').forEach((button) => {
    button.addEventListener('click', () => {
        const prefix = button.dataset.prefix;
        appendRow(costTemplate, '[data-cost-rows="'+prefix+'"]', prefix, costIndex++);
    });
});
