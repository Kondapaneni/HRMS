<?php

namespace App\Utils;

use PDO;
use Psr\Http\Message\UploadedFileInterface;
use Psr\Http\Message\ResponseInterface;

final class PrivateMedia
{
    public const LIMIT = 5242880;
    private const TYPES = ['jpg' => 'image/jpeg','png' => 'image/png','webp' => 'image/webp',
        'pdf' => 'application/pdf','doc' => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document','mp4' => 'video/mp4',
        'mov' => 'video/quicktime','webm' => 'video/webm'];

    public static function mime(string $bucket, string $key): ?string
    {
        $extensions = match ($bucket) {
            'holidays','attendance','avatars','loan_documents','loan_signatures'=>['jpg','png','webp'],
            'expenses'=>['jpg','png','webp','pdf'],
            'job_descriptions','offer_letters'=>['pdf'],
            'resumes'=>['pdf','doc','docx'],
            'training_videos'=>['mp4','mov','webm'],
            default=>[]
        };
        if (
            !preg_match((
            '/\\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\\/[0-9a-f]{48}\\.(jpg|png'
            . '|webp|pdf|doc|docx|mp4|mov|webm)\\z/'
            ), $key, $m) || !in_array($m[1], $extensions, true)
        ) {
            return null;
        }
        return self::TYPES[$m[1]];
    }
    public static function owned(string $bucket, string $key, string $owner): bool
    {
        return self::mime($bucket, $key) !== null && str_starts_with($key, $owner . '/');
    }
    public static function limit(string $bucket): int
    {
        return match ($bucket) {
            'training_videos'=>52428800,'loan_documents'=>10485760,'loan_signatures'=>2097152,default=>self::LIMIT
        };
    }
    public static function sanitize(string $bucket, string $bytes): array
    {
        if (strlen($bytes) < 1 || strlen($bytes) > self::limit($bucket)) {
            throw new \InvalidArgumentException('File exceeds permitted size.');
        }
        UploadSecurity::inspect($bytes);
        if ($bucket === 'resumes') {
            return [$bytes,ResumeFilePolicy::extension($bytes)];
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if ($bucket === 'training_videos') {
            $ext = match ($mime) {
                'video/mp4'=>'mp4','video/quicktime'=>'mov','video/webm'=>'webm',default=>null
            };
            $magic = $ext === 'webm' ? substr($bytes, 0, 4) === "\x1a\x45\xdf\xa3" : substr($bytes, 4, 4) === 'ftyp';
            if (!$ext || strlen($bytes) < 16 || !$magic) {
                throw new \InvalidArgumentException('Unsupported video format.');
            }
            return [$bytes,$ext];
        }
        if ($mime === 'application/pdf' && in_array($bucket, ['expenses','job_descriptions','offer_letters'], true)) {
            if (!CandidateFileStorage::validPdf($bytes)) {
                throw new \InvalidArgumentException('Invalid PDF.');
            }
            return [$bytes,'pdf'];
        }
        if (
            !in_array(
                $bucket,
                ['holidays','expenses','attendance','avatars','loan_documents','loan_signatures'],
                true
            ) || !in_array($mime, ['image/jpeg','image/png','image/webp'], true)
        ) {
            throw new \InvalidArgumentException('Unsupported file type.');
        }
        $size = @getimagesizefromstring($bytes);
        if (
            !$size || $size[0] < 1 || $size[1] < 1 || $size[0] > 4096 || $size[1] > 4096 || $size[0] * $size[
            1] > 8000000 || ($size['mime'] ?? '') !== $mime
        ) {
            throw new \InvalidArgumentException('Invalid or oversized image dimensions.');
        }
        $image = @imagecreatefromstring($bytes);
        if (!$image) {
            throw new \InvalidArgumentException('Invalid image.');
        }
        // Re-encode decoded pixels; strip original metadata and appended bytes.
        ob_start();
        try {
            imagealphablending($image, false);
            imagesavealpha($image, true);
            $ok = imagewebp($image, null, 85);
            $result = ob_get_contents();
        } finally {
            ob_end_clean();
            imagedestroy($image);
        }
        if (
            !$ok || !is_string($result) || strlen($result) < 1 || strlen($result) > self::limit($bucket) ||
            (new \finfo(FILEINFO_MIME_TYPE))->buffer($result) !== 'image/webp'
        ) {
            throw new \InvalidArgumentException('Image cannot be processed.');
        }
        return [$result,'webp'];
    }
    public static function upload(PDO $conn, string $bucket, string $owner, UploadedFileInterface $file): string
    {
        if (
            $file->getError() !== UPLOAD_ERR_OK || $file->getSize() === null || $file->getSize() < 1
            || $file->getSize() > self::limit($bucket)
        ) {
            throw new \InvalidArgumentException('File exceeds permitted size.');
        }
        $bytes = $file->getStream()->read(self::limit($bucket) + 1);
        if (strlen($bytes) !== $file->getSize()) {
            throw new \InvalidArgumentException('Incomplete file.');
        }
        [$bytes,$ext] = self::sanitize($bucket, $bytes);
        $key = $owner . '/' . bin2hex(random_bytes(24)) . '.' . $ext;
        self::call($conn, $bucket, 'upload', $key, $bytes);
        return $key;
    }
    public static function call(PDO $conn, string $bucket, string $op, string $key, ?string $bytes = null): string
    {
        $mime = self::mime($bucket, $key);
        if (
            $mime === null || !in_array($op, ['upload','download','delete'], true) || ($op === 'upload') !== (
            $bytes !== null)
        ) {
            throw new \InvalidArgumentException('Invalid file operation.');
        }
        $base = rtrim((string)($_ENV['VITE_SUPABASE_URL'] ?? (getenv('VITE_SUPABASE_URL') ?: '')), '/');
        if (!preg_match('/\Ahttps:\/\/[a-z0-9]{20}\.supabase\.co\z/', $base)) {
            throw new \RuntimeException('Storage unavailable.');
        }
        $token = bin2hex(random_bytes(32));
        $stmt = $conn->prepare((
            'INSERT INTO '
            . 'private_storage.media_file_tickets(token_hash,operation,bucket,object_key,mime,byte_count,'
            . 'content_hash) VALUES (?,?,?,?,?,?,?)'
        ));
        $stmt->execute([hash('sha256', $token),$op,$bucket,$key,$mime,$bytes === null ? null : strlen($bytes),
            $bytes === null ? null : hash('sha256', $bytes)]);
        $ctx = stream_context_create(['http' => ['method' => 'POST','header' => "Content-Type: " . ($bytes === null
            ? 'application/octet-stream' : $mime) . "\r\nX-File-Ticket: " . $token . "\r\nX-File-Operation: " . $op
            . "\r\nConnection: close\r\n",'content' => $bytes ?? '','timeout' => $bucket === 'training_videos' ? 120
            : 35,'ignore_errors' => true,'follow_location' => 0,'max_redirects' => 0],'ssl' => ['verify_peer' =>
            true,'verify_peer_name' => true,'allow_self_signed' => false]]);
        $stream = @fopen($base . '/functions/v1/private-media', 'rb', false, $ctx);
        if (!$stream) {
            throw new \RuntimeException('Storage unavailable.');
        }
        try {
            $status = 0;
            foreach (stream_get_meta_data($stream)['wrapper_data'] ?? [] as $h) {
                if (preg_match('/^HTTP\/\S+ ([0-9]{3})\b/', $h, $m)) {
                    $status = (int)$m[1];
                    break;
                }
            }
            if ($status !== 200) {
                throw new \RuntimeException('Storage unavailable.');
            }
            $out = stream_get_contents($stream, self::limit($bucket) + 1);
            if (!is_string($out) || strlen($out) > self::limit($bucket) || strlen($out) < 1) {
                throw new \RuntimeException('Invalid storage response.');
            }
            if ($op === 'download') {
                if ($bucket === 'resumes') {
                    if (self::TYPES[ResumeFilePolicy::extension($out)] !== $mime) {
                        throw new \RuntimeException('Invalid storage response.');
                    }
                } elseif ((new \finfo(FILEINFO_MIME_TYPE))->buffer($out) !== $mime) {
                    throw new \RuntimeException('Invalid storage response.');
                }
            } elseif ((json_decode($out, true)['ok'] ?? false) !== true) {
                throw new \RuntimeException('Storage operation failed.');
            }
            return $out;
        } finally {
            fclose($stream);
        }
    }
    public static function remove(PDO $conn, string $bucket, ?string $key): void
    {
        if (!$key || self::mime($bucket, $key) === null) {
            return;
        }
        try {
            self::call($conn, $bucket, 'delete', $key);
        } catch (\Throwable $e) {
            error_log('Private media cleanup failed; orphan reconciliation required');
        }
    }
    public static function deliver(
        PDO $conn,
        ResponseInterface $response,
        string $bucket,
        string $key
    ): ResponseInterface {
        $mime = self::mime($bucket, $key);
        if ($mime === null) {
            return $response->withStatus(404)->withHeader('Cache-Control', 'no-store');
        }
        $bytes = self::call($conn, $bucket, 'download', $key);
        $response->getBody()->write($bytes);
        return $response->withHeader('Content-Type', $mime)->withHeader(
            'Content-Disposition',
            'attachment; filename="document.' . pathinfo($key, PATHINFO_EXTENSION) . '"'
        )->withHeader(
            'Cache-Control',
            'private, no-store'
        )->withHeader('X-Content-Type-Options', 'nosniff')->withHeader(
            'Content-Security-Policy',
            'sandbox'
        );
    }
}
