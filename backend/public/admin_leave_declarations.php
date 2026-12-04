<?php

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use App\Middleware\AuthMiddleware;
use App\Config\Database;

function queueLeaveEmail($conn, $empId, $leaveType, $startDate, $endDate, $status)
{
    $stmtEmp = $conn->prepare('SELECT "firstName", "lastName", email FROM users WHERE id = ?');
    $stmtEmp->execute([$empId]);
    $employee = $stmtEmp->fetch(PDO::FETCH_ASSOC);

    if ($employee && !empty($employee['email'])) {
        $templatePath = __DIR__ . '/../src/Templates/leave_email.html';
        if (file_exists($templatePath)) {
            $emailContent = file_get_contents($templatePath);
            $frontendUrl = rtrim($_ENV['FRONTEND_URL'] ?? '', '/');
            $dashboardLink = !empty($frontendUrl) ? ($frontendUrl . '/employee/leaves') : '/employee/leaves';

            $employeeName = trim(($employee['firstName'] ?? '') . ' ' . ($employee['lastName'] ?? ''));
            $emailContent = str_replace('{{employeeName}}', htmlspecialchars($employeeName), $emailContent);
            $emailContent = str_replace('{{status}}', htmlspecialchars(ucfirst($status)), $emailContent);
            $emailContent = str_replace('{{leaveType}}', htmlspecialchars(ucfirst($leaveType)), $emailContent);
            $emailContent = str_replace('{{startDate}}', date('F j, Y', strtotime($startDate)), $emailContent);
            $emailContent = str_replace('{{endDate}}', date('F j, Y', strtotime($endDate)), $emailContent);
            $emailContent = str_replace('{{dashboardLink}}', htmlspecialchars($dashboardLink), $emailContent);
            $emailContent = str_replace('{{currentYear}}', date('Y'), $emailContent);

            $subject = "Leave Request " . ucfirst($status);
            $stmtQueue = $conn->prepare('INSERT INTO email_queue (to_email, subject, body) VALUES (?, ?, ?)');
            $stmtQueue->execute([$employee['email'], $subject, $emailContent]);
        }
    }
}

function insertSandwichLeave($conn, $employeeId, $dateStr, $adminId)
{
    $stmtCheck = $conn->prepare((
        'SELECT id FROM leaves WHERE "employeeId" = ? AND CAST("startDate" AS DATE) <= ? AND '
        . 'CAST("endDate" AS DATE) >= ? AND status ILIKE \'approved\''
    ));
    $stmtCheck->execute([$employeeId, $dateStr, $dateStr]);
    if ($stmtCheck->fetchColumn()) {
        return;
    }

    $stmtInsert = $conn->prepare('
        INSERT INTO leaves ("employeeId", "leaveType", "startDate", "endDate", days, reason, status, "approvedBy")
        VALUES (?, \'unpaid\', ?, ?, 1, \'Sandwich Policy\', \'approved\', ?)
        RETURNING id
    ');
    $stmtInsert->execute([$employeeId, $dateStr, $dateStr, $adminId]);

    $conn->prepare('UPDATE leave_balances SET "unpaidUsed" = "unpaidUsed" + 1 WHERE "employeeId" = ?')->execute([
        $employeeId]);

    $stmtAtt = $conn->prepare((
        "\n        INSERT INTO attendance (\"employeeId\", \"date\", status, hours, \"isRegularized\", "
        . "\"checkIn\", \"checkOut\")\n        VALUES (?, ?, 'sandwich leave', 0, false, null, null)\n   "
        . "     ON CONFLICT (\"employeeId\", \"date\") \n        DO UPDATE SET status = 'sandwich "
        . "leave', hours = 0, \"isRegularized\" = false, \"checkIn\" = null, \"checkOut\" = null\n    "
    ));
    $stmtAtt->execute([$employeeId, $dateStr]);
}

function applySandwichPolicy($conn, $employeeId, $startDate, $endDate, $adminId)
{
    $weekOffDays = getEmployeeWeekOffDays($conn, $employeeId);
    $holidaysMap = getActiveHolidaysMap($conn);

    // Prepare stmtLeave once outside loops instead of preparing repeatedly inside loops
    $stmtLeave = $conn->prepare((
        'SELECT COUNT(*) FROM leaves WHERE "employeeId" = ? AND CAST("startDate" AS DATE) <= ? AND '
        . 'CAST("endDate" AS DATE) >= ? AND status ILIKE \'approved\''
    ));

    // Backward check
    $prevDate = strtotime('-1 day', strtotime($startDate));
    $sandwichedBefore = [];
    while (true) {
        $dateStr = date('Y-m-d', $prevDate);
        $dayName = strtolower(date('l', $prevDate));

        $isWeekend = in_array($dayName, $weekOffDays);
        $isHoliday = isset($holidaysMap[$dateStr]);

        if ($isWeekend || $isHoliday) {
            $sandwichedBefore[] = $dateStr;
            $prevDate = strtotime('-1 day', $prevDate);
        } else {
            $stmtLeave->execute([$employeeId, $dateStr, $dateStr]);
            if ($stmtLeave->fetchColumn() > 0 && count($sandwichedBefore) > 0) {
                foreach ($sandwichedBefore as $sd) {
                    insertSandwichLeave($conn, $employeeId, $sd, $adminId);
                }
            }
            break;
        }
    }

    // Forward check
    $nextDate = strtotime('+1 day', strtotime($endDate));
    $sandwichedAfter = [];
    while (true) {
        $dateStr = date('Y-m-d', $nextDate);
        $dayName = strtolower(date('l', $nextDate));

        $isWeekend = in_array($dayName, $weekOffDays);
        $isHoliday = isset($holidaysMap[$dateStr]);

        if ($isWeekend || $isHoliday) {
            $sandwichedAfter[] = $dateStr;
            $nextDate = strtotime('+1 day', $nextDate);
        } else {
            $stmtLeave->execute([$employeeId, $dateStr, $dateStr]);
            if ($stmtLeave->fetchColumn() > 0 && count($sandwichedAfter) > 0) {
                foreach ($sandwichedAfter as $sd) {
                    insertSandwichLeave($conn, $employeeId, $sd, $adminId);
                }
            }
            break;
        }
    }

    // Inner check (for blocks spanning over weekends)
    $currentDate = strtotime($startDate);
    $endDateTime = strtotime($endDate);
    while ($currentDate <= $endDateTime) {
        $dateStr = date('Y-m-d', $currentDate);
        $dayName = strtolower(date('l', $currentDate));

        $isWeekend = in_array($dayName, $weekOffDays);
        $isHoliday = isset($holidaysMap[$dateStr]);

        if ($isWeekend || $isHoliday) {
            insertSandwichLeave($conn, $employeeId, $dateStr, $adminId);
        }
        $currentDate = strtotime('+1 day', $currentDate);
    }
}
