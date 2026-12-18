document.addEventListener('DOMContentLoaded', () => {
    // Подтверждение удаления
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

    // Автоскрытие уведомлений через 6 секунд
    setTimeout(() => document.querySelectorAll('.alert-dismissible').forEach(a =>
        bootstrap.Alert.getOrCreateInstance(a).close()), 6000);

    // Проверка типа и размера чека до отправки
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

    // Живой предпросмотр даты окончания гарантии в форме техники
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
});