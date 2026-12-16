<?php

// Shared display helpers for recruiters/ and jobSeekers/ pages.
// Output only: no SQL and no business rules here.
// Needs private/recruitment_contr.php to be loaded first (view.php does that).

function rc_escape($value): string
{
    return htmlspecialchars((string) ($value ?? ""), ENT_QUOTES, "UTF-8");
}

function render_status_history(array $history): void
{
    if ($history === []) {
        echo '<p class="rc-muted">No status changes yet.</p>';
        return;
    }

    echo '<table class="applicant-table rc-table">';
    echo '    <thead><tr><th>Date</th><th>Change</th><th>By</th><th>Note</th></tr></thead>';
    echo '    <tbody>';

    foreach ($history as $entry) {
        $previous = $entry["previous_status"] === null
            ? "Start"
            : application_status_label((string) $entry["previous_status"]);
        $by = trim((string) ($entry["changed_by_name"] ?? ""));
        $role = (string) ($entry["changed_by_role"] ?? "") === "recruiter" ? "Recruiter" : "Applicant";

        echo '<tr>';
        echo '    <td>' . rc_escape(format_datetime_label((string) $entry["created_at"])) . '</td>';
        echo '    <td>' . rc_escape($previous) . ' &rarr; <strong>' . rc_escape(application_status_label((string) $entry["new_status"])) . '</strong></td>';
        echo '    <td>' . ($by === "" ? "&mdash;" : rc_escape($by) . ' <span class="rc-muted">(' . $role . ')</span>') . '</td>';
        echo '    <td>' . (trim((string) ($entry["remarks"] ?? "")) === "" ? "&mdash;" : nl2br(rc_escape($entry["remarks"]))) . '</td>';
        echo '</tr>';
    }

    echo '    </tbody>';
    echo '</table>';
}

function render_stage_progress(string $status): void
{
    echo '<ol class="rc-stages">';

    foreach (build_stage_progress($status) as $step) {
        echo '<li class="rc-stage-' . rc_escape($step["state"]) . '">' . rc_escape($step["label"]) . '</li>';
    }

    echo '</ol>';

    if ($status === "rejected" || $status === "withdrawn") {
        echo '<p class="rc-muted">This application is closed (' . rc_escape(application_status_label($status)) . ').</p>';
    }
}

// Conversation list + chat panel. The chat itself is filled by public/messages.js.
function render_chat_page(array $data): void
{
    $conversations = $data["conversations"] ?? [];
    $selected = $data["selected"] ?? null;
    ?>
    <div class="rc-chat-layout">

        <aside class="rc-chat-list">
            <h3>Conversations</h3>

            <?php if ($conversations === []): ?>
                <p class="rc-muted">No conversations yet. Messaging opens once an application is Shortlisted.</p>
            <?php endif; ?>

            <?php foreach ($conversations as $conversation): ?>
                <?php $isActive = $selected !== null && (int) $selected["application_id"] === (int) $conversation["application_id"]; ?>
                <a class="rc-chat-item<?= $isActive ? " active" : "" ?>" href="view.php?page=messages&amp;application_id=<?= (int) $conversation["application_id"] ?>">
                    <strong><?= rc_escape($conversation["counterpart_name"]) ?></strong>
                    <span><?= rc_escape($conversation["job_title"]) ?> &middot; <?= rc_escape(application_status_label((string) $conversation["status"])) ?></span>
                    <?php if ((int) $conversation["unread_count"] > 0): ?>
                        <em class="rc-unread"><?= (int) $conversation["unread_count"] ?></em>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </aside>

        <section class="rc-chat-panel">
            <?php if ($selected === null): ?>
                <p class="rc-muted">Select a conversation to start chatting.</p>
            <?php else: ?>
                <div id="chat" class="rc-chat" data-endpoint="messages_ajax.php" data-application-id="<?= (int) $selected["application_id"] ?>">
                    <div class="rc-chat-head">
                        <strong><?= rc_escape($selected["counterpart_name"]) ?></strong>
                        <span class="rc-muted"><?= rc_escape($selected["job_title"]) ?> &middot; <?= rc_escape(application_status_label((string) $selected["status"])) ?></span>
                    </div>

                    <p class="rc-chat-state">Loading messages...</p>
                    <div class="rc-chat-messages" aria-live="polite"></div>
                    <p class="rc-chat-notice" hidden></p>
                    <p class="rc-chat-error" hidden></p>

                    <form class="rc-chat-form">
                        <textarea rows="2" maxlength="2000" placeholder="Type a message... (Enter to send, Shift+Enter for a new line)"></textarea>
                        <button type="submit" class="job-btn job-btn-primary">Send</button>
                    </form>
                </div>
            <?php endif; ?>
        </section>

    </div>
    <?php
}
