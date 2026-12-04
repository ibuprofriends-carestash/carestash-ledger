<?php if (!isset($documentTemplate)) { http_response_code(404); exit; } ?>
<article class="card certificate-sheet p-4 p-md-5">
    <div class="text-center border-bottom pb-3 mb-4">
        <h1 class="h2">Medical Certificate</h1>
        <p class="mb-0">Certificate #<?= (int)$certificate['id'] ?></p>
    </div>

    <div class="draft-notice mb-4"><strong>DRAFT:</strong> The issuing clinician must verify all details and sign this certificate before it is used.</div>

    <p>This is to certify that <strong><?= htmlspecialchars($certificate['full_name']) ?></strong>, born <?= htmlspecialchars($certificate['date_of_birth']) ?>, was examined on <?= htmlspecialchars($certificate['examination_date']) ?>.</p>

    <h2 class="h6 mt-4">Clinical findings</h2>
    <div><?= nl2br(htmlspecialchars($certificate['findings'])) ?></div>

    <h2 class="h6 mt-4">Recommendation</h2>
    <div><?= nl2br(htmlspecialchars($certificate['recommendation'])) ?></div>

    <?php if ($certificate['leave_from'] && $certificate['leave_to']): ?>
        <p class="mt-4"><strong>Recommended leave dates:</strong> <?= htmlspecialchars($certificate['leave_from']) ?> to <?= htmlspecialchars($certificate['leave_to']) ?></p>
    <?php endif; ?>

    <p class="mt-4">This certificate is issued upon request for <strong><?= htmlspecialchars($certificate['purpose']) ?></strong>.</p>

    <div class="row mt-5 pt-5">
        <div class="col-md-6 mb-4">
            <div class="border-top pt-2">Signature of issuing clinician</div>
        </div>
        <div class="col-md-6 mb-4">
            <div class="border-top pt-2">
                <?= htmlspecialchars($certificate['clinician_name']) ?><br>
                License number: <?= htmlspecialchars($certificate['license_number'] ?: 'Not provided') ?><br>
                Issued: <?= htmlspecialchars($certificate['issued_at']) ?>
            </div>
        </div>
    </div>
</article>
