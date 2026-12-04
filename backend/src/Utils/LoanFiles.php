<?php

namespace App\Utils;

use PDO;
use Psr\Http\Message\ResponseInterface as Response;

final class LoanFiles
{
    public const SLOTS = ['applicant_photo','co_applicant_photo','guarantor_1_photo','guarantor_2_photo',
        'guarantor_3_photo'];
    public static function json($value): array
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }
        return is_array($value) ? $value : [];
    }
    public static function requiredSlots(array $form): array
    {
        $slots = ['applicant_photo'];
        if (($form['has_co_applicant'] ?? null) === 'Yes' || trim((string)($form['co_applicant_name'] ?? '')) !== '') {
            $slots[] = 'co_applicant_photo';
        }
        for ($i = 1; $i <= 3; $i++) {
            if (trim((string)($form['guarantor_' . $i . '_name'] ?? '')) !== '') {
                $slots[] = 'guarantor_' . $i . '_photo';
            }
        }
        return $slots;
    }
    private static function version(string $bucket, string $id, $key): ?string
    {
        return is_string($key) && PrivateMedia::owned($bucket, $key, $id) && str_ends_with($key, '.webp')
            ? pathinfo($key, PATHINFO_FILENAME) : null;
    }
    public static function presentDocument(string $id, string $slot, $key): ?array
    {
        $v = self::version('loan_documents', $id, $key);
        if ($v === null || !in_array($slot, self::SLOTS, true)) {
            return null;
        }
        return ['url' => "/api/media/loan-applications/$id/documents/$slot/$v",'slot_key' => $slot];
    }
    public static function signaturePath(string $id, $key): ?string
    {
        $v = self::version('loan_signatures', $id, $key);
        return $v === null ? null : "/api/media/loan-applications/$id/signature/$v";
    }
    public static function presentSignatures(string $id, $raw): array
    {
        $path = self::signaturePath($id, self::json($raw)['Origination'] ?? null);
        return $path === null ? [] : ['Origination' => $path];
    }
    public static function hasTransferred(array $row): bool
    {
        if (
            !self::signaturePath((string)($row['id'] ?? ''), self::json($row['signatures'] ?? null)['Origination']
            ?? null)
        ) {
            return false;
        }
        foreach (self::json($row['form_data'] ?? null)['timeline'] ?? [] as $event) {
            if (is_array($event) && ($event['stage'] ?? '') === 'Branch Operations') {
                return true;
            }
        }
        return false;
    }
    public static function editable(array $row): bool
    {
        return ($row['status'] ?? '') === 'Created' && !self::hasTransferred($row);
    }
    public static function presentRow(array $row): array
    {
        $id = (string)$row['id'];
        $form = self::json($row['form_data'] ?? null);
        unset($form['documents'], $form['signatures']);
        $signature = self::presentSignatures($id, $row['signatures'] ?? null);
        if (is_array($form['timeline'] ?? null)) {
            foreach ($form['timeline'] as &$event) {
                if (is_array($event)) {
                    unset($event['signature']);
                    if (($event['stage'] ?? '') === 'Branch Operations' && isset($signature['Origination'])) {
                        $event['signature'] = $signature['Origination'];
                    }
                }
            }
            unset($event);
        }
        $row['form_data'] = $form;
        $row['signatures'] = $signature;
        return $row;
    }
    public static function findOwned(PDO $conn, string $identifier, object $actor, bool $lock = false): ?array
    {
        $stmt = $conn->prepare((
            'SELECT id, application_id, lead_id, status, form_data, branch, created_by, signatures '
            . 'FROM public.loan_applications WHERE (id::text = ? OR application_id = ?) AND '
            . '(created_by=? OR ? = \'admin\') ORDER BY created_at DESC LIMIT 1'
        ) . ($lock ? ' FOR UPDATE' : ''));
        $stmt->execute([$identifier,$identifier,$actor->id,$actor->role]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
    public static function canRead(PDO $conn, object $actor, array $row): bool
    {
        if (($actor->role ?? '') === 'admin') {
            return true;
        }
        if (($actor->role ?? '') !== 'employee') {
            return false;
        }
        if (
            (string)($row['created_by'] ?? '') === $actor->id && AccessPolicy::hasFeature(
                $conn,
                $actor,
                'loanOrigination'
            )
        ) {
            return true;
        }
        if (!AccessPolicy::hasFeature($conn, $actor, 'branchOperations') || !self::hasTransferred($row)) {
            return false;
        }
        $branch = AccessPolicy::branch($conn, $actor->id);
        return $branch !== null && $branch === (string)($row['branch'] ?? '');
    }
    public static function readable(PDO $conn, string $id, object $actor): ?array
    {
        $stmt = $conn->prepare((
            'SELECT id,status,form_data,branch,created_by,signatures FROM public.loan_applications '
            . 'WHERE id::text=?'
        ));
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row && self::canRead($conn, $actor, $row) ? $row : null;
    }
    public static function jsonResponse(Response $response, int $status, array $body): Response
    {
        return ApiResponse::json($response, $status, $body, JSON_UNESCAPED_SLASHES);
    }
}
