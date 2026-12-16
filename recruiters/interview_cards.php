<?php

// Functions only (no page output): the interview form fields and one interview card.
// Loaded by view.php before applicant.php / interviews.php, which both use them.

// Date inputs use the Asia/Manila date (set in private/database.php).
function interview_form_fields(array $values): void
{
    $type = (string) ($values["interview_type"] ?? "online");
    $start = substr((string) ($values["start_time"] ?? ""), 0, 5);
    $end = substr((string) ($values["end_time"] ?? ""), 0, 5);
    ?>
    <label>Interview title
        <input type="text" name="interview_title" maxlength="150" value="<?= escape_value($values["interview_title"] ?? "") ?>" placeholder="e.g. HR Interview" required>
    </label>
    <label>Date
        <input type="date" name="interview_date" min="<?= escape_value(date("Y-m-d")) ?>" value="<?= escape_value($values["interview_date"] ?? "") ?>" required>
    </label>
    <label>Start time
        <input type="time" name="start_time" value="<?= escape_value($start) ?>" required>
    </label>
    <label>End time
        <input type="time" name="end_time" value="<?= escape_value($end) ?>" required>
    </label>
    <label>Interview type
        <select name="interview_type">
            <option value="online"<?= $type === "online" ? " selected" : "" ?>>Online</option>
            <option value="face_to_face"<?= $type === "face_to_face" ? " selected" : "" ?>>Face-to-Face</option>
        </select>
    </label>
    <label>Location (required for face-to-face)
        <input type="text" name="location" maxlength="255" value="<?= escape_value($values["location"] ?? "") ?>">
    </label>
    <label class="rc-wide">Google Meet link (required for online)
        <input type="url" name="meeting_link" maxlength="500" value="<?= escape_value($values["meeting_link"] ?? "") ?>" placeholder="https://meet.google.com/abc-defg-hij">
    </label>
    <label class="rc-wide">Additional instructions
        <textarea name="instructions" maxlength="2000"><?= escape_value($values["instructions"] ?? "") ?></textarea>
    </label>
    <?php
}

// $showApplicant adds the applicant name + job (used on the Interviews page).
function recruiter_interview_card(array $interview, string $returnPage, bool $showApplicant): void
{
    $isOpen = in_array((string) $interview["status"], ["scheduled", "rescheduled"], true);
    $isOnline = $interview["interview_type"] === "online";
    $applicationId = (int) $interview["application_id"];
    $interviewId = (int) $interview["interview_id"];
    ?>
    <div class="rc-interview">
        <div class="rc-interview-head">
            <strong>Round <?= (int) $interview["round_number"] ?>: <?= escape_value($interview["interview_title"]) ?></strong>
            <span class="rc-badge rc-badge-<?= escape_value($interview["status"]) ?>"><?= escape_value(application_status_label((string) $interview["status"])) ?></span>
        </div>

        <?php if ($showApplicant): ?>
            <div class="rc-meta"><strong><?= escape_value($interview["jobseeker_name"] ?? "") ?></strong> &middot; <?= escape_value($interview["job_title"] ?? "") ?></div>
        <?php endif; ?>

        <div class="rc-meta"><?= escape_value(format_interview_when($interview)) ?> (Asia/Manila)</div>
        <div class="rc-meta">
            <?= $isOnline ? "Online" : "Face-to-Face" ?>
            <?php if (!empty($interview["location"])): ?>
                &middot; <?= escape_value($interview["location"]) ?>
            <?php endif; ?>
        </div>

        <?php if ($isOnline && !empty($interview["meeting_link"])): ?>
            <div class="rc-meta">
                <a class="rc-link" href="<?= escape_value($interview["meeting_link"]) ?>" target="_blank" rel="noopener">Google Meet link</a>
            </div>
        <?php endif; ?>

        <?php if (!empty($interview["instructions"])): ?>
            <div class="rc-meta"><?= nl2br(escape_value($interview["instructions"])) ?></div>
        <?php endif; ?>

        <?php if ($isOpen || $showApplicant): ?>
            <div class="rc-actions">

                <?php if ($showApplicant): ?>
                    <form action="recruiters.php" method="POST">
                        <input type="hidden" name="application_id" value="<?= $applicationId ?>">
                        <button type="submit" name="applicant_action" value="view" class="job-btn job-btn-secondary">View Applicant</button>
                    </form>
                <?php endif; ?>

                <?php if ($isOpen): ?>
                    <form action="recruiters.php" method="POST" onsubmit="return confirm('Cancel this interview?');">
                        <input type="hidden" name="application_id" value="<?= $applicationId ?>">
                        <input type="hidden" name="interview_id" value="<?= $interviewId ?>">
                        <input type="hidden" name="return_page" value="<?= escape_value($returnPage) ?>">
                        <button type="submit" name="applicant_action" value="cancel_interview" class="job-btn job-btn-danger">Cancel</button>
                    </form>

                    <form action="recruiters.php" method="POST">
                        <input type="hidden" name="application_id" value="<?= $applicationId ?>">
                        <input type="hidden" name="interview_id" value="<?= $interviewId ?>">
                        <input type="hidden" name="return_page" value="<?= escape_value($returnPage) ?>">
                        <button type="submit" name="applicant_action" value="complete_interview" class="job-btn job-btn-secondary">Mark Completed</button>
                    </form>

                    <details class="rc-details">
                        <summary class="job-btn job-btn-primary">Reschedule</summary>
                        <form action="recruiters.php" method="POST" class="rc-form">
                            <input type="hidden" name="application_id" value="<?= $applicationId ?>">
                            <input type="hidden" name="interview_id" value="<?= $interviewId ?>">
                            <input type="hidden" name="return_page" value="<?= escape_value($returnPage) ?>">
                            <?php interview_form_fields($interview); ?>
                            <div class="rc-wide">
                                <button type="submit" name="applicant_action" value="reschedule_interview" class="job-btn job-btn-primary">Save New Schedule</button>
                            </div>
                        </form>
                    </details>
                <?php endif; ?>

            </div>
        <?php endif; ?>
    </div>
    <?php
}
