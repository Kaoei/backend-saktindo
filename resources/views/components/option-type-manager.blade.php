@props([
    'group',
    'selectId',
    'title' => 'Kelola Pilihan',
    'options' => [],
])

<div class="modal fade" id="optionManagerModal-{{ $group }}" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">{{ $title }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="input-group mb-3">
                    <input type="text" class="form-control" id="newOptionLabel-{{ $group }}" placeholder="Tambah tipe baru...">
                    <button type="button" class="btn btn-primary" id="btnAddOption-{{ $group }}">Tambah</button>
                </div>
                <div class="list-group" id="optionList-{{ $group }}">
                    @foreach($options as $optKey => $optLabel)
                        <div class="list-group-item d-flex align-items-center justify-content-between gap-2" data-key="{{ $optKey }}">
                            <input type="text" class="form-control form-control-sm option-label-input" value="{{ $optLabel }}">
                            <div class="btn-group btn-group-sm flex-shrink-0">
                                <button type="button" class="btn btn-outline-success btn-save-option" title="Simpan">Simpan</button>
                                <button type="button" class="btn btn-outline-danger btn-delete-option" title="Hapus">Hapus</button>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
(function () {
    const group = @json($group);
    const selectEl = document.getElementById(@json($selectId));
    const listEl = document.getElementById('optionList-' + group);
    const newInput = document.getElementById('newOptionLabel-' + group);
    const addBtn = document.getElementById('btnAddOption-' + group);
    const endpoint = @json(route('option-types.save'));
    const csrf = @json(csrf_token());

    if (!selectEl || !listEl) return;

    function rebuildSelectAndList(options, selectedKey) {
        const currentVal = selectedKey || selectEl.value;
        const placeholder = selectEl.querySelector('option[value=""]');
        selectEl.innerHTML = '';
        if (placeholder) {
            selectEl.appendChild(placeholder);
        }
        listEl.innerHTML = '';

        Object.entries(options).forEach(([key, label]) => {
            const opt = document.createElement('option');
            opt.value = key;
            opt.textContent = label;
            if (key === currentVal) opt.selected = true;
            selectEl.appendChild(opt);

            const row = document.createElement('div');
            row.className = 'list-group-item d-flex align-items-center justify-content-between gap-2';
            row.dataset.key = key;
            row.innerHTML = `
                <input type="text" class="form-control form-control-sm option-label-input" value="${String(label).replace(/"/g, '&quot;')}">
                <div class="btn-group btn-group-sm flex-shrink-0">
                    <button type="button" class="btn btn-outline-success btn-save-option">Simpan</button>
                    <button type="button" class="btn btn-outline-danger btn-delete-option">Hapus</button>
                </div>
            `;
            listEl.appendChild(row);
        });
    }

    async function sendAction(payload) {
        const res = await fetch(endpoint, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf,
                'Accept': 'application/json'
            },
            body: JSON.stringify({ group, ...payload })
        });
        const json = await res.json();
        if (!res.ok || !json.success) {
            alert(json.message || 'Gagal menyimpan perubahan tipe.');
            return;
        }
        rebuildSelectAndList(json.options, json.selected_key);
    }

    addBtn?.addEventListener('click', () => {
        const label = newInput.value.trim();
        if (!label) return;
        sendAction({ action: 'add', label }).then(() => { newInput.value = ''; });
    });

    listEl.addEventListener('click', (e) => {
        const row = e.target.closest('[data-key]');
        if (!row) return;
        const key = row.dataset.key;
        if (e.target.classList.contains('btn-save-option')) {
            const label = row.querySelector('.option-label-input').value.trim();
            if (!label) return;
            sendAction({ action: 'edit', key, label });
        } else if (e.target.classList.contains('btn-delete-option')) {
            sendAction({ action: 'delete', key });
        }
    });
})();
</script>
@endpush
