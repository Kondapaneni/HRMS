<?php

use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\ResponseInterface as Response;
use App\Middleware\AuthMiddleware;
use App\Config\Database;
use App\Utils\LoanFiles;
use App\Services\LoanDocuments;
use App\Services\BranchApplicationHistory;

require_once __DIR__ . '/branch_operations_application_declarations.php';

/*
 * Branch Operations Loan Applications Routes
 * Scoped strictly to the logged-in employee's branch.
 * Displays applications that have reached the Branch Operations stage at any point in their stage transition history.
 */

$app->get('/api/branch-operations/applications', function (Request $request, Response $response, $args) {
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
                'success' => true,
                'branch' => ['id' => null, 'name' => 'No Branch Assigned'],
                'applications' => [],
                'count' => 0
            ]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
        }

        $queryParams = $request->getQueryParams();
        $page = null;
        $bindings = [':branch' => $userBranch];
        $restriction = '';
        if (array_key_exists('limit', $queryParams)) {
            $meta = $conn->prepare((
                'SELECT '
                . 'a.id,a.application_id,a.lead_id,a.status,a.created_at,a.updated_at,COALESCE(NULLIF(a.l'
                . 'oan_type,\'\'),a.form_data->>\'loan_type\',\'Personal Loan\') AS '
                . 'loan_type,COALESCE(NULLIF(a.form_data->>\'applicant_name\',\'\'),a.form_data->>\'name'
                . '\',\'N/A\') AS '
                . 'applicant_name,COALESCE(NULLIF(a.form_data->>\'phone_number\',\'\'),a.form_data->>\'ph'
                . 'one\',\'N/A\') AS '
                . 'phone_number,jsonb_build_object(\'timeline\',COALESCE(a.form_data->\'timeline\',\'[]\''
                . '::jsonb)) AS form_data,a.signatures,r.last_seen_at FROM public.loan_applications a '
                . 'LEFT JOIN public.portal_item_reads r ON r.item_id::text=a.id::text AND r.user_id=? '
                . 'AND r.portal_key=\'branch_operations\' AND r.item_type=\'loan_application\' WHERE '
                . 'a.branch=?'
            ));
            $meta->execute([$userId,$userBranch]);
            $catalogue = [];
            while ($row = $meta->fetch(PDO::FETCH_ASSOC)) {
                if (!LoanFiles::hasTransferred($row)) {
                    continue;
                }
                $row['received_at'] = BranchApplicationHistory::transferTimestamp(LoanFiles::json($row[
                    'form_data'])['timeline'] ?? []);
                $row['is_new'] = BranchApplicationHistory::isUnseen($row['received_at'], $row['last_seen_at']);
                unset($row['form_data'], $row['signatures'], $row['last_seen_at']);
                $catalogue[] = $row;
            }
            $page = \App\Utils\LoanApplicationPage::select($catalogue, $queryParams, true);
            if (!$page['ids']) {
                return LoanFiles::jsonResponse($response, 200, ['success' => true,'branch' => ['id' => $userBranch,
                    'name' => $userBranchName],'applications' => [],
                    'count' => 0] + \App\Utils\LoanApplicationPage::publicResult($page));
            }
            $holders = [];
            foreach ($page['ids'] as $i => $id) {
                $key = ':page_id_' . $i;
                $holders[] = $key;
                $bindings[$key] = $id;
            }
            $restriction = ' AND a.id IN (' . implode(',', $holders) . ')';
        }
        // Query all applications associated with this employee's branch
        $sql = '
            SELECT
                a.id,
                a.application_id,
                a.lead_id,
                a.loan_type,
                a.status,
                a.form_data,
                a.branch,
                a.signatures,
                a.created_by,
                a.created_at,
                a.updated_at,
                TRIM(CONCAT(e."firstName", \' \', e."lastName")) as creator_name
            FROM public.loan_applications a
            LEFT JOIN public.employee e ON a.created_by = e."userId"
            WHERE a.branch = :branch' . $restriction . '
            ORDER BY a.created_at DESC,a.id DESC
        ';

        $stmt = $conn->prepare($sql);
        $stmt->execute($bindings);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $applicationIds = array_values(array_filter(array_column($rows, 'id')));
        $seenTransferByApplication = [];
        if (!empty($applicationIds)) {
            $placeholders = implode(',', array_fill(0, count($applicationIds), '?'));
            $readStmt = $conn->prepare("
                SELECT item_id, last_seen_at
                FROM public.portal_item_reads
                WHERE user_id = ? AND portal_key = 'branch_operations'
                  AND item_type = 'loan_application'
                  AND item_id IN ($placeholders)
            ");
            $readStmt->execute(array_merge([$userId], $applicationIds));
            foreach ($readStmt->fetchAll(PDO::FETCH_ASSOC) as $readState) {
                $seenTransferByApplication[(string)$readState['item_id']] =
                    $readState['last_seen_at'];
            }
        }

        // OPTIMIZATION: batch-fetch documents and audit logs for every row in
        // this branch's result set up front (2 queries total) instead of doing
        // it inside the per-row loop below (was up to 2 queries per row).
        $docsByAppId = LoanDocuments::batch($conn, $rows);
        $auditLogsByKey = BranchApplicationHistory::batchAuditLogs($conn, $rows);

        $applications = [];
        foreach ($rows as $row) {
            if (!LoanFiles::hasTransferred($row)) {
                continue;
            }
            $presented = LoanFiles::presentRow($row);
            $formData = $presented['form_data'];
            $signatures = $presented['signatures'];
            $timeline = $formData['timeline'] ?? [];

            $receivedAt = BranchApplicationHistory::transferTimestamp($timeline);
            $lastSeenTransferKey = $seenTransferByApplication[(string)$row['id']] ?? null;
            $isNew = BranchApplicationHistory::isUnseen($receivedAt, $lastSeenTransferKey);

            // Resolve documents from the batch fetched above
            $docs = LoanDocuments::resolve($docsByAppId, (string) $row['id']);
            $formData['documents'] = $docs;

            $applicantName = $formData['applicant_name'] ?? $formData['name'] ?? 'N/A';
            $phoneNumber = $formData['phone_number'] ?? $formData['phone'] ?? 'N/A';

            // Resolve audit logs from the batch fetched above
            $auditLogs = BranchApplicationHistory::resolveAuditLogs(
                $auditLogsByKey,
                $row['application_id'],
                $row['id']
            );

            // Strip any legacy edit_logs from form_data
            unset($formData['edit_logs']);

            $applications[] = [
                'id' => $row['id'],
                'application_id' => $row['application_id'] ?: 'LA-PENDING',
                'lead_id' => $row['lead_id'],
                'applicant_name' => $applicantName,
                'phone_number' => $phoneNumber,
                'loan_type' => $row['loan_type'] ?: ($formData['loan_type'] ?? 'Personal Loan'),
                'status' => $row['status'] ?: 'Under Review',
                'branch' => $row['branch'],
                'created_by' => $row['created_by'],
                'creator_name' => !empty($row['creator_name']) ? $row['creator_name'] : 'Branch Officer',
                'created_at' => $row['created_at'],
                'updated_at' => $row['updated_at'],
                'form_data' => $formData,
                'signatures' => $signatures,
                'documents' => $docs,
                'stage_history' => $timeline,
                'is_new' => $isNew,
                'audit_logs' => $auditLogs
            ];
        }

        if ($page !== null) {
            $applications = \App\Utils\LoanApplicationPage::order($applications, $page['ids']);
        }
        $response->getBody()->write(json_encode([
            'success' => true,
            'branch' => [
                'id' => $userBranch,
                'name' => $userBranchName
            ],
            'applications' => $applications,
            'count' => count($applications)
        ] + ($page !== null ? \App\Utils\LoanApplicationPage::publicResult($page) : [])));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    } catch (\PDOException $e) {
        error_log('Request failed: ' . get_class($e));
        return \App\Utils\ApiResponse::json(
            $response,
            500,
            ['error' => 'Database error while fetching branch applications: ' . \App\Utils\SafeError::message($e)]
        );
    } catch (\Exception $e) {
        error_log('Request failed: ' . get_class($e));
        return \App\Utils\ApiResponse::json(
            $response,
            500,
            ['error' => 'An error occurred while fetching branch applications: ' . \App\Utils\SafeError::message($e)]
        );
    }
})->add(new AuthMiddleware(['admin'], 'branchOperations'));

