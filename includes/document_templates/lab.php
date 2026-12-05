<?php if (!isset($documentTemplate)) { http_response_code(404); exit; } ?>
<article class="document-sheet request-sheet">
    <header class="document-header">
        <div>
            <h1>Laboratory Request</h1>
            <div class="document-reference">Request #<?= (int)$request['id'] ?></div>
        </div>
        <div>
            <div><strong>Date:</strong> <?= htmlspecialchars($request['requested_at']) ?></div>
            <div><strong>Status:</strong> <?= htmlspecialchars($request['status']) ?></div>
        </div>
    </header>

    <h2>Patient Details</h2>
    <dl class="document-fields">
        <div><dt>Name</dt><dd><?= htmlspecialchars($request['full_name']) ?></dd></div>
        <div><dt>Date of birth</dt><dd><?= htmlspecialchars($request['date_of_birth']) ?></dd></div>
        <div><dt>Gender</dt><dd><?= htmlspecialchars($request['gender']) ?></dd></div>
        <div><dt>Contact</dt><dd><?= htmlspecialchars($request['contact_number'] ?: 'Not provided') ?></dd></div>
        <div><dt>Blood type</dt><dd><?= htmlspecialchars($request['blood_type'] ?: 'Not provided') ?></dd></div>
        <div><dt>Known allergies</dt><dd><?= htmlspecialchars($request['allergies'] ?: 'None recorded') ?></dd></div>
    </dl>

    <h2>Consultation / Clinical Indication</h2>
    <div><?= nl2br(htmlspecialchars($request['consultation'])) ?></div>

    <h2>Requested Tests</h2>
    <ul>
        <?php foreach ($tests as $test): if (trim($test) !== ''): ?>
            <li><?= htmlspecialchars(trim($test)) ?></li>
        <?php endif; endforeach; ?>
    </ul>

    <div class="document-signatures">
        <div>Requesting clinician: <?= htmlspecialchars($request['requested_by']) ?></div>
        <div>Signature / date</div>
    </div>
</article>
