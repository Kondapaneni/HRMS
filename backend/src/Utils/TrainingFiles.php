<?php

namespace App\Utils;

use PDO;

final class TrainingFiles
{
    public static function present(array $video, bool $admin): array
    {
        $key = $video['video_url'] ?? '';
        $video['video_url'] = is_string($key) && PrivateMedia::mime('training_videos', $key) !== null
          ? '/api/' . ($admin ? 'admin' : 'employee') . '/training/videos/' . $video['id'] . '/file' : null;
        return $video;
    }
    public static function key(PDO $conn, string $id, ?string $userId): ?string
    {
        $sql = 'SELECT tv.video_url,tv.created_by FROM public.training_videos tv WHERE tv.id::text=?';
        $params = [$id];
        if ($userId !== null) {
            $sql .= (
                ' AND EXISTS (SELECT 1 FROM public.employee e WHERE e."userId"=? AND '
                . 'tv.assigned_employee_ids @> jsonb_build_array(e.id::text))'
            );
            $params[] = $userId;
        }
        $stmt = $conn->prepare($sql);
        $stmt->execute($params);
        $r = $stmt->fetch(PDO::FETCH_ASSOC);
        return $r && PrivateMedia::owned('training_videos', (string)$r['video_url'], (string)$r['created_by'])
            ? (string)$r['video_url'] : null;
    }
}
