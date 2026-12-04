<?php

namespace App\Utils;

use PDO;

final class AccessPolicy
{
    private const FEATURES = ['employees' => 'canEmployees','assets' => 'canAssets','attendance' => 'canAttendance',
        'leave' => 'canLeave','payroll' => 'canPayroll','expenses' => 'canExpenses','recruitment' =>
        'canRecruitment','loanOrigination' => 'canLoanOrigination','salesOrigination' => 'canSalesOrigination',
        'branchOperations' => 'canBranchOperations','adminAssessments' => 'canAdminAssessments'];

    public static function hasFeature(PDO $conn, object $actor, string $feature): bool
    {
        if (!isset(self::FEATURES[$feature])) {
            return false;
        }
        if (($actor->role ?? '') === 'admin') {
            return true;
        }
        if (($actor->role ?? '') !== 'employee' || empty($actor->id)) {
            return false;
        }
        $col = self::FEATURES[$feature];
        $stmt = $conn->prepare('SELECT "' . $col . '" FROM public.user_feature_access WHERE "userId"=?');
        $stmt->execute([$actor->id]);
        return in_array($stmt->fetchColumn(), [true,1,'1','t','true'], true);
    }

    public static function hasAnyFeature(PDO $conn, object $actor, array $features): bool
    {
        foreach ($features as $feature) {
            if (self::hasFeature($conn, $actor, $feature)) {
                return true;
            }
        }
        return false;
    }

    public static function branch(PDO $conn, string $uid): ?string
    {
        $stmt = $conn->prepare((
            'SELECT e.branch::text FROM public.employee e JOIN public.users u ON u.id=e."userId" WHERE '
            . 'u.id::text=? AND u."isActive"=true'
        ));
        $stmt->execute([$uid]);
        $branch = $stmt->fetchColumn();
        return is_string($branch) && $branch !== '' ? $branch : null;
    }

    public static function canAssign(PDO $conn, object $actor, string $target): bool
    {
        if ($target === ($actor->id ?? '')) {
            return true;
        }
        if (!self::hasFeature($conn, $actor, 'branchOperations')) {
            return false;
        }
        $branch = self::branch($conn, (string)$actor->id);
        return $branch !== null && $branch === self::branch($conn, $target);
    }

    public static function canManageActivity(PDO $conn, object $actor, array $row): bool
    {
        if (in_array($actor->id, [$row['created_by'] ?? null,$row['assigned_to'] ?? null], true)) {
            return true;
        }
        if (!self::hasFeature($conn, $actor, 'branchOperations')) {
            return false;
        }
        $branch = self::branch($conn, (string)$actor->id);
        if (!$branch) {
            return false;
        }
        foreach (['created_by','assigned_to'] as $field) {
            if (!empty($row[$field]) && self::branch($conn, (string)$row[$field]) === $branch) {
                return true;
            }
        }
        return false;
    }
}
