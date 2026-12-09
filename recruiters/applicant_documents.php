<?php

// Read-only documents block shown on the recruiter's applicant profile page.
// Included from applicant.php, so $profile is already available here.

$documents = $profile["documents"] ?? [];
$picture = null;
$resume = null;
$certificates = [];

foreach ($documents as $document) {
    if ($document["document_type"] === "profile_picture") {
        $picture = $document;
    } elseif ($document["document_type"] === "resume") {
        $resume = $document;
    } else {
        $certificates[] = $document;
    }
}

$applicantInitial = strtoupper(substr((string) ($profile["fullname"] ?? "J"), 0, 1));

?>

<div class="doc-panel">

    <h3>Documents</h3>

    <div class="doc-picture-row">
        <?php if ($picture !== null): ?>
            <img class="doc-avatar" src="file.php?id=<?= (int) $picture["document_id"] ?>" alt="Applicant picture">
        <?php else: ?>
            <div class="doc-avatar doc-avatar-placeholder"><?= escape_value($applicantInitial) ?></div>
        <?php endif; ?>

        <div>
            <strong><?= escape_value($profile["fullname"]) ?></strong>
            <div class="doc-meta"><?= escape_value($picture === null ? "No profile picture" : "Profile picture") ?></div>
        </div>
    </div>

    <div class="doc-section">
        <h4>Resume</h4>

        <?php if ($resume === null): ?>
            <p class="doc-hint">No resume uploaded.</p>
        <?php else: ?>
            <a class="doc-link" href="file.php?id=<?= (int) $resume["document_id"] ?>" target="_blank" rel="noopener">
                <?= escape_value($resume["original_name"]) ?>
            </a>
            <div class="doc-meta">
                <?= escape_value(number_format(((int) $resume["file_size"]) / 1024, 0)) ?> KB
                &middot; Uploaded <?= escape_value($resume["uploaded_at"]) ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="doc-section">
        <h4>Certificates (<?= count($certificates) ?>)</h4>

        <?php if (empty($certificates)): ?>
            <p class="doc-hint">No certificates uploaded.</p>
        <?php endif; ?>

        <?php foreach ($certificates as $certificate): ?>
            <?php
                $certificateTitle = trim((string) ($certificate["document_title"] ?? ""));
                if ($certificateTitle === "") {
                    $certificateTitle = (string) $certificate["original_name"];
                }
            ?>
            <div class="doc-row">
                <div>
                    <a class="doc-link" href="file.php?id=<?= (int) $certificate["document_id"] ?>" target="_blank" rel="noopener">
                        <?= escape_value($certificateTitle) ?>
                    </a>
                    <div class="doc-meta">
                        <?= escape_value($certificate["original_name"]) ?>
                        &middot; <?= escape_value(number_format(((int) $certificate["file_size"]) / 1024, 0)) ?> KB
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

</div>
