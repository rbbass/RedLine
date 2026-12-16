<?php
declare(strict_types=1);

/**
 * Uploaded files live in storage/uploads, outside the web root, and are only ever served through
 * a permission-checked route (SPEC §8). Originals are never modified.
 */
final class Store
{
    /**
     * Validate and store one uploaded PDF from a $_FILES-style entry.
     * @return array{key:string,size:int,sha256:string,name:string}|string  stored info, or an error message
     */
    public static function savePdf(array $file): array|string
    {
        $name = basename((string)$file['name']);
        if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) return "$name is too large.";
        if ($file['error'] !== UPLOAD_ERR_OK) return "$name didn't upload completely. Try again.";
        $max = (int)config('max_upload_mb') * 1024 * 1024;
        if ($file['size'] > $max) return "$name is larger than " . config('max_upload_mb') . ' MB.';
        if (!is_uploaded_file($file['tmp_name']) && !is_file($file['tmp_name'])) return "$name couldn't be read.";

        // Check the content, not just the extension.
        $fh = fopen($file['tmp_name'], 'rb');
        $magic = $fh ? fread($fh, 5) : '';
        if ($fh) fclose($fh);
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if ($magic !== '%PDF-' || $mime !== 'application/pdf') return "$name isn't a PDF file.";

        $key = 'uploads/' . gmdate('Y/m') . '/' . bin2hex(random_bytes(16)) . '.pdf';
        $dest = config('storage') . '/' . $key;
        if (!is_dir(dirname($dest))) mkdir(dirname($dest), 0770, true);
        $ok = is_uploaded_file($file['tmp_name']) ? move_uploaded_file($file['tmp_name'], $dest) : copy($file['tmp_name'], $dest);
        if (!$ok) return "$name couldn't be saved.";
        if (!str_ends_with(strtolower($name), '.pdf')) $name .= '.pdf';
        return ['key' => $key, 'size' => (int)filesize($dest), 'sha256' => hash_file('sha256', $dest), 'name' => mb_substr($name, 0, 200)];
    }

    public static function path(string $key): string
    {
        if (!preg_match('#^uploads/\d{4}/\d{2}/[0-9a-f]{32}\.pdf$#', $key)) throw new RuntimeException('Bad storage key');
        return config('storage') . '/' . $key;
    }

    public static function delete(string $key): void
    {
        $p = self::path($key);
        if (is_file($p)) unlink($p);
    }

    /** Normalize PHP's multi-file $_FILES layout into a list of single-file arrays. */
    public static function files(string $field): array
    {
        $f = $_FILES[$field] ?? null;
        if (!$f) return [];
        if (!is_array($f['name'])) return $f['error'] === UPLOAD_ERR_NO_FILE ? [] : [$f];
        $out = [];
        foreach ($f['name'] as $i => $n) {
            if ($f['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
            $out[] = ['name' => $n, 'type' => $f['type'][$i], 'tmp_name' => $f['tmp_name'][$i], 'error' => $f['error'][$i], 'size' => $f['size'][$i]];
        }
        return $out;
    }
}
