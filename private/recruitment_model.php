<?php

declare(strict_types=1);

// Shared database functions for the recruitment workflow:
// application lookup, status history, interview schedules and messaging.
// recruiters/ and jobSeekers/ both load this file (same idea as private/filestream.php).
// Only SQL lives here. Rules and validation are in private/recruitment_contr.php.

function bind_nullable_text(PDOStatement $stmt, string $name, ?string $value): void
{
    if ($value === null) {
        $stmt->bindValue($name, null, PDO::PARAM_NULL);
        return;
    }

    $stmt->bindValue($name, $value);
}

// ---------- application + ownership ----------

// Returns the application only if this user is its recruiter or its job seeker.
function get_application_for_participant(PDO $pdo, int $application_id, int $user_id): array|false
{
    $query = "
        SELECT
            a.application_id,
            a.job_id,
            a.jobseekers_id,
            a.status,
            a.applied_at,
            a.updated_at,
            jp.job_title,
            r.companyName,
            r.user_id AS recruiter_user_id,
            js.user_id AS jobseeker_user_id,
            ju.fullname AS jobseeker_name
        FROM applications a
        INNER JOIN job_posts jp
            ON a.job_id = jp.job_id
        INNER JOIN recruiters r
            ON jp.recruiter_id = r.recruiter_id
        INNER JOIN jobseekers js
            ON a.jobseekers_id = js.jobseekers_id
        INNER JOIN users ju
            ON js.user_id = ju.user_id
        WHERE a.application_id = :application_id
        AND (
            r.user_id = :recruiter_user_id
            OR js.user_id = :jobseeker_user_id
        )
    ";

    $stmt = $pdo->prepare($query);
    $stmt->bindValue(":application_id", $application_id, PDO::PARAM_INT);
    $stmt->bindValue(":recruiter_user_id", $user_id, PDO::PARAM_INT);
    $stmt->bindValue(":jobseeker_user_id", $user_id, PDO::PARAM_INT);
    $stmt->execute();

    $application = $stmt->fetch(PDO::FETCH_ASSOC);

    return $application === false ? false : $application;
}

// ---------- status + history ----------

// Only changes the row if it still has the status we expect (stops double clicks / stale pages).
function set_application_status(PDO $pdo, int $application_id, string $from_status, string $to_status): bool
{
    $query = "
        UPDATE applications
        SET status = :new_status
        WHERE application_id = :application_id
        AND status = :old_status
    ";

    $stmt = $pdo->prepare($query);
    $stmt->bindValue(":new_status", $to_status);
    $stmt->bindValue(":application_id", $application_id, PDO::PARAM_INT);
    $stmt->bindValue(":old_status", $from_status);
    $stmt->execute();

    return $stmt->rowCount() > 0;
}

function insert_status_history(PDO $pdo, int $application_id, ?string $previous_status, string $new_status, int $user_id, ?string $remarks): void
{
    $query = "
        INSERT INTO application_status_history (
            application_id,
            previous_status,
            new_status,
            changed_by_user_id,
            remarks
        )
        VALUES (
            :application_id,
            :previous_status,
            :new_status,
            :changed_by_user_id,
            :remarks
        )
    ";

    $stmt = $pdo->prepare($query);
    $stmt->bindValue(":application_id", $application_id, PDO::PARAM_INT);
    bind_nullable_text($stmt, ":previous_status", $previous_status);
    $stmt->bindValue(":new_status", $new_status);
    $stmt->bindValue(":changed_by_user_id", $user_id, PDO::PARAM_INT);
    bind_nullable_text($stmt, ":remarks", $remarks);
    $stmt->execute();
}

