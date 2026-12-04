<?php

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use App\Middleware\AuthMiddleware;
use App\Config\Database;

require_once __DIR__ . '/admin_chatbot_declarations.php';

/** @var \Slim\App $app */
$app->post('/api/admin/chatbot/query', function (Request $request, Response $response, $args) {
    $user = $request->getAttribute('user');

    if ($user->role !== 'admin') {
        $response->getBody()->write(json_encode(['error' => 'Unauthorized access']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(403);
    }

    $body = (array)$request->getParsedBody();
    $message = trim($body['message'] ?? '');
    $history = is_array($body['history'] ?? null) ? $body['history'] : [];

    if (empty($message)) {
        $response->getBody()->write(json_encode(['error' => 'Message is required']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    }

    $db = new Database();
    $conn = $db->getConnection();

    if (!$conn) {
        $response->getBody()->write(json_encode(['error' => 'Database connection unavailable']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(503);
    }

    // =========================================================================
    // 1. EMPLOYEES: Full details from Admin Employees page
    // =========================================================================
    $employees = [];
    try {
        $empStmt = $conn->query((
            "\n            SELECT e.branch, e.department, e.email, e.\"employeeId\", "
            . 'e."employmentType", e."firstName", e."joinDate", e."lastName", e.phone, e.position, '
            . "e.salary, e.\"shiftTime\", e.status, e.\"workEmail\",\n                   b.name as "
            . "\"branchName\",\n                   m.\"firstName\" as \"managerFirstName\", "
            . "m.\"lastName\" as \"managerLastName\", m.email as \"managerEmail\"\n            FROM "
            . "employee e\n            LEFT JOIN employee m ON e.\"managerId\" = m.id\n            LEFT "
            . "JOIN branches b ON b.id = e.branch\n            ORDER BY e.\"firstName\" ASC, "
            . "e.\"lastName\" ASC\n        "
        ));
        $employees = $empStmt ? $empStmt->fetchAll(PDO::FETCH_ASSOC) : [];
    } catch (\Throwable $t) {
    }

    // =========================================================================
    // 2. ATTENDANCE: Today\'s stats & recent logs from Admin Attendance page
    // =========================================================================
    $attStats = ['present_today' => 0, 'leave_today' => 0, 'late_today' => 0, 'total_today' => 0];
    $todayAttendanceLogs = [];
    try {
        $attStmt = $conn->query("
            SELECT 
                COUNT(*) as total_today,
                SUM(CASE WHEN LOWER(TRIM(status)) LIKE 'present%' THEN 1 ELSE 0 END) as present_today,
                SUM(CASE WHEN LOWER(TRIM(status)) LIKE '%leave%' THEN 1 ELSE 0 END) as leave_today,
                SUM(CASE WHEN LOWER(TRIM(status)) LIKE '%late%' THEN 1 ELSE 0 END) as late_today
            FROM attendance
            WHERE date = CURRENT_DATE
        ");
        if ($attStmt) {
            $row = $attStmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $attStats['total_today'] = (int)($row['total_today'] ?? 0);
                $attStats['present_today'] = (int)($row['present_today'] ?? 0);
                $attStats['leave_today'] = (int)($row['leave_today'] ?? 0);
                $attStats['late_today'] = (int)($row['late_today'] ?? 0);
            }
        }

        $logsStmt = $conn->query('
            SELECT a.status, a."checkIn", a."checkOut", a.hours,
                   e."firstName", e."lastName", e."employeeId"
            FROM attendance a
            JOIN employee e ON a."employeeId" = e."userId"
            WHERE a.date = CURRENT_DATE
            ORDER BY a."checkIn" DESC NULLS LAST
            LIMIT 15
        ');
        $todayAttendanceLogs = $logsStmt ? $logsStmt->fetchAll(PDO::FETCH_ASSOC) : [];
    } catch (\Throwable $t) {
    }

    // =========================================================================
    // 3. LEAVES: Requests & status from Admin Leaves page
    // =========================================================================
    $leaveStats = ['total' => 0, 'pending' => 0, 'approved' => 0, 'rejected' => 0];
    $recentLeaves = [];
    try {
        $leaveSummaryStmt = $conn->query("
            SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN LOWER(TRIM(status)) = 'pending' THEN 1 ELSE 0 END) as pending,
                SUM(CASE WHEN LOWER(TRIM(status)) = 'approved' THEN 1 ELSE 0 END) as approved,
                SUM(CASE WHEN LOWER(TRIM(status)) = 'rejected' THEN 1 ELSE 0 END) as rejected
            FROM leaves
        ");
        if ($leaveSummaryStmt) {
            $lRow = $leaveSummaryStmt->fetch(PDO::FETCH_ASSOC);
            if ($lRow) {
                $leaveStats['total'] = (int)($lRow['total'] ?? 0);
                $leaveStats['pending'] = (int)($lRow['pending'] ?? 0);
                $leaveStats['approved'] = (int)($lRow['approved'] ?? 0);
                $leaveStats['rejected'] = (int)($lRow['rejected'] ?? 0);
            }
        }

        $recentLeavesStmt = $conn->query('
            SELECT l.id, l."leaveType", l."startDate", l."endDate", l.days, l.reason, l.status, l."appliedDate",
                   e."firstName", e."lastName", e."employeeId"
            FROM leaves l
            LEFT JOIN employee e ON l."employeeId" = e."userId"
            ORDER BY (CASE WHEN LOWER(TRIM(l.status)) = \'pending\' THEN 0 ELSE 1 END), l."appliedDate" DESC
            LIMIT 10
        ');
        $recentLeaves = $recentLeavesStmt ? $recentLeavesStmt->fetchAll(PDO::FETCH_ASSOC) : [];
    } catch (\Throwable $t) {
    }

    // =========================================================================
    // 4. EXPENSES: Claims & amounts from Admin Expenses page
    // =========================================================================
    $expenseStats = ['totalAmount' => 0, 'totalCount' => 0, 'pendingAmount' => 0, 'pendingCount' => 0,
        'approvedAmount' => 0, 'approvedCount' => 0];
    $recentExpenses = [];
    try {
        $expStmt = $conn->query("
            SELECT 
                COALESCE(SUM(amount), 0) as total_amount,
                COUNT(*) as total_count,
                COALESCE(SUM(CASE WHEN LOWER(TRIM(status)) = 'pending' THEN amount ELSE 0 END), 0) as pending_amount,
                COALESCE(COUNT(CASE WHEN LOWER(TRIM(status)) = 'pending' THEN 1 END), 0) as pending_count,
                COALESCE(SUM(CASE WHEN LOWER(TRIM(status)) = 'approved' THEN amount ELSE 0 END), 0) as approved_amount,
                COALESCE(COUNT(CASE WHEN LOWER(TRIM(status)) = 'approved' THEN 1 END), 0) as approved_count
            FROM expenses
        ");
        if ($expStmt) {
            $eRow = $expStmt->fetch(PDO::FETCH_ASSOC);
            if ($eRow) {
                $expenseStats['totalAmount'] = (float)$eRow['total_amount'];
                $expenseStats['totalCount'] = (int)$eRow['total_count'];
                $expenseStats['pendingAmount'] = (float)$eRow['pending_amount'];
                $expenseStats['pendingCount'] = (int)$eRow['pending_count'];
                $expenseStats['approvedAmount'] = (float)$eRow['approved_amount'];
                $expenseStats['approvedCount'] = (int)$eRow['approved_count'];
            }
        }

        $recentExpStmt = $conn->query('
            SELECT ex.title, ex.amount, ex.category, ex.status, ex.created_at,
                   e."firstName", e."lastName", e."employeeId"
            FROM expenses ex
            LEFT JOIN employee e ON ex.user_id = e."userId"
            ORDER BY ex.created_at DESC
            LIMIT 10
        ');
        $recentExpenses = $recentExpStmt ? $recentExpStmt->fetchAll(PDO::FETCH_ASSOC) : [];
    } catch (\Throwable $t) {
    }

    // =========================================================================
    // 5. ASSETS: Inventory & allocations from Admin Assets page
    // =========================================================================
    $assetStats = ['total' => 0, 'available' => 0, 'assigned' => 0, 'maintenance' => 0];
    $assetsList = [];
    try {
        $assetStmt = $conn->query("
            SELECT 
                COUNT(*) as total,
                COALESCE(COUNT(CASE WHEN LOWER(TRIM(status)) = 'available' THEN 1 END), 0) as available,
                COALESCE(COUNT(CASE WHEN LOWER(TRIM(status)) = 'assigned' THEN 1 END), 0) as assigned,
                COALESCE(COUNT(CASE WHEN LOWER(TRIM(status)) = 'maintenance' THEN 1 END), 0) as maintenance
            FROM assets
        ");
        if ($assetStmt) {
            $aRow = $assetStmt->fetch(PDO::FETCH_ASSOC);
            if ($aRow) {
                $assetStats['total'] = (int)$aRow['total'];
                $assetStats['available'] = (int)$aRow['available'];
                $assetStats['assigned'] = (int)$aRow['assigned'];
                $assetStats['maintenance'] = (int)$aRow['maintenance'];
            }
        }

        $listAssetStmt = $conn->query('
            SELECT a.name, a.category, a.serial_number, a.status,
                   e."firstName", e."lastName", e."employeeId"
            FROM assets a
            LEFT JOIN employee e ON (a.assigned_to = e."userId" OR a.assigned_to = e.id::text)
            ORDER BY a.name ASC
            LIMIT 20
        ');
        $assetsList = $listAssetStmt ? $listAssetStmt->fetchAll(PDO::FETCH_ASSOC) : [];
    } catch (\Throwable $t) {
    }

    // =========================================================================
    // 6. PAYROLL: Overview from Admin Payroll page
    // =========================================================================
    $payrollStats = ['total_payslips' => 0, 'total_net_payroll' => 0, 'paid_count' => 0, 'pending_count' => 0];
    $recentPayslips = [];
    try {
        $payStmt = $conn->query("
            SELECT 
                COUNT(*) as total_payslips,
                COALESCE(SUM(\"netSalary\"), 0) as total_net_payroll,
                COALESCE(COUNT(CASE WHEN LOWER(TRIM(status)) = 'paid' THEN 1 END), 0) as paid_count,
                COALESCE(COUNT(CASE WHEN LOWER(TRIM(status)) = 'pending' THEN 1 END), 0) as pending_count
            FROM payslips
        ");
        if ($payStmt) {
            $pRow = $payStmt->fetch(PDO::FETCH_ASSOC);
            if ($pRow) {
                $payrollStats['total_payslips'] = (int)$pRow['total_payslips'];
                $payrollStats['total_net_payroll'] = (float)$pRow['total_net_payroll'];
                $payrollStats['paid_count'] = (int)$pRow['paid_count'];
                $payrollStats['pending_count'] = (int)$pRow['pending_count'];
            }
        }

        $recentPayStmt = $conn->query('
            SELECT p.month, p.year, p."netSalary", p.status,
                   e."firstName", e."lastName", e."employeeId"
            FROM payslips p
            LEFT JOIN employee e ON p."employeeId" = e."userId"
            ORDER BY p.year DESC, p.month DESC
            LIMIT 10
        ');
        $recentPayslips = $recentPayStmt ? $recentPayStmt->fetchAll(PDO::FETCH_ASSOC) : [];
    } catch (\Throwable $t) {
    }

    // =========================================================================
    // 7. HOLIDAYS: Upcoming dates from Admin Holidays page
    // =========================================================================
    $upcomingHolidays = [];
    try {
        $holStmt = $conn->query('
            SELECT "holidayDate", "holidayName"
            FROM company_holidays
            WHERE "isActive" = 1 AND "holidayDate" >= CURRENT_DATE
            ORDER BY "holidayDate" ASC
            LIMIT 10
        ');
        $upcomingHolidays = $holStmt ? $holStmt->fetchAll(PDO::FETCH_ASSOC) : [];
    } catch (\Throwable $t) {
    }

    // =========================================================================
    // 8. RECRUITMENT & CANDIDATES: From Admin Recruitment page
    // =========================================================================
    $candidates = [];
    try {
        $candStmt = $conn->query("
            SELECT id, \"firstName\", \"lastName\", email, role, created_at
            FROM users
            WHERE role = 'candidate'
            ORDER BY created_at DESC
            LIMIT 15
        ");
        $candidates = $candStmt ? $candStmt->fetchAll(PDO::FETCH_ASSOC) : [];
    } catch (\Throwable $t) {
    }

    // =========================================================================
    // 9. ASSESSMENTS & TRAININGS: From Admin Assessments & Training pages
    // =========================================================================
    $assessments = [];
    try {
        $assStmt = $conn->query('
            SELECT id, title, department, duration_minutes, questions_count, is_active
            FROM assessments
            ORDER BY created_at DESC
            LIMIT 10
        ');
        $assessments = $assStmt ? $assStmt->fetchAll(PDO::FETCH_ASSOC) : [];
    } catch (\Throwable $t) {
    }

    $trainingVideos = [];
    try {
        $trainStmt = $conn->query('
            SELECT id, title, category, duration, is_active
            FROM training_videos
            ORDER BY created_at DESC
            LIMIT 10
        ');
        $trainingVideos = $trainStmt ? $trainStmt->fetchAll(PDO::FETCH_ASSOC) : [];
    } catch (\Throwable $t) {
    }

    // =========================================================================
    // 10. AUDIT LOGS: Recent admin operations from Admin Audit page
    // =========================================================================
    $auditLogs = [];
    try {
        $auditStmt = $conn->query('
            SELECT timestamp, action_type, actor_name, entity_type, new_values
            FROM audit_logs
            ORDER BY timestamp DESC
            LIMIT 8
        ');
        $auditLogs = $auditStmt ? $auditStmt->fetchAll(PDO::FETCH_ASSOC) : [];
    } catch (\Throwable $t) {
    }

    // =========================================================================
    // 11. BUSINESS APPS: Loans & Sales stats
    // =========================================================================
    $businessAppsStats = ['loans' => 0, 'sales' => 0];
    try {
        $loanStmt = $conn->query('SELECT COUNT(*) FROM loan_leads');
        if ($loanStmt) {
            $businessAppsStats['loans'] = (int)$loanStmt->fetchColumn();
        }
        $saleStmt = $conn->query('SELECT COUNT(*) FROM sales_leads');
        if ($saleStmt) {
            $businessAppsStats['sales'] = (int)$saleStmt->fetchColumn();
        }
    } catch (\Throwable $t) {
    }

    // Bundle all module data
    $adminData = [
        'employees' => $employees,
        'attendanceStats' => $attStats,
        'todayAttendanceLogs' => $todayAttendanceLogs,
        'leaveStats' => $leaveStats,
        'recentLeaves' => $recentLeaves,
        'expenseStats' => $expenseStats,
        'recentExpenses' => $recentExpenses,
        'assetStats' => $assetStats,
        'assetsList' => $assetsList,
        'payrollStats' => $payrollStats,
        'recentPayslips' => $recentPayslips,
        'upcomingHolidays' => $upcomingHolidays,
        'candidates' => $candidates,
        'assessments' => $assessments,
        'trainingVideos' => $trainingVideos,
        'auditLogs' => $auditLogs,
        'businessApps' => $businessAppsStats
    ];

    // HR records and chat history must remain inside the application.
    $aiResponseText = fallbackAdminLocalRuleEngine($message, $adminData);

    $suggestedActions = [
        "List all active employees",
        "Attendance today",
        "Pending leave requests",
        "Expense claims overview",
        "Company assets status",
        "Show salaries & payroll"
    ];

    $response->getBody()->write(json_encode([
        'response' => $aiResponseText,
        'suggested_actions' => array_slice($suggestedActions, 0, 5)
    ]));
    return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
})->add(new AuthMiddleware(['admin']));

/**
 * Universal fallback rule engine for Admin queries.
 * Integrates live data queries across ALL admin pages:
 * - Employees & Headcount
 * - Attendance & Today's punches
 * - Leaves & Approvals
 * - Expenses & Claims
 * - Assets & Device Allocation
 * - Payroll & Payslips
 * - Company Holidays
 * - Recruitment & Candidates
 * - Assessments & Training
 * - Audit Logs & Activity
 */
