<?php

// View only: shows the profile strength, picture, resume and certificates.
// The data comes from $_SESSION["profileDocuments"] (set in view.php).

$documents = $_SESSION["profileDocuments"] ?? [];

if (($_GET["page"] ?? "") === "profile"):

    $picture = $documents["picture"] ?? null;
    $resume = $documents["resume"] ?? null;
    $certificates = $documents["certificates"] ?? [];
    $profileReady = (bool) ($documents["profile_ready"] ?? false);
    $maxCertificates = (int) ($documents["max_certificates"] ?? 10);
    $completion = (int) ($documents["completion_percent"] ?? 0);
    $checks = $documents["checks"] ?? [];
    $initial = strtoupper(substr((string) ($_SESSION["user_username"] ?? "J"), 0, 1));

?>

<div class="doc-panel" id="documents">

    <h3>Profile Strength</h3>
    <p class="doc-hint">A complete profile makes it easier for recruiters to review your application.</p>

    <div class="doc-progress">
        <div class="doc-progress-fill" style="width:<?= $completion ?>%"></div>
    </div>

    <ul class="doc-checklist">
        <?php foreach ($checks as $label => $done): ?>
            <li class="<?= $done ? "done" : "" ?>">
                <?= $done ? "&#10003;" : "&#9675;" ?> <?= escape_value($label) ?>
            </li>
        <?php endforeach; ?>
    </ul>

    <?php if (!$profileReady): ?>

        <div class="doc-section">
            <p class="doc-hint">Save your job seeker profile above first. After that you can upload a picture, resume and certificates.</p>
        </div>

    <?php else: ?>

        <!-- PROFILE PICTURE -->
        <div class="doc-section">
            <h4>Profile Picture</h4>

            <div class="doc-picture-row">
                <?php if ($picture !== null): ?>
                    <img class="doc-avatar" src="file.php?id=<?= (int) $picture["document_id"] ?>" alt="Profile picture">
                <?php else: ?>
                    <div class="doc-avatar doc-avatar-placeholder"><?= escape_value($initial) ?></div>
                <?php endif; ?>

                <div>
                    <form action="uploads.php" method="POST" enctype="multipart/form-data" class="doc-upload">
                        <input type="file" name="document" accept=".jpg,.jpeg,.png,.webp" required>
                        <button type="submit" name="document_action" value="upload_picture" class="job-btn job-btn-primary">
                            <?= $picture !== null ? "Replace" : "Upload" ?>
                        </button>
                    </form>
                    <p class="doc-meta">JPG, PNG or WEBP. Maximum 2 MB.</p>

                    <?php if ($picture !== null): ?>
                        <form action="uploads.php" method="POST" onsubmit="return confirm('Remove your profile picture?');">
                            <input type="hidden" name="document_id" value="<?= (int) $picture["document_id"] ?>">
                            <button type="submit" name="document_action" value="delete_document" class="job-btn job-btn-danger">Remove</button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- RESUME -->
        <div class="doc-section">
            <h4>Resume</h4>

            <?php if ($resume !== null): ?>
                <div class="doc-row">
                    <div>
                        <a class="doc-link" href="file.php?id=<?= (int) $resume["document_id"] ?>" target="_blank" rel="noopener">
                            <?= escape_value($resume["original_name"]) ?>
                        </a>
                        <div class="doc-meta">
                            <?= escape_value(format_file_size((int) $resume["file_size"])) ?>
                            &middot; Uploaded <?= escape_value($resume["uploaded_at"]) ?>
                        </div>
                    </div>

                    <form action="uploads.php" method="POST" onsubmit="return confirm('Remove your resume?');">
                        <input type="hidden" name="document_id" value="<?= (int) $resume["document_id"] ?>">
                        <button type="submit" name="document_action" value="delete_document" class="job-btn job-btn-danger">Remove</button>
                    </form>
                </div>
            <?php else: ?>
                <p class="doc-hint">No resume uploaded yet.</p>
            <?php endif; ?>

            <form action="uploads.php" method="POST" enctype="multipart/form-data" class="doc-upload">
                <input type="file" name="document" accept=".pdf,.docx" required>
                <button type="submit" name="document_action" value="upload_resume" class="job-btn job-btn-primary">
                    <?= $resume !== null ? "Replace Resume" : "Upload Resume" ?>
                </button>
            </form>
            <p class="doc-meta">PDF or DOCX. Maximum 5 MB.</p>
        </div>

        <!-- CERTIFICATES -->
        <div class="doc-section">
            <h4>Certificates (<?= count($certificates) ?>/<?= $maxCertificates ?>)</h4>

            <?php if (empty($certificates)): ?>
                <p class="doc-hint">No certificates uploaded yet.</p>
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
                            &middot; <?= escape_value(format_file_size((int) $certificate["file_size"])) ?>
                            &middot; <?= escape_value($certificate["uploaded_at"]) ?>
                        </div>
                    </div>

                    <form action="uploads.php" method="POST" onsubmit="return confirm('Remove this certificate?');">
                        <input type="hidden" name="document_id" value="<?= (int) $certificate["document_id"] ?>">
                        <button type="submit" name="document_action" value="delete_document" class="job-btn job-btn-danger">Remove</button>
                    </form>
                </div>
            <?php endforeach; ?>

            <?php if (count($certificates) < $maxCertificates): ?>
                <form action="uploads.php" method="POST" enctype="multipart/form-data" class="doc-upload">
                    <input type="text" name="document_title" maxlength="150" placeholder="Certificate title (optional)">
                    <input type="file" name="document" accept=".pdf,.jpg,.jpeg,.png" required>
                    <button type="submit" name="document_action" value="upload_certificate" class="job-btn job-btn-primary">Add Certificate</button>
                </form>
                <p class="doc-meta">PDF, JPG or PNG. Maximum 5 MB each.</p>
            <?php endif; ?>
        </div>

    <?php endif; ?>

</div>

<?php endif; ?>
