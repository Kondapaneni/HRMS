<?php

use App\Middleware\AuthMiddleware;
use App\Config\Database;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\ResponseInterface as Response;

function logAttendanceAudit($conn, $userId, $action, $entityType, $entityId, $oldValue, $newValue, $description)
{
    // Audit table does not exist in the database, ignoring to prevent transaction aborts.
    return;
}

function applyShiftStatusModifiers($baseStatus, $checkIn, $checkOut, $shiftLabel, $shiftTimesMap)
{
    // The status is now stored correctly in the database on punch/regularize.
    return $baseStatus;
}

function getShiftTimesMap($conn)
{
    $stmtShifts = $conn->query('SELECT id, "shiftLabel", "startTime", "endTime" FROM shift_times');
    $shifts = $stmtShifts->fetchAll(PDO::FETCH_ASSOC);
    $shiftTimesMap = [];
    foreach ($shifts as $s) {
        $shiftTimesMap[$s['shiftLabel']] = $s;
    }
    return $shiftTimesMap;
}

function getNextLeaveWorkingDate($conn, $employeeId, $dateStr)
{
    $current = strtotime('+1 day', strtotime($dateStr));
    $weekOffDays = getEmployeeWeekOffDays($conn, $employeeId);
    $holidaysMap = getActiveHolidaysMap($conn);

    while (true) {
        $date = date('Y-m-d', $current);
        $dayName = strtolower(date('l', $current));

        $isWeekend = in_array($dayName, $weekOffDays);
        if ($isWeekend) {
            $current = strtotime('+1 day', $current);
            continue;
        }

        $isHoliday = isset($holidaysMap[$date]);
        if ($isHoliday) {
            $current = strtotime('+1 day', $current);
            continue;
        }

        return $date;
    }
}

function getPreviousLeaveWorkingDate($conn, $employeeId, $dateStr)
{
    $current = strtotime('-1 day', strtotime($dateStr));
    $weekOffDays = getEmployeeWeekOffDays($conn, $employeeId);
    $holidaysMap = getActiveHolidaysMap($conn);

    while (true) {
        $date = date('Y-m-d', $current);
        $dayName = strtolower(date('l', $current));

        $isWeekend = in_array($dayName, $weekOffDays);
        if ($isWeekend) {
            $current = strtotime('-1 day', $current);
            continue;
        }

        $isHoliday = isset($holidaysMap[$date]);
        if ($isHoliday) {
            $current = strtotime('-1 day', $current);
            continue;
        }

        return $date;
    }
}

function calculateWorkingDaysBetween($conn, $employeeId, $startDate, $endDate)
{
    if ($startDate > $endDate) {
        return 0;
    }

    $weekOffDays = getEmployeeWeekOffDays($conn, $employeeId);
    $holidaysMap = getActiveHolidaysMap($conn);

    $current = strtotime($startDate);
    $end = strtotime($endDate);
    $days = 0;

    while ($current <= $end) {
        $date = date('Y-m-d', $current);
        $dayName = strtolower(date('l', $current));

        $isWeekend = in_array($dayName, $weekOffDays);
        $isHoliday = isset($holidaysMap[$date]);

        if (!$isWeekend && !$isHoliday) {
            $days++;
        }
        $current = strtotime('+1 day', $current);
    }
    return $days;
}

function generateUUIDv4()
{
    return sprintf(
        '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
        mt_rand(0, 0xffff),
        mt_rand(0, 0xffff),
        mt_rand(
            0,
            0xffff
        ),
        mt_rand(0, 0x0fff) | 0x4000,
        mt_rand(0, 0x3fff) | 0x8000,
        mt_rand(0, 0xffff),
        mt_rand(0, 0xffff),
        mt_rand(0, 0xffff)
    );
}

