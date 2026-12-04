<?php declare(strict_types=1);
if (count(get_included_files()) === 1) { http_response_code(403); exit; }

const MAX_IMAGE_BYTES = 10 * 1024 * 1024;

const ALLOWED_IMAGE_TYPES = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/webp' => 'webp',
    'image/gif' => 'gif',
];

function image_upload_error_message(int $error): ?string
{
    return match ($error) {
        UPLOAD_ERR_OK, UPLOAD_ERR_NO_FILE => null,
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Image must be 10 MB or smaller.',
        UPLOAD_ERR_PARTIAL => 'The image upload did not finish. Please try again.',
        UPLOAD_ERR_NO_TMP_DIR => 'Server upload temp directory is missing.',
        UPLOAD_ERR_CANT_WRITE => 'Server could not write the uploaded image.',
        UPLOAD_ERR_EXTENSION => 'The upload was blocked by a server extension.',
        default => 'The image upload failed. Please try again.',
    };
}

/**
 * @return array{0: ?string, 1: ?string} [absolute path, error message]
 */
function save_uploaded_image(array $file, string $uploadDir): array
{
    $error = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    $message = image_upload_error_message($error);
    if ($message !== null) {
        return [null, $message];
    }
    if ($error === UPLOAD_ERR_NO_FILE) {
        return [null, null];
    }

    $tmp = (string)($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return [null, 'Invalid image upload.'];
    }

    $size = (int)($file['size'] ?? 0);
    if ($size <= 0) {
        return [null, 'The uploaded image is empty.'];
    }
    if ($size > MAX_IMAGE_BYTES) {
        return [null, 'Image must be 10 MB or smaller.'];
    }

    $mime = null;
    if (class_exists('finfo')) {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $detected = $finfo->file($tmp);
        $mime = is_string($detected) ? $detected : null;
    } elseif (function_exists('mime_content_type')) {
        $detected = mime_content_type($tmp);
        $mime = is_string($detected) ? $detected : null;
    }

    $info = @getimagesize($tmp);
    if ($info === false) {
        return [null, 'The file is not a valid image.'];
    }
    if (is_string($info['mime'] ?? null)) {
        $mime = $info['mime'];
    }

    if ($mime === null || !isset(ALLOWED_IMAGE_TYPES[$mime])) {
        return [null, 'Only JPEG, PNG, WebP or GIF images are allowed.'];
    }

    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true) && !is_dir($uploadDir)) {
        return [null, 'Upload directory is not writable.'];
    }

    $filename = bin2hex(random_bytes(16)) . '.' . ALLOWED_IMAGE_TYPES[$mime];
    $target = rtrim($uploadDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $filename;

    if (!move_uploaded_file($tmp, $target)) {
        return [null, 'Could not save the uploaded image.'];
    }

    return [$target, null];
}

/**
 * Turn a $_FILES entry for <input name="images[]" multiple> into a list of
 * individual file arrays.
 *
 * @return list<array{name:string,type:string,tmp_name:string,error:int,size:int}>
 */
function normalize_uploads(array $files): array
{
    if (!isset($files['name']) || !is_array($files['name'])) {
        return [];
    }

    $out = [];
    foreach (array_keys($files['name']) as $i) {
        $out[] = [
            'name' => (string)($files['name'][$i] ?? ''),
            'type' => (string)($files['type'][$i] ?? ''),
            'tmp_name' => (string)($files['tmp_name'][$i] ?? ''),
            'error' => (int)($files['error'][$i] ?? UPLOAD_ERR_NO_FILE),
            'size' => (int)($files['size'][$i] ?? 0),
        ];
    }
    return $out;
}

/**
 * Save every uploaded image, or none on failure (already-saved files are
 * removed so a partial batch never leaves orphans behind).
 *
 * @return array{0: list<string>, 1: ?string} [absolute paths, error message]
 */
function save_uploaded_images(array $files, string $uploadDir): array
{
    $saved = [];
    foreach (normalize_uploads($files) as $file) {
        [$path, $error] = save_uploaded_image($file, $uploadDir);
        if ($error !== null) {
            foreach ($saved as $cleanup) {
                @unlink($cleanup);
            }
            return [[], $error];
        }
        if ($path !== null) {
            $saved[] = $path;
        }
    }
    return [$saved, null];
}

/**
 * Delete a stored image from disk unless another exhibit (legacy image_path)
 * or another exhibit_images row still references the same file.
 */
function remove_upload_if_unused(PDO $pdo, ?string $path, string $uploadDir): void
{
    if ($path === null || $path === '') {
        return;
    }

    $check = $pdo->prepare('SELECT COUNT(*) FROM exhibits WHERE image_path = ?');
    $check->execute([$path]);
    if ((int)$check->fetchColumn() > 0) {
        return;
    }

    $check = $pdo->prepare('SELECT COUNT(*) FROM exhibit_images WHERE path = ?');
    $check->execute([basename($path)]);
    if ((int)$check->fetchColumn() > 0) {
        return;
    }

    $real = realpath($path);
    $base = realpath($uploadDir);
    if ($real === false || $base === false) {
        return;
    }

    $prefix = rtrim($base, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    if (!str_starts_with($real, $prefix)) {
        return;
    }

    if (is_file($real)) {
        @unlink($real);
    }
}
