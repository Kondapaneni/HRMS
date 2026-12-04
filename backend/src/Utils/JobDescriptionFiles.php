<?php

namespace App\Utils;

use PDO;
use Psr\Http\Message\ResponseInterface;

final class JobDescriptionFiles
{
    public static function present(array $job, bool $admin): array
    {
        $key = $job['description_pdf_url'] ?? null;
        $job['description_pdf_url'] = is_string($key) && PrivateMedia::mime('job_descriptions', $key) !== null
            ? '/api/' . ($admin ? 'admin' : 'candidate') . '/jobs/' . rawurlencode((string)$job['id'])
                . '/description' : null;
        return $job;
    }

    public static function download(
        PDO $conn,
        ResponseInterface $response,
        string $jobId,
        bool $admin
    ): ResponseInterface {
        $sql = "SELECT description_pdf_url FROM public.jobs WHERE id::text=?";
        if (!$admin) {
            $sql .= " AND status='Published'";
        }
        $stmt = $conn->prepare($sql);
        $stmt->execute([$jobId]);
        $key = $stmt->fetchColumn();
        if (!is_string($key) || PrivateMedia::mime('job_descriptions', $key) === null) {
            return $response->withStatus(404)->withHeader('Cache-Control', 'no-store');
        }
        return PrivateMedia::deliver($conn, $response, 'job_descriptions', $key);
    }
}