function adjustApprovedLeaveRecordForDate($conn, $employeeId, $date, $adminId)
{
    // Check if it's a weekend or holiday, if so, no leave deduction anyway
    $weekOffDays = getEmployeeWeekOffDays($conn, $employeeId);
    $dayName = strtolower(date('l', strtotime($date)));
    if (in_array($dayName, $weekOffDays)) {
        return true;
    }

    $holidaysMap = getActiveHolidaysMap($conn);
    if (isset($holidaysMap[$date])) {
        return true;
    }

    $stmtFindLeave = $conn->prepare((
        'SELECT id, "employeeId", "leaveType", "startDate", "endDate", days, reason, status, '
        . '"appliedDate", "approvedBy" FROM leaves WHERE "employeeId" = ? AND CAST("startDate" AS DATE) '
        . '<= ? AND CAST("endDate" AS DATE) >= ? AND status ILIKE \'approved\''
    ));
    $stmtFindLeave->execute([$employeeId, $date, $date]);
    $leave = $stmtFindLeave->fetch(PDO::FETCH_ASSOC);

    if (!$leave) {
        return false;
    }

    $removedDays = 0;
    $leaveType = $leave['leaveType'];

    if ($leave['startDate'] === $leave['endDate'] && $leave['startDate'] === $date) {
        $removedDays = calculateWorkingDaysBetween($conn, $employeeId, $leave['startDate'], $leave['endDate']);
        $stmt = $conn->prepare("DELETE FROM leaves WHERE id = ?");
        $stmt->execute([$leave['id']]);
        logAttendanceAudit(
            $conn,
            $adminId,
            'delete',
            'leave',
            $leave['id'],
            $leave,
            null,
            'Deleted single-day leave to regularize attendance.'
        );
    } elseif ($leave['startDate'] === $date) {
        $removedDays = 1;
        $newStart = getNextLeaveWorkingDate($conn, $employeeId, $date);
        if ($newStart > $leave['endDate']) {
            $stmt = $conn->prepare("DELETE FROM leaves WHERE id = ?");
            $stmt->execute([$leave['id']]);
            logAttendanceAudit(
                $conn,
                $adminId,
                'delete',
                'leave',
                $leave['id'],
                $leave,
                null,
                'Deleted leave because no working days left after regularization.'
            );
        } else {
            $newDays = calculateWorkingDaysBetween($conn, $employeeId, $newStart, $leave['endDate']);
            $stmt = $conn->prepare("UPDATE leaves SET \"startDate\" = ?, days = ? WHERE id = ?");
            $stmt->execute([$newStart, $newDays, $leave['id']]);

            $newLeave = $leave;
            $newLeave['startDate'] = $newStart;
            $newLeave['days'] = $newDays;
            logAttendanceAudit(
                $conn,
                $adminId,
                'update',
                'leave',
                $leave['id'],
                $leave,
                $newLeave,
                'Adjusted leave start date to regularize attendance.'
            );
        }
    } elseif ($leave['endDate'] === $date) {
        $removedDays = 1;
        $newEnd = getPreviousLeaveWorkingDate($conn, $employeeId, $date);
        if ($newEnd < $leave['startDate']) {
            $stmt = $conn->prepare("DELETE FROM leaves WHERE id = ?");
            $stmt->execute([$leave['id']]);
            logAttendanceAudit(
                $conn,
                $adminId,
                'delete',
                'leave',
                $leave['id'],
                $leave,
                null,
                'Deleted leave because no working days left after regularization.'
            );
        } else {
            $newDays = calculateWorkingDaysBetween($conn, $employeeId, $leave['startDate'], $newEnd);
            $stmt = $conn->prepare("UPDATE leaves SET \"endDate\" = ?, days = ? WHERE id = ?");
            $stmt->execute([$newEnd, $newDays, $leave['id']]);

            $newLeave = $leave;
            $newLeave['endDate'] = $newEnd;
            $newLeave['days'] = $newDays;
            logAttendanceAudit(
                $conn,
                $adminId,
                'update',
                'leave',
                $leave['id'],
                $leave,
                $newLeave,
                'Adjusted leave end date to regularize attendance.'
            );
        }
    } else {
        $removedDays = 1;
        $oldEnd = $leave['endDate'];
        $newEnd = getPreviousLeaveWorkingDate($conn, $employeeId, $date);
        $firstDays = calculateWorkingDaysBetween($conn, $employeeId, $leave['startDate'], $newEnd);
        $stmt = $conn->prepare("UPDATE leaves SET \"endDate\" = ?, days = ? WHERE id = ?");
        $stmt->execute([$newEnd, $firstDays, $leave['id']]);

        $newLeave1 = $leave;
        $newLeave1['endDate'] = $newEnd;
        $newLeave1['days'] = $firstDays;
        logAttendanceAudit(
            $conn,
            $adminId,
            'update',
            'leave',
            $leave['id'],
            $leave,
            $newLeave1,
            'Split multi-day leave (part 1).'
        );

        $secondStart = getNextLeaveWorkingDate($conn, $employeeId, $date);
        if ($secondStart <= $oldEnd) {
            $secondDays = calculateWorkingDaysBetween($conn, $employeeId, $secondStart, $oldEnd);
            $newId = generateUUIDv4();
            $stmt = $conn->prepare((
                'INSERT INTO leaves (id, "employeeId", "leaveType", "startDate", "endDate", days, '
                . 'reason, status, "appliedDate", "approvedBy") VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            ));
            $stmt->execute([$newId, $employeeId, $leave['leaveType'], $secondStart, $oldEnd, $secondDays,
                $leave['reason'], $leave['status'], $leave['appliedDate'] ?? date('Y-m-d'), $leave['approvedBy']]);

            $stmtNewLeave = $conn->prepare((
                'SELECT id, "employeeId", "leaveType", "startDate", "endDate", days, reason, status, '
                . '"appliedDate", "approvedBy" FROM leaves WHERE id = ?'
            ));
            $stmtNewLeave->execute([$newId]);
            $newLeave2 = $stmtNewLeave->fetch(PDO::FETCH_ASSOC);
            logAttendanceAudit(
                $conn,
                $adminId,
                'create',
                'leave',
                $newId,
                null,
                $newLeave2,
                'Split multi-day leave (part 2).'
            );
        }
    }

    if ($removedDays > 0) {
        if (strtolower($leaveType) === 'paid') {
            $conn->prepare((
                'UPDATE leave_balances SET "paidUsed" = GREATEST(0, "paidUsed" - ?) WHERE "employeeId" '
                . '= ?'
            ))->execute([$removedDays, $employeeId]);
        } elseif (strtolower($leaveType) === 'unpaid') {
            $conn->prepare((
                'UPDATE leave_balances SET "unpaidUsed" = GREATEST(0, "unpaidUsed" - ?) WHERE '
                . '"employeeId" = ?'
            ))->execute([$removedDays, $employeeId]);
        }
    }

    return true;
}
