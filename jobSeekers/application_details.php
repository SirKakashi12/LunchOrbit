<?php

// Application Details page for the job seeker: progress, next stage, recruiter notes,
// interviews, status history and messages link.
// Data comes from $_SESSION["applicationDetail"] (set in view.php).

if (($_GET["page"] ?? "") === "application"):
    $detail = $_SESSION["applicationDetail"] ?? false;
?>

<?php if ($detail === false): ?>

    <h2>Application Details</h2>
    <p>That application could not be found.</p>
    <form action="jobSeekers.php" method="POST">
        <button type="submit" name="navigate" value="applications" class="job-btn job-btn-secondary">Back to My Applications</button>
    </form>

<?php else:
    $application = $detail["application"];
    $detailStatus = (string) $application["status"];
    $latestNote = $detail["latest_note"];
    $upcomingInterviews = $detail["interviews"]["upcoming"];
    $previousInterviews = $detail["interviews"]["previous"];
?>

    <h2><?= escape_value($application["job_title"]) ?></h2>
    <p><?= escape_value($application["companyName"]) ?></p>

    <form action="jobSeekers.php" method="POST" style="margin-bottom:20px;">
        <button type="submit" name="navigate" value="applications" class="job-btn job-btn-secondary">Back to My Applications</button>
    </form>

    <div class="rc-panel">
        <h3>Recruitment Progress</h3>

        <?php render_stage_progress($detailStatus); ?>

        <p class="rc-meta">
            <strong>Current status:</strong> <?= escape_value(label_from_value($detailStatus)) ?><br>
            <strong>Next stage:</strong> <?= escape_value($detail["next_stage"]) ?><br>
            <strong>Applied:</strong> <?= escape_value(format_datetime_label((string) $application["applied_at"])) ?><br>
            <strong>Last status update:</strong> <?= escape_value(format_datetime_label((string) $application["updated_at"])) ?>
        </p>

        <?php if ($latestNote !== null): ?>
            <div class="rc-note">
                <strong>Note from the recruiter</strong>
                <span class="rc-muted">(<?= escape_value(format_datetime_label((string) $latestNote["created_at"])) ?>)</span><br>
                <?= nl2br(escape_value($latestNote["remarks"])) ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="rc-panel">
        <h3>Interviews</h3>

        <?php if ($upcomingInterviews === [] && $previousInterviews === []): ?>
            <p class="rc-muted">No interviews have been scheduled yet.</p>
        <?php endif; ?>

        <?php foreach ($upcomingInterviews as $interview): ?>
            <?php jobseeker_interview_card($interview, false); ?>
        <?php endforeach; ?>

        <?php foreach ($previousInterviews as $interview): ?>
            <?php jobseeker_interview_card($interview, false); ?>
        <?php endforeach; ?>
    </div>

    <div class="rc-panel">
        <h3>Status History</h3>
        <?php render_status_history($detail["history"]); ?>
    </div>

    <div class="rc-panel">
        <h3>Messages</h3>

        <?php if ($detail["can_message"] || $detail["has_messages"]): ?>
            <a class="job-btn job-btn-primary" href="view.php?page=messages&amp;application_id=<?= (int) $application["application_id"] ?>">Open Conversation</a>
            <?php if (!$detail["can_message"]): ?>
                <p class="rc-muted">Messaging is closed for this status. You can still read the earlier messages.</p>
            <?php endif; ?>
        <?php else: ?>
            <p class="rc-muted">You can message the recruiter once your application is Shortlisted.</p>
        <?php endif; ?>
    </div>

<?php endif; ?>
<?php endif; ?>
