<?php

declare(strict_types=1);

namespace App\Services;

use App\Utils\LoanFiles;
use PDO;

/**
 * Read documents for application rows already authorized by the caller.
 * Only the application UUID is used; never fall back to a lead ID.
 */
final class LoanDocuments
{
    public static function fetch(PDO $connection, string $applicationId): array
    {
        if ($applicationId === '') {
            return [];
        }

        $stmt = $connection->prepare(
            'SELECT slot_key, url FROM public.loan_documents
             WHERE application_id = ? ORDER BY created_at ASC'
        );
        $stmt->execute([$applicationId]);

        return self::present($applicationId, $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public static function batch(PDO $connection, array $rows): array
    {
        $ids = [];
        foreach ($rows as $row) {
            if (!empty($row['id'])) {
                $ids[(string) $row['id']] = true;
            }
        }
        $ids = array_keys($ids);
        if ($ids === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $connection->prepare(
            "SELECT application_id, slot_key, url, created_at
             FROM public.loan_documents
             WHERE application_id IN ($placeholders)
             ORDER BY created_at ASC"
        );
        $stmt->execute($ids);

        $grouped = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $document) {
            $grouped[$document['application_id']][] = $document;
        }
        return $grouped;
    }

    public static function resolve(array $grouped, string $applicationId): array
    {
        $rows = $grouped[$applicationId] ?? [];
        // Preserve legacy ordering and last valid document per slot.
        usort(
            $rows,
            static fn (array $a, array $b): int => strtotime($a['created_at']) <=> strtotime($b['created_at'])
        );
        return self::present($applicationId, $rows);
    }

    private static function present(string $applicationId, array $rows): array
    {
        $documents = [];
        foreach ($rows as $row) {
            $document = LoanFiles::presentDocument($applicationId, $row['slot_key'], $row['url']);
            if ($document !== null) {
                $documents[$row['slot_key']] = $document;
            }
        }
        return $documents;
    }
}
