<?php

require_once '../private/session.php';

function back_to_profile(): void
{
    header("Location: view.php?page=profile#documents");
    exit();
}

if (!isset($_SESSION["user_id"])) {
    header("Location: ../signIn/view.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    back_to_profile();
}

$action = (string) ($_POST["document_action"] ?? "");

// When a file is bigger than post_max_size, PHP throws away $_POST and $_FILES completely
if ($action === "" && empty($_FILES) && (int) ($_SERVER["CONTENT_LENGTH"] ?? 0) > 0) {
    $_SESSION["errors_jobseeker"] = [
        "file" => "That file is too large to upload.",
    ];

    back_to_profile();
}

$uploadTypes = [
    "upload_picture" => "profile_picture",
    "upload_resume" => "resume",
    "upload_certificate" => "certificate",
];

$uploadNotices = [
    "profile_picture" => "Profile picture updated.",
    "resume" => "Resume uploaded.",
    "certificate" => "Certificate uploaded.",
];

// upload picture / resume / certificate

if (isset($uploadTypes[$action])) {

    $type = $uploadTypes[$action];
    $title = trim((string) ($_POST["document_title"] ?? ""));
    $storedName = false;
    $config = null;

    try {
        require_once '../private/database.php';
        require_once 'model.php';
        require_once 'contr.php';
        require_once 'documents_model.php';
        require_once 'documents_contr.php';

        $config = require __DIR__ . '/../private/upload_config.php';

        $user_id = (int) $_SESSION["user_id"];
        $jobseekersId = require_jobseeker_profile($pdo, $user_id);

        if ($jobseekersId === false) {
            $_SESSION["errors_jobseeker"] = [
                "profile" => "Save your job seeker profile before uploading files.",
            ];

            back_to_profile();
        }

        $validated = validate_uploaded_file($_FILES["document"] ?? null, $type, $config);
        $errors = $validated["errors"];

        if ($type === "certificate") {
            if (strlen($title) > 150) {
                $errors["document_title"] = "Certificate title must be 150 characters or fewer.";
            }

            if (count_jobseeker_documents($pdo, $jobseekersId, "certificate") >= $config["max_certificates"]) {
                $errors["certificate_limit"] = "You can upload up to " . $config["max_certificates"] . " certificates. Remove one first.";
            }
        }

        if (!empty($errors)) {
            $_SESSION["errors_jobseeker"] = $errors;
            back_to_profile();
        }

        $storedName = save_uploaded_file($_FILES["document"]["tmp_name"], $type, $validated["ext"], $config);

        if ($storedName === false) {
            $_SESSION["errors_jobseeker"] = [
                "file" => "The file could not be saved. Please try again.",
            ];

            back_to_profile();
        }

        // Picture and resume: only one allowed, so the old one gets replaced
        $oldDocuments = $type === "certificate"
            ? []
            : get_jobseeker_documents_by_type($pdo, $jobseekersId, $type);

        $pdo->beginTransaction();

        foreach ($oldDocuments as $old) {
            delete_jobseeker_document($pdo, $jobseekersId, (int) $old["document_id"]);
        }

        insert_jobseeker_document($pdo, $jobseekersId, [
            "document_type" => $type,
            "document_title" => $type === "certificate" ? $title : "",
            "original_name" => $validated["original_name"],
            "stored_name" => $storedName,
            "mime_type" => $validated["mime"],
            "file_size" => $validated["size"],
        ]);

        $pdo->commit();

        // Only delete the old files after the database change succeeded
        foreach ($oldDocuments as $old) {
            delete_stored_file($type, (string) $old["stored_name"], $config);
        }

        $_SESSION["jobseeker_notice"] = $uploadNotices[$type];

        back_to_profile();
    } catch (Exception $e) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }

        // The database failed, so do not leave an orphan file on disk
        if ($storedName !== false && $config !== null) {
            delete_stored_file($type, $storedName, $config);
        }

        die("Query Failed: " . $e->getMessage());
    }
}

// delete a document

if ($action === "delete_document") {

    $documentId = (int) ($_POST["document_id"] ?? 0);

    try {
        require_once '../private/database.php';
        require_once 'model.php';
        require_once 'contr.php';
        require_once 'documents_model.php';
        require_once 'documents_contr.php';

        $config = require __DIR__ . '/../private/upload_config.php';

        $user_id = (int) $_SESSION["user_id"];
        $jobseekersId = require_jobseeker_profile($pdo, $user_id);

        if ($jobseekersId === false) {
            back_to_profile();
        }

        $document = $documentId > 0
            ? get_jobseeker_document($pdo, $jobseekersId, $documentId)
            : false;

        if ($document === false) {
            $_SESSION["errors_jobseeker"] = [
                "file" => "That file could not be found.",
            ];

            back_to_profile();
        }

        delete_jobseeker_document($pdo, $jobseekersId, $documentId);
        delete_stored_file((string) $document["document_type"], (string) $document["stored_name"], $config);

        $_SESSION["jobseeker_notice"] = "File removed.";

        back_to_profile();
    } catch (Exception $e) {
        die("Query Failed: " . $e->getMessage());
    }
}

back_to_profile();