$app->post('/api/branch-operations/applications/{id}/seen', function (Request $request, Response $response, $args) {
    $decodedToken = $request->getAttribute('user');
    $userId = is_object($decodedToken)
        ? ($decodedToken->id ?? $decodedToken->user_id ?? null)
        : ($decodedToken['id'] ?? $decodedToken['user_id'] ?? null);

    if (!$userId) {
        return \App\Utils\ApiResponse::json($response, 401, ['error' => 'Unauthorized user']);
    }

    $applicationId = (string)($args['id'] ?? '');
    if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $applicationId)) {
        return \App\Utils\ApiResponse::json($response, 400, ['error' => 'Invalid application ID']);
    }

    try {
        $db = new Database();
        $conn = $db->getConnection();
        if (!$conn) {
            throw new Exception('Database connection failed');
        }

        $employeeStmt = $conn->prepare('
            SELECT branch
            FROM public.employee
            WHERE "userId" = ?
            LIMIT 1
        ');
        $employeeStmt->execute([$userId]);
        $userBranch = $employeeStmt->fetchColumn();

        if (!$userBranch) {
            return \App\Utils\ApiResponse::json($response, 404, ['error' => 'No branch assigned to this user']);
        }

        $applicationStmt = $conn->prepare('
            SELECT id, form_data, signatures
            FROM public.loan_applications
            WHERE id = ? AND branch = ?
            LIMIT 1
        ');
        $applicationStmt->execute([$applicationId, $userBranch]);
        $application = $applicationStmt->fetch(PDO::FETCH_ASSOC);

        if (!$application || !LoanFiles::hasTransferred($application)) {
            return \App\Utils\ApiResponse::json($response, 404, ['error' => 'Application not found in your branch']);
        }

        $formData = is_string($application['form_data'])
            ? json_decode($application['form_data'], true)
            : ($application['form_data'] ?: []);
        if (!is_array($formData)) {
            $formData = [];
        }
        $latestTransferAt = BranchApplicationHistory::transferTimestamp($formData['timeline'] ?? []);
        $latestTransferKey = BranchApplicationHistory::timestampKey($latestTransferAt);
        $body = $request->getParsedBody();
        $requestedTransferKey = BranchApplicationHistory::timestampKey(
            is_array($body) ? ($body['received_at'] ?? null) : null
        );

        if ($latestTransferKey === null || $requestedTransferKey === null) {
            return \App\Utils\ApiResponse::json(
                $response,
                400,
                ['error' => 'A valid Branch Operations transfer timestamp is required']
            );
        }

        if ($requestedTransferKey !== $latestTransferKey) {
            return \App\Utils\ApiResponse::json(
                $response,
                409,
                ['error' => 'The application transfer has changed. Refresh the application list.']
            );
        }

        $readStmt = $conn->prepare('
            INSERT INTO public.portal_item_reads AS current_read
                (user_id, portal_key, item_type, item_id, last_seen_at, seen_at)
            VALUES (?, ?, ?, ?, ?::timestamptz, CURRENT_TIMESTAMP)
            ON CONFLICT (user_id, portal_key, item_type, item_id)
            DO UPDATE SET
                last_seen_at = GREATEST(
                    current_read.last_seen_at,
                    EXCLUDED.last_seen_at
                ),
                seen_at = CURRENT_TIMESTAMP
        ');
        $readStmt->execute([
            $userId,
            'branch_operations',
            'loan_application',
            $applicationId,
            $latestTransferAt
        ]);

        return \App\Utils\ApiResponse::json($response, 200, ['success' => true]);
    } catch (\PDOException $e) {
        error_log('Request failed: ' . get_class($e));
        return \App\Utils\ApiResponse::json(
            $response,
            500,
            ['error' => 'Database error while saving application read state']
        );
    } catch (\Exception $e) {
        error_log('Request failed: ' . get_class($e));
        return \App\Utils\ApiResponse::json(
            $response,
            500,
            ['error' => 'An error occurred while saving application read state']
        );
    }
})->add(new AuthMiddleware(['admin'], 'branchOperations'));



/**
 * PUT /api/branch-operations/applications/{id}
 * Update an existing application's details in Branch Operations and generate an Audit Log of changes.
 *
 * (Unchanged — this endpoint touches exactly one application, so there is no
 * N+1 pattern here to optimize.)
 */
$app->put('/api/branch-operations/applications/{id}', function (Request $request, Response $response, $args) {
    $identifier = $args['id'];
    $decodedToken = $request->getAttribute('user');
    $data = $request->getParsedBody();

    if (!is_array($data)) {
        $raw = (string)$request->getBody();
        $data = json_decode($raw, true) ?: [];
    }

    $submittedFormData = $data['form_data'] ?? [];
    $loanType = $data['loan_type'] ?? null;

    if (empty($submittedFormData) || !is_array($submittedFormData)) {
        return \App\Utils\ApiResponse::json($response, 400, ['error' => 'Form data is required']);
    }

    try {
        $db = new Database();
        $conn = $db->getConnection();

        $userId = is_object($decodedToken)
            ? ($decodedToken->id ?? $decodedToken->user_id ?? null)
            : ($decodedToken['id'] ?? $decodedToken['user_id'] ?? null);

        if (!$userId) {
            return \App\Utils\ApiResponse::json($response, 401, ['error' => 'Unauthorized user']);
        }

        // Fetch editor employee details for the audit log
        $empStmt = $conn->prepare((
            "\n            SELECT e.id, e.\"employeeId\", e.\"userId\", e.\"firstName\", "
            . "e.\"lastName\", e.email, e.department, e.position, e.branch,\n                   b.name "
            . "as branch_name\n            FROM employee e\n            LEFT JOIN branches b ON e.branch "
            . "= b.id\n            WHERE e.\"userId\" = ? LIMIT 1\n        "
        ));
        $empStmt->execute([$userId]);
        $editorEmp = $empStmt->fetch(PDO::FETCH_ASSOC);

        $userBranch = $editorEmp['branch'] ?? null;
        if (!$userBranch) {
            $response->getBody()->write(json_encode(['error' => 'Loan application not found']));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(404);
        }
        $conn->beginTransaction();
        $editorName = 'Branch Officer';
        if ($editorEmp) {
            $editorName = trim(($editorEmp['firstName'] ?? '') . ' ' . ($editorEmp['lastName'] ?? ''));
            if (empty($editorName)) {
                $editorName = $editorEmp['email'] ?? 'Branch Officer';
            }
        }
        $editorRole = $editorEmp['position'] ?? 'Branch Operations';

        // Fetch existing application
        $findStmt = $conn->prepare((
            "\n            SELECT id, application_id, lead_id, loan_type, status, form_data, branch, "
            . "signatures, created_by, created_at, updated_at\n            FROM "
            . "public.loan_applications\n            WHERE (id::text = ? OR application_id = ?) AND "
            . "branch = ?\n            ORDER BY created_at DESC\n            LIMIT 1 FOR UPDATE\n        "
        ));
        $findStmt->execute([$identifier,$identifier,$userBranch]);
        $existingApp = $findStmt->fetch(PDO::FETCH_ASSOC);

        if (!$existingApp || !LoanFiles::hasTransferred($existingApp)) {
            $conn->rollBack();
            return \App\Utils\ApiResponse::json($response, 404, ['error' => 'Loan application not found']);
        }

        $oldFormData = is_string($existingApp['form_data'])
            ? json_decode($existingApp['form_data'], true)
            : ($existingApp['form_data'] ?: []);

        // Compute field-by-field diff between old and new form data
        $changes = [];
        $ignoreKeys = [
            'timeline', 'documents', 'edit_logs', 'stage_history', 'signatures',
            'created_at', 'updated_at', 'id', 'application_id', 'lead_id',
            'loan_type', 'status', 'stage', 'current_stage', 'branch', 'branch_name',
            'created_by', 'creator_name', 'from'
        ];
        $allKeys = array_unique(array_merge(array_keys($oldFormData), array_keys($submittedFormData)));

        foreach ($allKeys as $key) {
            if (in_array(strtolower($key), $ignoreKeys)) {
                continue;
            }

            $oldVal = isset($oldFormData[$key]) ? (string)$oldFormData[$key] : '';
            $newVal = isset($submittedFormData[$key]) ? (string)$submittedFormData[$key] : '';

            $oldTrim = trim($oldVal);
            $newTrim = trim($newVal);

            if ($oldTrim !== $newTrim) {
                $changes[] = [
                    'field' => $key,
                    'label' => getLoanFieldFriendlyLabel($key),
                    'person' => getLoanFieldPerson($key),
                    'old_value' => $oldTrim !== '' ? $oldTrim : '—',
                    'new_value' => $newTrim !== '' ? $newTrim : '—'
                ];
            }
        }

        // Clean new form data (removing nulls, empty strings, and audit logs)
        $cleanedFormData = [];
        $keysToStrip = $ignoreKeys;
        foreach ($submittedFormData as $k => $v) {
            if (in_array(strtolower($k), $keysToStrip, true)) {
                continue;
            }
            if ($v !== null && !(is_string($v) && trim($v) === '')) {
                $cleanedFormData[$k] = $v;
            }
        }

        // Preserve original stage timeline only (excluding any edit events)
        $existingTimeline = $oldFormData['timeline'] ?? [];
        if (!is_array($existingTimeline)) {
            $existingTimeline = [];
        }
        $cleanTimeline = [];
        foreach ($existingTimeline as $ev) {
            if (isset($ev['stage']) && $ev['stage'] === 'Application Updated') {
                continue;
            }
            if (isset($ev['action']) && stripos($ev['action'], 'Modified') !== false) {
                continue;
            }
            $cleanTimeline[] = $ev;
        }
        foreach ($oldFormData as $key => $value) {
            if (
                in_array(strtolower($key), $ignoreKeys, true) && !in_array(strtolower($key), ['documents',
                'edit_logs','timeline'], true)
            ) {
                $cleanedFormData[$key] = $value;
            }
        }
        $cleanedFormData['timeline'] = $cleanTimeline;
        unset($cleanedFormData['edit_logs']);

        // If changes were detected, save ONLY to dedicated public.loan_application_audit_logs table
        if (!empty($changes)) {
            // Save to dedicated public.loan_application_audit_logs table
            try {
                $auditStmt = $conn->prepare((
                    "\n                    INSERT INTO public.loan_application_audit_logs (\n          "
                    . '              application_id, loan_application_id, editor_name, editor_user_id, '
                    . "changes, changes_count, created_at\n                    ) VALUES (?, ?, ?, ?, "
                    . "?::jsonb, ?, NOW())\n                "
                ));
                $auditStmt->execute([
                    $existingApp['application_id'] ?: (string)$existingApp['id'],
                    $existingApp['id'],
                    $editorName,
                    $userId ? (string)$userId : null,
                    json_encode($changes, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                    count($changes)
                ]);
            } catch (\Exception $e) {
                throw $e;
            }
        }

        // Preserve application ID & loan type
        if (!empty($existingApp['application_id'])) {
            $cleanedFormData['application_id'] = $existingApp['application_id'];
        }
        if ($loanType) {
            $cleanedFormData['loan_type'] = $loanType;
        }

        $newApplicantName = $cleanedFormData['applicant_name'] ?? $oldFormData['applicant_name'] ?? $existingApp[
            'applicant_name'] ?? '';
        $newPhone = $cleanedFormData['phone_number'] ?? $oldFormData['phone_number'] ?? $existingApp['phone_number']
            ?? '';
        $newLoanType = $loanType ?: ($existingApp['loan_type'] ?: 'Personal Loan');

        $jsonPayload = json_encode($cleanedFormData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $updateStmt = $conn->prepare((
            "\n            UPDATE public.loan_applications\n            SET form_data = ?::jsonb,\n    "
            . "            loan_type = ?,\n                updated_at = NOW()\n            WHERE id = ? "
            . "AND branch = ?\n            RETURNING id, application_id, lead_id, loan_type, status, "
            . "form_data, branch, signatures, created_at, updated_at\n        "
        ));
        $updateStmt->execute([
            $jsonPayload,
            $newLoanType,
            $existingApp['id'],$userBranch
        ]);
        $updatedRecord = $updateStmt->fetch(PDO::FETCH_ASSOC);

        if ($updatedRecord) {
            if (isset($updatedRecord['form_data']) && is_string($updatedRecord['form_data'])) {
                $updatedRecord['form_data'] = json_decode($updatedRecord['form_data'], true);
            }
            if (isset($updatedRecord['signatures']) && is_string($updatedRecord['signatures'])) {
                $updatedRecord['signatures'] = json_decode($updatedRecord['signatures'], true);
            }
            $updatedRecord = LoanFiles::presentRow($updatedRecord);
            $updatedRecord['documents'] = LoanDocuments::fetch($conn, (string) $updatedRecord['id']);

            // Fetch audit logs from dedicated table
            $auditLogs = [];
            try {
                $auditStmt = $conn->prepare((
                    "\n                    SELECT id, application_id, loan_application_id, "
                    . "editor_name, editor_user_id, changes, changes_count, created_at\n                 "
                    . "   FROM public.loan_application_audit_logs\n                    WHERE "
                    . "application_id = ? OR loan_application_id = ?\n                    ORDER BY "
                    . "created_at ASC\n                "
                ));
                $auditStmt->execute([$existingApp['application_id'] ?: (string)$existingApp['id'], $existingApp['id']]);
                $auditLogs = $auditStmt->fetchAll(PDO::FETCH_ASSOC);
                foreach ($auditLogs as &$al) {
                    if (is_string($al['changes'])) {
                        $al['changes'] = json_decode($al['changes'], true) ?: [];
                    }
                }
            } catch (\Exception $e) {
                error_log('Request failed: ' . get_class($e));
            }
            $updatedRecord['audit_logs'] = $auditLogs;
        }

        if (!$updatedRecord) {
            throw new \RuntimeException('Application changed.');
        }
        $conn->commit();
        $response->getBody()->write(json_encode([
            'success' => true,
            'message' => !empty($changes) ? 'Application updated successfully with audit trail'
                : 'Application saved (no changes detected)',
            'application' => $updatedRecord,
            'changes_count' => count($changes),
            'changes' => $changes
        ]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    } catch (\PDOException $e) {
        if (isset($conn) && $conn->inTransaction()) {
            $conn->rollBack();
        }
        error_log('Request failed: ' . get_class($e));
        return \App\Utils\ApiResponse::json(
            $response,
            500,
            ['error' => 'Database error while updating application: ' . \App\Utils\SafeError::message($e)]
        );
    } catch (\Exception $e) {
        if (isset($conn) && $conn->inTransaction()) {
            $conn->rollBack();
        }
        error_log('Request failed: ' . get_class($e));
        return \App\Utils\ApiResponse::json(
            $response,
            500,
            ['error' => 'An error occurred while updating application: ' . \App\Utils\SafeError::message($e)]
        );
    }
})->add(new AuthMiddleware(['admin'], 'branchOperations'));
