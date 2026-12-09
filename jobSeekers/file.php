<?php

// Sends one of the logged-in job seeker's OWN files to the browser.
// Usage: file.php?id=DOCUMENT_ID

require_once '../private/session.php';
require_once '../private/filestream.php';

if (!isset($_SESSION["user_id"])) {
    http_response_code(403);
    exit("Please sign in.");
}

$documentId = (int) ($_GET["id"] ?? 0);

try {
    require_once '../private/database.php';
    require_once 'model.php';
    require_once 'documents_model.php';

    $user_id = (int) $_SESSION["user_id"];
    $jobseekersId = get_jobseeker_id_by_user($pdo, $user_id);

    $document = ($jobseekersId !== false && $documentId > 0)
        ? get_jobseeker_document($pdo, $jobseekersId, $documentId)
        : false;

    if ($document === false) {
        http_response_code(404);
        exit("File not found.");
    }

    stream_stored_file($document);
} catch (Exception $e) {
    http_response_code(500);
    exit("Something went wrong.");
}
