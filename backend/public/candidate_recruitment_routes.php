<?php

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use App\Middleware\AuthMiddleware;
use App\Config\Database;
use App\Utils\JobDescriptionFiles;
use App\Utils\OfferLetterFiles;
use App\Utils\PrivateMedia;
use App\Utils\ResumeFiles;
use App\Utils\ResumeFilePolicy;

// Get Candidate Profile
/** @var \Slim\App $app */
$app->get('/api/candidate/profile', function (Request $request, Response $response, $args) {
    $decodedToken = $request->getAttribute('user');

    $db = new Database();
    $conn = $db->getConnection();

    try {
        $stmt = $conn->prepare((
            'SELECT id, user_id, phone, address, current_title, experience, resume_url, avatar_url, '
            . 'documents_tab_seen_at, created_at, updated_at FROM candidate_profiles WHERE user_id = ?'
        ));
        $stmt->execute([$decodedToken->id]);
        $profile = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($profile) {
            $profile['resume_url'] = ResumeFiles::listing($conn, (string)$decodedToken->id);
        }

        return \App\Utils\ApiResponse::json($response, 200, ['profile' => $profile ?: null]);
    } catch (Exception $e) {
        return \App\Utils\ApiResponse::json($response, 500, ['error' => \App\Utils\SafeError::message($e)]);
    }
})->add(new AuthMiddleware(['candidate', 'employee']));

