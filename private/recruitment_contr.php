<?php

declare(strict_types=1);

// Shared business rules for the recruitment workflow (no SQL here, no HTML here):
// status rules, interview validation, messaging rules and page data builders.
// Loaded by both recruiters/ and jobSeekers/.

const MESSAGE_MAX_LENGTH = 2000;
const INTERVIEW_TIMEZONE = "Asia/Manila";

// ---------- statuses ----------

function application_status_list(): array
{
    return [
        "pending",
        "reviewing",
        "shortlisted",
        "assessment",
        "interview",
        "final_interview",
        "accepted",
        "rejected",
        "withdrawn",
    ];
}

function application_status_label(string $status): string
{
    $text = trim($status);

    if ($text === "") {
        return "Not specified";
    }

    return ucwords(str_replace("_", " ", $text));
}

// The ONLY place that says which status change a recruiter may make.
// accepted / rejected / withdrawn are final. "withdrawn" is only set by the job seeker.
function recruiter_status_transitions(): array
{
    return [
        "pending" => ["reviewing", "rejected"],
        "reviewing" => ["shortlisted", "rejected"],
        "shortlisted" => ["assessment", "interview", "accepted", "rejected"],
        "assessment" => ["interview", "accepted", "rejected"],
        "interview" => ["final_interview", "accepted", "rejected"],
        "final_interview" => ["accepted", "rejected"],
        "accepted" => [],
        "rejected" => [],
        "withdrawn" => [],
    ];
}

function allowed_next_statuses(string $status): array
{
    return recruiter_status_transitions()[$status] ?? [];
}

function can_recruiter_change_status(string $from_status, string $to_status): bool
{
    return in_array($to_status, allowed_next_statuses($from_status), true);
}

function can_jobseeker_withdraw(string $status): bool
{
    return in_array(
        $status,
        ["pending", "reviewing", "shortlisted", "assessment", "interview", "final_interview"],
        true
    );
}

function messaging_allowed_statuses(): array
{
    return ["shortlisted", "assessment", "interview", "final_interview", "accepted"];
}

function can_message_for_status(string $status): bool
{
    return in_array($status, messaging_allowed_statuses(), true);
}

function can_schedule_interview_for_status(string $status): bool
{
    return in_array($status, ["shortlisted", "assessment", "interview", "final_interview"], true);
}

function next_stage_label(string $status): string
{
    $labels = [
        "pending" => "Reviewing",
        "reviewing" => "Shortlisted",
        "shortlisted" => "Assessment or Interview",
        "assessment" => "Interview",
        "interview" => "Final Interview or a decision",
        "final_interview" => "Final decision",
    ];

    return $labels[$status] ?? "None (this application is closed)";
}

// Steps shown as a progress list. Rejected / withdrawn show no current step.
function build_stage_progress(string $status): array
{
    $steps = ["pending", "reviewing", "shortlisted", "assessment", "interview", "final_interview", "accepted"];
    $currentIndex = array_search($status, $steps, true);
    $progress = [];

    foreach ($steps as $index => $step) {
        $state = "todo";

        if ($currentIndex !== false) {
            if ($index < $currentIndex) {
                $state = "done";
            } elseif ($index === $currentIndex) {
                $state = "current";
            }
        }

        $progress[] = [
            "status" => $step,
            "label" => application_status_label($step),
            "state" => $state,
        ];
    }

    return $progress;
}

// Changes the status AND writes the history row. Returns [] on success, or an array of error messages.
// $actor is "recruiter" or "job_seeker". The caller must already have checked ownership.
// Starts its own transaction only if the caller has not started one.
function change_application_status(PDO $pdo, array $application, string $new_status, int $user_id, string $remarks, string $actor): array
{
    $errors = [];
    $current = (string) $application["status"];
    $remarks = trim($remarks);

    if (!in_array($new_status, application_status_list(), true)) {
        $errors["status"] = "Choose a valid status.";
    } elseif ($actor === "job_seeker") {
        if ($new_status !== "withdrawn" || !can_jobseeker_withdraw($current)) {
            $errors["status"] = "That application can no longer be withdrawn.";
        }
    } elseif ($current === "withdrawn") {
        $errors["status"] = "This applicant already withdrew.";
    } elseif (!can_recruiter_change_status($current, $new_status)) {
        $errors["status"] = "An application cannot move from "
            . application_status_label($current) . " to " . application_status_label($new_status) . ".";
    }

    if (strlen($remarks) > 1000) {
        $errors["remarks"] = "The note must be 1000 characters or fewer.";
    }

    if (!empty($errors)) {
        return $errors;
    }

    $startedHere = !$pdo->inTransaction();

    if ($startedHere) {
        $pdo->beginTransaction();
    }

    if (!set_application_status($pdo, (int) $application["application_id"], $current, $new_status)) {
        if ($startedHere) {
            $pdo->rollBack();
        }

        return ["status" => "The status was already changed. Reload the page and try again."];
    }

    insert_status_history(
        $pdo,
        (int) $application["application_id"],
        $current,
        $new_status,
        $user_id,
        $remarks === "" ? null : $remarks
    );

    // A closed application should not keep upcoming interviews
    if ($new_status === "rejected" || $new_status === "withdrawn") {
        cancel_scheduled_interviews($pdo, (int) $application["application_id"]);
    }

    if ($startedHere) {
        $pdo->commit();
    }

    return [];
}

