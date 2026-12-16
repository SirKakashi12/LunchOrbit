<?php

// Interview Management page: all upcoming and previous interviews of this recruiter.
// Data comes from $_SESSION["interviewData"] (set in view.php).
// New interviews are scheduled from an applicant's details page.

if (($_GET["page"] ?? "") === "interviews"):
    applicant_notices();

    $interviewData = $_SESSION["interviewData"] ?? ["upcoming" => [], "previous" => []];
    $upcomingInterviews = $interviewData["upcoming"] ?? [];
    $previousInterviews = $interviewData["previous"] ?? [];
?>

<h2>Interview Management</h2>
<p>All times use Asia/Manila. To schedule a new interview, open an applicant from the Applicants page.</p>

<div class="rc-panel">
    <h3>Upcoming Interviews (<?= count($upcomingInterviews) ?>)</h3>

    <?php if ($upcomingInterviews === []): ?>
        <p class="rc-muted">No upcoming interviews.</p>
    <?php endif; ?>

    <?php foreach ($upcomingInterviews as $interview): ?>
        <?php recruiter_interview_card($interview, "interviews", true); ?>
    <?php endforeach; ?>
</div>

<div class="rc-panel">
    <h3>Previous Interviews (<?= count($previousInterviews) ?>)</h3>

    <?php if ($previousInterviews === []): ?>
        <p class="rc-muted">No previous interviews.</p>
    <?php endif; ?>

    <?php foreach ($previousInterviews as $interview): ?>
        <?php recruiter_interview_card($interview, "interviews", true); ?>
    <?php endforeach; ?>
</div>

<?php endif; ?>
