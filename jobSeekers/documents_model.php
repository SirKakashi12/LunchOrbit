<?php

declare(strict_types=1);

// Database operations for profile pictures, resumes and certificates.
// Everything is stored in the jobseeker_documents table.

function get_jobseeker_documents(PDO $pdo, int $jobseekers_id): array
{
    // stored_name is NOT selected here: the views never need it.
    $query = "
        SELECT
            document_id,
            document_type,
            document_title,
            original_name,
            mime_type,
            file_size,
            uploaded_at
        FROM jobseeker_documents
        WHERE jobseekers_id = :jobseekers_id
        ORDER BY
            FIELD(document_type, 'profile_picture', 'resume', 'certificate'),
            uploaded_at DESC,
            document_id DESC
    ";

    $stmt = $pdo->prepare($query);
    $stmt->bindValue(":jobseekers_id", $jobseekers_id, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function get_jobseeker_documents_by_type(PDO $pdo, int $jobseekers_id, string $type): array
{
    $query = "
        SELECT
            document_id,
            document_type,
            stored_name
        FROM jobseeker_documents
        WHERE jobseekers_id = :jobseekers_id
        AND document_type = :document_type
    ";

    $stmt = $pdo->prepare($query);
    $stmt->bindValue(":jobseekers_id", $jobseekers_id, PDO::PARAM_INT);
    $stmt->bindValue(":document_type", $type);
    $stmt->execute();

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Returns the document only if it belongs to this job seeker
function get_jobseeker_document(PDO $pdo, int $jobseekers_id, int $document_id): array|false
{
    $query = "
        SELECT
            document_id,
            document_type,
            document_title,
            original_name,
            stored_name,
            mime_type,
            file_size
        FROM jobseeker_documents
        WHERE document_id = :document_id
        AND jobseekers_id = :jobseekers_id
    ";

    $stmt = $pdo->prepare($query);
    $stmt->bindValue(":document_id", $document_id, PDO::PARAM_INT);
    $stmt->bindValue(":jobseekers_id", $jobseekers_id, PDO::PARAM_INT);
    $stmt->execute();

    $document = $stmt->fetch(PDO::FETCH_ASSOC);

    return $document === false ? false : $document;
}

function count_jobseeker_documents(PDO $pdo, int $jobseekers_id, string $type): int
{
    $query = "
        SELECT COUNT(document_id)
        FROM jobseeker_documents
        WHERE jobseekers_id = :jobseekers_id
        AND document_type = :document_type
    ";

    $stmt = $pdo->prepare($query);
    $stmt->bindValue(":jobseekers_id", $jobseekers_id, PDO::PARAM_INT);
    $stmt->bindValue(":document_type", $type);
    $stmt->execute();

    return (int) $stmt->fetchColumn();
}

function insert_jobseeker_document(PDO $pdo, int $jobseekers_id, array $document): int
{
    $query = "
        INSERT INTO jobseeker_documents (
            jobseekers_id,
            document_type,
            document_title,
            original_name,
            stored_name,
            mime_type,
            file_size
        )
        VALUES (
            :jobseekers_id,
            :document_type,
            :document_title,
            :original_name,
            :stored_name,
            :mime_type,
            :file_size
        )
    ";

    $title = (string) ($document["document_title"] ?? "");

    $stmt = $pdo->prepare($query);
    $stmt->bindValue(":jobseekers_id", $jobseekers_id, PDO::PARAM_INT);
    $stmt->bindValue(":document_type", $document["document_type"]);

    if ($title === "") {
        $stmt->bindValue(":document_title", null, PDO::PARAM_NULL);
    } else {
        $stmt->bindValue(":document_title", $title);
    }

    $stmt->bindValue(":original_name", $document["original_name"]);
    $stmt->bindValue(":stored_name", $document["stored_name"]);
    $stmt->bindValue(":mime_type", $document["mime_type"]);
    $stmt->bindValue(":file_size", (int) $document["file_size"], PDO::PARAM_INT);
    $stmt->execute();

    return (int) $pdo->lastInsertId();
}

function delete_jobseeker_document(PDO $pdo, int $jobseekers_id, int $document_id): bool
{
    $query = "
        DELETE FROM jobseeker_documents
        WHERE document_id = :document_id
        AND jobseekers_id = :jobseekers_id
    ";

    $stmt = $pdo->prepare($query);
    $stmt->bindValue(":document_id", $document_id, PDO::PARAM_INT);
    $stmt->bindValue(":jobseekers_id", $jobseekers_id, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->rowCount() > 0;
}
