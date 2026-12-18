document.addEventListener('DOMContentLoaded', () => {
    // Подтверждение удаления / применения
    document.querySelectorAll('form[data-confirm]').forEach(f =>
        f.addEventListener('submit', e => { if (!confirm(f.dataset.confirm)) e.preventDefault(); })
    );

    // Клиентская валидация форм Bootstrap
    document.querySelectorAll('form.needs-validation').forEach(form =>
        form.addEventListener('submit', e => {
            if (!form.checkValidity()) { e.preventDefault(); e.stopPropagation(); }
            form.classList.add('was-validated');
        })
    );

    // Автоскрытие уведомлений
    setTimeout(() => document.querySelectorAll('.alert-dismissible').forEach(a =>
        bootstrap.Alert.getOrCreateInstance(a).close()), 6000);

    // Проверка чека до отправки
    const fi = document.getElementById('receipt-file');
    if (fi) fi.addEventListener('change', () => {
        const f = fi.files[0];
        if (!f) return;
        if (!['application/pdf', 'image/jpeg', 'image/png'].includes(f.type)) {
            alert('Допустимы только файлы PDF, JPG, PNG.'); fi.value = '';
        } else if (f.size > 10 * 1024 * 1024) {
            alert('Файл больше 10 МБ.'); fi.value = '';
        }
    });

    // Предпросмотр даты окончания гарантии
    const pd = document.getElementById('purchase_date');
    const wm = document.getElementById('warranty_months');
    const out = document.getElementById('warranty-preview');
    const upd = () => {
        if (!pd || !wm || !out || !pd.value || !wm.value) return;
        const d = new Date(pd.value);
        d.setMonth(d.getMonth() + parseInt(wm.value, 10));
        out.textContent = 'Окончание гарантии: ' + d.toLocaleDateString('ru-RU');
    };
    if (pd && wm) { pd.addEventListener('change', upd); wm.addEventListener('input', upd); upd(); }

    // ===== Модальное окно «предпросмотр + распознанный текст» (админ) =====
    const modalEl = document.getElementById('ocrModal');
    if (modalEl && window.OCR_DATA) {
        const $ = id => document.getElementById(id);
        const statusMap = {
            done:        ['Распознан', 'bg-success'],
            failed:      ['Ошибка OCR', 'bg-danger'],
            unsupported: ['PDF · без OCR', 'bg-secondary'],
            pending:     ['Ожидает OCR', 'bg-warning text-dark'],
        };
        const openReceipt = id => {
            const d = OCR_DATA[id];
            if (!d) return;
            $('ocrModalTitle').textContent = d.name;
            const sm = statusMap[d.status] || statusMap.pending;
            const st = $('ocrModalStatus');
            st.textContent = sm[0];
            st.className = 'badge ms-2 ' + sm[1];

            const img = $('ocrModalImg'), pdf = $('ocrModalPdf');
            if (d.isImage) {
                img.src = d.img; img.classList.remove('d-none'); pdf.classList.add('d-none');
            } else {
                img.classList.add('d-none'); pdf.classList.remove('d-none');
                $('ocrModalPdfLink').href = d.img;
            }
            $('ocrModalMeta').textContent =
                `Владелец: ${d.owner} · Техника: ${d.appliance} · Загружен: ${d.uploaded} · ${d.size}`;

            const fields = $('ocrModalFields');
            fields.innerHTML = '';
            [['Бренд', d.brand], ['Модель', d.model], ['Магазин', d.store],
             ['Гарантия', d.wm ? d.wm + ' мес.' : null]].forEach(([k, v]) => {
                const kk = document.createElement('div'); kk.className = 'k'; kk.textContent = k;
                const vv = document.createElement('div'); vv.className = 'v' + (v ? '' : ' empty');
                vv.textContent = v || '—';
                fields.append(kk, vv);
            });

            const err = $('ocrModalError');
            if (d.error) { err.textContent = d.error; err.classList.remove('d-none'); }
            else err.classList.add('d-none');

            $('ocrModalEngine').textContent = d.engine ? '· ' + d.engine + (d.processed ? ' · ' + d.processed : '') : '';
            $('ocrModalText').textContent = d.text || '(текст не распознан)';

            document.querySelectorAll('#ocrModal input[name="receipt_id"]').forEach(i => i.value = d.id);
            document.querySelectorAll('#ocrModal input[name="qs"]').forEach(i => i.value = location.search.replace(/^\?/, ''));
            $('ocrModalDownload').href = d.download;
            $('ocrModalApplyBtn').disabled = !(d.status === 'done' && (d.brand || d.model || d.store || d.wm));
            $('ocrModalReocrBtn').disabled = !d.isImage;

            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        };
        document.querySelectorAll('[data-ocr-open]').forEach(el =>
            el.addEventListener('click', () => openReceipt(el.dataset.ocrOpen))
        );
    }
});