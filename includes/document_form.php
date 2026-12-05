<div class="d-flex flex-wrap gap-2 mb-3">
    <a class="btn btn-sm btn-outline-secondary" href="<?= htmlspecialchars($documentBackUrl) ?>">
        <i class="bi bi-arrow-left" aria-hidden="true"></i> <?= htmlspecialchars($documentBackLabel) ?>
    </a>
    <?php if (!empty($documentChartUrl)): ?>
        <a class="btn btn-sm btn-outline-secondary" href="<?= htmlspecialchars($documentChartUrl) ?>">
            <i class="bi bi-arrow-left" aria-hidden="true"></i> Back to Patient Chart
        </a>
    <?php endif; ?>
</div>
<?php if ($documentCreateFlash): ?>
    <div class="alert alert-success border-0 shadow-sm" role="status"><?= htmlspecialchars($documentCreateFlash) ?></div>
<?php endif; ?>
<?php if ($documentForm['error']): ?>
    <div class="alert alert-danger border-0 shadow-sm" role="alert"><?= htmlspecialchars($documentForm['error']) ?></div>
<?php endif; ?>
<div class="card shadow-sm border-0">
    <div class="card-body p-3 p-md-4">
        <h1 class="h4 text-success mb-3">Create Medical Document</h1>
        <?php if (!$documentForm['ready'] || !$documentForm['assignments']): ?>
            <p class="small text-muted mb-0" role="status">
                <?= $documentForm['ready'] ? 'An active doctor must be assigned to a valid patient record before a document can be saved.' : 'Medical documents are currently unavailable.' ?>
            </p>
        <?php else: ?>
            <form method="post" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold" for="assignment">Patient and Responsible Doctor</label>
                        <select class="form-select" id="assignment" name="assignment" required>
                            <option value="">Select an assignment</option>
                            <?php foreach ($documentForm['assignments'] as $option): ?>
                                <?php $value = $option['patient_id'] . ':' . $option['doctor_id']; ?>
                                <option value="<?= htmlspecialchars($value) ?>" <?= $value === $documentForm['assignment'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($option['patient_name'] . ' (#' . $option['patient_id'] . ')') ?>
                                    &middot; <?= htmlspecialchars($option['doctor_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold" for="document-title">Document Title</label>
                        <input class="form-control" name="title" id="document-title" required maxlength="150" value="<?= htmlspecialchars($documentForm['title']) ?>">
                    </div>
                </div>
                <fieldset class="border-top mt-4 pt-3">
                    <legend class="h5 text-success mb-1">Document Content</legend>
                    <p class="small text-muted mb-3">Upload a file or write the document below.</p>
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="document-file">Upload a File</label>
                        <input class="form-control" name="document" id="document-file" type="file" accept=".pdf,.png,.jpg,.jpeg,.txt" aria-describedby="document-file-help">
                        <p id="document-file-help" class="form-text text-muted mb-0">
                            PDF, PNG, JPEG or plain text, up to <?= htmlspecialchars($documentForm['limit_label']) ?>.
                        </p>
                    </div>
                    <div>
                        <label class="form-label fw-semibold" for="document-note">Document Text</label>
                        <textarea class="form-control" name="note" id="document-note" rows="7"><?= htmlspecialchars($documentForm['note']) ?></textarea>
                    </div>
                </fieldset>
                <div class="mt-4">
                    <button type="submit" class="btn btn-success">Save Private Document</button>
                </div>
            </form>
        <?php endif; ?>
    </div>
</div>