// ---------- date helpers ----------

function format_datetime_label(?string $value): string
{
    $time = strtotime((string) $value);

    return $time === false ? "" : date("M j, Y g:i A", $time);
}

function format_interview_when(array $interview): string
{
    $date = (string) ($interview["interview_date"] ?? "");
    $start = strtotime($date . " " . (string) ($interview["start_time"] ?? ""));
    $end = strtotime($date . " " . (string) ($interview["end_time"] ?? ""));
    $day = strtotime($date);

    if ($start === false || $end === false || $day === false) {
        return "";
    }

    return date("D, M j, Y", $day) . " · " . date("g:i A", $start) . " - " . date("g:i A", $end);
}

// ---------- interviews ----------

function is_valid_meeting_link(string $link): bool
{
    if (strlen($link) > 500) {
        return false;
    }

    $parts = parse_url($link);

    if ($parts === false) {
        return false;
    }

    return ($parts["scheme"] ?? "") === "https"
        && strtolower((string) ($parts["host"] ?? "")) === "meet.google.com"
        && !isset($parts["user"])
        && preg_match('~^/[A-Za-z0-9_-]+(/[A-Za-z0-9_-]+)*$~', (string) ($parts["path"] ?? "")) === 1;
}

function normalize_time_input(string $time): string|false
{
    if (preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $time) !== 1) {
        return false;
    }

    return substr($time, 0, 5);
}

function validate_interview_input(array $input): array
{
    $errors = [];

    $title = trim((string) ($input["interview_title"] ?? ""));
    $date = trim((string) ($input["interview_date"] ?? ""));
    $startInput = trim((string) ($input["start_time"] ?? ""));
    $endInput = trim((string) ($input["end_time"] ?? ""));
    $type = trim((string) ($input["interview_type"] ?? ""));
    $location = trim((string) ($input["location"] ?? ""));
    $link = trim((string) ($input["meeting_link"] ?? ""));
    $instructions = trim((string) ($input["instructions"] ?? ""));

    if ($title === "") {
        $errors["interview_title"] = "Interview title is required.";
    } elseif (strlen($title) > 150) {
        $errors["interview_title"] = "Interview title must be 150 characters or fewer.";
    }

    $parsedDate = DateTimeImmutable::createFromFormat("Y-m-d", $date);

    if ($parsedDate === false || $parsedDate->format("Y-m-d") !== $date) {
        $errors["interview_date"] = "Choose a valid interview date.";
    }

    $start = normalize_time_input($startInput);
    $end = normalize_time_input($endInput);

    if ($start === false) {
        $errors["start_time"] = "Choose a valid start time.";
    }

    if ($end === false) {
        $errors["end_time"] = "Choose a valid end time.";
    }

    if ($start !== false && $end !== false && $start >= $end) {
        $errors["end_time"] = "End time must be after the start time.";
    }

    if (!isset($errors["interview_date"]) && $start !== false) {
        $timezone = new DateTimeZone(INTERVIEW_TIMEZONE);
        $startsAt = new DateTimeImmutable($date . " " . $start, $timezone);

        if ($startsAt < new DateTimeImmutable("now", $timezone)) {
            $errors["interview_date"] = "The interview cannot be set in the past.";
        }
    }

    if (!in_array($type, ["online", "face_to_face"], true)) {
        $errors["interview_type"] = "Choose Online or Face-to-Face.";
    }

    if (strlen($location) > 255) {
        $errors["location"] = "Location must be 255 characters or fewer.";
    }

    if ($type === "online") {
        if ($link === "") {
            $errors["meeting_link"] = "A Google Meet link is required for online interviews.";
        } elseif (!is_valid_meeting_link($link)) {
            $errors["meeting_link"] = "Enter a valid Google Meet link, like https://meet.google.com/abc-defg-hij.";
        }
    }

    if ($type === "face_to_face" && $location === "") {
        $errors["location"] = "Location is required for face-to-face interviews.";
    }

    if (strlen($instructions) > 2000) {
        $errors["instructions"] = "Instructions must be 2000 characters or fewer.";
    }

    return [
        "errors" => $errors,
        "form" => [
            "interview_title" => $title,
            "interview_date" => $date,
            "start_time" => $startInput,
            "end_time" => $endInput,
            "interview_type" => $type,
            "location" => $location,
            "meeting_link" => $link,
            "instructions" => $instructions,
        ],
        "interview" => [
            "interview_title" => $title,
            "interview_date" => $date,
            "start_time" => $start === false ? "" : $start,
            "end_time" => $end === false ? "" : $end,
            "interview_type" => $type,
            "location" => $location === "" ? null : $location,
            "meeting_link" => $type === "online" ? $link : null,
            "instructions" => $instructions === "" ? null : $instructions,
        ],
    ];
}

