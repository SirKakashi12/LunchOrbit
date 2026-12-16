<?php

// Read-only interview display for the job seeker.
// jobseeker_interview_card() is also used by application_details.php (so this file is loaded first).
// Data for the page comes from $_SESSION["interviewData"] (set in view.php).

function jobseeker_interview_card(array $interview, bool $showJob): void
{
    $isOpen = in_array((string) $interview["status"], ["scheduled", "rescheduled"], true);
    $isOnline = $interview["interview_type"] === "online";
    ?>
    <div class="rc-interview">
        <div class="rc-interview-head">
            <strong>Round <?= (int) $interview["round_number"] ?>: <?= escape_value($interview["interview_title"]) ?></strong>
            <span class="rc-badge rc-badge-<?= escape_value($interview["status"]) ?>"><?= escape_value(label_from_value($interview["status"])) ?></span>
        </div>

        <?php if ($showJob): ?>
            <div class="rc-meta"><strong><?= escape_value($interview["companyName"] ?? "") ?></strong> &middot; <?= escape_value($interview["job_title"] ?? "") ?></div>
        <?php endif; ?>

        <div class="rc-meta"><?= escape_value(format_interview_when($interview)) ?> (Asia/Manila)</div>
        <div class="rc-meta">
            <?= $isOnline ? "Online" : "Face-to-Face" ?>
            <?php if (!empty($interview["location"])): ?>
                &middot; <?= escape_value($interview["location"]) ?>
            <?php endif; ?>
        </div>

        <?php if ($isOpen && $isOnline && !empty($interview["meeting_link"])): ?>
            <div class="rc-meta">
                <a class="rc-link" href="<?= escape_value($interview["meeting_link"]) ?>" target="_blank" rel="noopener">Join with Google Meet</a>
            </div>
        <?php endif; ?>

        <?php if (!empty($interview["instructions"])): ?>
            <div class="rc-meta"><?= nl2br(escape_value($interview["instructions"])) ?></div>
        <?php endif; ?>
    </div>
    <?php
}

if (($_GET["page"] ?? "") === "interviews"):
    $interviewData = $_SESSION["interviewData"] ?? ["upcoming" => [], "previous" => []];
    $upcomingInterviews = $interviewData["upcoming"] ?? [];
    $previousInterviews = $interviewData["previous"] ?? [];
?>

<h2>My Interviews</h2>
<p>All times use Asia/Manila.</p>

<div class="rc-panel">
    <h3>Upcoming (<?= count($upcomingInterviews) ?>)</h3>

    <?php if ($upcomingInterviews === []): ?>
        <p class="rc-muted">You have no upcoming interviews.</p>
    <?php endif; ?>

    <?php foreach ($upcomingInterviews as $interview): ?>
        <?php jobseeker_interview_card($interview, true); ?>
    <?php endforeach; ?>
</div>

<div class="rc-panel">
    <h3>Previous (<?= count($previousInterviews) ?>)</h3>

    <?php if ($previousInterviews === []): ?>
        <p class="rc-muted">No previous interviews.</p>
    <?php endif; ?>

    <?php foreach ($previousInterviews as $interview): ?>
        <?php jobseeker_interview_card($interview, true); ?>
    <?php endforeach; ?>
</div>

<?php endif; ?>
