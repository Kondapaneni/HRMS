<?php

namespace App\Utils;

use PDO;
use Psr\Http\Message\ResponseInterface;

final class OfferLetterFiles
{
    public static function present(array $application, bool $admin): array
    {
        $key = $application['offer_letter_key'] ?? null;
        $owner = (string)($application['candidate_id'] ?? '');
        $application['offer_letter_available'] = is_string($key) &&
            PrivateMedia::owned('offer_letters', $key, $owner) &&
            ($admin || in_array($application['status'] ?? null, ['Selected','Hired','Converted to Employee'], true));
        unset($application['offer_letter_key']);
        return $application;
    }

    public static function download(
        PDO $conn,
        ResponseInterface $response,
        string $id,
        ?string $candidateId
    ): ResponseInterface {
        $sql = 'SELECT candidate_id,offer_letter_key FROM public.applications WHERE id::text=?';
        $params = [$id];
        if ($candidateId !== null) {
            $sql .= " AND candidate_id::text=? AND status IN ('Selected','Hired','Converted to Employee')";
            $params[] = $candidateId;
        }
        $stmt = $conn->prepare($sql);
        $stmt->execute($params);
        $app = $stmt->fetch(PDO::FETCH_ASSOC);
        if (
            !$app || !is_string($app['offer_letter_key'] ?? null) ||
            !PrivateMedia::owned('offer_letters', $app['offer_letter_key'], (string)$app['candidate_id'])
        ) {
            return $response->withStatus(404)->withHeader('Cache-Control', 'no-store');
        }
        return PrivateMedia::deliver($conn, $response, 'offer_letters', $app['offer_letter_key']);
    }

    public static function canIssue(string $status): bool
    {
        return in_array($status, ['Interview','1st Round Interview','2nd Round Interview','3rd Round Interview',
            'Final Round Interview','Selected'], true);
    }
}
