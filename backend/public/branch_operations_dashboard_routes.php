<?php

use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\ResponseInterface as Response;
use App\Middleware\AuthMiddleware;
use App\Config\Database;
use App\Services\LoanDocuments;

/*
 * Branch Operations Dashboard Routes
 * Scoped strictly to the logged-in employee's branch stored on leads & applications
 */

$app->get('/api/branch-operations/dashboard', function (Request $request, Response $response, $args) {
    $decodedToken = $request->getAttribute('user');

    try {
        $db = new Database();
        $conn = $db->getConnection();

        if (!$conn) {
            throw new Exception("Database connection failed");
        }

        $userId = is_object($decodedToken)
            ? ($decodedToken->id ?? $decodedToken->user_id ?? null)
            : ($decodedToken['id'] ?? $decodedToken['user_id'] ?? null);

        if (!$userId) {
            return \App\Utils\ApiResponse::json($response, 401, ['error' => 'Unauthorized user']);
        }

        // Fetch user's assigned branch matching employee_profile_routes.php
        $empStmt = $conn->prepare((
            "\n            SELECT e.id, e.\"employeeId\", e.\"userId\", e.\"firstName\", "
            . "e.\"lastName\", e.email, e.department, e.position, e.branch,\n                   b.name "
            . "as branch_name\n            FROM employee e\n            LEFT JOIN branches b ON e.branch "
            . "= b.id\n            WHERE e.\"userId\" = ? LIMIT 1\n        "
        ));
        $empStmt->execute([$userId]);
        $emp = $empStmt->fetch(PDO::FETCH_ASSOC);

        if (!$emp) {
            return \App\Utils\ApiResponse::json($response, 404, ['error' => 'Employee profile not found']);
        }

        $userBranch = $emp['branch'] ?? null;
        $userBranchName = $emp['branch_name'] ?? 'Assigned Branch';

        if (empty($userBranch)) {
            $response->getBody()->write(json_encode([
                'branch' => ['id' => null, 'name' => 'No Branch Assigned'],
                'stats' => [
                    'total_leads_month' => 0,
                    'percent_change_total' => 0,
                    'active_opportunities' => 0,
                    'percent_change_active' => 0,
                    'converted_leads' => 0,
                    'percent_change_converted' => 0,
                ],
                'creators' => [],
                'recentLeads' => [],
                'recentApplications' => [],
                'dailyData' => [],
                'monthlyData' => []
            ]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
        }

        // Fetch strictly the distinct creators who created leads and applications belonging to this branch
        $creatorsStmt = $conn->prepare((
            "\n            SELECT DISTINCT\n                e.\"userId\" as user_id,\n                "
            . "e.\"firstName\",\n                e.\"lastName\",\n                e.email,\n             "
            . "   active_creators.has_loans,\n                active_creators.has_sales\n            "
            . "FROM (\n                SELECT uid,\n                       bool_or(is_loan) as "
            . "has_loans,\n                       bool_or(is_sale) as has_sales\n                FROM (\n"
            . '                    SELECT created_by as uid, true as is_loan, false as is_sale FROM '
            . "public.loan_leads WHERE branch = :branch AND created_by IS NOT NULL\n                    "
            . "UNION ALL\n                    SELECT created_by as uid, true as is_loan, false as "
            . "is_sale FROM public.loan_applications WHERE branch = :branch AND created_by IS NOT NULL\n "
            . "                   UNION ALL\n                    SELECT created_by as uid, false as "
            . 'is_loan, true as is_sale FROM public.sale_leads WHERE branch = :branch AND created_by IS '
            . "NOT NULL\n                ) combined\n                GROUP BY uid\n            ) "
            . "active_creators\n            JOIN public.employee e ON active_creators.uid = "
            . "e.\"userId\"\n            ORDER BY e.\"firstName\" ASC, e.\"lastName\" ASC\n        "
        ));
        $creatorsStmt->execute([':branch' => $userBranch]);
        $creatorsRows = $creatorsStmt->fetchAll(PDO::FETCH_ASSOC);

        $creators = array_map(function ($c) {
            $fullName = trim(($c['firstName'] ?? '') . ' ' . ($c['lastName'] ?? ''));
            return [
                'userId' => (string)$c['user_id'],
                'name' => $fullName ?: ($c['email'] ?? 'Employee'),
                'email' => $c['email'] ?? '',
                'has_loans' => (bool)($c['has_loans'] ?? true),
                'has_sales' => (bool)($c['has_sales'] ?? false),
            ];
        }, $creatorsRows);

        // Optional filter by employee creator and pipeline
        $queryParams = $request->getQueryParams();
        $selectedEmployee = trim($queryParams['employee_id'] ?? $queryParams['created_by'] ?? '');
        $selectedPipeline = strtolower(trim($queryParams['pipeline'] ?? 'all'));

        $empFilter = "";
        $params = [':branch' => $userBranch];

        if (!empty($selectedEmployee) && $selectedEmployee !== 'all') {
            $empFilter = " AND created_by = :emp_id";
            $params[':emp_id'] = $selectedEmployee;
        }

        // Define the target leads table expression based on pipeline
        if ($selectedPipeline === 'sales') {
            $leadsTable =
                "(SELECT id, name, phone, address, status, product_type as loan_type, branch, created_at, "
                    . "created_by, true as is_sale, 'Sales' as pipeline_name FROM public.sale_leads WHERE "
                    . "branch = :branch $empFilter)";
        } elseif ($selectedPipeline === 'loans') {
            $leadsTable =
                "(SELECT id, name, phone, address, status, loan_type, branch, created_at, created_by, false as "
                    . "is_sale, 'Loans' as pipeline_name FROM public.loan_leads WHERE branch = :branch $empFilter)";
        } else {
            $leadsTable = "(
                SELECT id, name, phone, address, status, loan_type, branch, created_at, created_by, false as "
                    . "is_sale, 'Loans' as pipeline_name FROM public.loan_leads WHERE branch = :branch $empFilter
                UNION ALL
                SELECT id, name, phone, address, status, product_type as loan_type, branch, created_at, "
                    . "created_by, true as is_sale, 'Sales' as pipeline_name FROM public.sale_leads WHERE "
                    . "branch = :branch $empFilter
            )";
        }

        // One scoped scan replaces four independent count queries.
        $stmt = $conn->prepare("
            SELECT COUNT(*) FILTER (WHERE date_trunc('month', created_at AT TIME ZONE 'Asia/Kolkata') = "
                . "date_trunc('month', CURRENT_TIMESTAMP AT TIME ZONE 'Asia/Kolkata')) AS total_leads_month,
                    COUNT(*) FILTER (WHERE date_trunc('month', created_at AT TIME ZONE 'Asia/Kolkata') = "
                        . "(date_trunc('month', CURRENT_TIMESTAMP AT TIME ZONE 'Asia/Kolkata') - INTERVAL '1 "
                        . "month')) AS total_leads_last_month,
                    COUNT(*) FILTER (WHERE (status IN ('New','Active','In Progress','Follow Up','Contacted') "
                        . "OR (is_sale AND status IN ('Proposal Sent','Negotiation')))) AS active_opportunities,
                    COUNT(*) FILTER (WHERE (status='Converted' OR (is_sale AND status='Won'))) AS converted_leads,
                    COUNT(*) FILTER (WHERE date_trunc('month', created_at AT TIME ZONE 'Asia/Kolkata') = "
                        . "date_trunc('month', CURRENT_TIMESTAMP AT TIME ZONE 'Asia/Kolkata') AND ((status IN "
                        . "('New','Active','In Progress','Follow Up','Contacted') OR (is_sale AND status IN "
                        . "('Proposal Sent','Negotiation'))))) AS active_this_month,
                    COUNT(*) FILTER (WHERE date_trunc('month', created_at AT TIME ZONE 'Asia/Kolkata') = "
                        . "(date_trunc('month', CURRENT_TIMESTAMP AT TIME ZONE 'Asia/Kolkata') - INTERVAL '1 "
                        . "month') AND ((status IN ('New','Active','In Progress','Follow Up','Contacted') OR "
                        . "(is_sale AND status IN ('Proposal Sent','Negotiation'))))) AS active_last_month,
                    COUNT(*) FILTER (WHERE date_trunc('month', created_at AT TIME ZONE 'Asia/Kolkata') = "
                        . "date_trunc('month', CURRENT_TIMESTAMP AT TIME ZONE 'Asia/Kolkata') AND "
                        . "((status='Converted' OR (is_sale AND status='Won')))) AS converted_this_month,
                    COUNT(*) FILTER (WHERE date_trunc('month', created_at AT TIME ZONE 'Asia/Kolkata') = "
                        . "(date_trunc('month', CURRENT_TIMESTAMP AT TIME ZONE 'Asia/Kolkata') - INTERVAL '1 "
                        . "month') AND ((status='Converted' OR (is_sale AND status='Won')))) AS converted_last_month
             FROM $leadsTable l
        ");
        $stmt->execute($params);
        $summary = $stmt->fetch(PDO::FETCH_ASSOC);
        $stats = \App\Utils\DashboardMetrics::fromCounts($summary ?: []);

        // 4. Daily Trends (Last 7 Days)
        $stmt = $conn->prepare("
            WITH last_7_days AS (
                SELECT generate_series((CURRENT_TIMESTAMP AT TIME ZONE 'Asia/Kolkata')::date - INTERVAL '6 "
                    . "days', (CURRENT_TIMESTAMP AT TIME ZONE 'Asia/Kolkata')::date, '1 day'::interval)::date AS d
            )
            SELECT
                to_char(d, 'Dy') as name,
                COALESCE(SUM(CASE WHEN NOT (l.status = 'Converted' OR (l.is_sale AND l.status = 'Won')) THEN 1 "
                    . "ELSE 0 END), 0) as leads,
                COALESCE(SUM(CASE WHEN (l.status = 'Converted' OR (l.is_sale AND l.status = 'Won')) THEN 1 "
                    . "ELSE 0 END), 0) as converted
            FROM last_7_days
            LEFT JOIN $leadsTable l ON date(l.created_at AT TIME ZONE 'Asia/Kolkata') = d
            GROUP BY d
            ORDER BY d ASC;
        ");
        $stmt->execute($params);
        $dailyData = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // 5. Monthly Trends (Last 6 Months)
        $stmt = $conn->prepare("
            WITH last_6_months AS (
                SELECT generate_series(date_trunc('month', (CURRENT_TIMESTAMP AT TIME ZONE "
                    . "'Asia/Kolkata')::date) - INTERVAL '5 months', date_trunc('month', (CURRENT_TIMESTAMP AT "
                    . "TIME ZONE 'Asia/Kolkata')::date), '1 month'::interval)::date AS m
            )
            SELECT
                to_char(m, 'Mon') as name,
                COALESCE(SUM(CASE WHEN NOT (l.status = 'Converted' OR (l.is_sale AND l.status = 'Won')) THEN 1 "
                    . "ELSE 0 END), 0) as leads,
                COALESCE(SUM(CASE WHEN (l.status = 'Converted' OR (l.is_sale AND l.status = 'Won')) THEN 1 "
                    . "ELSE 0 END), 0) as converted
            FROM last_6_months
            LEFT JOIN $leadsTable l ON date_trunc('month', l.created_at AT TIME ZONE 'Asia/Kolkata') = m
            GROUP BY m
            ORDER BY m ASC;
        ");
        $stmt->execute($params);
        $monthlyData = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // 7. Recent 10 Leads
        $recentLeadsStmt = $conn->prepare("
            SELECT
                l.id,
                l.name,
                l.phone,
                l.address,
                l.loan_type,
                l.status,
                l.branch,
                l.created_at,
                l.is_sale,
                l.pipeline_name,
                TRIM(CONCAT(e.\"firstName\", ' ', e.\"lastName\")) as creator_name
            FROM $leadsTable l
            LEFT JOIN public.employee e ON l.created_by = e.\"userId\"
            ORDER BY l.created_at DESC
            LIMIT 10
        ");
        $recentLeadsStmt->execute($params);
        $recentLeads = array_map([\App\Utils\PrivacyMask::class,'lead'], $recentLeadsStmt->fetchAll(PDO::FETCH_ASSOC));

        // 8. Recent 10 Loan Applications (or empty if sales-only)
        if ($selectedPipeline === 'sales') {
            $recentApps = [];
        } else {
            $recentAppsStmt = $conn->prepare("
                SELECT
                    a.id,
                    a.application_id,
                    a.lead_id,
                    a.loan_type,
                    a.status,
                    a.form_data,
                    a.branch,
                    a.created_at,
                    TRIM(CONCAT(e.\"firstName\", ' ', e.\"lastName\")) as creator_name
                FROM public.loan_applications a
                LEFT JOIN public.employee e ON a.created_by = e.\"userId\"
                WHERE a.branch = :branch $empFilter
                ORDER BY a.created_at DESC
                LIMIT 10
            ");
            $recentAppsStmt->execute($params);
            $recentApps = $recentAppsStmt->fetchAll(PDO::FETCH_ASSOC);
        }

        // Use the shared service regardless of route registration order.
        $docsByAppId = LoanDocuments::batch($conn, $recentApps);
        foreach ($recentApps as &$app) {
            if (isset($app['form_data']) && is_string($app['form_data'])) {
                $app['form_data'] = json_decode($app['form_data'], true);
            }
            $appDocs = LoanDocuments::resolve($docsByAppId, (string) $app['id']);
            if (is_array($app['form_data'])) {
                $app['form_data']['documents'] = $appDocs;
            }
            $app['documents'] = $appDocs;
        }
        unset($app);

        $response->getBody()->write(json_encode([
            'branch' => [
                'id' => $userBranch,
                'name' => $userBranchName
            ],
            'stats' => $stats,
            'creators' => $creators,
            'recentLeads' => $recentLeads,
            'recentApplications' => $recentApps,
            'dailyData' => array_map(function ($row) {
                return [
                    'name' => $row['name'],
                    'leads' => (int)$row['leads'],
                    'converted' => (int)$row['converted']
                ];
            }, $dailyData),
            'monthlyData' => array_map(function ($row) {
                return [
                    'name' => $row['name'],
                    'leads' => (int)$row['leads'],
                    'converted' => (int)$row['converted']
                ];
            }, $monthlyData)
        ]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    } catch (\PDOException $e) {
        error_log('Request failed: ' . get_class($e));
        return \App\Utils\ApiResponse::json(
            $response,
            500,
            ['error' => 'Database error while fetching branch dashboard data']
        );
    } catch (\Exception $e) {
        error_log('Request failed: ' . get_class($e));
        return \App\Utils\ApiResponse::json(
            $response,
            500,
            ['error' => 'An error occurred while fetching branch dashboard data']
        );
    }
})->add(new AuthMiddleware(['admin'], 'branchOperations'));

/**
 * Branch Operations Leads Listing Route
 * Fetches all leads for the user's branch with pipeline, employee creator, status, and search filters.
 * Read-only directory view without the 10-lead limit.
 */
$app->get('/api/branch-operations/leads', function (Request $request, Response $response, $args) {
    $decodedToken = $request->getAttribute('user');

    try {
        $db = new Database();
        $conn = $db->getConnection();

        if (!$conn) {
            throw new Exception("Database connection failed");
        }

        $userId = is_object($decodedToken)
            ? ($decodedToken->id ?? $decodedToken->user_id ?? null)
            : ($decodedToken['id'] ?? $decodedToken['user_id'] ?? null);

        if (!$userId) {
            return \App\Utils\ApiResponse::json($response, 401, ['error' => 'Unauthorized user']);
        }

        // Fetch user's assigned branch
        $empStmt = $conn->prepare((
            "\n            SELECT e.id, e.\"employeeId\", e.\"userId\", e.\"firstName\", "
            . "e.\"lastName\", e.email, e.department, e.position, e.branch,\n                   b.name "
            . "as branch_name\n            FROM employee e\n            LEFT JOIN branches b ON e.branch "
            . "= b.id\n            WHERE e.\"userId\" = ? LIMIT 1\n        "
        ));
        $empStmt->execute([$userId]);
        $emp = $empStmt->fetch(PDO::FETCH_ASSOC);

        if (!$emp) {
            return \App\Utils\ApiResponse::json($response, 404, ['error' => 'Employee profile not found']);
        }

        $userBranch = $emp['branch'] ?? null;
        $userBranchName = $emp['branch_name'] ?? 'Assigned Branch';

        if (empty($userBranch)) {
            $response->getBody()->write(json_encode([
                'success' => true,
                'branch' => ['id' => null, 'name' => 'No Branch Assigned'],
                'creators' => [],
                'leads' => [],
                'total' => 0,
                'counts' => [
                    'All' => 0,
                    'New' => 0,
                    'Follow Up' => 0,
                    'Converted' => 0,
                    'Not Interested' => 0,
                    'loans' => 0,
                    'sales' => 0,
                ]
            ]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
        }

        // Fetch creators for this branch so the dropdown filter can be populated
        $creatorsStmt = $conn->prepare((
            "\n            SELECT DISTINCT\n                e.\"userId\" as user_id,\n                "
            . "e.\"firstName\",\n                e.\"lastName\",\n                e.email,\n             "
            . "   active_creators.has_loans,\n                active_creators.has_sales\n            "
            . "FROM (\n                SELECT uid,\n                       bool_or(is_loan) as "
            . "has_loans,\n                       bool_or(is_sale) as has_sales\n                FROM (\n"
            . '                    SELECT created_by as uid, true as is_loan, false as is_sale FROM '
            . "public.loan_leads WHERE branch = :branch AND created_by IS NOT NULL\n                    "
            . "UNION ALL\n                    SELECT created_by as uid, true as is_loan, false as "
            . "is_sale FROM public.loan_applications WHERE branch = :branch AND created_by IS NOT NULL\n "
            . "                   UNION ALL\n                    SELECT created_by as uid, false as "
            . 'is_loan, true as is_sale FROM public.sale_leads WHERE branch = :branch AND created_by IS '
            . "NOT NULL\n                ) combined\n                GROUP BY uid\n            ) "
            . "active_creators\n            JOIN public.employee e ON active_creators.uid = "
            . "e.\"userId\"\n            ORDER BY e.\"firstName\" ASC, e.\"lastName\" ASC\n        "
        ));
        $creatorsStmt->execute([':branch' => $userBranch]);
        $creatorsRows = $creatorsStmt->fetchAll(PDO::FETCH_ASSOC);

        $creators = array_map(function ($c) {
            $fullName = trim(($c['firstName'] ?? '') . ' ' . ($c['lastName'] ?? ''));
            return [
                'userId' => (string)$c['user_id'],
                'name' => $fullName ?: ($c['email'] ?? 'Employee'),
                'email' => $c['email'] ?? '',
                'has_loans' => (bool)($c['has_loans'] ?? true),
                'has_sales' => (bool)($c['has_sales'] ?? false),
            ];
        }, $creatorsRows);

        // Query parameters
        $queryParams = $request->getQueryParams();
        $selectedEmployee = trim($queryParams['employee_id'] ?? $queryParams['created_by'] ?? '');
        $selectedPipeline = strtolower(trim($queryParams['pipeline'] ?? 'all'));
        $selectedStatus = trim($queryParams['status'] ?? 'All');
        $searchTerm = trim($queryParams['search'] ?? '');

        $empFilter = "";
        $baseParams = [':branch' => $userBranch];

        if (!empty($selectedEmployee) && $selectedEmployee !== 'all') {
            $empFilter = " AND created_by = :emp_id";
            $baseParams[':emp_id'] = $selectedEmployee;
        }

        // Base leads tables based on pipeline
        if ($selectedPipeline === 'sales') {
            $leadsTable =
                "(SELECT id, name, phone, address, status, product_type as loan_type, branch, created_at, "
                    . "created_by, true as is_sale, 'Sales' as pipeline_name FROM public.sale_leads WHERE "
                    . "branch = :branch $empFilter)";
        } elseif ($selectedPipeline === 'loans') {
            $leadsTable =
                "(SELECT id, name, phone, address, status, loan_type, branch, created_at, created_by, false as "
                    . "is_sale, 'Loans' as pipeline_name FROM public.loan_leads WHERE branch = :branch $empFilter)";
        } else {
            $leadsTable = "(
                SELECT id, name, phone, address, status, loan_type, branch, created_at, created_by, false as "
                    . "is_sale, 'Loans' as pipeline_name FROM public.loan_leads WHERE branch = :branch $empFilter
                UNION ALL
                SELECT id, name, phone, address, status, product_type as loan_type, branch, created_at, "
                    . "created_by, true as is_sale, 'Sales' as pipeline_name FROM public.sale_leads WHERE "
                    . "branch = :branch $empFilter
            )";
        }

        // Calculate status and pipeline counts for this branch (respecting employee filter)
        $countsStmt = $conn->prepare("
            SELECT
                COUNT(*) as total,
                COALESCE(SUM(CASE WHEN is_sale = false THEN 1 ELSE 0 END), 0) as count_loans,
                COALESCE(SUM(CASE WHEN is_sale = true THEN 1 ELSE 0 END), 0) as count_sales,
                COALESCE(SUM(CASE WHEN status = 'New' THEN 1 ELSE 0 END), 0) as count_new,
                COALESCE(SUM(CASE WHEN status IN ('Follow Up', 'Contacted', 'Active', 'In Progress') THEN 1 "
                    . "ELSE 0 END), 0) as count_follow_up,
                COALESCE(SUM(CASE WHEN status = 'Converted' THEN 1 ELSE 0 END), 0) as count_converted,
                COALESCE(SUM(CASE WHEN status = 'Not Interested' THEN 1 ELSE 0 END), 0) as count_not_interested
            FROM $leadsTable l
        ");
        $countsStmt->execute($baseParams);
        $countsRow = $countsStmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $counts = [
            'All' => (int)($countsRow['total'] ?? 0),
            'New' => (int)($countsRow['count_new'] ?? 0),
            'Follow Up' => (int)($countsRow['count_follow_up'] ?? 0),
            'Converted' => (int)($countsRow['count_converted'] ?? 0),
            'Not Interested' => (int)($countsRow['count_not_interested'] ?? 0),
            'loans' => (int)($countsRow['count_loans'] ?? 0),
            'sales' => (int)($countsRow['count_sales'] ?? 0),
        ];

        // Construct main leads query with status and search filters
        $queryParamsList = $baseParams;
        $whereClauses = [];

        if (!empty($selectedStatus) && $selectedStatus !== 'All') {
            if ($selectedStatus === 'Follow Up') {
                $whereClauses[] = "l.status IN ('Follow Up', 'Contacted', 'Active', 'In Progress')";
            } else {
                $whereClauses[] = "l.status = :status_filter";
                $queryParamsList[':status_filter'] = $selectedStatus;
            }
        }

        if (!empty($searchTerm)) {
            $whereClauses[] = "(
                l.name ILIKE :search
                OR l.phone ILIKE :search
                OR l.address ILIKE :search
                OR l.loan_type ILIKE :search
                OR e.\"firstName\" ILIKE :search
                OR e.\"lastName\" ILIKE :search
                OR CONCAT(e.\"firstName\", ' ', e.\"lastName\") ILIKE :search
            )";
            $queryParamsList[':search'] = '%' . $searchTerm . '%';
        }

        $extraWhere = !empty($whereClauses) ? " WHERE " . implode(" AND ", $whereClauses) : "";

        $paged = array_key_exists('limit', $queryParams);
        $total = null;
        $pageSql = '';
        if ($paged) {
            [$limit,$offset] = \App\Utils\Pagination::bounds($queryParams, 25);
            $totalStmt = $conn->prepare(
                "SELECT COUNT(*) FROM $leadsTable l LEFT JOIN public.employee e ON l.created_by=e.\"userId\" "
                    . "$extraWhere"
            );
            $totalStmt->execute($queryParamsList);
            $total = (int)$totalStmt->fetchColumn();
            $pageSql = ' LIMIT ' . $limit . ' OFFSET ' . $offset;
        }
        $leadsStmt = $conn->prepare("
            SELECT
                l.id,
                l.name,
                l.phone,
                l.address,
                l.loan_type,
                l.status,
                l.branch,
                l.created_at,
                l.created_by,
                l.is_sale,
                l.pipeline_name,
                TRIM(CONCAT(e.\"firstName\", ' ', e.\"lastName\")) as creator_name
            FROM $leadsTable l
            LEFT JOIN public.employee e ON l.created_by = e.\"userId\"
            $extraWhere
            ORDER BY l.created_at DESC,l.is_sale,l.id DESC $pageSql
        ");
        $leadsStmt->execute($queryParamsList);
        $leads = array_map([\App\Utils\PrivacyMask::class,'lead'], $leadsStmt->fetchAll(PDO::FETCH_ASSOC));

        $response->getBody()->write(json_encode([
            'success' => true,
            'branch' => [
                'id' => $userBranch,
                'name' => $userBranchName
            ],
            'creators' => $creators,
            'leads' => $leads,
            'counts' => $counts
        ] + ($paged ? ['total' => $total] : [])));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    } catch (\PDOException $e) {
        error_log('Request failed: ' . get_class($e));
        return \App\Utils\ApiResponse::json($response, 500, ['error' => 'Database error while fetching leads']);
    } catch (\Exception $e) {
        error_log('Request failed: ' . get_class($e));
        return \App\Utils\ApiResponse::json($response, 500, ['error' => 'An error occurred while fetching leads']);
    }
})->add(new AuthMiddleware(['admin'], 'branchOperations'));
