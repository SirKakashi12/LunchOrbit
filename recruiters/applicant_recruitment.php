<?php

// Recruitment panels on the applicant details page: status update, status history,
// interviews, and a link to messages. Included from applicant.php, so $profile is available.
// Data comes from $_SESSION["applicantRecruitment"] (set in view.php).

$recruitment = $_SESSION["applicantRecruitment"] ?? false;
$recruitmentApplicationId = (int) ($profile["application_id"] ?? 0);

if ($recruitment === false) {
    echo '<div class="rc-panel"><p class="rc-muted">Recruitment details could not be loaded.</p></div>';
    return;
}

$recruitmentStatus = (string) $recruitment["application"]["status"];
$nextStatuses = $recruitment["allowed_next"];
$interviewForm = $_SESSION["interviewFormInput"] ?? ["interview_type" => "online"];
$upcomingInterviews = $recruitment["interviews"]["upcoming"];
$previousInterviews = $recruitment["interviews"]["previous"];
?>

<div class="rc-panel">
    <h3>Recruitment Status</h3>

    <?php render_stage_progress($recruitmentStatus); ?>

    <p class="rc-muted">
        Last updated: <?= escape_value(format_datetime_label((string) $recruitment["application"]["updated_at"])) ?>
        &middot; Next stage: <?= escape_value($recruitment["next_stage"]) ?>
    </p>

    <?php if ($nextStatuses === []): ?>
        <p class="rc-muted">This application is closed. No more status changes are possible.</p>
    <?php else: ?>
        <form action="recruiters.php" method="POST" class="rc-form">
            <input type="hidden" name="application_id" value="<?= $recruitmentApplicationId ?>">
            <input type="hidden" name="return_page" value="applicant">

            <label class="rc-wide">Move to
                <select name="new_status" required>
                    <?php foreach ($nextStatuses as $nextStatus): ?>
                        <option value="<?= escape_value($nextStatus) ?>"><?= escape_value(application_status_label($nextStatus)) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>

            <label class="rc-wide">Note for the applicant (optional, the applicant can read it)
                <textarea name="remarks" maxlength="1000"></textarea>
            </label>

            <div class="rc-wide">
                <button type="submit" name="applicant_action" value="update_status" class="job-btn job-btn-primary">Update Status</button>
            </div>
        </form>
    <?php endif; ?>
</div>

<div class="rc-panel">
    <h3>Status History</h3>
    <?php render_status_history($recruitment["history"]); ?>
</div>

<div class="rc-panel">
    <h3>Interviews</h3>

    <h4 class="rc-muted">UPCOMING (<?= count($upcomingInterviews) ?>)</h4>
    <?php if ($upcomingInterviews === []): ?>
        <p class="rc-muted">No upcoming interviews.</p>
    <?php endif; ?>
    <?php foreach ($upcomingInterviews as $interview): ?>
        <?php recruiter_interview_card($interview, "applicant", false); ?>
    <?php endforeach; ?>

    <h4 class="rc-muted">PREVIOUS (<?= count($previousInterviews) ?>)</h4>
    <?php if ($previousInterviews === []): ?>
        <p class="rc-muted">No previous interviews.</p>
    <?php endif; ?>
    <?php foreach ($previousInterviews as $interview): ?>
        <?php recruiter_interview_card($interview, "applicant", false); ?>
    <?php endforeach; ?>

    <?php if (can_schedule_interview_for_status($recruitmentStatus)): ?>
        <h4 class="rc-muted" style="margin-top:20px;">SCHEDULE A NEW INTERVIEW ROUND (Asia/Manila time)</h4>
        <form action="recruiters.php" method="POST" class="rc-form">
            <input type="hidden" name="application_id" value="<?= $recruitmentApplicationId ?>">
            <input type="hidden" name="return_page" value="applicant">
            <?php interview_form_fields($interviewForm); ?>
            <div class="rc-wide">
                <button type="submit" name="applicant_action" value="schedule_interview" class="job-btn job-btn-primary">Schedule Interview</button>
            </div>
        </form>
    <?php else: ?>
        <p class="rc-muted" style="margin-top:14px;">Interviews can be scheduled once the applicant is Shortlisted and while the application is still open.</p>
    <?php endif; ?>
</div>

<div class="rc-panel">
    <h3>Messages</h3>

    <?php if ($recruitment["can_message"] || $recruitment["has_messages"]): ?>
        <a class="job-btn job-btn-primary" href="view.php?page=messages&amp;application_id=<?= $recruitmentApplicationId ?>">Open Conversation</a>
        <?php if (!$recruitment["can_message"]): ?>
            <p class="rc-muted">Messaging is closed for this status. You can still read the earlier messages.</p>
        <?php endif; ?>
    <?php else: ?>
        <p class="rc-muted">Messaging opens once the applicant is Shortlisted.</p>
    <?php endif; ?>
</div>
