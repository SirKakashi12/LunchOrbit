<?php

declare(strict_types=1);

// Read-only access to a job seeker's documents, for recruiters.

function get_applicant_documents(PDO $pdo, int $jobseekers_id): array
{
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

// A recruiter may only open a document if its owner has an active
// (not withdrawn) application to one of THIS recruiter's job posts.
function get_document_for_recruiter(PDO $pdo, int $user_id, int $document_id): array|false
{
    $query = "
        SELECT
            d.document_id,
            d.document_type,
            d.original_name,
            d.stored_name,
            d.mime_type
        FROM jobseeker_documents d
        INNER JOIN applications a
            ON a.jobseekers_id = d.jobseekers_id
        INNER JOIN job_posts jp
            ON a.job_id = jp.job_id
        INNER JOIN recruiters r
            ON jp.recruiter_id = r.recruiter_id
        WHERE d.document_id = :document_id
        AND r.user_id = :user_id
        AND a.status <> 'withdrawn'
        LIMIT 1
    ";

    $stmt = $pdo->prepare($query);
    $stmt->bindValue(":document_id", $document_id, PDO::PARAM_INT);
    $stmt->bindValue(":user_id", $user_id, PDO::PARAM_INT);
    $stmt->execute();

    $document = $stmt->fetch(PDO::FETCH_ASSOC);

    return $document === false ? false : $document;
}
