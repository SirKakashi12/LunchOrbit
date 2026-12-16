<?php

declare(strict_types=1);

// AJAX request handler for messaging. recruiters/messages_ajax.php and
// jobSeekers/messages_ajax.php call handle_messages_request() with their own role.
// Always answers with JSON.

function send_json_response(array $data, int $status = 200): void
{
    http_response_code($status);
    header("Content-Type: application/json; charset=utf-8");
    header("Cache-Control: no-store");
    echo json_encode($data);
    exit();
}

function handle_messages_request(string $expected_role): void
{
    if (!isset($_SESSION["user_id"])) {
        send_json_response(["ok" => false, "error" => "Please sign in again."], 401);
    }

    $user_id = (int) $_SESSION["user_id"];

    // Release the session lock so polling does not block the other pages
    session_write_close();

    try {
        require_once __DIR__ . "/database.php";
        require_once __DIR__ . "/recruitment_model.php";
        require_once __DIR__ . "/recruitment_contr.php";

        $isPost = $_SERVER["REQUEST_METHOD"] === "POST";
        $source = $isPost ? $_POST : $_GET;
        $action = (string) ($source["action"] ?? "");
        $applicationId = (int) ($source["application_id"] ?? 0);

        // Ownership: only the recruiter or job seeker of this application may continue
        $application = $applicationId > 0
            ? get_application_for_participant($pdo, $applicationId, $user_id)
            : false;

        if ($application === false) {
            send_json_response(["ok" => false, "error" => "Conversation not found."], 404);
        }

        $role = (int) $application["recruiter_user_id"] === $user_id ? "recruiter" : "job_seeker";

        if ($role !== $expected_role) {
            send_json_response(["ok" => false, "error" => "Conversation not found."], 404);
        }

        // The status is checked on every request, not only when the page was opened
        $status = (string) $application["status"];
        $canSend = can_message_for_status($status);
        $notice = $canSend
            ? ""
            : "Messaging is not available while this application is " . application_status_label($status) . ". You can still read the earlier messages.";

        if ($action === "send") {
            if (!$isPost) {
                send_json_response(["ok" => false, "error" => "Invalid request."], 405);
            }

            if (!$canSend) {
                send_json_response(["ok" => false, "error" => $notice], 403);
            }

            $checked = validate_message_body((string) ($_POST["body"] ?? ""));

            if ($checked["error"] !== "") {
                send_json_response(["ok" => false, "error" => $checked["error"]], 422);
            }

            $conversationId = get_or_create_conversation_id($pdo, $applicationId);
            insert_message($pdo, $conversationId, $user_id, $checked["body"]);

            send_json_response(["ok" => true]);
        }

        if ($action === "fetch") {
            $afterId = max(0, (int) ($_GET["after_id"] ?? 0));
            $rows = get_conversation_messages($pdo, $applicationId, $afterId);
            $messages = [];

            foreach ($rows as $row) {
                $messages[] = [
                    "message_id" => (int) $row["message_id"],
                    "mine" => (int) $row["sender_user_id"] === $user_id,
                    "body" => (string) $row["message_body"],
                    "time" => format_datetime_label((string) $row["created_at"]),
                ];
            }

            mark_messages_read($pdo, $applicationId, $user_id);

            send_json_response([
                "ok" => true,
                "messages" => $messages,
                "can_send" => $canSend,
                "notice" => $notice,
            ]);
        }

        send_json_response(["ok" => false, "error" => "Invalid request."], 400);
    } catch (Exception $e) {
        // Do not show database details to the browser
        send_json_response(["ok" => false, "error" => "Something went wrong. Please try again."], 500);
    }
}
