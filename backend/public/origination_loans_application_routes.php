<?php

use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\ResponseInterface as Response;
use App\Config\Database;
use App\Utils\LoanFiles;
use App\Services\LoanDocuments;
use App\Utils\PrivateMedia;

/*
 * Endpoint to submit or save draft for a loan application in DB table public.loan_applications.
 */

$app->post('/api/loans/applications', function (Request $request, Response $response, $args) {
    $user = $request->getAttribute('user');
    $data = $request->getParsedBody();

    if (!is_array($data)) {
        $raw = (string)$request->getBody();
        $data = json_decode($raw, true) ?: [];
    }

    $loanType = trim($data['loan_type'] ?? 'Business Loan');
    $applicantName = trim($data['applicant_name'] ?? '');
    $phoneNumber = trim($data['phone_number'] ?? '');
    $status = trim($data['status'] ?? 'Created');
    $formData = $data['form_data'] ?? $data;
    $leadId = $data['lead_id'] ?? $formData['lead_id'] ?? null;
    if ($leadId === '') {
        $leadId = null;
    }
    if (
        !is_array($formData) || !in_array($status, ['Draft','Created'], true) || !empty($data['documents'])
        || !empty($formData['documents'])
    ) {
        return LoanFiles::jsonResponse(
            $response,
            400,
            ['error' => 'Use the dedicated document upload and signed transfer routes.']
        );
    }

    // Extract fallback name / phone from form_data if not top-level
    if (empty($applicantName) && !empty($formData['applicant_name'])) {
        $applicantName = trim($formData['applicant_name']);
    }
    if (empty($phoneNumber) && !empty($formData['phone_number'])) {
        $phoneNumber = trim($formData['phone_number']);
    }

    // Default placeholders for draft entries
    if ($status === 'Draft') {
        if (empty($applicantName)) {
            $applicantName = 'Draft Application';
        }
        if (empty($phoneNumber)) {
            $phoneNumber = '0000000000';
        }
    }

    if (empty($applicantName) || empty($phoneNumber)) {
        $response->getBody()->write(json_encode([
            'error' => 'Applicant Name and Phone Number are required.'
        ]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    }

    // Preserve applicant_name & phone_number inside form_data json
    $formData['applicant_name'] = $applicantName;
    $formData['phone_number'] = $phoneNumber;

    try {
        $db = new Database();
        $conn = $db->getConnection();

        if (!$conn) {
            throw new Exception("Database connection failed");
        }

        // Filter out empty string, null, or whitespace-only fields from form_data json payload
        $cleanedFormData = [];
        foreach ($formData as $k => $v) {
            if (
                in_array(strtolower((string)$k), ['documents','id','application_id','created_by','branch',
                'signatures','edit_logs','audit_logs','timeline','stage','current_stage','stage_history'], true)
            ) {
                continue;
            }
            if ($v !== null && !(is_string($v) && trim($v) === '')) {
                $cleanedFormData[$k] = $v;
            }
        }

        $jsonPayload = json_encode($cleanedFormData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        // Resolve user ID safely as string (supports both UUID strings and integer IDs)
        $createdById = null;
        if (is_object($user)) {
            $createdById = isset($user->id) ? (string)$user->id : (isset($user->user_id) ? (string)$user->user_id
                : null);
        } elseif (is_array($user)) {
            $createdById = isset($user['id']) ? (string)$user['id'] : (isset($user['user_id']) ? (string)$user[
                'user_id'] : (isset($user['sub']) ? (string)$user['sub'] : null));
        }

        // Fetch user's branch from employee table
        $branchStmt = $conn->prepare('SELECT branch FROM public.employee WHERE "userId" = ? LIMIT 1');
        $branchStmt->execute([$createdById]);
        $emp = $branchStmt->fetch(PDO::FETCH_ASSOC);
        $userBranch = $emp['branch'] ?? null;

        $conn->beginTransaction();
        if (!empty($leadId)) {
            $lead = $conn->prepare((
                'SELECT id FROM public.loan_leads WHERE id::text=? AND (created_by=? OR ? = \'admin\') '
                . 'FOR SHARE'
            ));
            $lead->execute([(string)$leadId,$createdById,$user->role]);
            if (!$lead->fetchColumn()) {
                $conn->rollBack();
                $response->getBody()->write(json_encode(['error' => 'Lead not found']));
                return $response->withHeader('Content-Type', 'application/json')->withStatus(404);
            }
        }
        $existingDraft = null;
        $appId = $data['id'] ?? $data['application_id'] ?? $formData['id'] ?? $formData['application_id'] ?? null;
        if (!empty($appId)) {
            $checkStmt = $conn->prepare('
                SELECT id, application_id FROM public.loan_applications
                WHERE (id::text = ? OR application_id = ?) AND status = \'Draft\' AND (created_by=? OR ?=\'admin\')
                ORDER BY created_at DESC
                LIMIT 1 FOR UPDATE
            ');
            $checkStmt->execute([(string)$appId, (string)$appId,$createdById,$user->role]);
            $existingDraft = $checkStmt->fetch(PDO::FETCH_ASSOC);
            if (!$existingDraft) {
                $conn->rollBack();
                $response->getBody()->write(json_encode(['error' => 'Loan application not found']));
                return $response->withHeader('Content-Type', 'application/json')->withStatus(404);
            }
        }

        if (!$existingDraft && !empty($leadId)) {
            $checkStmt = $conn->prepare('
                SELECT id, application_id FROM public.loan_applications
                WHERE lead_id = ? AND loan_type = ? AND status = \'Draft\' AND (created_by=? OR ?=\'admin\')
                ORDER BY created_at DESC
                LIMIT 1 FOR UPDATE
            ');
            $checkStmt->execute([$leadId, $loanType,$createdById,$user->role]);
            $existingDraft = $checkStmt->fetch(PDO::FETCH_ASSOC);
        }

        if ($existingDraft) {
            $stmt = $conn->prepare((
                "\n                UPDATE public.loan_applications\n                SET status = ?, "
                . "form_data = ?::jsonb, branch = COALESCE(branch, ?), updated_at = NOW()\n              "
                . "  WHERE id = ?\n                RETURNING id, application_id, lead_id, loan_type, "
                . "status, form_data, branch, signatures, created_at, updated_at\n            "
            ));
            $stmt->execute([
                $status,
                $jsonPayload,
                $userBranch,
                $existingDraft['id']
            ]);
        } else {
            $applicationId = 'LA' . random_int(100000, 999999);
            $stmt = $conn->prepare((
                "\n                INSERT INTO public.loan_applications (application_id, lead_id, "
                . "loan_type, status, form_data, branch, created_by, created_at, updated_at)\n           "
                . "     VALUES (?, ?, ?, ?, ?::jsonb, ?, ?, NOW(), NOW())\n                RETURNING id, "
                . 'application_id, lead_id, loan_type, status, form_data, branch, signatures, '
                . "created_at, updated_at\n            "
            ));

            $stmt->execute([
                $applicationId,
                $leadId,
                $loanType,
                $status,
                $jsonPayload,
                $userBranch,
                $createdById
            ]);
        }

        $application = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($application) {
            if (isset($application['form_data']) && is_string($application['form_data'])) {
                $application['form_data'] = json_decode($application['form_data'], true);
            }
            if (isset($application['signatures']) && is_string($application['signatures'])) {
                $application['signatures'] = json_decode($application['signatures'], true);
            }

            $appId = $application['id'];
            $application = LoanFiles::presentRow($application);
            $application['documents'] = LoanDocuments::fetch($conn, (string) $application['id']);
        }

        $conn->commit();
        $response->getBody()->write(json_encode([
            'success' => true,
            'message' => $status === 'Draft' ? 'Loan application draft saved to database'
                : 'Loan application created successfully',
            'application' => $application
        ]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(201);
    } catch (\PDOException $e) {
        if (isset($conn) && $conn->inTransaction()) {
            $conn->rollBack();
        }
        error_log('Request failed: ' . get_class($e));
        return \App\Utils\ApiResponse::json($response, 500, ['error' => 'Database error while saving to DB: '
            . \App\Utils\SafeError::message($e)]);
    } catch (\Exception $e) {
        if (isset($conn) && $conn->inTransaction()) {
            $conn->rollBack();
        }
        error_log('Request failed: ' . get_class($e));
        return \App\Utils\ApiResponse::json($response, 500, ['error' => 'An error occurred while saving to database']);
    }
})->add(new \App\Middleware\AuthMiddleware(['admin'], 'loanOrigination'));

/**
 * Endpoint to list submitted & draft loan applications.
 */
$app->get('/api/loans/applications', function (Request $request, Response $response, $args) {
    $user = $request->getAttribute('user');

    try {
        $db = new Database();
        $conn = $db->getConnection();

        $userId = null;
        $userRole = 'employee';
        if (is_object($user)) {
            $userId = isset($user->id) ? (string)$user->id : null;
            $userRole = $user->role ?? 'employee';
        } elseif (is_array($user)) {
            $userId = isset($user['id']) ? (string)$user['id'] : null;
            $userRole = $user['role'] ?? 'employee';
        }

        $queryParams = $request->getQueryParams();
        $page = null;
        $bindings = [$userId,$userRole];
        $restriction = '';
        if (array_key_exists('limit', $queryParams)) {
            $meta = $conn->prepare((
                'SELECT '
                . 'id,application_id,lead_id,status,created_at,updated_at,COALESCE(NULLIF(loan_type,\'\')'
                . ',form_data->>\'loan_type\',\'Personal Loan\') AS '
                . 'loan_type,COALESCE(NULLIF(form_data->>\'applicant_name\',\'\'),form_data->>\'name\',\''
                . '\') AS '
                . 'applicant_name,COALESCE(NULLIF(form_data->>\'phone_number\',\'\'),form_data->>\'phone'
                . '\',\'\') AS phone_number FROM public.loan_applications WHERE created_by=? OR '
                . '?=\'admin\''
            ));
            $meta->execute($bindings);
            $page = \App\Utils\LoanApplicationPage::select($meta->fetchAll(PDO::FETCH_ASSOC), $queryParams);
            if (!$page['ids']) {
                return LoanFiles::jsonResponse($response, 200, ['success' => true,'applications' => [
                    ]] + \App\Utils\LoanApplicationPage::publicResult($page));
            }
            $restriction = ' AND la.id IN (' . implode(',', array_fill(0, count($page['ids']), '?')) . ')';
            $bindings = array_merge($bindings, $page['ids']);
        }
        $stmt = $conn->prepare((
            "\n            SELECT \n                la.id, \n                la.application_id, \n     "
            . "           la.lead_id, \n                la.loan_type, \n                la.status, \n    "
            . "            la.form_data, \n                la.branch, \n                b.name AS "
            . "branch_name, \n                la.signatures, \n                la.created_at, \n         "
            . "       la.updated_at\n            FROM public.loan_applications la\n            LEFT JOIN "
            . 'public.branches b ON b.id = CASE WHEN pg_input_is_valid(la.branch, \'uuid\') THEN '
            . "CAST(la.branch AS uuid) END\n            WHERE (la.created_by = ? OR ? = 'admin')"
        ) . $restriction . '
            ORDER BY la.created_at DESC,la.id DESC
        ');

        $stmt->execute($bindings);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // OPTIMIZATION: fetch documents for every row in one query instead of
        // one query per row (was N+1 — a list of 50 applications meant 51 queries).
        $docsByAppId = LoanDocuments::batch($conn, $rows);

        $applicationIds = [];
        $rowIds = [];
        foreach ($rows as $row) {
            $applicationIds[(string)($row['application_id'] ?: $row['id'])] = true;
            $rowIds[(string)$row['id']] = true;
        }

        $auditLogsByKey = [];
        if ($applicationIds || $rowIds) {
            $applicationIds = array_keys($applicationIds);
            $rowIds = array_keys($rowIds);
            $auditConditions = [];
            $auditParams = [];

            if ($applicationIds) {
                $auditConditions[] = 'application_id IN (' . implode(',', array_fill(
                    0,
                    count($applicationIds),
                    '?'
                )) . ')';
                $auditParams = array_merge($auditParams, $applicationIds);
            }
            if ($rowIds) {
                $auditConditions[] = 'loan_application_id IN (' . implode(',', array_fill(
                    0,
                    count($rowIds),
                    '?'
                )) . ')';
                $auditParams = array_merge($auditParams, $rowIds);
            }

            $auditStmt = $conn->prepare('
                SELECT id, application_id, loan_application_id, editor_name, editor_user_id,
                       changes, changes_count, created_at
                FROM public.loan_application_audit_logs
                WHERE ' . implode(' OR ', $auditConditions) . '
                ORDER BY created_at ASC
            ');
            $auditStmt->execute($auditParams);

            foreach ($auditStmt->fetchAll(PDO::FETCH_ASSOC) as $auditLog) {
                if (!empty($auditLog['application_id'])) {
                    $auditLogsByKey['app:' . $auditLog['application_id']][] = $auditLog;
                }
                if (!empty($auditLog['loan_application_id'])) {
                    $auditLogsByKey['row:' . $auditLog['loan_application_id']][] = $auditLog;
                }
            }
        }

        foreach ($rows as &$row) {
            if (isset($row['form_data']) && is_string($row['form_data'])) {
                $row['form_data'] = json_decode($row['form_data'], true);
            }
            if (isset($row['signatures']) && is_string($row['signatures'])) {
                $row['signatures'] = json_decode($row['signatures'], true);
            }
            $row = LoanFiles::presentRow($row);
            $row['documents'] = LoanDocuments::resolve($docsByAppId, (string) $row['id']);

            $auditLogs = [];
            $seenAuditLogIds = [];
            $auditKeys = [
                'app:' . ($row['application_id'] ?: (string)$row['id']),
                'row:' . $row['id'],
            ];
            foreach ($auditKeys as $auditKey) {
                foreach ($auditLogsByKey[$auditKey] ?? [] as $auditLog) {
                    if (isset($seenAuditLogIds[$auditLog['id']])) {
                        continue;
                    }
                    $seenAuditLogIds[$auditLog['id']] = true;
                    if (is_string($auditLog['changes'])) {
                        $auditLog['changes'] = json_decode($auditLog['changes'], true) ?: [];
                    }
                    $auditLogs[] = $auditLog;
                }
            }
            usort($auditLogs, fn($a, $b) => strtotime($a['created_at']) <=> strtotime($b['created_at']));
            $row['audit_logs'] = $auditLogs;
        }
        unset($row);
        if ($page !== null) {
            $rows = \App\Utils\LoanApplicationPage::order($rows, $page['ids']);
        }

        $response->getBody()->write(json_encode([
            'success' => true,
            'applications' => $rows
        ] + ($page !== null ? \App\Utils\LoanApplicationPage::publicResult($page) : [])));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    } catch (\Exception $e) {
        error_log('Request failed: ' . get_class($e));
        return \App\Utils\ApiResponse::json($response, 500, ['error' => 'Error fetching loan applications']);
    }
})->add(new \App\Middleware\AuthMiddleware(['admin'], 'loanOrigination'));

// Photo bytes are accepted only through an owner-scoped, validated upload.
$app->post('/api/loans/applications/{id}/documents', function (Request $request, Response $response, $args) {
    $conn = null;
    try {
        $conn = (new Database())->getConnection();
        $actor = $request->getAttribute('user');
        $row = LoanFiles::findOwned($conn, $args['id'], $actor);
        if (!$row) {
            return LoanFiles::jsonResponse($response, 404, ['error' => 'Loan application not found']);
        }
        if (!LoanFiles::editable($row)) {
            return LoanFiles::jsonResponse($response, 409, ['error' => 'Application is not editable']);
        }
        $slot = $request->getParsedBody()['slot_key'] ?? null;
        $file = $request->getUploadedFiles()['file'] ?? null;
        if (
            !is_string($slot) || !in_array(
                $slot,
                LoanFiles::requiredSlots(LoanFiles::json($row['form_data'])),
                true
            ) || !$file instanceof \Psr\Http\Message\UploadedFileInterface
        ) {
            throw new \InvalidArgumentException('Select an applicable photo and upload a file.');
        }
        $id = (string)$row['id'];
        $key = PrivateMedia::upload($conn, 'loan_documents', $id, $file);
        $conn->beginTransaction();
        $locked = LoanFiles::findOwned($conn, $id, $actor, true);
        if (
            !$locked || !LoanFiles::editable($locked) || !in_array($slot, LoanFiles::requiredSlots(LoanFiles::json(
                $locked['form_data']
            )), true)
        ) {
            $conn->rollBack();
            return LoanFiles::jsonResponse($response, 409, ['error' => 'Application changed during upload']);
        }
        $stmt = $conn->prepare((
            'INSERT INTO public.loan_documents(application_id,slot_key,url,updated_at) '
            . 'VALUES(?,?,?,now()) ON CONFLICT(application_id,slot_key) DO UPDATE SET '
            . 'url=EXCLUDED.url,updated_at=now()'
        ));
        $stmt->execute([$id,$slot,$key]);
        $docs = LoanDocuments::fetch($conn, (string) $id);
        $conn->commit();
        return LoanFiles::jsonResponse($response, 200, ['success' => true,'documents' => $docs]);
    } catch (\InvalidArgumentException $e) {
        if ($conn && $conn->inTransaction()) {
            $conn->rollBack();
        }
        return LoanFiles::jsonResponse($response, 400, ['error' => \App\Utils\SafeError::message($e)]);
    } catch (\Throwable $e) {
        if ($conn && $conn->inTransaction()) {
            $conn->rollBack();
        }
        error_log('Loan photo upload failed');
        return LoanFiles::jsonResponse($response, 503, ['error' => 'Unable to upload document']);
    }
})->add(new \App\Middleware\AuthMiddleware(['admin'], 'loanOrigination'));

$app->delete('/api/loans/applications/{id}/documents/{docKey}', function (Request $request, Response $response, $args) {
    $conn = null;
    try {
        $conn = (new Database())->getConnection();
        $conn->beginTransaction();
        $row = LoanFiles::findOwned($conn, $args['id'], $request->getAttribute('user'), true);
        if (!$row) {
            $conn->rollBack();
            return LoanFiles::jsonResponse($response, 404, ['error' => 'Loan application not found']);
        }
        if (!LoanFiles::editable($row) || !in_array($args['docKey'], LoanFiles::SLOTS, true)) {
            $conn->rollBack();
            return LoanFiles::jsonResponse($response, 409, ['error' => 'Application or document is not editable']);
        }
        $stmt = $conn->prepare('DELETE FROM public.loan_documents WHERE application_id=? AND slot_key=?');
        $stmt->execute([(string)$row['id'],$args['docKey']]);
        $docs = LoanDocuments::fetch($conn, (string) $row['id']);
        $conn->commit();
        return LoanFiles::jsonResponse($response, 200, ['success' => true,'documents' => $docs]);
    } catch (\Throwable $e) {
        if ($conn && $conn->inTransaction()) {
            $conn->rollBack();
        }
        return LoanFiles::jsonResponse($response, 503, ['error' => 'Unable to delete document']);
    }
})->add(new \App\Middleware\AuthMiddleware(['admin'], 'loanOrigination'));

// Do not allow a caller to inject a signature URL, timeline, or transfer status.
$app->patch('/api/loans/applications/{id}/status', function (Request $request, Response $response, $args) {
    try {
        $conn = (new Database())->getConnection();
        $row = LoanFiles::findOwned($conn, $args['id'], $request->getAttribute('user'));
        return $row ? LoanFiles::jsonResponse($response, 400, ['error' => 'Use the signed transfer route.'])
            : LoanFiles::jsonResponse($response, 404, ['error' => 'Loan application not found']);
    } catch (\Throwable $e) {
        return LoanFiles::jsonResponse($response, 503, ['error' => 'Unable to update application']);
    }
})->add(new \App\Middleware\AuthMiddleware(['admin'], 'loanOrigination'));

// Validate the signature and all required photos before atomically recording the transfer.
$app->post('/api/loans/applications/{id}/transfer', function (Request $request, Response $response, $args) {
    $conn = null;
    try {
        $conn = (new Database())->getConnection();
        $actor = $request->getAttribute('user');
        $row = LoanFiles::findOwned($conn, $args['id'], $actor);
        if (!$row) {
            return LoanFiles::jsonResponse($response, 404, ['error' => 'Loan application not found']);
        }
        $ready = function (array $r) use ($conn): bool {
            if (!LoanFiles::editable($r) || empty($r['branch'])) {
                return false;
            }
            $docs = LoanDocuments::fetch($conn, (string) $r['id']);
            return !array_diff(LoanFiles::requiredSlots(LoanFiles::json($r['form_data'])), array_keys($docs));
        };
        if (!$ready($row)) {
            return LoanFiles::jsonResponse(
                $response,
                409,
                ['error' => 'Application must have an assigned branch and all required photos before transfer.']
            );
        }
        $file = $request->getUploadedFiles()['signature_file'] ?? null;
        if (!$file instanceof \Psr\Http\Message\UploadedFileInterface) {
            throw new \InvalidArgumentException('Signature image is required.');
        }
        $id = (string)$row['id'];
        $key = PrivateMedia::upload($conn, 'loan_signatures', $id, $file);
        $conn->beginTransaction();
        $locked = LoanFiles::findOwned($conn, $id, $actor, true);
        if (!$locked || !$ready($locked)) {
            $conn->rollBack();
            return LoanFiles::jsonResponse($response, 409, ['error' => 'Application changed during transfer']);
        }
        $form = LoanFiles::json($locked['form_data']);
        $event = ['stage' => 'Branch Operations','timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
            'signature' => LoanFiles::signaturePath($id, $key),'signed_by' => $actor->id];
        $form['timeline'] = is_array($form['timeline'] ?? null) ? $form['timeline'] : [];
        $form['timeline'][] = $event;
        $stmt = $conn->prepare((
            'UPDATE public.loan_applications SET status=\'Under '
            . 'Review\',form_data=?::jsonb,signatures=?::jsonb,updated_at=now() WHERE id=?'
        ));
        $stmt->execute([json_encode($form, JSON_UNESCAPED_SLASHES),json_encode(['Origination' => $key]),$id]);
        $conn->commit();
        return LoanFiles::jsonResponse($response, 200, ['success' => true,'status' => 'Under Review',
            'timelineEvent' => $event]);
    } catch (\InvalidArgumentException $e) {
        if ($conn && $conn->inTransaction()) {
            $conn->rollBack();
        }return LoanFiles::jsonResponse($response, 400, ['error' => \App\Utils\SafeError::message($e)]);
    } catch (\Throwable $e) {
        if ($conn && $conn->inTransaction()) {
            $conn->rollBack();
        }error_log('Signed loan transfer failed');
        return LoanFiles::jsonResponse($response, 503, ['error' => 'Unable to transfer application']);
    }
})->add(new \App\Middleware\AuthMiddleware(['admin'], 'loanOrigination'));

$app->get('/api/media/loan-applications/{id}/documents/{slot}/{version}', function (
    Request $request,
    Response $response,
    $args
) {
    try {
        $conn = (new Database())->getConnection();
        $row = LoanFiles::readable($conn, $args['id'], $request->getAttribute('user'));
        if (!$row || !in_array($args['slot'], LoanFiles::SLOTS, true)) {
            return LoanFiles::jsonResponse($response, 404, ['error' => 'Document not found']);
        }
        $stmt = $conn->prepare('SELECT url FROM public.loan_documents WHERE application_id=? AND slot_key=?');
        $stmt->execute([$args['id'],$args['slot']]);
        $key = $stmt->fetchColumn();
        $doc = LoanFiles::presentDocument($args['id'], $args['slot'], $key);
        if (!$doc || $doc['url'] !== $request->getUri()->getPath()) {
            return LoanFiles::jsonResponse($response, 404, ['error' => 'Document not found']);
        }
        return PrivateMedia::deliver($conn, $response, 'loan_documents', $key);
    } catch (\Throwable $e) {
        return LoanFiles::jsonResponse($response, 503, ['error' => 'Unable to load document']);
    }
})->add(new \App\Middleware\AuthMiddleware(['admin'], ['loanOrigination','branchOperations']));

$app->get('/api/media/loan-applications/{id}/signature/{version}', function (
    Request $request,
    Response $response,
    $args
) {
    try {
        $conn = (new Database())->getConnection();
        $row = LoanFiles::readable($conn, $args['id'], $request->getAttribute('user'));
        $key = LoanFiles::json($row['signatures'] ?? null)['Origination'] ?? null;
        if (!$row || LoanFiles::signaturePath($args['id'], $key) !== $request->getUri()->getPath()) {
            return LoanFiles::jsonResponse($response, 404, ['error' => 'Signature not found']);
        }
        return PrivateMedia::deliver($conn, $response, 'loan_signatures', $key);
    } catch (\Throwable $e) {
        return LoanFiles::jsonResponse($response, 503, ['error' => 'Unable to load signature']);
    }
})->add(new \App\Middleware\AuthMiddleware(['admin'], ['loanOrigination','branchOperations']));

/**
 * Endpoint to delete a loan application.
 */
$app->delete('/api/loans/applications/{id}', function (Request $request, Response $response, $args) {
    $identifier = $args['id'];

    try {
        $db = new Database();
        $conn = $db->getConnection();

        $actor = $request->getAttribute('user');
        $conn->beginTransaction();
        $stmt = $conn->prepare((
            'SELECT id FROM public.loan_applications WHERE (id::text=? OR application_id=?) AND '
            . '(created_by=? OR ?=\'admin\') FOR UPDATE'
        ));
        $stmt->execute([$identifier,$identifier,$actor->id,$actor->role]);

        $deletedId = $stmt->fetchColumn();
        if ($deletedId) {
            // Lock the parent, remove its dependent records, then delete the parent.
            // Audit rows remain preserved by their existing ON DELETE SET NULL relationship.
            $conn->prepare('DELETE FROM public.loan_documents WHERE application_uuid=?')->execute([(string)$deletedId]);
            $delete = $conn->prepare(
                'DELETE FROM public.loan_applications WHERE id=? AND (created_by=? OR ?=\'admin\')'
            );
            $delete->execute([(string)$deletedId,$actor->id,$actor->role]);
            if ($delete->rowCount() !== 1) {
                throw new \RuntimeException('Locked loan deletion failed');
            }
            $conn->commit();
            return \App\Utils\ApiResponse::json($response, 200, ['success' => true,
                'message' => 'Loan application deleted successfully']);
        } else {
            $conn->rollBack();
            return \App\Utils\ApiResponse::json($response, 404, ['error' => 'Loan application not found']);
        }
    } catch (\Exception $e) {
        if (isset($conn) && $conn->inTransaction()) {
            $conn->rollBack();
        }
        error_log('Request failed: ' . get_class($e));
        return \App\Utils\ApiResponse::json($response, 500, ['error' => 'Error deleting loan application']);
    }
})->add(new \App\Middleware\AuthMiddleware(['admin'], 'loanOrigination'));
