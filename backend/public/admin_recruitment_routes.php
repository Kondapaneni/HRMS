<?php

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use App\Middleware\AuthMiddleware;
use App\Config\Database;
use App\Utils\PrivateMedia;
use App\Utils\JobDescriptionFiles;
use App\Utils\OfferLetterFiles;
use App\Utils\ResumeFiles;

// Get all candidate users
/** @var \Slim\App $app */
$app->get('/api/admin/candidates', function (Request $request, Response $response, $args) {
    $db = new Database();
    $conn = $db->getConnection();
    $params = $request->getQueryParams();
    [$limit,$offset] = \App\Utils\Pagination::bounds($params);
    $search = trim($params['search'] ?? '');

    $where = "WHERE role IN ('candidate', 'employee')";
    $queryParams = [];
    if (!empty($search)) {
        $where .= ' AND ("firstName" ILIKE ? OR "lastName" ILIKE ? OR email ILIKE ?)';
        $searchTerm = '%' . $search . '%';
        $queryParams = [$searchTerm, $searchTerm, $searchTerm];
    }

    try {
        $stmt = $conn->prepare(
            "SELECT id, \"firstName\", \"lastName\", email FROM users {$where} ORDER BY \"firstName\" ASC, "
                . "\"lastName\" ASC, id ASC LIMIT ? OFFSET ?"
        );
        $paramIndex = 1;
        foreach ($queryParams as $p) {
            $stmt->bindValue($paramIndex++, $p);
        }
        $stmt->bindValue($paramIndex++, $limit, PDO::PARAM_INT);
        $stmt->bindValue($paramIndex, $offset, PDO::PARAM_INT);
        $stmt->execute();
        $candidates = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $stmtCount = $conn->prepare("SELECT COUNT(*) FROM users {$where}");
        $paramIndex = 1;
        foreach ($queryParams as $p) {
            $stmtCount->bindValue($paramIndex++, $p);
        }
        $stmtCount->execute();
        $totalCount = (int)$stmtCount->fetchColumn();

        $response->getBody()->write(json_encode([
            'candidates' => $candidates,
            'total' => $totalCount
        ]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    } catch (Exception $e) {
        return \App\Utils\ApiResponse::json($response, 500, ['error' => \App\Utils\SafeError::message($e)]);
    }
})->add(new AuthMiddleware(['admin'], 'recruitment'));

// Get all jobs
$app->get('/api/admin/jobs', function (Request $request, Response $response, $args) {
    $db = new Database();
    $conn = $db->getConnection();
    $params = $request->getQueryParams();
    [$limit,$offset] = \App\Utils\Pagination::bounds($params);
    $search = trim($params['search'] ?? '');

    $where = '';
    $queryParams = [];
    if (!empty($search)) {
        $where = 'WHERE j.title ILIKE ? OR j.department ILIKE ? OR j.location ILIKE ?';
        $searchTerm = '%' . $search . '%';
        $queryParams = [$searchTerm, $searchTerm, $searchTerm];
    }

    try {
        // We need to fetch jobs along with the count of applications
        $stmt = $conn->prepare("
            SELECT j.id, j.title, j.department, j.location, j.type, j.status, j.description, j.experience, "
                . "j.salary_min, j.salary_max, j.vacancy, j.skills, j.qualification, j.deadline, "
                . "j.description_pdf_url, j.created_at, j.updated_at,\x20
                   (SELECT COUNT(*) FROM applications a WHERE a.job_id = j.id) as applications_count
            FROM jobs j
            {$where}
            ORDER BY j.created_at DESC, j.id DESC
            LIMIT ? OFFSET ?
        ");
        $paramIndex = 1;
        foreach ($queryParams as $p) {
            $stmt->bindValue($paramIndex++, $p);
        }
        $stmt->bindValue($paramIndex++, $limit, PDO::PARAM_INT);
        $stmt->bindValue($paramIndex, $offset, PDO::PARAM_INT);
        $stmt->execute();
        $jobs = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Format it similarly to Supabase `applications: [{ count }]` structure
        foreach ($jobs as &$job) {
            $job['applications'] = [['count' => (int)$job['applications_count']]];
            unset($job['applications_count']);
            $job = JobDescriptionFiles::present($job, true);
        }
        unset($job);

        $stmtCount = $conn->prepare("SELECT COUNT(*) FROM jobs j {$where}");
        $paramIndex = 1;
        foreach ($queryParams as $p) {
            $stmtCount->bindValue($paramIndex++, $p);
        }
        $stmtCount->execute();
        $totalCount = (int)$stmtCount->fetchColumn();
        $published = (int)$conn->query("SELECT COUNT(*) FROM jobs WHERE status='Published'")->fetchColumn();

        $response->getBody()->write(json_encode([
            'jobs' => $jobs,
            'total' => $totalCount,
            'published' => $published
        ]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    } catch (Exception $e) {
        return \App\Utils\ApiResponse::json($response, 500, ['error' => \App\Utils\SafeError::message($e)]);
    }
})->add(new AuthMiddleware(['admin'], 'recruitment'));

// Create a new job
// Lightweight complete selector, served in bounded pages.
$app->get('/api/admin/jobs/options', function (Request $request, Response $response) {
    $conn = (new Database())->getConnection();
    [$limit,$offset] = \App\Utils\Pagination::bounds($request->getQueryParams());
    $stmt = $conn->prepare('SELECT id,title FROM jobs ORDER BY title,id LIMIT ? OFFSET ?');
    $stmt->bindValue(1, $limit, PDO::PARAM_INT);
    $stmt->bindValue(2, $offset, PDO::PARAM_INT);
    $stmt->execute();
    $response->getBody()->write(json_encode(['jobs' => $stmt->fetchAll(PDO::FETCH_ASSOC),
        'total' => (int)$conn->query('SELECT COUNT(*) FROM jobs')->fetchColumn()]));
    return $response->withHeader('Content-Type', 'application/json');
})->add(new AuthMiddleware(['admin'], 'recruitment'));

$app->post('/api/admin/jobs', function (Request $request, Response $response, $args) {
    $data = $request->getParsedBody() ?? [];
    $file = $request->getUploadedFiles()['description_file'] ?? null;
    if (
        !is_array($data) ||
        !is_string($data['title'] ?? null) ||
        trim($data['title']) === '' ||
        !empty($data['description_pdf_url']) ||
        ($file !== null &&
            !$file instanceof \Psr\Http\Message\UploadedFileInterface)
    ) {
        $response->getBody()->write(json_encode(['error' =>
            'Provide a title and an optional PDF attachment, not a file URL.']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    }
    $key = null;

    $db = new Database();
    $conn = $db->getConnection();

    try {
        if ($file !== null) {
            $key = PrivateMedia::upload($conn, 'job_descriptions', (string)$request->getAttribute('user')->id, $file);
        }
        $stmtInsert = $conn->prepare('
            INSERT INTO jobs (
                title, department, location, type, status, description, 
                experience, salary_min, salary_max, vacancy, skills, qualification, 
                deadline, description_pdf_url
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) RETURNING *
        ');

        // Handle empty strings for numeric/date fields
        $salaryMin = isset($data['salary_min']) && $data['salary_min'] !== '' ? $data['salary_min'] : null;
        $salaryMax = isset($data['salary_max']) && $data['salary_max'] !== '' ? $data['salary_max'] : null;
        $vacancy = isset($data['vacancy']) && $data['vacancy'] !== '' ? $data['vacancy'] : 1;
        $deadline = isset($data['deadline']) && $data['deadline'] !== '' ? $data['deadline'] : null;

        $stmtInsert->execute([
            $data['title'] ?? null,
            $data['department'] ?? null,
            $data['location'] ?? null,
            $data['type'] ?? null,
            $data['status'] ?? 'Draft',
            $data['description'] ?? null,
            $data['experience'] ?? null,
            $salaryMin,
            $salaryMax,
            $vacancy,
            $data['skills'] ?? null,
            $data['qualification'] ?? null,
            $deadline,
            $key
        ]);

        $newJob = $stmtInsert->fetch(PDO::FETCH_ASSOC);

        return \App\Utils\ApiResponse::json($response, 200, ['message' => 'Job created',
            'job' => JobDescriptionFiles::present($newJob, true)]);
    } catch (\InvalidArgumentException $e) {
        $response->getBody()->write(json_encode(['error' => 'Upload a valid PDF of at most 5 MiB.']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    } catch (\Throwable $e) {
        // An uncertain database write must not delete an attached document. Scoped orphan cleanup handles unused keys.
        error_log('Job creation or private description storage failed');
        $response->getBody()->write(json_encode(['error' => 'Unable to create job. Please try again.']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(503);
    }
})->add(new AuthMiddleware(['admin'], 'recruitment'));

$app->get('/api/admin/jobs/{id}/description', function (Request $request, Response $response, $args) {
    try {
        return JobDescriptionFiles::download((new Database())->getConnection(), $response, (string)$args['id'], true);
    } catch (\Throwable $e) {
        error_log('Private job description retrieval failed');
        return $response->withStatus(503)->withHeader('Cache-Control', 'no-store');
    }
})->add(new AuthMiddleware(['admin'], 'recruitment'));

// Update a job status
$app->put('/api/admin/jobs/{id}/status', function (Request $request, Response $response, $args) {
    $jobId = $args['id'];
    $data = $request->getParsedBody();
    $status = $data['status'] ?? '';

    if (!is_string($status) || !in_array($status, ['Draft', 'Published'], true)) {
        return \App\Utils\ApiResponse::json($response, 400, ['error' => 'Invalid job status.']);
    }

    $db = new Database();
    $conn = $db->getConnection();

    try {
        $stmt = $conn->prepare('UPDATE jobs SET status = ? WHERE id = ?');
        $stmt->execute([$status, $jobId]);

        return \App\Utils\ApiResponse::json($response, 200, ['message' => 'Job status updated']);
    } catch (Exception $e) {
        return \App\Utils\ApiResponse::json($response, 500, ['error' => \App\Utils\SafeError::message($e)]);
    }
})->add(new AuthMiddleware(['admin'], 'recruitment'));

// Get all applications
$app->get('/api/admin/applications', function (Request $request, Response $response, $args) {
    $db = new Database();
    $conn = $db->getConnection();
    $params = $request->getQueryParams();
    [$limit,$offset] = \App\Utils\Pagination::bounds($params);
    $search = trim($params['search'] ?? '');

    try {
        $where = '';
        $queryParams = [];

        if (!empty($search)) {
            $where = 'WHERE (u."firstName" ILIKE ? OR u."lastName" ILIKE ? OR u.email ILIKE ? OR j.title ILIKE ?)';
            $searchTerm = '%' . $search . '%';
            $queryParams = [$searchTerm, $searchTerm, $searchTerm, $searchTerm];
        }

        foreach (['job_id' => 'a.job_id','status' => 'a.status'] as $param => $column) {
            if (isset($params[$param]) && is_string($params[$param]) && $params[$param] !== '') {
                $where .= ($where ? ' AND ' : 'WHERE ') . $column . ' = ?';
                $queryParams[] = $params[$param];
            }
        }

        $sql = "
            SELECT a.id, a.job_id, a.candidate_id, a.resume_url, a.status, a.notice_period, a.cover_note, "
                . "a.applied_date, a.updated_at, a.offer_letter_key, a.resume_id, r.display_name AS "
                . "resume_name, j.title as job_title, j.department as job_department, j.location AS job_location,
                   u.\"firstName\" AS candidate_first_name,u.\"lastName\" AS candidate_last_name,u.email AS "
                       . "candidate_email, cp.phone AS candidate_phone, cp.experience AS candidate_experience,
                   (SELECT COUNT(*) FROM candidate_documents cd WHERE cd.candidate_id = a.candidate_id AND "
                       . "(cd.status = 'pending' OR cd.status IS NULL)) as pending_documents_count
            FROM applications a 
            JOIN jobs j ON a.job_id = j.id
            LEFT JOIN public.candidate_resumes r ON r.id=a.resume_id AND r.candidate_id=a.candidate_id
            LEFT JOIN users u ON a.candidate_id = u.id
            LEFT JOIN candidate_profiles cp ON cp.user_id=a.candidate_id
            {$where}
            ORDER BY a.applied_date DESC, a.id DESC
            LIMIT ? OFFSET ?
        ";

        $stmt = $conn->prepare($sql);
        $paramIndex = 1;
        foreach ($queryParams as $p) {
            $stmt->bindValue($paramIndex++, $p);
        }
        $stmt->bindValue($paramIndex++, $limit, PDO::PARAM_INT);
        $stmt->bindValue($paramIndex, $offset, PDO::PARAM_INT);
        $stmt->execute();
        $applications = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $stmtCount = $conn->prepare("
            SELECT COUNT(*) 
            FROM applications a 
            JOIN jobs j ON a.job_id = j.id
            LEFT JOIN users u ON a.candidate_id = u.id
            {$where}
        ");
        $paramIndex = 1;
        foreach ($queryParams as $p) {
            $stmtCount->bindValue($paramIndex++, $p);
        }
        $stmtCount->execute();
        $totalCount = (int)$stmtCount->fetchColumn();
        $stats = array_map('intval', $conn->query((
            'SELECT COUNT(*) AS total, COUNT(*) FILTER (WHERE status LIKE \'%Interview%\') AS '
            . "interviews,\n            COUNT(*) FILTER (WHERE status IN ('Hired','Selected','Converted "
            . 'to Employee\')) AS hired FROM applications'
        ))->fetch(PDO::FETCH_ASSOC));

        $appIds = array_column($applications, 'id');
        $timelinesByApp = [];
        if (!empty($appIds)) {
            $inPlaceholders = implode(',', array_fill(0, count($appIds), '?'));
            $stmtTimeline = $conn->prepare(
                "SELECT id, application_id, status_change, notes, created_at FROM application_timeline WHERE "
                    . "application_id IN ($inPlaceholders) ORDER BY created_at DESC"
            );
            $stmtTimeline->execute($appIds);
            while ($row = $stmtTimeline->fetch(PDO::FETCH_ASSOC)) {
                $timelinesByApp[$row['application_id']][] = $row;
            }
        }

        foreach ($applications as &$app) {
            $app['application_timeline'] = $timelinesByApp[$app['id']] ?? [];

            // Format to match Supabase structure expectations
            $app['jobs'] = [
                'title' => $app['job_title'],
                'department' => $app['job_department'],
                'location' => $app['job_location']
            ];
            $app['candidate'] = ['id' => $app['candidate_id'],'firstName' => $app['candidate_first_name'],
                'lastName' => $app['candidate_last_name'],'email' => $app['candidate_email']];
            $app['candidate_profile'] = ['phone' => $app['candidate_phone'],'experience' => $app[
                'candidate_experience']];
            unset(
                $app['job_title'],
                $app['job_department'],
                $app['job_location'],
                $app['candidate_first_name'],
                $app['candidate_last_name'],
                $app['candidate_email'],
                $app['candidate_phone'],
                $app['candidate_experience']
            );
            $app = ResumeFiles::presentApplication(OfferLetterFiles::present($app, true), true);
        }
        unset($app);

        $response->getBody()->write(json_encode([
            'applications' => $applications,
            'total' => $totalCount,
            'stats' => $stats
        ]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    } catch (Exception $e) {
        return \App\Utils\ApiResponse::json($response, 500, ['error' => \App\Utils\SafeError::message($e)]);
    }
})->add(new AuthMiddleware(['admin'], 'recruitment'));

// Generate a private offer and queue the notification only after the application update is committed.
$app->post('/api/admin/applications/{id}/offer-letter', function (Request $request, Response $response, $args) {
    $file = $request->getUploadedFiles()['file'] ?? null;
    if (!($file instanceof \Psr\Http\Message\UploadedFileInterface)) {
        $response->getBody()->write(json_encode(['error' => 'Select a PDF offer letter up to 5 MiB.']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    }
    $conn = (new Database())->getConnection();
    $id = (string)$args['id'];
    try {
        $stmt = $conn->prepare('SELECT candidate_id,status FROM public.applications WHERE id::text=?');
        $stmt->execute([$id]);
        $record = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$record) {
            return $response->withStatus(404);
        }
        if (!OfferLetterFiles::canIssue((string)$record['status'])) {
            return $response->withStatus(409);
        }
        $key = PrivateMedia::upload($conn, 'offer_letters', (string)$record['candidate_id'], $file);

        // Upload tickets must be committed before the storage service can consume them.
        // The file remains private; if the record transaction fails the orphan job will remove it.
        $conn->beginTransaction();
        $locked = $conn->prepare((
            'SELECT a.candidate_id,a.status,u.email,u."firstName",j.title FROM public.applications a '
            . 'JOIN public.users u ON u.id=a.candidate_id JOIN public.jobs j ON j.id=a.job_id WHERE '
            . 'a.id::text=? FOR UPDATE OF a'
        ));
        $locked->execute([$id]);
        $current = $locked->fetch(PDO::FETCH_ASSOC);
        if (
            !$current || $current['candidate_id'] !== $record['candidate_id'] || $current['status'] !== $record[
                'status'] ||
            !OfferLetterFiles::canIssue((string)$current['status']) || !filter_var(
                $current['email'],
                FILTER_VALIDATE_EMAIL
            )
        ) {
            $conn->rollBack();
            return $response->withStatus(409);
        }
        $template = file_get_contents(__DIR__ . '/../src/Templates/candidate_offer_email.html');
        if (!is_string($template)) {
            throw new \RuntimeException('Offer template unavailable');
        }
        $html = static fn(string $s): string=>htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $body = strtr($template, [
            '{{firstName}}' => $html((string)($current['firstName'] ?? 'Candidate')),
            '{{jobTitle}}' => $html((string)$current['title']),
            '{{currentYear}}' => date('Y')
        ]);
        $subject = 'Job offer: ' . str_replace(["\r","\n"], ' ', (string)$current['title']);
        $update = $conn->prepare((
            'UPDATE public.applications SET offer_letter_key=?,status=\'Hired\',updated_at=now() WHERE '
            . 'id::text=? AND candidate_id=?'
        ));
        $update->execute([$key,$id,$current['candidate_id']]);
        if ($update->rowCount() !== 1) {
            throw new \RuntimeException('Application changed');
        }
        $timeline = $conn->prepare((
            'INSERT INTO public.application_timeline (application_id,status_change,notes) VALUES '
            . '(?,\'Hired\',\'Private offer letter issued.\')'
        ));
        $timeline->execute([$id]);
        $queue = $conn->prepare('INSERT INTO public.email_queue(to_email,subject,body) VALUES (?,?,?)');
        $queue->execute([$current['email'],$subject,$body]);
        $conn->commit();
        $response->getBody()->write(json_encode(['message' => 'Offer letter saved and notification queued.']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(201);
    } catch (\InvalidArgumentException $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        $response->getBody()->write(json_encode(['error' => 'Upload a valid PDF of at most 5 MiB.']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    } catch (\Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        error_log('Private offer issuance failed');
        $response->getBody()->write(json_encode(['error' => 'Unable to issue offer letter.']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(503);
    }
})->add(new AuthMiddleware(['admin'], 'recruitment'));

$app->get('/api/admin/applications/{id}/offer-letter', function (Request $request, Response $response, $args) {
    try {
        return OfferLetterFiles::download((new Database())->getConnection(), $response, (string)$args['id'], null);
    } catch (\Throwable $e) {
        error_log('Private offer download failed');
        return $response->withStatus(503)->withHeader('Cache-Control', 'no-store');
    }
})->add(new AuthMiddleware(['admin'], 'recruitment'));

$app->get('/api/admin/applications/{id}/resume', function (Request $request, Response $response, $args) {
    try {
        return ResumeFiles::downloadApplication(
            (new Database())->getConnection(),
            $response,
            (string)$args['id'],
            null
        );
    } catch (\Throwable $e) {
        error_log('Private resume retrieval failed');
        return $response->withStatus(503)->withHeader('Cache-Control', 'no-store');
    }
})->add(new AuthMiddleware(['admin'], 'recruitment'));

// Update application status
$app->put('/api/admin/applications/{id}/status', function (Request $request, Response $response, $args) {
    $appId = $args['id'];
    $data = $request->getParsedBody();
    $status = $data['status'] ?? '';
    $notes = $data['notes'] ?? '';

    if (!$status) {
        return \App\Utils\ApiResponse::json($response, 400, ['error' => 'Status is required']);
    }
    if (
        !is_string($status)
        || !in_array($status, \App\Utils\RecruitmentNotification::STATUSES, true)
        || !is_string($notes)
        || strlen($notes) > 4000
    ) {
        return \App\Utils\ApiResponse::json($response, 400, ['error' => 'Invalid application status or notes.']);
    }

    $db = new Database();
    $conn = $db->getConnection();

    try {
        $conn->beginTransaction();

        $current = $conn->prepare((
            'SELECT a.status,u.email,u."firstName",j.title FROM applications a JOIN users u ON '
            . 'u.id=a.candidate_id JOIN jobs j ON j.id=a.job_id WHERE a.id::text=? FOR UPDATE OF a'
        ));
        $current->execute([(string)$appId]);
        $candidate = $current->fetch(PDO::FETCH_ASSOC);
        if (!$candidate) {
            $conn->rollBack();
            return $response->withStatus(404);
        }
        if ($candidate['status'] === $status) {
            $conn->commit();
            $response->getBody()->write(json_encode(['message' => 'Application status unchanged']));
            return $response->withHeader('Content-Type', 'application/json');
        }
        $stmt = $conn->prepare('UPDATE applications SET status = ?, updated_at=now() WHERE id = ?');
        $stmt->execute([$status, $appId]);
        if (filter_var($candidate['email'], FILTER_VALIDATE_EMAIL)) {
            [$subject,$body] = \App\Utils\RecruitmentNotification::render(
                $status,
                (string)$candidate['firstName'],
                (string)$candidate['title'],
                $notes,
                rtrim(
                    (string)($_ENV['FRONTEND_URL']
                    ?? 'https://karyahr.onrender.com'),
                    '/'
                )
            );
            $queue = $conn->prepare('INSERT INTO email_queue(to_email,subject,body) VALUES (?,?,?)');
            $queue->execute([$candidate['email'],$subject,$body]);
        }

        $stmtTimeline = $conn->prepare(
            'INSERT INTO application_timeline (application_id, status_change, notes) VALUES (?, ?, ?)'
        );
        $stmtTimeline->execute([$appId, $status, $notes]);

        $conn->commit();

        return \App\Utils\ApiResponse::json($response, 200, ['message' => 'Application status updated']);
    } catch (Exception $e) {
        $conn->rollBack();
        return \App\Utils\ApiResponse::json($response, 500, ['error' => \App\Utils\SafeError::message($e)]);
    }
})->add(new AuthMiddleware(['admin'], 'recruitment'));

// Get single application by ID
$app->get('/api/admin/applications/{id}', function (Request $request, Response $response, $args) {
    $appId = $args['id'];
    $db = new Database();
    $conn = $db->getConnection();

    try {
        $sql = (
            "\n            SELECT a.id, a.job_id, a.candidate_id, a.resume_url, a.status, "
            . 'a.notice_period, a.cover_note, a.applied_date, a.updated_at, a.offer_letter_key, '
            . "a.resume_id, r.display_name AS resume_name,\n                   j.title as job_title, \n  "
            . "                 j.department as job_department,\n                   j.location as "
            . "job_location,\n                   j.type as job_type,\n                   "
            . "u.\"firstName\", \n                   u.\"lastName\", \n                   u.email\n      "
            . "      FROM applications a \n            LEFT JOIN jobs j ON a.job_id = j.id\n            "
            . 'LEFT JOIN public.candidate_resumes r ON r.id=a.resume_id AND '
            . "r.candidate_id=a.candidate_id\n            LEFT JOIN users u ON a.candidate_id = u.id\n   "
            . "         WHERE a.id = ?\n        "
        );

        $stmt = $conn->prepare($sql);
        $stmt->execute([$appId]);
        $app = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$app) {
            return \App\Utils\ApiResponse::json($response, 404, ['error' => 'Application not found']);
        }

        $stmtTimeline = $conn->prepare((
            'SELECT id, application_id, status_change, notes, created_at FROM application_timeline '
            . 'WHERE application_id = ? ORDER BY created_at DESC'
        ));
        $stmtTimeline->execute([$app['id']]);
        $app['application_timeline'] = $stmtTimeline->fetchAll(PDO::FETCH_ASSOC);

        // Format nested objects to match expected shape
        $app['jobs'] = [
            'title' => $app['job_title'] ?? '',
            'department' => $app['job_department'] ?? '',
            'location' => $app['job_location'] ?? '',
            'type' => $app['job_type'] ?? ''
        ];
        $app['users'] = [
            'firstName' => $app['firstName'] ?? '',
            'lastName' => $app['lastName'] ?? '',
            'email' => $app['email'] ?? ''
        ];

        return \App\Utils\ApiResponse::json($response, 200, ['application' => ResumeFiles::presentApplication(
            OfferLetterFiles::present($app, true),
            true
        )]);
    } catch (Exception $e) {
        return \App\Utils\ApiResponse::json($response, 500, ['error' => \App\Utils\SafeError::message($e)]);
    }
})->add(new AuthMiddleware(['admin'], 'recruitment'));

// Fetch candidate profile for Admin
$app->get('/api/admin/candidate-profiles', function (Request $request, Response $response, $args) {
    $db = new Database();
    $conn = $db->getConnection();
    $params = $request->getQueryParams();
    [$limit,$offset] = \App\Utils\Pagination::bounds($params);

    try {
        $stmt = $conn->prepare((
            'SELECT id, user_id, phone, address, current_title, experience, resume_url, avatar_url, '
            . 'created_at, updated_at FROM candidate_profiles ORDER BY created_at DESC, id DESC LIMIT ? '
            . 'OFFSET ?'
        ));
        $stmt->bindValue(1, $limit, PDO::PARAM_INT);
        $stmt->bindValue(2, $offset, PDO::PARAM_INT);
        $stmt->execute();
        $profiles = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $totalCount = (int)$conn->query('SELECT COUNT(*) FROM candidate_profiles')->fetchColumn();

        $response->getBody()->write(json_encode([
            'profiles' => $profiles,
            'total' => $totalCount
        ]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    } catch (Exception $e) {
        return \App\Utils\ApiResponse::json($response, 500, ['error' => \App\Utils\SafeError::message($e)]);
    }
})->add(new AuthMiddleware(['admin'], 'recruitment'));

// Fetch candidate documents for Admin
$app->get('/api/admin/recruitment/pending-documents-count', function (Request $request, Response $response) {
    $conn = (new Database())->getConnection();
    $stmt = $conn->prepare("SELECT count(*) FROM public.candidate_documents WHERE status = ?");
    $stmt->execute(['pending']);
    $response->getBody()->write(json_encode(['count' => (int)$stmt->fetchColumn()]));
    return $response->withHeader('Content-Type', 'application/json')->withHeader('Cache-Control', 'no-store');
})->add(new AuthMiddleware(['admin']));

$app->get('/api/admin/candidate-documents', function (Request $request, Response $response, $args) {
    $db = new Database();
    $conn = $db->getConnection();
    $params = $request->getQueryParams();
    [$limit,$offset] = \App\Utils\Pagination::bounds($params);
    $candidateId = $params['candidate_id'] ?? '';

    try {
        $where = '';
        $queryParams = [];
        if (!empty($candidateId)) {
            $where = 'WHERE candidate_id = ?';
            $queryParams[] = $candidateId;
        }

        $stmt = $conn->prepare(
            "SELECT id, candidate_id, document_type, file_name, status, uploaded_at FROM candidate_documents "
                . "{$where} ORDER BY uploaded_at DESC, id DESC LIMIT ? OFFSET ?"
        );
        $paramIndex = 1;
        foreach ($queryParams as $p) {
            $stmt->bindValue($paramIndex++, $p);
        }
        $stmt->bindValue($paramIndex++, $limit, PDO::PARAM_INT);
        $stmt->bindValue($paramIndex, $offset, PDO::PARAM_INT);
        $stmt->execute();
        $documents = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $stmtCount = $conn->prepare("SELECT COUNT(*) FROM candidate_documents {$where}");
        $paramIndex = 1;
        foreach ($queryParams as $p) {
            $stmtCount->bindValue($paramIndex++, $p);
        }
        $stmtCount->execute();
        $totalCount = (int)$stmtCount->fetchColumn();

        $response->getBody()->write(json_encode([
            'documents' => $documents,
            'total' => $totalCount
        ]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    } catch (Exception $e) {
        return \App\Utils\ApiResponse::json($response, 500, ['error' => \App\Utils\SafeError::message($e)]);
    }
})->add(new AuthMiddleware(['admin'], 'recruitment'));

// Update candidate document status
$app->put('/api/admin/candidate-documents/{id}/status', function (Request $request, Response $response, $args) {
    $docId = $args['id'];
    $data = $request->getParsedBody();
    $status = $data['status'] ?? '';

    if (!$status) {
        return \App\Utils\ApiResponse::json($response, 400, ['error' => 'Status is required']);
    }

    $db = new Database();
    $conn = $db->getConnection();

    try {
        $stmt = $conn->prepare('UPDATE candidate_documents SET status = ? WHERE id = ?');
        $stmt->execute([$status, $docId]);

        return \App\Utils\ApiResponse::json($response, 200, ['message' => 'Document status updated']);
    } catch (Exception $e) {
        return \App\Utils\ApiResponse::json($response, 500, ['error' => \App\Utils\SafeError::message($e)]);
    }
})->add(new AuthMiddleware(['admin'], 'recruitment'));

// Add application timeline event
$app->post('/api/admin/applications/{id}/timeline', function (Request $request, Response $response, $args) {
    $appId = $args['id'];
    $data = $request->getParsedBody();
    $statusChange = $data['status_change'] ?? '';
    $notes = $data['notes'] ?? '';

    $db = new Database();
    $conn = $db->getConnection();

    try {
        $stmt = $conn->prepare(
            'INSERT INTO application_timeline (application_id, status_change, notes) VALUES (?, ?, ?)'
        );
        $stmt->execute([$appId, $statusChange, $notes]);

        return \App\Utils\ApiResponse::json($response, 200, ['message' => 'Timeline event added']);
    } catch (Exception $e) {
        return \App\Utils\ApiResponse::json($response, 500, ['error' => \App\Utils\SafeError::message($e)]);
    }
})->add(new AuthMiddleware(['admin'], 'recruitment'));
