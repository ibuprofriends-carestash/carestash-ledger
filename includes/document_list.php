<?php
$selectedDocument = $documentPage['document'];
$selectedPatient = $documentPage['patient'];
$patientAccount = $documentPage['patient_account'];
$documentRows = $documentPage['documents'];
$patientGroups = $documentPage['groups'];
$documentListUrl = rtrim($documentPageUrl, '?&');
$formToken = htmlspecialchars($documentPage['token']);
$showPatientGroups = !$patientAccount && $selectedPatient === null;
$pageTitle = $selectedDocument['title']
    ?? ($selectedPatient !== null && !$patientAccount ? $documentRows[0]['patient_name'] : 'Medical Documents');
?>
<?php if ($selectedDocument || (!$patientAccount && $selectedPatient !== null)): ?>
    <?php $backUrl = $selectedDocument && !$patientAccount
        ? $documentPageUrl . 'patient=' . (int)$selectedDocument['patient_id']
        : $documentListUrl; ?>
    <a class="btn btn-sm btn-outline-secondary mb-3" href="<?= htmlspecialchars($backUrl) ?>">
        <i class="bi bi-arrow-left" aria-hidden="true"></i>
        <?= $patientAccount ? 'Back to Medical Documents' : ($selectedDocument ? 'Patient documents' : 'All documents') ?>
    </a>
<?php endif; ?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
    <h1 class="h3 text-success fw-bold text-break mb-0"><?= htmlspecialchars($pageTitle) ?></h1>
    <?php if ($selectedDocument): ?>
        <?php $documentId = (int)$selectedDocument['id']; ?>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-sm btn-success" href="../documents.php?id=<?= $documentId ?>&amp;view=1">
                <i class="bi bi-file-earmark-text" aria-hidden="true"></i> Open Document
            </a>
            <a class="btn btn-sm btn-outline-secondary" href="../documents.php?id=<?= $documentId ?>&amp;download=1">
                <i class="bi bi-download" aria-hidden="true"></i> Download
            </a>
        </div>
    <?php elseif ($documentCreateUrl && $documentPage['ready']): ?>
        <a class="btn btn-sm btn-success" href="<?= htmlspecialchars($documentCreateUrl) ?>">
            <i class="bi bi-plus-lg" aria-hidden="true"></i> Create or Upload
        </a>
    <?php endif; ?>
</div>

<?php if ($documentPage['flash']): ?>
    <div class="alert alert-success border-0 shadow-sm" role="status"><?= htmlspecialchars($documentPage['flash']) ?></div>
<?php endif; ?>
<?php if ($documentPage['error']): ?>
    <div class="alert alert-danger border-0 shadow-sm" role="alert"><?= htmlspecialchars($documentPage['error']) ?></div>
<?php endif; ?>

<?php if ($selectedDocument): ?>
    <?php
    $canManageDocument = !empty($selectedDocument['can_manage']);
    $fingerprintConfirmed = $selectedDocument['anchored_at'] !== null;
    ?>
    <div class="row g-4">
        <div class="<?= $canManageDocument ? 'col-xl-5' : 'col-12' ?>">
            <section class="card shadow-sm border-0 h-100" aria-labelledby="document-details-heading">
                <div class="card-body p-3 p-md-4">
                    <h2 id="document-details-heading" class="h5 text-success mb-3">Document Details</h2>
                    <dl class="row small mb-3">
                        <dt class="col-sm-4 text-muted">Patient</dt>
                        <dd class="col-sm-8 fw-semibold text-break"><?= htmlspecialchars($selectedDocument['patient_name']) ?></dd>
                        <dt class="col-sm-4 text-muted">Saved</dt>
                        <dd class="col-sm-8"><?= htmlspecialchars($selectedDocument['created_at']) ?></dd>
                        <dt class="col-sm-4 text-muted">Fingerprint</dt>
                        <dd class="col-sm-8 mb-0">
                            <span class="badge <?= $fingerprintConfirmed
                                ? 'bg-success-subtle text-success border border-success-subtle'
                                : 'text-bg-secondary' ?>">
                                <?= $fingerprintConfirmed ? 'Fingerprint confirmed' : 'Fingerprint pending' ?>
                            </span>
                        </dd>
                    </dl>
                    <details class="bg-light border rounded p-3 small">
                        <summary class="fw-semibold">SHA-256 fingerprint</summary>
                        <code class="d-block mt-2 text-break text-muted"><?= htmlspecialchars($selectedDocument['digest']) ?></code>
                    </details>
                    <?php if ($canManageDocument && !$fingerprintConfirmed): ?>
                        <form method="post" class="mt-3">
                            <input type="hidden" name="csrf_token" value="<?= $formToken ?>">
                            <button class="btn btn-sm btn-outline-success" name="action" value="anchor">Retry Fingerprint Registration</button>
                        </form>
                    <?php endif; ?>
                </div>
            </section>
        </div>

        <?php if ($canManageDocument): ?>
            <div class="col-xl-7">
                <section class="card shadow-sm border-0 h-100" aria-labelledby="document-access-heading">
                    <div class="card-body p-3 p-md-4">
                        <h2 id="document-access-heading" class="h5 text-success mb-1">View access</h2>
                        <p class="small text-muted mb-3">The linked patient and the responsible doctor have access by default.</p>
                        <?php if ($documentPage['viewers']): ?>
                            <div class="table-responsive mb-3">
                                <table class="table table-hover align-middle small mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th scope="col">Additional Viewer</th>
                                            <th scope="col" class="text-end">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($documentPage['viewers'] as $viewer): ?>
                                            <tr>
                                                <td class="text-break">
                                                    <div class="fw-semibold">
                                                        <?= htmlspecialchars($viewer['full_name']) ?>
                                                        <?php if (!$viewer['grant_active']): ?>
                                                            <span class="badge text-bg-secondary">Inactive grant</span>
                                                        <?php endif; ?>
                                                    </div>
                                                    <div class="small text-muted"><?= htmlspecialchars($viewer['email']) ?></div>
                                                </td>
                                                <td class="text-end">
                                                    <form method="post">
                                                        <input type="hidden" name="csrf_token" value="<?= $formToken ?>">
                                                        <input type="hidden" name="recipient" value="<?= (int)$viewer['id'] ?>">
                                                        <button class="btn btn-sm btn-outline-danger text-nowrap" name="action" value="revoke"
                                                                aria-label="Revoke access for <?= htmlspecialchars($viewer['full_name']) ?>">Revoke Access</button>
                                                    </form>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <p class="small text-muted border rounded bg-light p-3 mb-3">No additional viewers.</p>
                        <?php endif; ?>
                        <form method="post" class="row g-2 align-items-end">
                            <input type="hidden" name="csrf_token" value="<?= $formToken ?>">
                            <div class="col-sm">
                                <label for="document-recipient" class="form-label small fw-semibold mb-1">Doctor or Administrator Email</label>
                                <input type="email" id="document-recipient" name="recipient" class="form-control" maxlength="254" required>
                            </div>
                            <div class="col-sm-auto d-grid">
                                <button class="btn btn-success py-2" name="action" value="grant">Grant View Access</button>
                            </div>
                        </form>
                    </div>
                </section>
            </div>
        <?php endif; ?>
    </div>
