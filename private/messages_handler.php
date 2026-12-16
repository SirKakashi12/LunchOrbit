<?php

declare(strict_types=1);

// Request handler for sending a message (a normal POST form, no JavaScript).
// recruiters/recruiters.php and jobSeekers/jobSeekers.php call handle_send_message_request()
// with their own role. Post/Redirect/Get: it always redirects back to the Messages page.
// Reading messages is done by build_message_page_data() in private/recruitment_contr.php.

function handle_send_message_request(string $expected_role): void
{
    if (!isset($_SESSION["user_id"])) {
        header("Location: ../signIn/view.php");
        exit();
    }

    $user_id = (int) $_SESSION["user_id"];
    $applicationId = (int) ($_POST["application_id"] ?? 0);
    $body = (string) ($_POST["body"] ?? "");
    $errors = [];

    try {
        require_once __DIR__ . "/database.php";
        require_once __DIR__ . "/recruitment_model.php";
        require_once __DIR__ . "/recruitment_contr.php";

        // Ownership, role, status and message checks all happen inside this function
        $errors = send_message_for_participant($pdo, $applicationId, $user_id, $expected_role, $body);
    } catch (Exception $e) {
        // Do not show database details to the browser
        $errors = ["message" => "Something went wrong. Please try again."];
    }

    if (!empty($errors)) {
        $_SESSION["errors_messages"] = $errors;

        // Keep what the user typed so a failed send does not lose it
        if (trim($body) !== "") {
            $_SESSION["messageDraft"] = $body;
        }
    }

    $location = "view.php?page=messages";

    if ($applicationId > 0) {
        $location .= "&application_id=" . $applicationId;
    }

    header("Location: " . $location);
    exit();
}