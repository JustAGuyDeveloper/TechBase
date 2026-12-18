<?php // Ожидаются: $a (данные), $errors, $formAction, $submitLabel, $pageTitle ?>
<div class="row justify-content-center">
    <div class="col-lg-7">
        <div class="card"><div class="card-body p-4">
            <h1 class="h4 mb-3"><?= e($pageTitle) ?></h1>
            <form method="post" action="<?= e($formAction) ?>" class="needs-validation" novalidate>
                <?= csrfField() ?>
                <?php if (!empty($a['id'])): ?><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><?php endif; ?>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Бренд *</label>
                        <input name="brand" class="form-control <?= isset($errors['brand']) ? 'is-invalid' : '' ?>"
                               value="<?= e($a['brand']) ?>" required maxlength="100">
                        <div class="invalid-feedback"><?= e($errors['brand'] ?? 'Заполните поле') ?></div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Модель *</label>
                        <input name="model" class="form-control <?= isset($errors['model']) ? 'is-invalid' : '' ?>"
                               value="<?= e($a['model']) ?>" required maxlength="100">
                        <div class="invalid-feedback"><?= e($errors['model'] ?? 'Заполните поле') ?></div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Категория *</label>
                        <select name="category" class="form-select">
                            <?php foreach (CATEGORIES as $c): ?>
                                <option value="<?= e($c) ?>" <?= $a['category'] === $c ? 'selected' : '' ?>><?= e($c) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Дата покупки *</label>
                        <input type="date" id="purchase_date" name="purchase_date"
                               class="form-control <?= isset($errors['purchase_date']) ? 'is-invalid' : '' ?>"
                               value="<?= e($a['purchase_date']) ?>" max="<?= date('Y-m-d') ?>" required>
                        <div class="invalid-feedback"><?= e($errors['purchase_date'] ?? 'Укажите дату') ?></div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Гарантия, месяцев *</label>
                        <input type="number" id="warranty_months" name="warranty_months" min="1" max="120"
                               class="form-control <?= isset($errors['warranty_months']) ? 'is-invalid' : '' ?>"
                               value="<?= (int)$a['warranty_months'] ?>" required>
                        <div class="invalid-feedback"><?= e($errors['warranty_months'] ?? 'От 1 до 120') ?></div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Магазин</label>
                        <input name="store" class="form-control <?= isset($errors['store']) ? 'is-invalid' : '' ?>"
                               value="<?= e($a['store']) ?>" maxlength="150">
                        <div class="invalid-feedback"><?= e($errors['store'] ?? '') ?></div>
                    </div>
                </div>
                <div class="alert alert-light border mt-3 py-2 small" id="warranty-preview">
                    Дата окончания гарантии рассчитывается автоматически.
                </div>
                <button class="btn btn-primary"><?= e($submitLabel) ?></button>
                <a class="btn btn-outline-secondary" href="<?= BASE_URL ?>/index.php">Отмена</a>
            </form>
        </div></div>
    </div>
</div>