function get_status_history(PDO $pdo, int $application_id): array
{
    $query = "
        SELECT
            h.history_id,
            h.previous_status,
            h.new_status,
            h.remarks,
            h.created_at,
            u.fullname AS changed_by_name,
            u.role AS changed_by_role
        FROM application_status_history h
        LEFT JOIN users u
            ON h.changed_by_user_id = u.user_id
        WHERE h.application_id = :application_id
        ORDER BY h.created_at DESC, h.history_id DESC
    ";

    $stmt = $pdo->prepare($query);
    $stmt->bindValue(":application_id", $application_id, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// ---------- interviews ----------

function get_next_round_number(PDO $pdo, int $application_id): int
{
    $query = "
        SELECT COALESCE(MAX(round_number), 0) + 1
        FROM interview_schedules
        WHERE application_id = :application_id
    ";

    $stmt = $pdo->prepare($query);
    $stmt->bindValue(":application_id", $application_id, PDO::PARAM_INT);
    $stmt->execute();

    return (int) $stmt->fetchColumn();
}

function insert_interview(PDO $pdo, int $application_id, int $round_number, array $interview): int
{
    $query = "
        INSERT INTO interview_schedules (
            application_id,
            round_number,
            interview_title,
            interview_date,
            start_time,
            end_time,
            interview_type,
            location,
            meeting_link,
            instructions
        )
        VALUES (
            :application_id,
            :round_number,
            :interview_title,
            :interview_date,
            :start_time,
            :end_time,
            :interview_type,
            :location,
            :meeting_link,
            :instructions
        )
    ";

    $stmt = $pdo->prepare($query);
    $stmt->bindValue(":application_id", $application_id, PDO::PARAM_INT);
    $stmt->bindValue(":round_number", $round_number, PDO::PARAM_INT);
    $stmt->bindValue(":interview_title", $interview["interview_title"]);
    $stmt->bindValue(":interview_date", $interview["interview_date"]);
    $stmt->bindValue(":start_time", $interview["start_time"]);
    $stmt->bindValue(":end_time", $interview["end_time"]);
    $stmt->bindValue(":interview_type", $interview["interview_type"]);
    bind_nullable_text($stmt, ":location", $interview["location"]);
    bind_nullable_text($stmt, ":meeting_link", $interview["meeting_link"]);
    bind_nullable_text($stmt, ":instructions", $interview["instructions"]);
    $stmt->execute();

    return (int) $pdo->lastInsertId();
}

// Reschedule: replaces the details and marks the interview as 'rescheduled'.
function update_interview(PDO $pdo, int $interview_id, int $application_id, array $interview): bool
{
    $query = "
        UPDATE interview_schedules
        SET
            interview_title = :interview_title,
            interview_date = :interview_date,
            start_time = :start_time,
            end_time = :end_time,
            interview_type = :interview_type,
            location = :location,
            meeting_link = :meeting_link,
            instructions = :instructions,
            status = 'rescheduled'
        WHERE interview_id = :interview_id
        AND application_id = :application_id
        AND status IN ('scheduled', 'rescheduled')
    ";

    $stmt = $pdo->prepare($query);
    $stmt->bindValue(":interview_title", $interview["interview_title"]);
    $stmt->bindValue(":interview_date", $interview["interview_date"]);
    $stmt->bindValue(":start_time", $interview["start_time"]);
    $stmt->bindValue(":end_time", $interview["end_time"]);
    $stmt->bindValue(":interview_type", $interview["interview_type"]);
    bind_nullable_text($stmt, ":location", $interview["location"]);
    bind_nullable_text($stmt, ":meeting_link", $interview["meeting_link"]);
    bind_nullable_text($stmt, ":instructions", $interview["instructions"]);
    $stmt->bindValue(":interview_id", $interview_id, PDO::PARAM_INT);
    $stmt->bindValue(":application_id", $application_id, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->rowCount() > 0;
}

function set_interview_status(PDO $pdo, int $interview_id, int $application_id, string $status): bool
{
    $query = "
        UPDATE interview_schedules
        SET status = :status
        WHERE interview_id = :interview_id
        AND application_id = :application_id
        AND status IN ('scheduled', 'rescheduled')
    ";

    $stmt = $pdo->prepare($query);
    $stmt->bindValue(":status", $status);
    $stmt->bindValue(":interview_id", $interview_id, PDO::PARAM_INT);
    $stmt->bindValue(":application_id", $application_id, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->rowCount() > 0;
}

function cancel_scheduled_interviews(PDO $pdo, int $application_id): void
{
    $query = "
        UPDATE interview_schedules
        SET status = 'cancelled'
        WHERE application_id = :application_id
        AND status IN ('scheduled', 'rescheduled')
    ";

    $stmt = $pdo->prepare($query);
    $stmt->bindValue(":application_id", $application_id, PDO::PARAM_INT);
    $stmt->execute();
}

function get_interview(PDO $pdo, int $interview_id, int $application_id): array|false
{
    $query = "
        SELECT *
        FROM interview_schedules
        WHERE interview_id = :interview_id
        AND application_id = :application_id
    ";

    $stmt = $pdo->prepare($query);
    $stmt->bindValue(":interview_id", $interview_id, PDO::PARAM_INT);
    $stmt->bindValue(":application_id", $application_id, PDO::PARAM_INT);
    $stmt->execute();

    $interview = $stmt->fetch(PDO::FETCH_ASSOC);

    return $interview === false ? false : $interview;
}

function get_application_interviews(PDO $pdo, int $application_id): array
{
    $query = "
        SELECT *
        FROM interview_schedules
        WHERE application_id = :application_id
        ORDER BY round_number ASC
    ";

    $stmt = $pdo->prepare($query);
    $stmt->bindValue(":application_id", $application_id, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// All interviews of the applications this user takes part in (as recruiter or as job seeker).
function get_user_interviews(PDO $pdo, int $user_id): array
{
    $query = "
        SELECT
            i.interview_id,
            i.application_id,
            i.round_number,
            i.interview_title,
            i.interview_date,
            i.start_time,
            i.end_time,
            i.interview_type,
            i.location,
            i.meeting_link,
            i.instructions,
            i.status,
            jp.job_title,
            r.companyName,
            ju.fullname AS jobseeker_name
        FROM interview_schedules i
        INNER JOIN applications a
            ON i.application_id = a.application_id
        INNER JOIN job_posts jp
            ON a.job_id = jp.job_id
        INNER JOIN recruiters r
            ON jp.recruiter_id = r.recruiter_id
        INNER JOIN jobseekers js
            ON a.jobseekers_id = js.jobseekers_id
        INNER JOIN users ju
            ON js.user_id = ju.user_id
        WHERE (
            r.user_id = :recruiter_user_id
            OR js.user_id = :jobseeker_user_id
        )
        ORDER BY i.interview_date ASC, i.start_time ASC
    ";

    $stmt = $pdo->prepare($query);
    $stmt->bindValue(":recruiter_user_id", $user_id, PDO::PARAM_INT);
    $stmt->bindValue(":jobseeker_user_id", $user_id, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function count_upcoming_interviews(PDO $pdo, int $user_id): int
{
    $query = "
        SELECT COUNT(i.interview_id)
        FROM interview_schedules i
        INNER JOIN applications a
            ON i.application_id = a.application_id
        INNER JOIN job_posts jp
            ON a.job_id = jp.job_id
        INNER JOIN recruiters r
            ON jp.recruiter_id = r.recruiter_id
        INNER JOIN jobseekers js
            ON a.jobseekers_id = js.jobseekers_id
        WHERE (
            r.user_id = :recruiter_user_id
            OR js.user_id = :jobseeker_user_id
        )
        AND i.status IN ('scheduled', 'rescheduled')
        AND TIMESTAMP(i.interview_date, i.end_time) >= NOW()
    ";

    $stmt = $pdo->prepare($query);
    $stmt->bindValue(":recruiter_user_id", $user_id, PDO::PARAM_INT);
    $stmt->bindValue(":jobseeker_user_id", $user_id, PDO::PARAM_INT);
    $stmt->execute();

    return (int) $stmt->fetchColumn();
}

// ---------- messaging ----------

function find_conversation_id(PDO $pdo, int $application_id): int|false
{
    $query = "
        SELECT conversation_id
        FROM conversations
        WHERE application_id = :application_id
    ";

    $stmt = $pdo->prepare($query);
    $stmt->bindValue(":application_id", $application_id, PDO::PARAM_INT);
    $stmt->execute();

    $conversationId = $stmt->fetchColumn();

    return $conversationId === false ? false : (int) $conversationId;
}

function get_or_create_conversation_id(PDO $pdo, int $application_id): int
{
    $existing = find_conversation_id($pdo, $application_id);

    if ($existing !== false) {
        return $existing;
    }

    // INSERT IGNORE: if both people open the chat at the same moment, the unique key keeps only one row
    $stmt = $pdo->prepare("INSERT IGNORE INTO conversations (application_id) VALUES (:application_id)");
    $stmt->bindValue(":application_id", $application_id, PDO::PARAM_INT);
    $stmt->execute();

    return (int) find_conversation_id($pdo, $application_id);
}

function insert_message(PDO $pdo, int $conversation_id, int $sender_user_id, string $body): int
{
    $query = "
        INSERT INTO messages (
            conversation_id,
            sender_user_id,
            message_body
        )
        VALUES (
            :conversation_id,
            :sender_user_id,
            :message_body
        )
    ";

    $stmt = $pdo->prepare($query);
    $stmt->bindValue(":conversation_id", $conversation_id, PDO::PARAM_INT);
    $stmt->bindValue(":sender_user_id", $sender_user_id, PDO::PARAM_INT);
    $stmt->bindValue(":message_body", $body);
    $stmt->execute();

    return (int) $pdo->lastInsertId();
}

// The latest 200 messages of this application's conversation, oldest first.
function get_conversation_messages(PDO $pdo, int $application_id): array
{
    $query = "
        SELECT
            latest.message_id,
            latest.sender_user_id,
            latest.message_body,
            latest.created_at
        FROM (
            SELECT
                m.message_id,
                m.sender_user_id,
                m.message_body,
                m.created_at
            FROM messages m
            INNER JOIN conversations c
                ON m.conversation_id = c.conversation_id
            WHERE c.application_id = :application_id
            ORDER BY m.message_id DESC
            LIMIT 200
        ) latest
        ORDER BY latest.message_id ASC
    ";

    $stmt = $pdo->prepare($query);
    $stmt->bindValue(":application_id", $application_id, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Marks the OTHER person's messages in this application as read.
function mark_messages_read(PDO $pdo, int $application_id, int $user_id): void
{
    $query = "
        UPDATE messages m
        INNER JOIN conversations c
            ON m.conversation_id = c.conversation_id
        SET m.read_at = NOW()
        WHERE c.application_id = :application_id
        AND m.sender_user_id <> :user_id
        AND m.read_at IS NULL
    ";

    $stmt = $pdo->prepare($query);
    $stmt->bindValue(":application_id", $application_id, PDO::PARAM_INT);
    $stmt->bindValue(":user_id", $user_id, PDO::PARAM_INT);
    $stmt->execute();
}

function count_unread_messages(PDO $pdo, int $user_id): int
{
    $query = "
        SELECT COUNT(m.message_id)
        FROM messages m
        INNER JOIN conversations c
            ON m.conversation_id = c.conversation_id
        INNER JOIN applications a
            ON c.application_id = a.application_id
        INNER JOIN job_posts jp
            ON a.job_id = jp.job_id
        INNER JOIN recruiters r
            ON jp.recruiter_id = r.recruiter_id
        INNER JOIN jobseekers js
            ON a.jobseekers_id = js.jobseekers_id
        WHERE (
            r.user_id = :recruiter_user_id
            OR js.user_id = :jobseeker_user_id
        )
        AND m.sender_user_id <> :sender_user_id
        AND m.read_at IS NULL
    ";

    $stmt = $pdo->prepare($query);
    $stmt->bindValue(":recruiter_user_id", $user_id, PDO::PARAM_INT);
    $stmt->bindValue(":jobseeker_user_id", $user_id, PDO::PARAM_INT);
    $stmt->bindValue(":sender_user_id", $user_id, PDO::PARAM_INT);
    $stmt->execute();

    return (int) $stmt->fetchColumn();
}

// Conversations for the sidebar: applications whose status allows messaging,
// plus any application that already has a conversation (so old history stays reachable).
function get_conversation_list(PDO $pdo, int $user_id, array $allowed_statuses): array
{
    $placeholders = [];

    foreach (array_values($allowed_statuses) as $index => $status) {
        $placeholders[] = ":allowed_status_" . $index;
    }

    $query = "
        SELECT
            a.application_id,
            a.status,
            jp.job_title,
            CASE
                WHEN r.user_id = :name_user_id THEN ju.fullname
                ELSE r.companyName
            END AS counterpart_name,
            (
                SELECT COUNT(*)
                FROM messages m
                WHERE m.conversation_id = c.conversation_id
                AND m.sender_user_id <> :unread_user_id
                AND m.read_at IS NULL
            ) AS unread_count,
            (
                SELECT MAX(m2.created_at)
                FROM messages m2
                WHERE m2.conversation_id = c.conversation_id
            ) AS last_message_at
        FROM applications a
        INNER JOIN job_posts jp
            ON a.job_id = jp.job_id
        INNER JOIN recruiters r
            ON jp.recruiter_id = r.recruiter_id
        INNER JOIN jobseekers js
            ON a.jobseekers_id = js.jobseekers_id
        INNER JOIN users ju
            ON js.user_id = ju.user_id
        LEFT JOIN conversations c
            ON c.application_id = a.application_id
        WHERE (
            r.user_id = :recruiter_user_id
            OR js.user_id = :jobseeker_user_id
        )
        AND (
            a.status IN (" . implode(", ", $placeholders) . ")
            OR c.conversation_id IS NOT NULL
        )
        ORDER BY last_message_at DESC, a.updated_at DESC
    ";

    $stmt = $pdo->prepare($query);
    $stmt->bindValue(":name_user_id", $user_id, PDO::PARAM_INT);
    $stmt->bindValue(":unread_user_id", $user_id, PDO::PARAM_INT);
    $stmt->bindValue(":recruiter_user_id", $user_id, PDO::PARAM_INT);
    $stmt->bindValue(":jobseeker_user_id", $user_id, PDO::PARAM_INT);

    foreach (array_values($allowed_statuses) as $index => $status) {
        $stmt->bindValue(":allowed_status_" . $index, $status);
    }

    $stmt->execute();

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
