/**
 * Multi select dengan pencarian untuk <select multiple data-multiselect>.
 *
 * Select asli disembunyikan tetapi tetap menjadi sumber nilai (name="…[]"),
 * sehingga formulir tetap terkirim tanpa JavaScript. Nilai terpilih
 * ditampilkan sebagai chip di atas kotak pencarian; daftar pilihan berupa
 * tombol centang yang dapat dicari.
 */
const instances = new Map();

const optionLabel = (option) => (option.dataset.label ?? option.textContent).trim();

const enhance = (select) => {
    if (instances.has(select)) {
        return;
    }

    const wrapper = document.createElement('div');
    wrapper.className = 'relative';

    select.parentNode.insertBefore(wrapper, select);
    wrapper.appendChild(select);

    const box = document.createElement('div');
    box.className = 'form-input cursor-text space-y-2 py-2 text-left';

    const chips = document.createElement('div');
    chips.className = 'flex flex-wrap gap-1.5';

    const search = document.createElement('input');
    search.type = 'search';
    search.className =
        'w-full border-0 bg-transparent p-1 text-sm text-zinc-900 placeholder:text-zinc-400 focus:outline-none';
    search.placeholder = select.dataset.searchPlaceholder ?? 'Cari pegawai...';
    search.setAttribute('aria-label', select.dataset.searchPlaceholder ?? 'Cari pilihan');
    search.setAttribute('autocomplete', 'off');

    box.append(chips, search);

    const panel = document.createElement('div');
    panel.className =
        'absolute z-50 mt-1 hidden max-h-64 w-full overflow-y-auto rounded-xl border border-zinc-200 bg-white p-1 shadow-xl shadow-zinc-900/10';

    const empty = document.createElement('p');
    empty.className = 'hidden px-3 py-4 text-center text-xs text-zinc-400';
    empty.textContent = 'Tidak ada pegawai yang cocok.';

    wrapper.append(box, panel, empty);

    select.classList.add('hidden');

    const options = () => Array.from(select.options);

    const selectedOptions = () => options().filter((option) => option.selected);

    const syncChips = () => {
        chips.replaceChildren();

        const selected = selectedOptions();

        if (selected.length === 0) {
            const placeholder = document.createElement('span');
            placeholder.className = 'px-1 text-sm text-zinc-400';
            placeholder.textContent = select.dataset.placeholder ?? 'Pilih pegawai';
            chips.appendChild(placeholder);

            return;
        }

        selected.forEach((option) => {
            const chip = document.createElement('span');
            chip.className =
                'inline-flex items-center gap-1 rounded-full bg-rose-50 py-1 pr-1 pl-2.5 text-xs font-semibold text-rose-700 ring-1 ring-rose-100';

            const label = document.createElement('span');
            label.className = 'max-w-[16rem] truncate';
            label.textContent = optionLabel(option);

            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'grid size-4 place-items-center rounded-full text-rose-500 hover:bg-rose-100';
            remove.setAttribute('aria-label', `Hapus ${optionLabel(option)}`);
            remove.textContent = '×';
            remove.addEventListener('click', (event) => {
                event.stopPropagation();
                option.selected = false;
                select.dispatchEvent(new Event('change', { bubbles: true }));
                syncChips();
                rebuild();
            });

            chip.append(label, remove);
            chips.appendChild(chip);
        });
    };

    const matches = (option, needle) => {
        if (needle === '') {
            return true;
        }

        return optionLabel(option).toLowerCase().includes(needle)
            || String(option.value).includes(needle);
    };

    let visibleCount = 0;

    const rebuild = () => {
        const needle = search.value.trim().toLowerCase();
        panel.replaceChildren();
        visibleCount = 0;

        options().forEach((option) => {
            if (option.value === '' && option.dataset.placeholder !== undefined) {
                return;
            }

            if (!matches(option, needle)) {
                return;
            }

            visibleCount += 1;

            const item = document.createElement('button');
            item.type = 'button';
            item.setAttribute('role', 'option');
            item.setAttribute('aria-selected', String(option.selected));
            item.className = option.selected
                ? 'flex w-full items-start gap-2 rounded-lg bg-rose-50 px-3 py-2 text-left text-sm text-rose-800'
                : 'flex w-full items-start gap-2 rounded-lg px-3 py-2 text-left text-sm text-zinc-700 transition hover:bg-zinc-50';

            const mark = document.createElement('span');
            mark.className = 'mt-0.5 grid size-4 shrink-0 place-items-center rounded border '
                + (option.selected ? 'border-rose-600 bg-rose-600 text-white' : 'border-zinc-300');
            mark.textContent = option.selected ? '✓' : '';

            const label = document.createElement('span');
            label.className = 'min-w-0 flex-1';
            label.textContent = optionLabel(option);

            item.append(mark, label);

            item.addEventListener('click', () => {
                option.selected = !option.selected;
                select.dispatchEvent(new Event('change', { bubbles: true }));
                syncChips();
                rebuild();
                search.focus({ preventScroll: true });
            });

            panel.appendChild(item);
        });

        empty.classList.toggle('hidden', panel.classList.contains('hidden') || visibleCount > 0);
    };

    const open = () => {
        panel.classList.remove('hidden');
        rebuild();
    };

    const close = () => {
        panel.classList.add('hidden');
        empty.classList.add('hidden');
    };

    box.addEventListener('click', (event) => {
        if (event.target.closest('button')) {
            return;
        }

        search.focus({ preventScroll: true });
        open();
    });

    search.addEventListener('input', open);

    search.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            event.preventDefault();
            close();
        } else if (event.key === 'Enter') {
            // Cegah formulir ikut terkirim saat mencari.
            event.preventDefault();
            panel.querySelector('button[role="option"]')?.click();
        }
    });

    document.addEventListener('click', (event) => {
        if (!wrapper.contains(event.target)) {
            close();
        }
    });

    select.addEventListener('change', syncChips);

    syncChips();
    instances.set(select, { syncChips, rebuild });
};

export function initPegawaiMultiselects(scope = document) {
    scope.querySelectorAll('select[data-multiselect]').forEach(enhance);
}