// Creates a new interview round. Moves Shortlisted / Assessment applicants to Interview.
function schedule_interview(PDO $pdo, array $application, array $interview, int $user_id): array
{
    $status = (string) $application["status"];

    if (!can_schedule_interview_for_status($status)) {
        return ["status" => "Shortlist the applicant first. Interviews can only be scheduled from Shortlisted onward."];
    }

    $startedHere = !$pdo->inTransaction();

    if ($startedHere) {
        $pdo->beginTransaction();
    }

    $applicationId = (int) $application["application_id"];
    $round = get_next_round_number($pdo, $applicationId);
    insert_interview($pdo, $applicationId, $round, $interview);

    if ($status === "shortlisted" || $status === "assessment") {
        $errors = change_application_status(
            $pdo,
            $application,
            "interview",
            $user_id,
            "Interview scheduled: " . $interview["interview_title"],
            "recruiter"
        );

        if (!empty($errors)) {
            if ($startedHere) {
                $pdo->rollBack();
            }

            return $errors;
        }
    }

    if ($startedHere) {
        $pdo->commit();
    }

    return [];
}

// $action is "reschedule", "cancel" or "complete". Returns [] on success.
function manage_interview(PDO $pdo, array $application, int $interview_id, string $action, array $input): array
{
    $applicationId = (int) $application["application_id"];
    $interview = $interview_id > 0 ? get_interview($pdo, $interview_id, $applicationId) : false;

    if ($interview === false || !in_array($action, ["reschedule", "cancel", "complete"], true)) {
        return ["interview" => "That interview could not be found."];
    }

    if (!in_array($interview["status"], ["scheduled", "rescheduled"], true)) {
        return ["interview" => "Only scheduled interviews can be changed."];
    }

    if ($action === "reschedule") {
        if (!can_schedule_interview_for_status((string) $application["status"])) {
            return ["status" => "This application is closed, so its interview cannot be rescheduled."];
        }

        $validated = validate_interview_input($input);

        if (!empty($validated["errors"])) {
            return $validated["errors"];
        }

        update_interview($pdo, $interview_id, $applicationId, $validated["interview"]);

        return [];
    }

    set_interview_status($pdo, $interview_id, $applicationId, $action === "cancel" ? "cancelled" : "completed");

    return [];
}

// Splits into "upcoming" (still open and not finished yet) and "previous".
function split_interviews_by_time(array $interviews): array
{
    $timezone = new DateTimeZone(INTERVIEW_TIMEZONE);
    $now = new DateTimeImmutable("now", $timezone);
    $upcoming = [];
    $previous = [];

    foreach ($interviews as $interview) {
        $endsAt = new DateTimeImmutable(
            $interview["interview_date"] . " " . $interview["end_time"],
            $timezone
        );
        $isOpen = in_array($interview["status"], ["scheduled", "rescheduled"], true);

        if ($isOpen && $endsAt >= $now) {
            $upcoming[] = $interview;
        } else {
            $previous[] = $interview;
        }
    }

    return [
        "upcoming" => $upcoming,
        "previous" => array_reverse($previous),
    ];
}

// ---------- messaging ----------

