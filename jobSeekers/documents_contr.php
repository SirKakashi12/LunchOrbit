<?php

declare(strict_types=1);

// Business logic for uploads: validation, saving files, profile strength.
// No SQL here (that is documents_model.php) and no HTML (that is profile_documents.php).

const DOCX_MIME = "application/vnd.openxmlformats-officedocument.wordprocessingml.document";

function format_file_size(int $bytes): string
{
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 1) . " MB";
    }

    if ($bytes >= 1024) {
        return number_format($bytes / 1024, 0) . " KB";
    }

    return $bytes . " B";
}

function allowed_extensions_text(array $rules): string
{
    return implode(", ", array_map("strtoupper", array_unique(array_values($rules["mimes"]))));
}

function clean_original_name(string $name): string
{
    $name = basename(str_replace("\\", "/", $name));
    $name = preg_replace('/[\x00-\x1F\x7F]/u', "", $name) ?? "";
    $name = trim($name);

    if ($name === "") {
        return "file";
    }

    return mb_substr($name, 0, 255);
}

function upload_error_message(int $code, array $rules): string
{
    if ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE) {
        return $rules["label"] . " is too large. Maximum size is " . format_file_size($rules["max_size"]) . ".";
    }

    if ($code === UPLOAD_ERR_PARTIAL) {
        return "The file was only partly uploaded. Please try again.";
    }

    return "The upload failed. Please try again.";
}

// A .docx file is a zip that contains word/document.xml
function is_valid_docx(string $path): bool
{
    if (!class_exists("ZipArchive")) {
        return false;
    }

    $zip = new ZipArchive();

    if ($zip->open($path) !== true) {
        return false;
    }

    $hasDocument = $zip->locateName("word/document.xml") !== false;
    $zip->close();

    return $hasDocument;
}

function validate_uploaded_file(?array $file, string $type, array $config): array
{
    $result = [
        "errors" => [],
        "mime" => "",
        "ext" => "",
        "size" => 0,
        "original_name" => "",
    ];

    $rules = $config["types"][$type] ?? null;

    if ($rules === null) {
        $result["errors"]["file"] = "Unknown upload type.";
        return $result;
    }

    $errorCode = (int) ($file["error"] ?? UPLOAD_ERR_NO_FILE);

    if ($file === null || $errorCode === UPLOAD_ERR_NO_FILE) {
        $result["errors"]["file"] = "Choose a file to upload.";
        return $result;
    }

    if ($errorCode !== UPLOAD_ERR_OK) {
        $result["errors"]["file"] = upload_error_message($errorCode, $rules);
        return $result;
    }

    $tmpPath = (string) ($file["tmp_name"] ?? "");

    // Makes sure the file really came from an HTTP upload
    if (!is_uploaded_file($tmpPath)) {
        $result["errors"]["file"] = "Invalid upload.";
        return $result;
    }

    // Use the real size on disk, not the number sent by the browser
    $size = (int) filesize($tmpPath);

    if ($size < 1) {
        $result["errors"]["file"] = "The file is empty.";
        return $result;
    }

    if ($size > $rules["max_size"]) {
        $result["errors"]["file"] = $rules["label"] . " is too large. Maximum size is "
            . format_file_size($rules["max_size"]) . ".";
        return $result;
    }

    // Detect the real type from the file contents (not from its name)
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string) $finfo->file($tmpPath);
    $allowed = $rules["mimes"];
    $clientExt = strtolower(pathinfo((string) ($file["name"] ?? ""), PATHINFO_EXTENSION));

    // Some servers report a .docx as a plain zip, so check inside it
    if ($mime === "application/zip" && $clientExt === "docx" && isset($allowed[DOCX_MIME]) && is_valid_docx($tmpPath)) {
        $mime = DOCX_MIME;
    }

    if (!isset($allowed[$mime])) {
        $result["errors"]["file"] = "Invalid file type. Allowed: " . allowed_extensions_text($rules) . ".";
        return $result;
    }

    if ($mime === DOCX_MIME && class_exists("ZipArchive") && !is_valid_docx($tmpPath)) {
        $result["errors"]["file"] = "That DOCX file looks damaged or invalid.";
        return $result;
    }

    $ext = $allowed[$mime];
    $validExtensions = [$ext];

    if ($ext === "jpg") {
        $validExtensions[] = "jpeg";
    }

    if (!in_array($clientExt, $validExtensions, true)) {
        $result["errors"]["file"] = "The file extension does not match the file content.";
        return $result;
    }

    // Images must really be images, and not absurdly large in pixels
    if (str_starts_with($mime, "image/")) {
        $imageInfo = getimagesize($tmpPath);

        if ($imageInfo === false) {
            $result["errors"]["file"] = "That image could not be read.";
            return $result;
        }

        if ($imageInfo[0] * $imageInfo[1] > 40000000) {
            $result["errors"]["file"] = "That image has too many pixels. Use a smaller one.";
            return $result;
        }
    }

    $result["mime"] = $mime;
    $result["ext"] = $ext;
    $result["size"] = $size;
    $result["original_name"] = clean_original_name((string) $file["name"]);

    return $result;
}

// Moves the upload into its folder under a random name. Returns the stored name.
function save_uploaded_file(string $tmpPath, string $type, string $ext, array $config): string|false
{
    $folder = $config["base_dir"] . "/" . $config["types"][$type]["folder"];

    if (!is_dir($folder) && !mkdir($folder, 0755, true)) {
        return false;
    }

    $storedName = bin2hex(random_bytes(16)) . "." . $ext;

    if (!move_uploaded_file($tmpPath, $folder . "/" . $storedName)) {
        return false;
    }

    return $storedName;
}

function delete_stored_file(string $type, string $storedName, array $config): void
{
    $folder = $config["types"][$type]["folder"] ?? null;

    if ($folder === null) {
        return;
    }

    $path = $config["base_dir"] . "/" . $folder . "/" . basename($storedName);

    if (is_file($path)) {
        unlink($path);
    }
}

// Everything the profile page needs about documents + profile strength
function build_profile_documents(PDO $pdo, int $jobseekers_id, array $profileInfo): array
{
    $config = require __DIR__ . "/../private/upload_config.php";
    $documents = $jobseekers_id > 0 ? get_jobseeker_documents($pdo, $jobseekers_id) : [];

    $picture = null;
    $resume = null;
    $certificates = [];

    foreach ($documents as $document) {
        if ($document["document_type"] === "profile_picture") {
            $picture = $document;
        } elseif ($document["document_type"] === "resume") {
            $resume = $document;
        } else {
            $certificates[] = $document;
        }
    }

    $checks = [
        "Profile details" => !($profileInfo["profileIncomplete"] ?? true),
        "Profile picture" => $picture !== null,
        "Resume" => $resume !== null,
        "Certificate" => $certificates !== [],
    ];

    $done = count(array_filter($checks));

    return [
        "profile_ready" => $jobseekers_id > 0,
        "picture" => $picture,
        "resume" => $resume,
        "certificates" => $certificates,
        "max_certificates" => (int) $config["max_certificates"],
        "checks" => $checks,
        "completion_percent" => (int) round(($done / count($checks)) * 100),
    ];
}