// Upsert Candidate Profile (resume metadata is managed by dedicated routes).
$app->put('/api/candidate/profile', function (Request $request, Response $response, $args) {
    $actor = $request->getAttribute('user');
    $data = $request->getParsedBody() ?? [];
    $conn = (new Database())->getConnection();
    try {
        $stmt = $conn->prepare((
            'INSERT INTO public.candidate_profiles (user_id,phone,address,current_title,experience) '
            . "VALUES (?,?,?,?,?)\n            ON CONFLICT(user_id) DO UPDATE SET "
            . 'phone=EXCLUDED.phone,address=EXCLUDED.address,current_title=EXCLUDED.current_title,experie'
            . 'nce=EXCLUDED.experience,updated_at=now()'
        ));
        $stmt->execute([$actor->id,$data['phone'] ?? null,$data['address'] ?? null,$data['currentTitle'] ?? null,
            $data['experience'] ?? null]);
        $response->getBody()->write(json_encode(['message' => 'Profile updated successfully']));
        return $response->withHeader('Content-Type', 'application/json');
    } catch (\Throwable $e) {
        error_log('Candidate profile update failed');
        $response->getBody()->write(json_encode(['error' => 'Unable to update profile.']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
    }
})->add(new AuthMiddleware(['candidate','employee']));

$app->post('/api/candidate/profile/avatar', function (Request $request, Response $response, $args) {
    $file = $request->getUploadedFiles()['avatar_file'] ?? null;
    if (!$file instanceof \Psr\Http\Message\UploadedFileInterface) {
        return $response->withStatus(400);
    }
    try {
        $conn = (new Database())->getConnection();
        $owner = (string)$request->getAttribute('user')->id;
        if ($owner === null) {
            return $response->withStatus(404);
        }
        $path = \App\Utils\AvatarFiles::replace($conn, 'candidate', $owner, $file);
        if ($path === null) {
            return $response->withStatus(404);
        }
        $response->getBody()->write(json_encode(['avatar' => $path,'message' => 'Profile photo updated']));
        return $response->withHeader('Content-Type', 'application/json');
    } catch (\InvalidArgumentException $e) {
        $response->getBody()->write(json_encode(['error' => 'Use a valid JPG, PNG or WebP image up to 5 MiB.']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    } catch (\Throwable $e) {
        error_log('Avatar upload failed');
        return $response->withStatus(503);
    }
})->add(new AuthMiddleware(['candidate','employee']));

$app->post('/api/candidate/resumes', function (Request $request, Response $response, $args) {
    $owner = (string)$request->getAttribute('user')->id;
    $file = $request->getUploadedFiles()['file'] ?? null;
    if (!($file instanceof \Psr\Http\Message\UploadedFileInterface)) {
        return $response->withStatus(400);
    }
    $conn = (new Database())->getConnection();
    try {
        $count = $conn->prepare('SELECT count(*) FROM public.candidate_resumes WHERE candidate_id=? AND active');
        $count->execute([$owner]);
        if ((int)$count->fetchColumn() >= 3) {
            return $response->withStatus(409);
        }
        $key = PrivateMedia::upload($conn, 'resumes', $owner, $file);
        $name = ResumeFilePolicy::safeName((string)$file->getClientFilename(), pathinfo($key, PATHINFO_EXTENSION));
        $conn->beginTransaction();
        ResumeFiles::lockOwner($conn, $owner);
        $count->execute([$owner]);
        $n = (int)$count->fetchColumn();
        if ($n >= 3) {
            $conn->rollBack();
            return $response->withStatus(409);
        }
        $stmt = $conn->prepare((
            'INSERT INTO public.candidate_resumes(candidate_id,storage_key,display_name,is_primary) '
            . 'VALUES (?,?,?,?::boolean)'
        ));
        $stmt->execute([$owner,$key,$name,$n === 0 ? 'true' : 'false']);
        $profile = $conn->prepare(
            'INSERT INTO public.candidate_profiles(user_id) VALUES (?) ON CONFLICT(user_id) DO NOTHING'
        );
        $profile->execute([$owner]);
        $conn->commit();
        $response->getBody()->write(json_encode(['resumes' => ResumeFiles::listing($conn, $owner)]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(201);
    } catch (\InvalidArgumentException $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        $response->getBody()->write(json_encode(['error' => 'Upload a valid PDF, DOC or DOCX up to 5 MiB.']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    } catch (\Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        error_log('Private resume upload failed');
        return $response->withStatus(503);
    }
})->add(new AuthMiddleware(['candidate','employee']));

$app->get('/api/candidate/resumes/{id}', function (Request $request, Response $response, $args) {
    try {
        return ResumeFiles::download(
            (new Database())->getConnection(),
            $response,
            (string)$args['id'],
            (string)$request->getAttribute('user')->id
        );
    } catch (\Throwable $e) {
        error_log('Private resume retrieval failed');
        return $response->withStatus(503)->withHeader('Cache-Control', 'no-store');
    }
})->add(new AuthMiddleware(['candidate','employee']));

$app->put('/api/candidate/resumes/{id}/primary', function (Request $request, Response $response, $args) {
    $owner = (string)$request->getAttribute('user')->id;
    $conn = (new Database())->getConnection();
    try {
        $conn->beginTransaction();
        ResumeFiles::lockOwner($conn, $owner);
        $find = $conn->prepare('SELECT 1 FROM public.candidate_resumes WHERE id::text=? AND candidate_id=? AND active');
        $find->execute([(string)$args['id'],$owner]);
        if (!$find->fetchColumn()) {
            $conn->rollBack();
            return $response->withStatus(404);
        }
        $clear = $conn->prepare((
            'UPDATE public.candidate_resumes SET is_primary=false WHERE candidate_id=? AND active AND '
            . 'is_primary'
        ));
        $clear->execute([$owner]);
        $set = $conn->prepare((
            'UPDATE public.candidate_resumes SET is_primary=true WHERE id::text=? AND candidate_id=? '
            . 'AND active'
        ));
        $set->execute([(string)$args['id'],$owner]);
        $conn->commit();
        $response->getBody()->write(json_encode(['resumes' => ResumeFiles::listing($conn, $owner)]));
        return $response->withHeader('Content-Type', 'application/json');
    } catch (\Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        error_log('Primary resume update failed');
        return $response->withStatus(503);
    }
})->add(new AuthMiddleware(['candidate','employee']));

$app->delete('/api/candidate/resumes/{id}', function (Request $request, Response $response, $args) {
    $owner = (string)$request->getAttribute('user')->id;
    $conn = (new Database())->getConnection();
    try {
        $conn->beginTransaction();
        ResumeFiles::lockOwner($conn, $owner);
        $stmt = $conn->prepare((
            'UPDATE public.candidate_resumes SET active=false,is_primary=false WHERE id::text=? AND '
            . 'candidate_id=? AND active'
        ));
        $stmt->execute([(string)$args['id'],$owner]);
        if ($stmt->rowCount() !== 1) {
            $conn->rollBack();
            return $response->withStatus(404);
        }
        // A submitted application keeps its immutable resume even when the profile copy is removed.
        $set = $conn->prepare((
            'UPDATE public.candidate_resumes SET is_primary=true WHERE id=(SELECT id FROM '
            . 'public.candidate_resumes WHERE candidate_id=? AND active ORDER BY created_at,id LIMIT 1) '
            . 'AND NOT EXISTS(SELECT 1 FROM public.candidate_resumes WHERE candidate_id=? AND active AND '
            . 'is_primary)'
        ));
        $set->execute([$owner,$owner]);
        $conn->commit();
        $response->getBody()->write(json_encode(['resumes' => ResumeFiles::listing($conn, $owner)]));
        return $response->withHeader('Content-Type', 'application/json');
    } catch (\Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        error_log('Resume removal failed');
        return $response->withStatus(503);
    }
})->add(new AuthMiddleware(['candidate','employee']));

// Mark Documents Tab as Seen
$app->put('/api/candidate/profile/documents-seen', function (Request $request, Response $response, $args) {
    $decodedToken = $request->getAttribute('user');

    $db = new Database();
    $conn = $db->getConnection();

    try {
        $stmtUpdate = $conn->prepare('
            UPDATE candidate_profiles 
            SET documents_tab_seen_at = CURRENT_TIMESTAMP
            WHERE user_id = ? AND documents_tab_seen_at IS NULL
        ');
        $stmtUpdate->execute([$decodedToken->id]);

        return \App\Utils\ApiResponse::json($response, 200, ['message' => 'Documents tab seen timestamp updated']);
    } catch (Exception $e) {
        return \App\Utils\ApiResponse::json($response, 500, ['error' => \App\Utils\SafeError::message($e)]);
    }
})->add(new AuthMiddleware(['candidate', 'employee']));

// Get Candidate Documents
$app->get('/api/candidate/documents', function (Request $request, Response $response, $args) {
    $decodedToken = $request->getAttribute('user');

    $db = new Database();
    $conn = $db->getConnection();

    try {
        $stmt = $conn->prepare((
            'SELECT id, candidate_id, document_type, file_name, status, uploaded_at FROM '
            . 'candidate_documents WHERE candidate_id = ? ORDER BY uploaded_at DESC'
        ));
        $stmt->execute([$decodedToken->id]);
        $documents = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return \App\Utils\ApiResponse::json($response, 200, ['documents' => $documents]);
    } catch (Exception $e) {
        return \App\Utils\ApiResponse::json($response, 500, ['error' => \App\Utils\SafeError::message($e)]);
    }
})->add(new AuthMiddleware(['candidate', 'employee']));

// Server-authorized PDF upload. The browser cannot choose the object key.
$app->post('/api/candidate/documents', function (Request $request, Response $response, $args) {
    $actor = $request->getAttribute('user');
    $data = $request->getParsedBody() ?? [];
    $type = $data['document_type'] ?? '';
    $types = ['signed_offer_letter','aadhaar_pan','photo','community_certificate','academic_certificates',
        'police_verification','family_aadhaar_pan','nominee_esi','bank_cheques','fitness_certificate','pf_history',
        'previous_offer_letters','promotion_letters','salary_hike_letters','pay_slips','relieving_letter'];
    $file = $request->getUploadedFiles()['file'] ?? null;
    if (
        !is_string($type) || !in_array(
            $type,
            $types,
            true
        ) || !($file instanceof \Psr\Http\Message\UploadedFileInterface) ||
        $file->getError() !== UPLOAD_ERR_OK || $file->getSize() === null || $file->getSize() < 1 || $file->getSize(
        ) > \App\Utils\CandidateFileStorage::MAX_BYTES
    ) {
        $response->getBody()->write(json_encode(['error' => 'Select a PDF document up to 5 MiB.']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    }
    $bytes = $file->getStream()->read(\App\Utils\CandidateFileStorage::MAX_BYTES + 1);
    if (strlen($bytes) !== $file->getSize() || !\App\Utils\CandidateFileStorage::validPdf($bytes)) {
        $response->getBody()->write(json_encode(['error' => 'Invalid PDF document.']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    }
    $conn = (new Database())->getConnection();
    if (
        !\App\Utils\RateLimiter::reserve(
            $conn,
            \App\Utils\RateLimiter::getClientIp(),
            'candidate_file_upload',
            20,
            10,
            $actor->id
        )
    ) {
        $response->getBody()->write(json_encode(['error' => 'Too many uploads. Try again later.']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(429);
    }
    $key = \App\Utils\CandidateFileStorage::newKey($actor->id);
    $name = \App\Utils\CandidateFileStorage::safeFilename((string)$file->getClientFilename());
    try {
        \App\Utils\CandidateFileStorage::call($conn, 'upload', $key, $bytes);
        $conn->beginTransaction();
        $lock = $conn->prepare('SELECT id FROM users WHERE id=? AND auth_version=? AND "isActive"=true FOR UPDATE');
        $lock->execute([$actor->id,$actor->ver]);
        if (!$lock->fetchColumn()) {
            throw new \RuntimeException('Account unavailable');
        }
        $old = $conn->prepare('SELECT file_path FROM candidate_documents WHERE candidate_id=? AND document_type=?');
        $old->execute([$actor->id,$type]);
        $oldKey = $old->fetchColumn();
        $stmt = $conn->prepare((
            'INSERT INTO candidate_documents(candidate_id,document_type,file_name,file_path,status) '
            . "VALUES (?,?,?,?,'pending')\n          ON CONFLICT(candidate_id,document_type) DO UPDATE "
            . 'SET '
            . 'file_name=EXCLUDED.file_name,file_path=EXCLUDED.file_path,status=\'pending\',uploaded_at=n'
            . "ow()\n          RETURNING id,candidate_id,document_type,file_name,status,uploaded_at"
        ));
        $stmt->execute([$actor->id,$type,$name,$key]);
        $record = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$record) {
            throw new \RuntimeException('Document save failed');
        }
        $conn->commit();
        \App\Utils\CandidateFileStorage::removeAfterCommit($conn, is_string($oldKey) ? $oldKey : null, $actor->id);
        $response->getBody()->write(json_encode(['message' => 'Document saved','document' => $record]));
        return $response->withHeader('Content-Type', 'application/json')->withHeader(
            'Cache-Control',
            'no-store'
        )->withStatus(200);
    } catch (\Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        error_log('Candidate file upload/save failed; private object reconciliation may be required');
        $response->getBody()->write(json_encode(['error' => 'Document could not be saved. Please try again.']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(503);
    }
})->add(new AuthMiddleware(['candidate','employee']));

// A database record and current recruitment permission or record ownership are required.
$app->get('/api/candidate/documents/{id}/file', function (Request $request, Response $response, $args) {
    $actor = $request->getAttribute('user');
    $conn = (new Database())->getConnection();
    $stmt = $conn->prepare('SELECT candidate_id,file_name,file_path FROM candidate_documents WHERE id::text=?');
    $stmt->execute([(string)$args['id']]);
    $doc = $stmt->fetch(PDO::FETCH_ASSOC);
    if (
        !$doc || !\App\Utils\CandidateFileStorage::canRead($conn, $actor, (string)$doc['candidate_id']) ||
        !\App\Utils\CandidateFileStorage::validKey((string)$doc['file_path'], (string)$doc['candidate_id'])
    ) {
        $response->getBody()->write(json_encode(['error' => 'Document not found.']));
        return $response->withHeader('Content-Type', 'application/json')->withHeader(
            'Cache-Control',
            'no-store'
        )->withStatus(404);
    }
    if (
        !\App\Utils\RateLimiter::reserve(
            $conn,
            \App\Utils\RateLimiter::getClientIp(),
            'candidate_file_download',
            40,
            10,
            $actor->id
        )
    ) {
        $response->getBody()->write(json_encode(['error' => 'Too many downloads. Try again later.']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(429);
    }
    try {
        $bytes = \App\Utils\CandidateFileStorage::call($conn, 'download', $doc['file_path']);
        $response->getBody()->write($bytes);
        return $response->withHeader('Content-Type', 'application/pdf')->withHeader(
            'Content-Disposition',
            'attachment; filename="' . \App\Utils\CandidateFileStorage::safeFilename((string)$doc['file_name']) . '"'
        )
            ->withHeader('Cache-Control', 'private, no-store')->withHeader(
                'X-Content-Type-Options',
                'nosniff'
            )->withHeader('Content-Security-Policy', 'sandbox')->withStatus(200);
    } catch (\Throwable $e) {
        $response->getBody()->write(json_encode(['error' => 'Document unavailable.']));
        return $response->withHeader('Content-Type', 'application/json')->withHeader(
            'Cache-Control',
            'no-store'
        )->withStatus(503);
    }
})->add(new AuthMiddleware(['candidate','employee','admin']));

$app->delete('/api/candidate/documents/{type}', function (Request $request, Response $response, $args) {
    $actor = $request->getAttribute('user');
    $conn = (new Database())->getConnection();
    try {
        $conn->beginTransaction();
        $lock = $conn->prepare('SELECT id FROM users WHERE id=? FOR UPDATE');
        $lock->execute([$actor->id]);
        $stmt = $conn->prepare((
            'DELETE FROM candidate_documents WHERE candidate_id=? AND document_type=? RETURNING '
            . 'file_path'
        ));
        $stmt->execute([$actor->id,(string)$args['type']]);
        $key = $stmt->fetchColumn();
        $conn->commit();
        \App\Utils\CandidateFileStorage::removeAfterCommit($conn, is_string($key) ? $key : null, $actor->id);
        $response->getBody()->write(json_encode(['message' => 'Document deleted']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    } catch (\Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        $response->getBody()->write(json_encode(['error' => 'Document could not be deleted.']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
    }
})->add(new AuthMiddleware(['candidate','employee']));

// Get Published Jobs for Candidate
$app->get('/api/candidate/jobs', function (Request $request, Response $response, $args) {
    $db = new Database();
    $conn = $db->getConnection();
    $params = $request->getQueryParams();
    [$limit,$offset] = \App\Utils\Pagination::bounds($params);
    $search = trim($params['search'] ?? '');

    try {
        $where = "WHERE status = 'Published'";
        $queryParams = [];
        if (!empty($search)) {
            $where .= ' AND (title ILIKE ? OR description ILIKE ? OR department ILIKE ? OR location ILIKE ?)';
            $searchTerm = '%' . $search . '%';
            $queryParams = [$searchTerm, $searchTerm, $searchTerm, $searchTerm];
        }

        $dept = $params['department'] ?? '';
        $type = $params['type'] ?? '';
        if (is_string($dept) && $dept !== '') {
            $where .= ' AND department = ?';
            $queryParams[] = $dept;
        }
        if (is_string($type) && $type !== '') {
            $where .= " AND lower(replace(type,' ','-')) = ?";
            $queryParams[] = $type;
        }
        $actor = $request->getAttribute('user');
        $stmt = $conn->prepare(
            "SELECT id, title, department, location, type, status, description, experience, salary_min, "
                . "salary_max, vacancy, skills, qualification, deadline, description_pdf_url, created_at, "
                . "updated_at, (SELECT a.status FROM applications a WHERE a.job_id=jobs.id AND "
                . "a.candidate_id=? ORDER BY a.applied_date DESC,a.id DESC LIMIT 1) AS application_status FROM "
                . "jobs {$where} ORDER BY created_at DESC, id DESC LIMIT ? OFFSET ?"
        );
        $paramIndex = 1;
        $stmt->bindValue($paramIndex++, $actor->id);
        foreach ($queryParams as $p) {
            $stmt->bindValue($paramIndex++, $p);
        }
        $stmt->bindValue($paramIndex++, $limit, PDO::PARAM_INT);
        $stmt->bindValue($paramIndex, $offset, PDO::PARAM_INT);
        $stmt->execute();
        $jobs = array_map(static fn(array $job) => JobDescriptionFiles::present($job, false), $stmt->fetchAll(
            PDO::FETCH_ASSOC
        ));

        $stmtCount = $conn->prepare("SELECT COUNT(*) FROM jobs {$where}");
        $paramIndex = 1;
        foreach ($queryParams as $p) {
            $stmtCount->bindValue($paramIndex++, $p);
        }
        $stmtCount->execute();
        $totalCount = (int)$stmtCount->fetchColumn();

        $response->getBody()->write(json_encode([
            'jobs' => $jobs,
            'total' => $totalCount,
            'departments' => $conn->query((
                'SELECT DISTINCT department FROM jobs WHERE status=\'Published\' AND department IS NOT '
                . 'NULL ORDER BY department'
            ))->fetchAll(PDO::FETCH_COLUMN)
        ]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    } catch (Exception $e) {
        return \App\Utils\ApiResponse::json($response, 500, ['error' => \App\Utils\SafeError::message($e)]);
    }
})->add(new AuthMiddleware(['candidate', 'employee']));

$app->get('/api/candidate/jobs/{id}/description', function (Request $request, Response $response, $args) {
    try {
        return JobDescriptionFiles::download((new Database())->getConnection(), $response, (string)$args['id'], false);
    } catch (\Throwable $e) {
        error_log('Private job description retrieval failed');
        return $response->withStatus(503)->withHeader('Cache-Control', 'no-store');
    }
})->add(new AuthMiddleware(['candidate','employee']));

// Get Candidate Applications
$app->get('/api/candidate/applications', function (Request $request, Response $response, $args) {
    $decodedToken = $request->getAttribute('user');

    $db = new Database();
    $conn = $db->getConnection();
    $params = $request->getQueryParams();
    [$limit,$offset] = \App\Utils\Pagination::bounds($params);

    try {
        // Fetch applications with job details and timeline
        $stmt = $conn->prepare((
            "\n            SELECT a.id, a.job_id, a.candidate_id, a.resume_url, a.status, "
            . 'a.notice_period, a.cover_note, a.applied_date, a.updated_at, a.offer_letter_key, '
            . 'a.resume_id, r.display_name AS resume_name, j.title as job_title, j.department as '
            . 'job_department, j.location AS job_location, j.type AS job_type, j.deadline AS '
            . "job_deadline \n            FROM applications a \n            JOIN jobs j ON a.job_id = "
            . "j.id\n            LEFT JOIN public.candidate_resumes r ON r.id=a.resume_id AND "
            . "r.candidate_id=a.candidate_id\n            WHERE a.candidate_id = ? \n            ORDER "
            . "BY a.applied_date DESC, a.id DESC\n            LIMIT ? OFFSET ?\n        "
        ));
        $stmt->bindValue(1, $decodedToken->id);
        $stmt->bindValue(2, $limit, PDO::PARAM_INT);
        $stmt->bindValue(3, $offset, PDO::PARAM_INT);
        $stmt->execute();
        $applications = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $stmtCount = $conn->prepare((
            'SELECT COUNT(*) AS total, COUNT(*) FILTER (WHERE status IN '
            . '(\'Shortlisted\',\'Interviewing\')) AS shortlisted FROM applications WHERE candidate_id = '
            . '?'
        ));
        $stmtCount->execute([$decodedToken->id]);
        $stats = array_map('intval', $stmtCount->fetch(PDO::FETCH_ASSOC));
        $totalCount = $stats['total'];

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
                'department' => $app['job_department'], 'location' => $app['job_location'],'type' => $app[
                    'job_type'],'deadline' => $app['job_deadline']
            ];
            unset(
                $app['job_title'],
                $app['job_department'],
                $app['job_location'],
                $app['job_type'],
                $app['job_deadline']
            );
            $app = ResumeFiles::presentApplication(OfferLetterFiles::present($app, false), false);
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
})->add(new AuthMiddleware(['candidate', 'employee']));

$app->get('/api/candidate/applications/{id}/offer-letter', function (Request $request, Response $response, $args) {
    try {
        return OfferLetterFiles::download(
            (new Database())->getConnection(),
            $response,
            (string)$args['id'],
            (string)$request->getAttribute('user')->id
        );
    } catch (\Throwable $e) {
        error_log('Private offer download failed');
        return $response->withStatus(503)->withHeader('Cache-Control', 'no-store');
    }
})->add(new AuthMiddleware(['candidate','employee']));

$app->get('/api/candidate/applications/{id}/resume', function (Request $request, Response $response, $args) {
    try {
        return ResumeFiles::downloadApplication(
            (new Database())->getConnection(),
            $response,
            (string)$args['id'],
            (string)$request->getAttribute('user')->id
        );
    } catch (\Throwable $e) {
        error_log('Private resume retrieval failed');
        return $response->withStatus(503)->withHeader('Cache-Control', 'no-store');
    }
})->add(new AuthMiddleware(['candidate','employee']));

// Apply for a Job
$app->post('/api/candidate/applications', function (Request $request, Response $response, $args) {
    $decodedToken = $request->getAttribute('user');
    $data = $request->getParsedBody();

    $jobId = $data['job_id'] ?? null;
    $resumeId = $data['resume_id'] ?? null;
    $noticePeriod = $data['notice_period'] ?? null;
    $coverNote = $data['cover_note'] ?? null;

    if (
        !is_string($jobId) || !is_string($resumeId) || $jobId === '' || $resumeId === '' || !empty($data[
        'resume_url'])
    ) {
        return \App\Utils\ApiResponse::json(
            $response,
            400,
            ['error' => 'A published job and one of your resumes are required.']
        );
    }

    $db = new Database();
    $conn = $db->getConnection();

    try {
        $conn->beginTransaction();
        ResumeFiles::lockOwner($conn, (string)$decodedToken->id);
        $resume = $conn->prepare(
            'SELECT 1 FROM public.candidate_resumes WHERE id::text=? AND candidate_id=? AND active'
        );
        $resume->execute([$resumeId,$decodedToken->id]);
        $published = $conn->prepare("SELECT 1 FROM public.jobs WHERE id::text=? AND status='Published' FOR SHARE");
        $published->execute([$jobId]);
        if (!$resume->fetchColumn() || !$published->fetchColumn()) {
            $conn->rollBack();
            $response->getBody()->write(json_encode(['error' => 'Job or resume not available.']));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(404);
        }

        $stmtInsertApp = $conn->prepare('
            INSERT INTO applications (job_id, candidate_id, resume_id, status, notice_period, cover_note) 
            VALUES (?, ?, ?, \'Applied\', ?, ?) RETURNING id
        ');
        $stmtInsertApp->execute([$jobId, $decodedToken->id, $resumeId, $noticePeriod, $coverNote]);
        $newAppId = $stmtInsertApp->fetchColumn();

        $stmtTimeline = $conn->prepare((
            'INSERT INTO application_timeline (application_id, status_change, notes) VALUES (?, '
            . '\'Applied\', \'Application submitted successfully.\')'
        ));
        $stmtTimeline->execute([$newAppId]);

        // Get user and job details for Candidate email notification
        $stmtUser = $conn->prepare('SELECT "firstName", email FROM users WHERE id = ?');
        $stmtUser->execute([$decodedToken->id]);
        $user = $stmtUser->fetch(PDO::FETCH_ASSOC);

        $stmtJob = $conn->prepare('SELECT title FROM jobs WHERE id = ?');
        $stmtJob->execute([$jobId]);
        $job = $stmtJob->fetch(PDO::FETCH_ASSOC);

        // Load the candidate application success email template
        $templatePath = __DIR__ . '/../src/Templates/candidate_application_success_email.html';
        if (file_exists($templatePath)) {
            $body = file_get_contents($templatePath);
            $frontendUrl = rtrim($_ENV['FRONTEND_URL'] ?? '', '/');
            $dashboardLink = !empty($frontendUrl) ? ($frontendUrl . '/candidate/applications')
                : '/candidate/applications';

            $body = str_replace(
                ['{{firstName}}', '{{jobTitle}}', '{{dashboardLink}}', '{{currentYear}}'],
                [htmlspecialchars($user['firstName'] ?? 'Candidate', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                    htmlspecialchars($job['title'] ?? 'Job', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                    htmlspecialchars($dashboardLink, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), date('Y')],
                $body
            );
        } else {
            $body = "Thank you for applying for the " . htmlspecialchars(
                $job['title'] ?? 'Job',
                ENT_QUOTES | ENT_SUBSTITUTE,
                'UTF-8'
            ) . " position. We have received your application.";
        }

        $subject = 'Application Received Successfully - ' . str_replace(["\r","\n"], ' ', ($job['title']
            ?? 'Position'));

        $stmtQueue = $conn->prepare('INSERT INTO email_queue (to_email, subject, body) VALUES (?, ?, ?)');
        $stmtQueue->execute([$user['email'], $subject, $body]);

        $conn->commit();

        // Get the inserted app
        $stmtGet = $conn->prepare((
            'SELECT '
            . 'a.id,a.job_id,a.candidate_id,a.resume_id,a.status,a.notice_period,a.cover_note,a.applied_d'
            . 'ate,a.updated_at,r.display_name AS resume_name FROM public.applications a JOIN '
            . 'public.candidate_resumes r ON r.id=a.resume_id AND r.candidate_id=a.candidate_id WHERE '
            . 'a.id = ?'
        ));
        $stmtGet->execute([$newAppId]);
        $newApp = $stmtGet->fetch(PDO::FETCH_ASSOC);

        return \App\Utils\ApiResponse::json($response, 200, ['message' => 'Application submitted', 'application' =>
            ResumeFiles::presentApplication($newApp, false)]);
    } catch (Exception $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        error_log('Job application submission failed');
        return \App\Utils\ApiResponse::json($response, 500, ['error' => 'Unable to submit application.']);
    }
})->add(new AuthMiddleware(['candidate', 'employee']));
