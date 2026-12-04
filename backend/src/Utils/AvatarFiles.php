<?php

namespace App\Utils;

use PDO;
use Psr\Http\Message\UploadedFileInterface;

final class AvatarFiles
{
    public static function path(string $kind, string $owner, string $key): ?string
    {
        if (
            !in_array($kind, ['employee','candidate'], true) || !PrivateMedia::owned('avatars', $key, $owner)
            || !str_ends_with($key, '.webp')
        ) {
            return null;
        }
        return '/api/media/avatars/' . $kind . '/' . $owner . '/' . pathinfo($key, PATHINFO_FILENAME);
    }
    public static function employeeOwner(PDO $conn, string $userId): ?string
    {
        $s = $conn->prepare('SELECT id::text FROM public.employee WHERE "userId"=?');
        $s->execute([$userId]);
        $v = $s->fetchColumn();
        return is_string($v) ? $v : null;
    }
    public static function replace(PDO $conn, string $kind, string $owner, UploadedFileInterface $file): ?string
    {
        if (!in_array($kind, ['employee','candidate'], true)) {
            throw new \InvalidArgumentException('Invalid avatar owner.');
        }
        $s = $conn->prepare($kind === 'employee' ? 'SELECT 1 FROM public.employee WHERE id::text=?'
            : 'SELECT 1 FROM public.users WHERE id::text=?');
        $s->execute([$owner]);
        if (!$s->fetchColumn()) {
            return null;
        }
        $key = PrivateMedia::upload($conn, 'avatars', $owner, $file);
        $path = self::path($kind, $owner, $key);
        if ($path === null) {
            throw new \RuntimeException('Invalid avatar result.');
        }
        $conn->beginTransaction();
        try {
            $s = $conn->prepare((
                'INSERT INTO private_storage.avatar_files(kind,owner_id,storage_key) VALUES (?,?,?) ON '
                . 'CONFLICT(kind,owner_id) DO UPDATE SET storage_key=EXCLUDED.storage_key'
            ));
            $s->execute([$kind,$owner,$key]);
            if ($kind === 'employee') {
                $s = $conn->prepare('UPDATE public.employee SET avatar=? WHERE id::text=?');
            } else {
                $s = $conn->prepare((
                    'INSERT INTO public.candidate_profiles(avatar_url,user_id) VALUES (?,?) ON '
                    . 'CONFLICT(user_id) DO UPDATE SET avatar_url=EXCLUDED.avatar_url,updated_at=now()'
                ));
            }
            $s->execute([$path,$owner]);
            if ($s->rowCount() !== 1) {
                $conn->rollBack();
                return null;
            }
            $conn->commit();
            return $path;
        } catch (\Throwable $e) {
            if ($conn->inTransaction()) {
                $conn->rollBack();
            }throw $e;
        }
    }
    public static function readKey(PDO $conn, object $actor, string $kind, string $id, string $version): ?string
    {
        if (!in_array($kind, ['employee','candidate'], true) || !preg_match('/\A[a-f0-9]{48}\z/', $version)) {
            return null;
        }
        $url = '/api/media/avatars/' . $kind . '/' . $id . '/' . $version;
        if ($kind === 'candidate') {
            if ($actor->id !== $id && !AccessPolicy::hasFeature($conn, $actor, 'recruitment')) {
                return null;
            }
            $sql = (
                'SELECT a.storage_key FROM private_storage.avatar_files a JOIN '
                . 'public.candidate_profiles cp ON cp.user_id=a.owner_id AND cp.avatar_url=a.display_url '
                . 'WHERE a.kind=\'candidate\' AND a.owner_id::text=? AND a.display_url=?'
            );
            $params = [$id,$url];
        } else {
            if (!in_array($actor->role, ['admin','employee'], true)) {
                return null;
            }
            $sql = (
                'SELECT a.storage_key FROM private_storage.avatar_files a JOIN public.employee e ON '
                . 'e.id=a.owner_id AND e.avatar=a.display_url WHERE a.kind=\'employee\' AND '
                . 'a.owner_id::text=? AND a.display_url=?'
            );
            $params = [$id,$url];
            if (!AccessPolicy::hasFeature($conn, $actor, 'employees')) {
                $sql .= " AND (e.status='Active' OR e.\"userId\"::text=?)";
                $params[] = $actor->id;
            }
        }
        $s = $conn->prepare($sql);
        $s->execute($params);
        $key = $s->fetchColumn();
        return is_string($key) && self::path($kind, $id, $key) === $url ? $key : null;
    }
}
