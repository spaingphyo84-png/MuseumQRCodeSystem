<?php declare(strict_types=1); if (count(get_included_files()) === 1) { http_response_code(403); exit; } ?>
        <footer class="site-footer">
            <span class="site-footer-museum"><?= htmlspecialchars(t('brand.alt')) ?></span>
            <span class="site-footer-credit"><?= htmlspecialchars(t('app.footer')) ?></span>
        </footer>
    </main>
<?php if ($showNav): ?>
</div>

<div class="modal fade" id="formModal" tabindex="-1" aria-hidden="true" aria-labelledby="formModalTitle">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="formModalTitle"><?= htmlspecialchars(t('form.create')) ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body"></div>
        </div>
    </div>
</div>

<div class="modal fade" id="confirmModal" tabindex="-1" aria-hidden="true" aria-labelledby="confirmModalTitle">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="confirmModalTitle"><?= htmlspecialchars(t('confirm.title')) ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="confirm-message mb-0"></p>
                <div class="form-check mt-3 d-none" id="confirmExtraWrap">
                    <input class="form-check-input" type="checkbox" id="confirmExtraCheck">
                    <label class="form-check-label" for="confirmExtraCheck"></label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><?= htmlspecialchars(t('form.cancel')) ?></button>
                <button type="button" class="btn btn-danger confirm-ok"><?= htmlspecialchars(t('confirm.ok')) ?></button>
            </div>
        </div>
    </div>
</div>

<div class="toast-container position-fixed top-0 end-0 p-3" id="toastContainer" style="z-index:1080"></div>
<?php endif; ?>
<?php if (isset($toast) && is_array($toast) && count($toast) === 2): ?>
<div id="flashData" data-variant="<?= htmlspecialchars((string)$toast[0]) ?>" data-message="<?= htmlspecialchars((string)$toast[1]) ?>" hidden></div>
<?php endif; ?>
<script>
    window.ADMIN_I18N = {
        loadError: <?= json_encode(t('form.load_error'), JSON_UNESCAPED_UNICODE) ?>,
        requiredData: <?= json_encode(t('form.required_data'), JSON_UNESCAPED_UNICODE) ?>,
        deleteMessage: <?= json_encode(t('ex.delete_message'), JSON_UNESCAPED_UNICODE) ?>,
        confirmTitle: <?= json_encode(t('confirm.title'), JSON_UNESCAPED_UNICODE) ?>,
        confirmOk: <?= json_encode(t('confirm.ok'), JSON_UNESCAPED_UNICODE) ?>,
        cancel: <?= json_encode(t('form.cancel'), JSON_UNESCAPED_UNICODE) ?>,
        logout: <?= json_encode(t('nav.logout'), JSON_UNESCAPED_UNICODE) ?>,
        logoutTitle: <?= json_encode(t('confirm.logout_title'), JSON_UNESCAPED_UNICODE) ?>,
        logoutMessage: <?= json_encode(t('confirm.logout_message'), JSON_UNESCAPED_UNICODE) ?>,
        attrKey: <?= json_encode(t('form.key'), JSON_UNESCAPED_UNICODE) ?>,
        attrValueEn: <?= json_encode(t('form.value_en'), JSON_UNESCAPED_UNICODE) ?>,
        attrValueMm: <?= json_encode(t('form.value_mm'), JSON_UNESCAPED_UNICODE) ?>,
        imageRequired: <?= json_encode(t('msg.image_required'), JSON_UNESCAPED_UNICODE) ?>
    };
</script>
<script src="/admin/assets/vendor/bootstrap/bootstrap.bundle.min.js"></script>
<script src="/admin/assets/admin.js"></script>
</body>
</html>
