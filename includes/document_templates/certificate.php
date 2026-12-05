<?php if (!isset($documentTemplate)) { http_response_code(404); exit; } ?>
<article class="document-sheet certificate-sheet">
    <header class="document-header">
        <div>
            <h1>Medical Certificate</h1>
            <div class="document-reference">Certificate #<?= (int)$certificate['id'] ?></div>
        </div>
    </header>

    <div class="draft-notice"><strong>DRAFT:</strong> The issuing clinician must verify all details and sign this certificate before it is used.</div>

    <p>This is to certify that <strong><?= htmlspecialchars($certificate['full_name']) ?></strong>, born <?= htmlspecialchars($certificate['date_of_birth']) ?>, was examined on <?= htmlspecialchars($certificate['examination_date']) ?>.</p>

    <h2>Clinical findings</h2>
    <div><?= nl2br(htmlspecialchars($certificate['findings'])) ?></div>

    <h2>Recommendation</h2>
    <div><?= nl2br(htmlspecialchars($certificate['recommendation'])) ?></div>

    <?php if ($certificate['leave_from'] && $certificate['leave_to']): ?>
        <p><strong>Recommended leave dates:</strong> <?= htmlspecialchars($certificate['leave_from']) ?> to <?= htmlspecialchars($certificate['leave_to']) ?></p>
    <?php endif; ?>

    <p>This certificate is issued upon request for <strong><?= htmlspecialchars($certificate['purpose']) ?></strong>.</p>

    <div class="document-signatures">
        <div>Signature of issuing clinician</div>
        <div>
            <?= htmlspecialchars($certificate['clinician_name']) ?><br>
            License number: <?= htmlspecialchars($certificate['license_number'] ?: 'Not provided') ?><br>
            Issued: <?= htmlspecialchars($certificate['issued_at']) ?>
        </div>
    </div>
</article>
