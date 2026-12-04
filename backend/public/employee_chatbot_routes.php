<?php

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use App\Middleware\AuthMiddleware;
use App\Config\Database;

require_once __DIR__ . '/employee_chatbot_declarations.php';

/** @var \Slim\App $app */
$app->post('/api/employee/chatbot/query', function (Request $request, Response $response, $args) {
    $user = $request->getAttribute('user');
    $userId = $user->id;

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

    // 1. Fetch current employee profile
    $empStmt = $conn->prepare((
        "\n        SELECT e.id, e.address, e.\"bloodGroup\", e.branch, e.\"dateOfBirth\", "
        . 'e.department, e.email, e."emergencyContact", e."emergencyPhone", e."employeeId", '
        . 'e."employmentType", e."firstName", e.gender, e."joinDate", e."lastName", e."maritalStatus", '
        . 'e."panNumber", e.phone, e.position, e.salary, e."shiftTime", e.status, e."weekOff", '
        . "e.\"workEmail\", e.\"workMode\",\n               b.name as \"branchName\",\n               "
        . 'm."firstName" as "managerFirstName", m."lastName" as "managerLastName", m.email as '
        . "\"managerEmail\"\n        FROM employee e\n        LEFT JOIN employee m ON e.\"managerId\" = "
        . "m.id\n        LEFT JOIN branches b ON b.id = e.branch\n        WHERE e.\"userId\" = ?\n       "
        . " LIMIT 1\n    "
    ));
    $empStmt->execute([$userId]);
    $employee = $empStmt->fetch(PDO::FETCH_ASSOC);

    if (!$employee) {
        $response->getBody()->write(json_encode([
            'response' => (
                'I could not find an active employee profile associated with your account. Please '
                . 'reach out to HR.'
            ),
            'suggested_actions' => []
        ]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    }

    $empInternalId = $employee['id'];

    // 2. Fetch leave balances & recent leaves
    $balStmt = $conn->prepare('
        SELECT "paidTotal", "paidUsed", "unpaidUsed"
        FROM leave_balances
        WHERE "employeeId" = ?
        LIMIT 1
    ');
    $balStmt->execute([$userId]);
    $balance = $balStmt->fetch(PDO::FETCH_ASSOC);

    $paidTotal = (int)($balance['paidTotal'] ?? 12);
    $paidUsed = (int)($balance['paidUsed'] ?? 0);
    $unpaidUsed = (int)($balance['unpaidUsed'] ?? 0);
    $paidRemaining = max(0, $paidTotal - $paidUsed);

    $leavesStmt = $conn->prepare('
        SELECT "leaveType", "startDate", "endDate", days, reason, status, "appliedDate"
        FROM leaves
        WHERE "employeeId" = ?
        ORDER BY "appliedDate" DESC, "createdAt" DESC
        LIMIT 5
    ');
    $leavesStmt->execute([$userId]);
    $recentLeaves = $leavesStmt->fetchAll(PDO::FETCH_ASSOC);

    // 3. Fetch attendance context
    $today = date('Y-m-d');
    $currentMonthStart = date('Y-m-01');
    $currentMonthEnd = date('Y-m-t');

    // Today's attendance
    $todayStmt = $conn->prepare('
        SELECT date, status, "checkIn", "checkOut", hours, "isRegularized"
        FROM attendance
        WHERE "employeeId" = ? AND date = ?
        LIMIT 1
    ');
    $todayStmt->execute([$userId, $today]);
    $todayAtt = $todayStmt->fetch(PDO::FETCH_ASSOC);

    // Current month stats
    $monthAttStmt = $conn->prepare('
        SELECT status, hours, "checkIn"
        FROM attendance
        WHERE "employeeId" = ? AND date BETWEEN ? AND ?
    ');
    $monthAttStmt->execute([$userId, $currentMonthStart, $currentMonthEnd]);
    $monthRecords = $monthAttStmt->fetchAll(PDO::FETCH_ASSOC);

    $monthPresent = 0;
    $monthLeaves = 0;
    $monthTotalHours = 0.0;
    $monthLateCount = 0;
    foreach ($monthRecords as $rec) {
        $st = strtolower($rec['status'] ?? '');
        if (str_contains($st, 'present')) {
            $monthPresent++;
            $monthTotalHours += (float)($rec['hours'] ?? 0);
            if (str_contains($st, 'late')) {
                $monthLateCount++;
            }
        } elseif (str_contains($st, 'leave')) {
            $monthLeaves++;
        }
    }

    // 4. Fetch latest payslip
    $payStmt = $conn->prepare('
        SELECT month, year, "netSalary", status, "earningsJson", "deductionsJson"
        FROM payslips
        WHERE "employeeId" = ?
        ORDER BY year DESC, month DESC
        LIMIT 1
    ');
    $payStmt->execute([$userId]);
    $latestPayslip = $payStmt->fetch(PDO::FETCH_ASSOC);

    // 5. Fetch assigned assets
    $assetStmt = $conn->prepare('
        SELECT name, category, serial_number, status
        FROM assets
        WHERE assigned_to = ? OR assigned_to = ?
    ');
    $assetStmt->execute([$userId, $empInternalId]);
    $assignedAssets = $assetStmt->fetchAll(PDO::FETCH_ASSOC);

    // 6. Fetch upcoming company holidays
    $holStmt = $conn->prepare('
        SELECT "holidayDate", "holidayName"
        FROM company_holidays
        WHERE "isActive" = 1 AND "holidayDate" >= ?
        ORDER BY "holidayDate" ASC
        LIMIT 6
    ');
    $holStmt->execute([$today]);
    $upcomingHolidays = $holStmt->fetchAll(PDO::FETCH_ASSOC);

    // 7. Fetch submitted expenses
    $expStmt = $conn->prepare('
        SELECT title, amount, category, status, created_at
        FROM expenses
        WHERE user_id = ?
        ORDER BY created_at DESC
        LIMIT 5
    ');
    $expStmt->execute([$userId]);
    $recentExpenses = $expStmt->fetchAll(PDO::FETCH_ASSOC);

    // Resolve identity labels for the local rule engine
    $fullName = trim(($employee['firstName'] ?? '') . ' ' . ($employee['lastName'] ?? ''));
    if (empty($fullName)) {
        $fullName = 'Employee';
    }

    $managerName = trim(($employee['managerFirstName'] ?? '') . ' ' . ($employee['managerLastName'] ?? ''));
    if (empty($managerName)) {
        $managerName = 'Not currently assigned';
    }

    $resolvedBranch = !empty($employee['branchName'])
        ? $employee['branchName']
        : (!empty($employee['branch']) && !preg_match('/^[0-9a-fA-F-]{36}$/', $employee['branch'])
            ? $employee['branch']
            : 'Corporate Office');

    // 8. Fetch Feature Access & Business Apps Data (if permitted)
    $userRole = $user->role ?? 'employee';
    $isAdmin = ($userRole === 'admin');

    $faStmt = $conn->prepare('
        SELECT "canAttendance", "canLeave", "canPayroll", "canExpenses", "canEmployees", "canRecruitment",
               "canAssets", "canLoanOrigination", "canSalesOrigination", "canBranchOperations", "canAdminAssessments"
        FROM user_feature_access
        WHERE "userId" = ?
        LIMIT 1
    ');
    $faStmt->execute([$userId]);
    $featureAccess = $faStmt->fetch(PDO::FETCH_ASSOC) ?: [];

    $canLoanOrigination = $isAdmin || !empty($featureAccess['canLoanOrigination']);
    $canSalesOrigination = $isAdmin || !empty($featureAccess['canSalesOrigination']);
    $canBranchOperations = $isAdmin || !empty($featureAccess['canBranchOperations']);

    // Loans Origination Data
    $userLoans = [];
    $loansStats = ['total' => 0, 'by_status' => []];
    if ($canLoanOrigination) {
        $lStmt = $conn->prepare('
            SELECT application_id, loan_type, status, form_data, created_at
            FROM public.loan_applications
            WHERE created_by = ?
            ORDER BY created_at DESC
            LIMIT 10
        ');
        $lStmt->execute([$userId]);
        $rawLoans = $lStmt->fetchAll(PDO::FETCH_ASSOC);
        $loansStats['total'] = count($rawLoans);
        foreach ($rawLoans as $l) {
            $st = $l['status'] ?: 'Draft';
            $loansStats['by_status'][$st] = ($loansStats['by_status'][$st] ?? 0) + 1;
            $fData = is_string($l['form_data']) ? json_decode($l['form_data'], true) : ($l['form_data'] ?? []);
            $userLoans[] = [
                'application_id' => $l['application_id'] ?: 'N/A',
                'applicant_name' => $fData['applicant_name'] ?? $fData['business_name'] ?? 'Applicant',
                'loan_type' => $l['loan_type'] ?: 'Loan',
                'status' => $st,
                'created_at' => substr($l['created_at'] ?? '', 0, 10)
            ];
        }
    }

    // Sales Origination Data
    $userSales = [];
    $salesStats = ['total' => 0, 'by_status' => []];
    if ($canSalesOrigination) {
        $sStmt = $conn->prepare('
            SELECT name, phone, product_type, status, created_at
            FROM public.sale_leads
            WHERE created_by = ?::uuid
            ORDER BY created_at DESC
            LIMIT 10
        ');
        $sStmt->execute([$userId]);
        $rawSales = $sStmt->fetchAll(PDO::FETCH_ASSOC);
        $salesStats['total'] = count($rawSales);
        foreach ($rawSales as $s) {
            $st = $s['status'] ?: 'New';
            $salesStats['by_status'][$st] = ($salesStats['by_status'][$st] ?? 0) + 1;
            $userSales[] = [
                'name' => $s['name'],
                'product_type' => $s['product_type'] ?: 'General Product',
                'status' => $st,
                'phone' => $s['phone'],
                'created_at' => substr($s['created_at'] ?? '', 0, 10)
            ];
        }
    }

    // Branch Operations Data
    $branchApps = [];
    $branchAppsStats = ['total' => 0, 'by_status' => []];
    if ($canBranchOperations && !empty($employee['branch'])) {
        $bStmt = $conn->prepare('
            SELECT application_id, loan_type, status, form_data, created_at
            FROM public.loan_applications
            WHERE branch = :branch
            ORDER BY created_at DESC
            LIMIT 10
        ');
        $bStmt->execute([':branch' => $employee['branch']]);
        $rawBranch = $bStmt->fetchAll(PDO::FETCH_ASSOC);
        $branchAppsStats['total'] = count($rawBranch);
        foreach ($rawBranch as $ba) {
            $st = $ba['status'] ?: 'In Review';
            $branchAppsStats['by_status'][$st] = ($branchAppsStats['by_status'][$st] ?? 0) + 1;
            $fData = is_string($ba['form_data']) ? json_decode($ba['form_data'], true) : ($ba['form_data'] ?? []);
            $branchApps[] = [
                'application_id' => $ba['application_id'] ?: 'N/A',
                'applicant_name' => $fData['applicant_name'] ?? $fData['business_name'] ?? 'Applicant',
                'loan_type' => $ba['loan_type'] ?: 'Loan',
                'status' => $st,
                'created_at' => substr($ba['created_at'] ?? '', 0, 10)
            ];
        }
    }

    // Assessments Data
    $userAssessments = [];
    try {
        $assStmt = $conn->prepare('
            SELECT a.id, a.title, a.assessment_date, a.questions_count, a.duration_minutes
            FROM assessments a
            WHERE a.status = \'Active\'
              AND (a.assigned_employee_ids @> :uidJson::jsonb OR a.assigned_employee_ids @> :empIdJson::jsonb)
            ORDER BY a.created_at DESC
            LIMIT 5
        ');
        $assStmt->execute([
            ':uidJson' => json_encode([$userId]),
            ':empIdJson' => json_encode([(string)$employee['id']])
        ]);
        $userAssessments = $assStmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (\Exception $e) {
        $userAssessments = [];
    }

    // Training Videos Data
    $userVideos = [];
    try {
        $vStmt = $conn->prepare((
            "\n            SELECT tv.id, tv.title, COALESCE(etp.completed, false) as is_completed\n    "
            . "        FROM training_videos tv\n            LEFT JOIN employee_training_progress etp ON "
            . "etp.video_id = tv.id AND (etp.user_id = :uid OR etp.employee_id = :empId)\n            "
            . 'WHERE tv.assigned_employee_ids @> :uidJson::jsonb OR tv.assigned_employee_ids @> '
            . ":empIdJson::jsonb\n            ORDER BY tv.created_at DESC\n            LIMIT 5\n        "
        ));
        $vStmt->execute([
            ':uid' => $userId,
            ':empId' => $employee['id'],
            ':uidJson' => json_encode([$userId]),
            ':empIdJson' => json_encode([(string)$employee['id']])
        ]);
        $userVideos = $vStmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (\Exception $e) {
        $userVideos = [];
    }

    $businessAppsData = [
        'canLoanOrigination' => $canLoanOrigination,
        'canSalesOrigination' => $canSalesOrigination,
        'canBranchOperations' => $canBranchOperations,
        'userLoans' => $userLoans,
        'loansStats' => $loansStats,
        'userSales' => $userSales,
        'salesStats' => $salesStats,
        'branchApps' => $branchApps,
        'branchAppsStats' => $branchAppsStats,
        'userAssessments' => $userAssessments,
        'userVideos' => $userVideos,
    ];

    // Keep all employee records, messages and history on the application server.
    $aiResponseText = fallbackLocalRuleEngine(
        $message,
        $employee,
        $fullName,
        $paidRemaining,
        $paidTotal,
        $paidUsed,
        $unpaidUsed,
        $recentLeaves,
        $todayAtt,
        $monthPresent,
        $monthTotalHours,
        $monthLateCount,
        $latestPayslip,
        $assignedAssets,
        $upcomingHolidays,
        $managerName,
        $resolvedBranch,
        $businessAppsData
    );

    // Dynamic suggested follow-up chips based on permissions
    $suggestedActions = [
        "What is my name and employee ID?",
        "What is my leave balance?",
        "Show my attendance this month",
        "Who is my reporting manager?",
        "Which branch am I assigned to?"
    ];
    if ($canLoanOrigination) {
        $suggestedActions[] = "Show my loan applications";
    }
    if ($canSalesOrigination) {
        $suggestedActions[] = "Show my sales leads";
    }
    if ($canBranchOperations) {
        $suggestedActions[] = "What applications are in Branch Operations?";
    }
    $suggestedActions[] = "What business apps do I have access to?";
    $suggestedActions[] = "When is the next company holiday?";
    $suggestedActions = array_slice($suggestedActions, 0, 5);

    $response->getBody()->write(json_encode([
        'response' => $aiResponseText,
        'suggested_actions' => $suggestedActions
    ]));
    return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
})->add(new AuthMiddleware(['employee']));

/**
 * Built-in fallback intent and rule engine for offline or API limit scenarios
 */
