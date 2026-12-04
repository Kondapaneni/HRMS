<?php

namespace App\Utils;

final class ResumeFilePolicy
{
    public static function extension(string $bytes): string
    {
        if (strlen($bytes) < 1 || strlen($bytes) > PrivateMedia::LIMIT) {
            throw new \InvalidArgumentException('Invalid resume size.');
        }
        UploadSecurity::inspect($bytes);
        if (CandidateFileStorage::validPdf($bytes)) {
            return 'pdf';
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        // Legacy binary Word: require the compound-file signature, Word MIME and a WordDocument directory entry.
        // This is structural screening, NOT a malware or macro scan.
        if (
            $mime === 'application/msword' && strlen($bytes) >= 512 &&
            str_starts_with($bytes, "\xd0\xcf\x11\xe0\xa1\xb1\x1a\xe1") &&
            str_contains($bytes, "W\0o\0r\0d\0D\0o\0c\0u\0m\0e\0n\0t\0")
        ) {
            if (preg_match('/(?:VBA|Macros|_VBA_PROJECT|ObjectPool|ActiveX)/i', str_replace("\0", '', $bytes))) {
                throw new \InvalidArgumentException('Active Word content is not allowed.');
            }
            return 'doc';
        }

        if (!str_starts_with($bytes, "PK\x03\x04") || !class_exists(\ZipArchive::class)) {
            throw new \InvalidArgumentException('Invalid resume file.');
        }
        $path = tempnam(sys_get_temp_dir(), 'resume-');
        if ($path === false) {
            throw new \RuntimeException('Resume validation unavailable.');
        }
        $zip = new \ZipArchive();
        $opened = false;
        try {
            if (file_put_contents($path, $bytes) !== strlen($bytes)) {
                throw new \RuntimeException('Resume validation unavailable.');
            }
            $opened = $zip->open($path, \ZipArchive::RDONLY | \ZipArchive::CHECKCONS) === true;
            if (!$opened || $zip->numFiles < 3 || $zip->numFiles > 256) {
                throw new \InvalidArgumentException('Invalid Word document.');
            }
            $total = 0;
            $seen = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if (!$stat) {
                    throw new \InvalidArgumentException('Invalid Word document.');
                }
                $name = $stat['name'];
                $lower = strtolower($name);
                $size = (int)$stat['size'];
                if (
                    $name === '' || strlen($name) > 512 || str_starts_with($name, '/') || str_contains($name, '\\') ||
                    preg_match('~(?:^|/)\.\.(?:/|$)~', $name) || isset($seen[$lower]) ||
                    (int)($stat['encryption_method'] ?? 0) !== 0 || $size < 0 || $size > 16777216 ||
                    str_contains($lower, 'vbaproject') || str_starts_with($lower, 'word/embeddings/') ||
                    str_starts_with($lower, 'word/activex/')
                ) {
                    throw new \InvalidArgumentException('Unsafe Word document structure.');
                }
                if (str_ends_with($lower, '.xml') || str_ends_with($lower, '.rels')) {
                    if ($size > 4194304) {
                        throw new \InvalidArgumentException('Word XML exceeds its limit.');
                    }
                    $xml = $zip->getFromIndex($i, 4194305);
                    if (!is_string($xml) || strlen($xml) > 4194304) {
                        throw new \InvalidArgumentException('Invalid Word XML.');
                    }
                    UploadSecurity::wordXml($xml);
                }
                $seen[$lower] = true;
                $total += $size;
                if ($total > 33554432) {
                    throw new \InvalidArgumentException('Word document expands beyond its limit.');
                }
            }
            $types = $zip->getFromName('[Content_Types].xml', 262145);
            if (
                !is_string($types) || strlen($types) > 262144 ||
                !str_contains(
                    $types,
                    'application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml'
                ) ||
                stripos($types, 'macroEnabled') !== false || stripos($types, 'vbaProject') !== false ||
                !isset($seen['word/document.xml']) || !isset($seen['_rels/.rels'])
            ) {
                throw new \InvalidArgumentException('Invalid Word document.');
            }
            return 'docx';
        } finally {
            if ($opened) {
                $zip->close();
            }
            @unlink($path);
        }
    }

    public static function safeName(string $name, string $extension): string
    {
        $base = basename(str_replace('\\', '/', $name));
        $base = preg_replace('/[^A-Za-z0-9._ -]/', '_', $base) ?? 'resume';
        $stem = trim((string)pathinfo($base, PATHINFO_FILENAME), " .");
        return substr($stem !== '' ? $stem : 'resume', 0, 140) . '.' . $extension;
    }
}
