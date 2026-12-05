<?php if (!isset($documentTemplate)) { http_response_code(404); exit; } ?>
<article class="card request-sheet p-4 p-md-5">
    <div class="d-flex justify-content-between gap-3 border-bottom pb-3 mb-4">
        <div>
            <h1 class="h3 mb-1">Laboratory Request</h1>
            <div class="text-muted">Request #<?= (int)$request['id'] ?></div>
        </div>
        <div class="text-end">
            <div><strong>Date:</strong> <?= htmlspecialchars($request['requested_at']) ?></div>
            <div><strong>Status:</strong> <?= htmlspecialchars($request['status']) ?></div>
        </div>
    </div>

    <h2 class="h5">Patient Details</h2>
    <div class="row mb-4">
        <div class="col-md-6 mb-2"><strong>Name:</strong> <?= htmlspecialchars($request['full_name']) ?></div>
        <div class="col-md-3 mb-2"><strong>Date of birth:</strong> <?= htmlspecialchars($request['date_of_birth']) ?></div>
        <div class="col-md-3 mb-2"><strong>Gender:</strong> <?= htmlspecialchars($request['gender']) ?></div>
        <div class="col-md-6 mb-2"><strong>Contact:</strong> <?= htmlspecialchars($request['contact_number'] ?: 'Not provided') ?></div>
        <div class="col-md-6 mb-2"><strong>Blood type:</strong> <?= htmlspecialchars($request['blood_type'] ?: 'Not provided') ?></div>
        <div class="col-12 mb-2"><strong>Known allergies:</strong> <?= htmlspecialchars($request['allergies'] ?: 'None recorded') ?></div>
    </div>

    <h2 class="h5">Consultation / Clinical Indication</h2>
    <div class="mb-4"><?= nl2br(htmlspecialchars($request['consultation'])) ?></div>

    <h2 class="h5">Requested Tests</h2>
    <ul class="mb-5">
        <?php foreach ($tests as $test): if (trim($test) !== ''): ?>
            <li><?= htmlspecialchars(trim($test)) ?></li>
        <?php endif; endforeach; ?>
    </ul>

    <div class="row mt-auto pt-5">
        <div class="col-md-6"><div class="border-top pt-2">Requesting clinician: <?= htmlspecialchars($request['requested_by']) ?></div></div>
        <div class="col-md-6"><div class="border-top pt-2">Signature / date</div></div>
    </div>
</article>
