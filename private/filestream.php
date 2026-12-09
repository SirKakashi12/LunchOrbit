<?php

declare(strict_types=1);

// Sends a stored upload to the browser.
// Callers MUST check that the current user is allowed to see the document
// before calling this. This function only does the sending.

function stream_stored_file(array $document): void
{
    $config = require __DIR__ . '/upload_config.php';

    $folder = $config['types'][$document['document_type']]['folder'] ?? null;

    if ($folder === null) {
        http_response_code(404);
        exit("File not found.");
    }

    // basename() makes sure the stored name can never point outside the folder
    $path = $config['base_dir'] . '/' . $folder . '/' . basename((string) $document['stored_name']);

    if (!is_file($path)) {
        http_response_code(404);
        exit("File not found.");
    }

    $inlineTypes = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];
    $disposition = in_array($document['mime_type'], $inlineTypes, true) ? 'inline' : 'attachment';

    $downloadName = preg_replace('/[^A-Za-z0-9._ -]/', '_', (string) $document['original_name']);

    // Release the session lock so other pages are not blocked during the download
    session_write_close();

    header('Content-Type: ' . $document['mime_type']);
    header('Content-Length: ' . filesize($path));
    header('Content-Disposition: ' . $disposition . '; filename="' . $downloadName . '"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=0, must-revalidate');

    readfile($path);
    exit();
}
