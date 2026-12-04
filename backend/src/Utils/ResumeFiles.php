<?php

namespace App\Utils;

use PDO;
use Psr\Http\Message\ResponseInterface;

final class ResumeFiles
{
    public static function lockOwner(PDO $conn, string $owner): void
    {
        $stmt = $conn->prepare('SELECT id FROM public.users WHERE id=? FOR UPDATE');
        $stmt->execute([$owner]);
        if (!$stmt->fetchColumn()) {
            throw new \RuntimeException('Account unavailable.');
        }
    }

    public static function listing(PDO $conn, string $owner): array
    {
        $stmt = $conn->prepare((
            'SELECT id,display_name,is_primary FROM public.candidate_resumes WHERE candidate_id=? AND '
            . 'active ORDER BY is_primary DESC,created_at,id'
        ));
        $stmt->execute([$owner]);
        return array_map(static fn(array $row)=>[
            'id' => $row['id'],'name' => $row['display_name'],
            'url' => '/api/candidate/resumes/' . rawurlencode((string)$row['id']),
            'isPrimary' => in_array($row['is_primary'], [true,1,'1','t','true'], true)
        ], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public static function presentApplication(array $app, bool $admin): array
    {
        $app['resume_url'] = !empty($app['resume_id']) && !empty($app['resume_name'])
            ? '/api/' . ($admin ? 'admin' : 'candidate') . '/applications/' . rawurlencode((string)$app['id'])
                . '/resume' : null;
        return $app;
    }

    public static function download(
        PDO $conn,
        ResponseInterface $response,
        string $id,
        string $owner
    ): ResponseInterface {
        $stmt = $conn->prepare((
            'SELECT storage_key FROM public.candidate_resumes WHERE id::text=? AND '
            . 'candidate_id::text=? AND active'
        ));
        $stmt->execute([$id,$owner]);
        $key = $stmt->fetchColumn();
        if (!is_string($key) || !PrivateMedia::owned('resumes', $key, $owner)) {
            return $response->withStatus(404)->withHeader('Cache-Control', 'no-store');
        }
        return PrivateMedia::deliver($conn, $response, 'resumes', $key);
    }

    public static function downloadApplication(
        PDO $conn,
        ResponseInterface $response,
        string $id,
        ?string $owner
    ): ResponseInterface {
        $sql = (
            'SELECT r.storage_key,r.candidate_id FROM public.applications a JOIN '
            . 'public.candidate_resumes r ON r.id=a.resume_id AND r.candidate_id=a.candidate_id WHERE '
            . 'a.id::text=?'
        );
        $params = [$id];
        if ($owner !== null) {
            $sql .= ' AND a.candidate_id::text=?';
            $params[] = $owner;
        }
        $stmt = $conn->prepare($sql);
        $stmt->execute($params);
        $r = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$r || !PrivateMedia::owned('resumes', (string)$r['storage_key'], (string)$r['candidate_id'])) {
            return $response->withStatus(404)->withHeader('Cache-Control', 'no-store');
        }
        return PrivateMedia::deliver($conn, $response, 'resumes', $r['storage_key']);
    }
}