<?php elseif (!$documentRows): ?>
    <div class="card shadow-sm border-0">
        <div class="card-body text-center small text-muted p-4">
            <?= $documentPage['ready'] ? 'No documents are available to this account.' : 'Medical documents are currently unavailable.' ?>
        </div>
    </div>
<?php else: ?>
    <div class="card shadow-sm border-0 mb-4" id="document-search-controls" hidden>
        <div class="card-body p-3">
            <div class="row g-2 align-items-end">
                <div class="col-md-7">
                    <label class="form-label small fw-semibold mb-1" for="document-search">
                        <?= $showPatientGroups ? 'Search Patients' : 'Search Documents' ?>
                    </label>
                    <input class="form-control" type="search" id="document-search" aria-controls="document-results"
                           placeholder="<?= $showPatientGroups ? 'Patient name or ID' : 'Document title' ?>" autocomplete="off">
                </div>
                <p class="col-md-auto small text-muted mb-0" id="document-search-status" role="status"></p>
            </div>
        </div>
    </div>
    <div class="card shadow-sm border-0" id="document-results-card">
        <div class="card-body p-0">
            <div class="table-responsive" id="document-results">
                <table class="table table-hover align-middle small mb-0">
                    <thead class="table-light">
                        <tr>
                            <th scope="col" class="ps-3 ps-sm-4"><?= $showPatientGroups ? 'Patient' : 'Document Title' ?></th>
                            <th scope="col" class="d-none d-sm-table-cell"><?= $showPatientGroups ? 'Documents' : 'Saved' ?></th>
                            <th scope="col" class="document-table-action text-end pe-3 pe-sm-4">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($showPatientGroups): ?>
                            <?php foreach ($patientGroups as $groupId => $group): ?>
                                <tr data-search-text="<?= htmlspecialchars($group['name']) ?> Patient #<?= $groupId ?>">
                                    <td class="ps-3 ps-sm-4 text-break">
                                        <div class="fw-semibold"><?= htmlspecialchars($group['name']) ?></div>
                                        <div class="small text-muted">Patient #<?= $groupId ?></div>
                                        <div class="d-sm-none small text-muted">
                                            <?= $group['count'] ?> <?= $group['count'] === 1 ? 'document' : 'documents' ?>
                                        </div>
                                    </td>
                                    <td class="d-none d-sm-table-cell"><?= $group['count'] ?></td>
                                    <td class="text-end pe-3 pe-sm-4">
                                        <a class="btn btn-sm btn-outline-success" href="<?= htmlspecialchars($documentPageUrl . 'patient=' . $groupId) ?>"
                                           aria-label="View documents for <?= htmlspecialchars($group['name']) ?>">View Documents</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <?php foreach ($documentRows as $item): ?>
                                <tr data-search-text="<?= htmlspecialchars($item['title']) ?>">
                                    <td class="ps-3 ps-sm-4 text-break">
                                        <div class="fw-semibold"><?= htmlspecialchars($item['title']) ?></div>
                                        <div class="d-sm-none small text-muted"><?= htmlspecialchars($item['created_at']) ?></div>
                                    </td>
                                    <td class="d-none d-sm-table-cell text-nowrap"><?= htmlspecialchars($item['created_at']) ?></td>
                                    <td class="text-end pe-3 pe-sm-4">
                                        <a class="btn btn-sm btn-outline-success" href="<?= htmlspecialchars($documentPageUrl . 'id=' . (int)$item['id']) ?>"
                                           aria-label="View details for <?= htmlspecialchars($item['title']) ?>">View Details</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php endif; ?>
