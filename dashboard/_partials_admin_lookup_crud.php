<?php
/** @var string $self */
/** @var string $title */
/** @var string $postKey */
/** @var array<int, array<string, mixed>> $data */
/** @var mixed $flashError */
/** @var mixed $flashSuccess */
/** @var string $formId */
?>
<?php include __DIR__ . '/head.php'; ?>
<body class="app-body">
    <aside class="sidebar sidebar-default sidebar-dark sidebar-base navs-rounded-all ">
        <?php include __DIR__ . '/index_logo.php'; ?>
        <?php include __DIR__ . '/sidebar.php'; ?>
        <div class="sidebar-footer"></div>
    </aside>
    <main class="main-content">
        <div class="position-relative iq-banner">
            <?php include __DIR__ . '/header.php'; ?>
            <div class="iq-navbar-header" style="height: 215px;">
                <div class="container-fluid iq-container">
                    <div class="row">
                        <div class="col-md-12">
                            <div class="flex-wrap d-flex justify-content-between align-items-center">
                                <div>
                                    <h1>Lookup settings</h1>
                                    <p class="mb-0 text-muted small">Manage <?= e($title) ?> options used in routeslips</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="iq-header-img">
                    <img src="../assets/images/dashboard/top-header.png" alt="" class="theme-color-default-img img-fluid w-100 h-100 animated-scaleX">
                    <img src="../assets/images/dashboard/top-header1.png" alt="" class="theme-color-purple-img img-fluid w-100 h-100 animated-scaleX">
                    <img src="../assets/images/dashboard/top-header2.png" alt="" class="theme-color-blue-img img-fluid w-100 h-100 animated-scaleX">
                    <img src="../assets/images/dashboard/top-header3.png" alt="" class="theme-color-green-img img-fluid w-100 h-100 animated-scaleX">
                    <img src="../assets/images/dashboard/top-header4.png" alt="" class="theme-color-yellow-img img-fluid w-100 h-100 animated-scaleX">
                    <img src="../assets/images/dashboard/top-header5.png" alt="" class="theme-color-pink-img img-fluid w-100 h-100 animated-scaleX">
                </div>
            </div>
        </div>
        <div class="container-fluid content-inner mt-n5 py-0">
            <?php if ($flashError): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <?= e((string) $flashError) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>
            <?php if ($flashSuccess): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <?= e((string) $flashSuccess) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>
            <div class="row">
                <div class="col-12">
                    <div class="card shadow-sm">
                        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <h4 class="card-title mb-0"><?= e($title) ?></h4>
                            <button type="button" class="btn btn-success btn-sm" id="<?= e($formId) ?>_btnAdd">
                                <i class="fas fa-plus me-1"></i>Add
                            </button>
                        </div>
                        <div class="card-body">
                            <div id="<?= e($formId) ?>_panel" class="card border bg-light mb-4" style="display: none;">
                                <div class="card-body">
                                    <h5 class="mb-3" id="<?= e($formId) ?>_heading">Add entry</h5>
                                    <form method="post" action="<?= e($self) ?>" id="<?= e($formId) ?>">
                                        <?= Auth::csrfField() ?>
                                        <input type="hidden" name="id" id="<?= e($formId) ?>_id" value="">
                                        <input type="hidden" name="action" id="<?= e($formId) ?>_action" value="add">
                                        <div class="row g-2 align-items-end">
                                            <div class="col-md-8 col-lg-9">
                                                <label for="<?= e($formId) ?>_input" class="form-label small text-muted mb-1">Value</label>
                                                <input type="text" class="form-control" name="<?= e($postKey) ?>"
                                                       id="<?= e($formId) ?>_input" placeholder="Enter <?= e($title) ?>"
                                                       maxlength="500" autocomplete="off" required>
                                            </div>
                                            <div class="col-md-4 col-lg-3 d-flex flex-wrap gap-2">
                                                <button type="submit" class="btn btn-primary flex-grow-1" id="<?= e($formId) ?>_submit">
                                                    <i class="fas fa-save me-1"></i>Save
                                                </button>
                                                <button type="button" class="btn btn-outline-secondary" id="<?= e($formId) ?>_btnCancel">Cancel</button>
                                            </div>
                                        </div>
                                    </form>
                                </div>
                            </div>

                            <div class="table-responsive">
                                <table class="table table-hover table-striped align-middle mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th scope="col" style="width: 5rem;">ID</th>
                                            <th scope="col"><?= e($title) ?></th>
                                            <th scope="col" class="text-end" style="width: 11rem;">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                    <?php if (count($data) === 0): ?>
                                        <tr>
                                            <td colspan="3" class="text-center text-muted py-5">
                                                No records yet. Click <strong>Add</strong> to create the first entry.
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($data as $item): ?>
                                            <tr>
                                                <td class="text-muted"><?= (int) ($item['id'] ?? 0) ?></td>
                                                <td><?= e((string) ($item['value_col'] ?? '')) ?></td>
                                                <td class="text-end text-nowrap">
                                                    <button type="button"
                                                            class="btn btn-warning btn-sm js-lookup-edit"
                                                            data-id="<?= (int) ($item['id'] ?? 0) ?>"
                                                            data-text="<?= e((string) ($item['value_col'] ?? '')) ?>"
                                                            title="Edit">
                                                        <i class="fas fa-edit"></i>
                                                    </button>
                                                    <form method="post" action="<?= e($self) ?>" class="d-inline-block ms-1"
                                                          onsubmit="return confirm('Delete this entry? This may fail if it is still referenced.');">
                                                        <?= Auth::csrfField() ?>
                                                        <input type="hidden" name="id" value="<?= (int) ($item['id'] ?? 0) ?>">
                                                        <input type="hidden" name="action" value="delete">
                                                        <button type="submit" class="btn btn-danger btn-sm" title="Delete">
                                                            <i class="fas fa-trash"></i>
                                                        </button>
                                                    </form>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php include __DIR__ . '/js_script.php'; ?>
    </main>
    <script>
    (function () {
        var fid = <?= json_encode($formId, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
        var title = <?= json_encode($title, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
        var panel = document.getElementById(fid + '_panel');
        var input = document.getElementById(fid + '_input');
        var hidId = document.getElementById(fid + '_id');
        var hidAction = document.getElementById(fid + '_action');
        var heading = document.getElementById(fid + '_heading');
        var submit = document.getElementById(fid + '_submit');
        var btnAdd = document.getElementById(fid + '_btnAdd');
        var btnCancel = document.getElementById(fid + '_btnCancel');
        if (!panel || !input || !hidId || !hidAction) return;

        function openAdd() {
            panel.style.display = 'block';
            heading.textContent = 'Add ' + title;
            hidId.value = '';
            hidAction.value = 'add';
            input.value = '';
            if (submit) { submit.innerHTML = '<i class="fas fa-save me-1"></i>Save'; }
            input.focus();
            panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
        function openEdit(id, text) {
            panel.style.display = 'block';
            heading.textContent = 'Edit ' + title;
            hidId.value = id;
            hidAction.value = 'edit';
            input.value = text;
            if (submit) { submit.innerHTML = '<i class="fas fa-check me-1"></i>Update'; }
            input.focus();
            input.select();
            panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
        function closeForm() {
            panel.style.display = 'none';
            input.value = '';
            hidId.value = '';
            hidAction.value = 'add';
        }
        if (btnAdd) btnAdd.addEventListener('click', openAdd);
        if (btnCancel) btnCancel.addEventListener('click', closeForm);
        document.querySelectorAll('.js-lookup-edit').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var id = btn.getAttribute('data-id');
                var text = btn.getAttribute('data-text') || '';
                if (id) openEdit(id, text);
            });
        });
    })();
    </script>
</body>
</html>
