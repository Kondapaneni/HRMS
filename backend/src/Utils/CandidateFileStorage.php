<?php

namespace App\Utils;

use PDO;

final class CandidateFileStorage
{
    public const MAX_BYTES = 5242880;
    public static function validKey(string $key, string $owner): bool
    {
        return preg_match(
            '/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\/[0-9a-f]{48}\.pdf\z/',
            $key
        ) === 1 &&
            str_starts_with($key, $owner . '/');
    }
    public static function newKey(string $owner): string
    {
        $key = $owner . '/' . bin2hex(random_bytes(24)) . '.pdf';
        if (!self::validKey($key, $owner)) {
            throw new \InvalidArgumentException('Invalid owner');
        }
        return $key;
    }
    public static function validPdf(string $bytes): bool
    {
        try {
            UploadSecurity::pdf($bytes);
        } catch (\InvalidArgumentException $e) {
            return false;
        }
        return strlen($bytes) > 8 && strlen($bytes) <= self::MAX_BYTES &&
            str_starts_with($bytes, '%PDF-') && preg_match('/%%EOF\s*\z/D', substr($bytes, -2048)) === 1 &&
            (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) === 'application/pdf';
    }
    public static function safeFilename(string $name): string
    {
        $name = preg_replace('/[^A-Za-z0-9_. -]/', '_', basename(str_replace('\\', '/', $name)));
        $name = substr((string)$name, 0, 120);
        return $name !== '' && strtolower(pathinfo($name, PATHINFO_EXTENSION)) === 'pdf' ? $name : 'document.pdf';
    }
    public static function canRead(PDO $conn, object $actor, string $owner): bool
    {
        return ($actor->id ?? '') === $owner || AccessPolicy::hasFeature($conn, $actor, 'recruitment');
    }
    public static function call(PDO $conn, string $operation, string $key, ?string $bytes = null): string
    {
        if (
            !in_array($operation, ['upload','download','delete'], true) ||
            !self::validKey($key, explode('/', $key, 2)[0]) ||
            ($operation === 'upload' && ($bytes === null || !self::validPdf($bytes))) ||
            ($operation !== 'upload' && $bytes !== null)
        ) {
            throw new \InvalidArgumentException('Invalid file operation');
        }
        $base = rtrim((string)($_ENV['VITE_SUPABASE_URL'] ?? (getenv('VITE_SUPABASE_URL') ?: '')), '/');
        if (!preg_match('/\Ahttps:\/\/[a-z0-9]{20}\.supabase\.co\z/', $base)) {
            throw new \RuntimeException('Storage unavailable');
        }
        $token = bin2hex(random_bytes(32));
        $stmt = $conn->prepare((
            'INSERT INTO '
            . 'private_storage.candidate_file_tickets(token_hash,operation,object_key,byte_count,content_'
            . 'hash) VALUES (?,?,?,?,?)'
        ));
        $stmt->execute([hash('sha256', $token),$operation,$key,$bytes === null ? null : strlen($bytes),
            $bytes === null ? null : hash('sha256', $bytes)]);
        $context = stream_context_create([
            'http' => ['method' => 'POST','header' => "Content-Type: " . ($bytes === null
                ? 'application/octet-stream' : 'application/pdf') . "\r\nX-File-Ticket: " . $token
                . "\r\nX-File-Operation: " . $operation . "\r\nConnection: close\r\n",
                'content' => $bytes ?? '','timeout' => 35,'ignore_errors' => true,'follow_location' => 0,
                    'max_redirects' => 0],
            'ssl' => ['verify_peer' => true,'verify_peer_name' => true,'allow_self_signed' => false]
        ]);
        $stream = @fopen($base . '/functions/v1/candidate-files', 'rb', false, $context);
        if (!$stream) {
            throw new \RuntimeException('Storage unavailable');
        }
        try {
            $meta = stream_get_meta_data($stream);
            $status = 0;
            foreach ($meta['wrapper_data'] ?? [] as $header) {
                if (preg_match('/^HTTP\/\S+ ([0-9]{3})\b/', $header, $m)) {
                    $status = (int)$m[1];
                    break;
                }
            }
            if ($status !== 200) {
                throw new \RuntimeException('Storage operation failed');
            }
            $body = stream_get_contents($stream, self::MAX_BYTES + 1);
            if (!is_string($body) || strlen($body) > self::MAX_BYTES) {
                throw new \RuntimeException('Storage response invalid');
            }
            if ($operation === 'download' && !self::validPdf($body)) {
                throw new \RuntimeException('Storage response invalid');
            }
            if ($operation !== 'download' && (json_decode($body, true)['ok'] ?? false) !== true) {
                throw new \RuntimeException('Storage operation failed');
            }
            return $body;
        } finally {
            fclose($stream);
        }
    }
    public static function removeAfterCommit(PDO $conn, ?string $key, string $owner): void
    {
        if ($key === null || !self::validKey($key, $owner)) {
            return;
        }
        try {
            self::call($conn, 'delete', $key);
        } catch (\Throwable $e) {
            error_log('Candidate file cleanup failed; private orphan requires reconciliation');
        }
    }
}