function validate_message_body(string $body): array
{
    $body = trim($body);

    if ($body === "") {
        return ["body" => "", "error" => "Type a message first."];
    }

    if (mb_strlen($body) > MESSAGE_MAX_LENGTH) {
        return ["body" => "", "error" => "A message must be " . MESSAGE_MAX_LENGTH . " characters or fewer."];
    }

    return ["body" => $body, "error" => ""];
}

function messaging_closed_notice(string $status): string
{
    return "Messaging is not available while this application is "
        . application_status_label($status)
        . ". You can still read the earlier messages.";
}

// Validates and saves one message. Returns [] on success, or an array of error messages.
// $expected_role is "recruiter" or "job_seeker": the module that received the form.
function send_message_for_participant(PDO $pdo, int $application_id, int $user_id, string $expected_role, string $body): array
{
    // Ownership: only the recruiter or job seeker of this application may continue
    $application = $application_id > 0
        ? get_application_for_participant($pdo, $application_id, $user_id)
        : false;

    if ($application === false) {
        return ["conversation" => "Conversation not found."];
    }

    $role = (int) $application["recruiter_user_id"] === $user_id ? "recruiter" : "job_seeker";

    if ($role !== $expected_role) {
        return ["conversation" => "Conversation not found."];
    }

    // The status is checked on every send, not only when the page was opened
    $status = (string) $application["status"];

    if (!can_message_for_status($status)) {
        return ["conversation" => messaging_closed_notice($status)];
    }

    $checked = validate_message_body($body);

    if ($checked["error"] !== "") {
        return ["message" => $checked["error"]];
    }

    $conversationId = get_or_create_conversation_id($pdo, $application_id);
    insert_message($pdo, $conversationId, $user_id, $checked["body"]);

    return [];
}

function build_message_page_data(PDO $pdo, int $user_id, int $selected_application_id): array
{
    $conversations = get_conversation_list($pdo, $user_id, messaging_allowed_statuses());
    $selected = null;

    foreach ($conversations as $conversation) {
        if ((int) $conversation["application_id"] === $selected_application_id) {
            $selected = $conversation;
            break;
        }
    }

    if ($selected === null && $selected_application_id === 0 && $conversations !== []) {
        $selected = $conversations[0];
    }

    $messages = [];
    $canSend = false;
    $notice = "";

    if ($selected !== null) {
        $applicationId = (int) $selected["application_id"];
        $status = (string) $selected["status"];

        $canSend = can_message_for_status($status);
        $notice = $canSend ? "" : messaging_closed_notice($status);

        foreach (get_conversation_messages($pdo, $applicationId) as $row) {
            $messages[] = [
                "message_id" => (int) $row["message_id"],
                "mine" => (int) $row["sender_user_id"] === $user_id,
                "body" => (string) $row["message_body"],
                "time" => format_datetime_label((string) $row["created_at"]),
            ];
        }

        // Opening a conversation marks the other person's messages as read
        mark_messages_read($pdo, $applicationId, $user_id);

        // The list above was loaded before that, so clear its unread badge here
        $selected["unread_count"] = 0;

        foreach ($conversations as $index => $conversation) {
            if ((int) $conversation["application_id"] === $applicationId) {
                $conversations[$index]["unread_count"] = 0;
            }
        }
    }

    return [
        "conversations" => $conversations,
        "selected" => $selected,
        "messages" => $messages,
        "can_send" => $canSend,
        "notice" => $notice,
    ];
}

// ---------- application details page (both roles) ----------

function build_application_detail(PDO $pdo, int $application_id, int $user_id): array|false
{
    $application = $application_id > 0
        ? get_application_for_participant($pdo, $application_id, $user_id)
        : false;

    if ($application === false) {
        return false;
    }

    $status = (string) $application["status"];
    $history = get_status_history($pdo, $application_id);
    $latestNote = null;

    // history is newest first, so the first entry with a note is the latest note
    foreach ($history as $entry) {
        if (trim((string) ($entry["remarks"] ?? "")) !== "") {
            $latestNote = $entry;
            break;
        }
    }

    return [
        "application" => $application,
        "history" => $history,
        "latest_note" => $latestNote,
        "interviews" => split_interviews_by_time(get_application_interviews($pdo, $application_id)),
        "next_stage" => next_stage_label($status),
        "allowed_next" => allowed_next_statuses($status),
        "can_message" => can_message_for_status($status),
        "has_messages" => find_conversation_id($pdo, $application_id) !== false,
    ];
}
