<?php

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use App\Middleware\AuthMiddleware;
use App\Config\Database;
use App\Utils\JobDescriptionFiles;
use App\Utils\OfferLetterFiles;

// Get Candidate Profile
/** @var \Slim\App $app */
$app->get('/api/candidate/profile', function (Request $request, Response $response, $args) {
    $decodedToken = $request->getAttribute('user');
    
    $db = new Database();
    $conn = $db->getConnection();
    
    try {
        $stmt = $conn->prepare('SELECT id, user_id, phone, address, current_title, experience, resume_url, avatar_url, created_at, updated_at FROM candidate_profiles WHERE user_id = ?');
        $stmt->execute([$decodedToken->id]);
        $profile = $stmt->fetch(PDO::FETCH_ASSOC);

        // Decode jsonb fields so they are returned as arrays, not double-encoded strings
        if ($profile && isset($profile['resume_url']) && is_string($profile['resume_url'])) {
            $profile['resume_url'] = json_decode($profile['resume_url'], true);
        }

        $response->getBody()->write(json_encode(['profile' => $profile ?: null]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    } catch (Exception $e) {
        $response->getBody()->write(json_encode(['error' => $e->getMessage()]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
    }
})->add(new AuthMiddleware(['candidate', 'employee']));

// Upsert Candidate Profile
$app->put('/api/candidate/profile', function (Request $request, Response $response, $args) {
    $decodedToken = $request->getAttribute('user');
    $data = $request->getParsedBody();
    
    $db = new Database();
    $conn = $db->getConnection();
    
    try {
        $stmt = $conn->prepare('SELECT id FROM candidate_profiles WHERE user_id = ?');
        $stmt->execute([$decodedToken->id]);
        $exists = $stmt->fetch();

        if ($exists) {
            $stmtUpdate = $conn->prepare('
                UPDATE candidate_profiles 
                SET phone = ?, address = ?, current_title = ?, experience = ?, resume_url = ?, avatar_url = ?, updated_at = CURRENT_TIMESTAMP
                WHERE user_id = ?
            ');
            $stmtUpdate->execute([
                $data['phone'] ?? null,
                $data['address'] ?? null,
                $data['currentTitle'] ?? null,
                $data['experience'] ?? null,
                isset($data['resumes']) ? json_encode($data['resumes']) : null,
                $data['avatar'] ?? null,
                $decodedToken->id
            ]);
        } else {
            $stmtInsert = $conn->prepare('
                INSERT INTO candidate_profiles (user_id, phone, address, current_title, experience, resume_url, avatar_url) 
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ');
            $stmtInsert->execute([
                $decodedToken->id,
                $data['phone'] ?? null,
                $data['address'] ?? null,
                $data['currentTitle'] ?? null,
                $data['experience'] ?? null,
                isset($data['resumes']) ? json_encode($data['resumes']) : null,
                $data['avatar'] ?? null
            ]);
        }


        $response->getBody()->write(json_encode(['message' => 'Profile updated successfully']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    } catch (Exception $e) {
        $response->getBody()->write(json_encode(['error' => $e->getMessage()]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
    }
})->add(new AuthMiddleware(['candidate', 'employee']));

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

        $response->getBody()->write(json_encode(['message' => 'Documents tab seen timestamp updated']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    } catch (Exception $e) {
        $response->getBody()->write(json_encode(['error' => $e->getMessage()]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
    }
})->add(new AuthMiddleware(['candidate', 'employee']));

// Get Candidate Documents
$app->get('/api/candidate/documents', function (Request $request, Response $response, $args) {
    $decodedToken = $request->getAttribute('user');
    
    $db = new Database();
    $conn = $db->getConnection();
    
    try {
        $stmt = $conn->prepare('SELECT id, candidate_id, document_type, file_name, status, uploaded_at FROM candidate_documents WHERE candidate_id = ? ORDER BY uploaded_at DESC');
        $stmt->execute([$decodedToken->id]);
        $documents = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $response->getBody()->write(json_encode(['documents' => $documents]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    } catch (Exception $e) {
        $response->getBody()->write(json_encode(['error' => $e->getMessage()]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
    }
})->add(new AuthMiddleware(['candidate', 'employee']));

// Server-authorized PDF upload. The browser cannot choose the object key.
$app->post('/api/candidate/documents', function (Request $request, Response $response, $args) {
    $actor=$request->getAttribute('user');
    $data=$request->getParsedBody()??[];
    $type=$data['document_type']??'';
    $types=['signed_offer_letter','aadhaar_pan','photo','community_certificate','academic_certificates','police_verification','family_aadhaar_pan','nominee_esi','bank_cheques','fitness_certificate','pf_history','previous_offer_letters','promotion_letters','salary_hike_letters','pay_slips','relieving_letter'];
    $file=$request->getUploadedFiles()['file']??null;
    if (!is_string($type)||!in_array($type,$types,true)||!($file instanceof \Psr\Http\Message\UploadedFileInterface)||
        $file->getError()!==UPLOAD_ERR_OK||$file->getSize()===null||$file->getSize()<1||$file->getSize()>\App\Utils\CandidateFileStorage::MAX_BYTES) {
        $response->getBody()->write(json_encode(['error'=>'Select a PDF document up to 5 MiB.']));
        return $response->withHeader('Content-Type','application/json')->withStatus(400);
    }
    $bytes=$file->getStream()->read(\App\Utils\CandidateFileStorage::MAX_BYTES+1);
    if (strlen($bytes)!==$file->getSize()||!\App\Utils\CandidateFileStorage::validPdf($bytes)) {
        $response->getBody()->write(json_encode(['error'=>'Invalid PDF document.']));
        return $response->withHeader('Content-Type','application/json')->withStatus(400);
    }
    $conn=(new Database())->getConnection();
    if (!\App\Utils\RateLimiter::reserve($conn,\App\Utils\RateLimiter::getClientIp(),'candidate_file_upload',20,10,$actor->id)) {
        $response->getBody()->write(json_encode(['error'=>'Too many uploads. Try again later.']));
        return $response->withHeader('Content-Type','application/json')->withStatus(429);
    }
    $key=\App\Utils\CandidateFileStorage::newKey($actor->id);
    $name=\App\Utils\CandidateFileStorage::safeFilename((string)$file->getClientFilename());
    try {
        \App\Utils\CandidateFileStorage::call($conn,'upload',$key,$bytes);
        $conn->beginTransaction();
        $lock=$conn->prepare('SELECT id FROM users WHERE id=? AND auth_version=? AND "isActive"=true FOR UPDATE');
        $lock->execute([$actor->id,$actor->ver]);
        if (!$lock->fetchColumn()) throw new \RuntimeException('Account unavailable');
        $old=$conn->prepare('SELECT file_path FROM candidate_documents WHERE candidate_id=? AND document_type=?');
        $old->execute([$actor->id,$type]);
        $oldKey=$old->fetchColumn();
        $stmt=$conn->prepare("INSERT INTO candidate_documents(candidate_id,document_type,file_name,file_path,status) VALUES (?,?,?,?,'pending')
          ON CONFLICT(candidate_id,document_type) DO UPDATE SET file_name=EXCLUDED.file_name,file_path=EXCLUDED.file_path,status='pending',uploaded_at=now()
          RETURNING id,candidate_id,document_type,file_name,status,uploaded_at");
        $stmt->execute([$actor->id,$type,$name,$key]);
        $record=$stmt->fetch(PDO::FETCH_ASSOC);
        if (!$record) throw new \RuntimeException('Document save failed');
        $conn->commit();
        \App\Utils\CandidateFileStorage::removeAfterCommit($conn,is_string($oldKey)?$oldKey:null,$actor->id);
        $response->getBody()->write(json_encode(['message'=>'Document saved','document'=>$record]));
        return $response->withHeader('Content-Type','application/json')->withHeader('Cache-Control','no-store')->withStatus(200);
    } catch (\Throwable $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        error_log('Candidate file upload/save failed; private object reconciliation may be required');
        $response->getBody()->write(json_encode(['error'=>'Document could not be saved. Please try again.']));
        return $response->withHeader('Content-Type','application/json')->withStatus(503);
    }
})->add(new AuthMiddleware(['candidate','employee']));

// A database record and current recruitment permission or record ownership are required.
$app->get('/api/candidate/documents/{id}/file', function (Request $request, Response $response, $args) {
    $actor=$request->getAttribute('user');
    $conn=(new Database())->getConnection();
    $stmt=$conn->prepare('SELECT candidate_id,file_name,file_path FROM candidate_documents WHERE id::text=?');
    $stmt->execute([(string)$args['id']]);
    $doc=$stmt->fetch(PDO::FETCH_ASSOC);
    if (!$doc||!\App\Utils\CandidateFileStorage::canRead($conn,$actor,(string)$doc['candidate_id'])||
        !\App\Utils\CandidateFileStorage::validKey((string)$doc['file_path'],(string)$doc['candidate_id'])) {
        $response->getBody()->write(json_encode(['error'=>'Document not found.']));
        return $response->withHeader('Content-Type','application/json')->withHeader('Cache-Control','no-store')->withStatus(404);
    }
    if (!\App\Utils\RateLimiter::reserve($conn,\App\Utils\RateLimiter::getClientIp(),'candidate_file_download',40,10,$actor->id)) {
        $response->getBody()->write(json_encode(['error'=>'Too many downloads. Try again later.']));
        return $response->withHeader('Content-Type','application/json')->withStatus(429);
    }
    try {
        $bytes=\App\Utils\CandidateFileStorage::call($conn,'download',$doc['file_path']);
        $response->getBody()->write($bytes);
        return $response->withHeader('Content-Type','application/pdf')->withHeader('Content-Disposition','attachment; filename="'.\App\Utils\CandidateFileStorage::safeFilename((string)$doc['file_name']).'"')
            ->withHeader('Cache-Control','private, no-store')->withHeader('X-Content-Type-Options','nosniff')->withHeader('Content-Security-Policy','sandbox')->withStatus(200);
    } catch (\Throwable $e) {
        $response->getBody()->write(json_encode(['error'=>'Document unavailable.']));
        return $response->withHeader('Content-Type','application/json')->withHeader('Cache-Control','no-store')->withStatus(503);
    }
})->add(new AuthMiddleware(['candidate','employee','admin']));

$app->delete('/api/candidate/documents/{type}', function (Request $request, Response $response, $args) {
    $actor=$request->getAttribute('user');
    $conn=(new Database())->getConnection();
    try {
        $conn->beginTransaction();
        $lock=$conn->prepare('SELECT id FROM users WHERE id=? FOR UPDATE');
        $lock->execute([$actor->id]);
        $stmt=$conn->prepare('DELETE FROM candidate_documents WHERE candidate_id=? AND document_type=? RETURNING file_path');
        $stmt->execute([$actor->id,(string)$args['type']]);
        $key=$stmt->fetchColumn();
        $conn->commit();
        \App\Utils\CandidateFileStorage::removeAfterCommit($conn,is_string($key)?$key:null,$actor->id);
        $response->getBody()->write(json_encode(['message'=>'Document deleted']));
        return $response->withHeader('Content-Type','application/json')->withStatus(200);
    } catch (\Throwable $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        $response->getBody()->write(json_encode(['error'=>'Document could not be deleted.']));
        return $response->withHeader('Content-Type','application/json')->withStatus(500);
    }
})->add(new AuthMiddleware(['candidate','employee']));

// Get Published Jobs for Candidate
$app->get('/api/candidate/jobs', function (Request $request, Response $response, $args) {
    $db = new Database();
    $conn = $db->getConnection();
    $params = $request->getQueryParams();
    $limit = isset($params['limit']) ? (int)$params['limit'] : 50;
    $offset = isset($params['offset']) ? (int)$params['offset'] : (isset($params['page']) ? (max(1, (int)$params['page']) - 1) * $limit : 0);
    if ($limit <= 0) $limit = 50;
    if ($offset < 0) $offset = 0;
    $search = trim($params['search'] ?? '');
    
    try {
        $where = "WHERE status = 'Published'";
        $queryParams = [];
        if (!empty($search)) {
            $where .= ' AND (title ILIKE ? OR department ILIKE ? OR location ILIKE ?)';
            $searchTerm = '%' . $search . '%';
            $queryParams = [$searchTerm, $searchTerm, $searchTerm];
        }

        $stmt = $conn->prepare("SELECT id, title, department, location, type, status, description, experience, salary_min, salary_max, vacancy, skills, qualification, deadline, description_pdf_url, created_at, updated_at FROM jobs {$where} ORDER BY created_at DESC LIMIT ? OFFSET ?");
        $paramIndex = 1;
        foreach ($queryParams as $p) {
            $stmt->bindValue($paramIndex++, $p);
        }
        $stmt->bindValue($paramIndex++, $limit, PDO::PARAM_INT);
        $stmt->bindValue($paramIndex, $offset, PDO::PARAM_INT);
        $stmt->execute();
        $jobs = array_map(static fn(array $job) => JobDescriptionFiles::present($job,false),$stmt->fetchAll(PDO::FETCH_ASSOC));

        $stmtCount = $conn->prepare("SELECT COUNT(*) FROM jobs {$where}");
        $paramIndex = 1;
        foreach ($queryParams as $p) {
            $stmtCount->bindValue($paramIndex++, $p);
        }
        $stmtCount->execute();
        $totalCount = (int)$stmtCount->fetchColumn();

        $response->getBody()->write(json_encode([
            'jobs' => $jobs,
            'total' => $totalCount
        ]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    } catch (Exception $e) {
        $response->getBody()->write(json_encode(['error' => $e->getMessage()]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
    }
})->add(new AuthMiddleware(['candidate', 'employee']));

$app->get('/api/candidate/jobs/{id}/description', function (Request $request, Response $response, $args) {
    try {
        return JobDescriptionFiles::download((new Database())->getConnection(),$response,(string)$args['id'],false);
    } catch (\Throwable $e) {
        error_log('Private job description retrieval failed');
        return $response->withStatus(503)->withHeader('Cache-Control','no-store');
    }
})->add(new AuthMiddleware(['candidate','employee']));

// Get Candidate Applications
$app->get('/api/candidate/applications', function (Request $request, Response $response, $args) {
    $decodedToken = $request->getAttribute('user');
    
    $db = new Database();
    $conn = $db->getConnection();
    $params = $request->getQueryParams();
    $limit = isset($params['limit']) ? (int)$params['limit'] : 50;
    $offset = isset($params['offset']) ? (int)$params['offset'] : (isset($params['page']) ? (max(1, (int)$params['page']) - 1) * $limit : 0);
    if ($limit <= 0) $limit = 50;
    if ($offset < 0) $offset = 0;
    
    try {
        // Fetch applications with job details and timeline
        $stmt = $conn->prepare('
            SELECT a.*, j.title as job_title, j.department as job_department 
            FROM applications a 
            JOIN jobs j ON a.job_id = j.id 
            WHERE a.candidate_id = ? 
            ORDER BY a.applied_date DESC
            LIMIT ? OFFSET ?
        ');
        $stmt->bindValue(1, $decodedToken->id);
        $stmt->bindValue(2, $limit, PDO::PARAM_INT);
        $stmt->bindValue(3, $offset, PDO::PARAM_INT);
        $stmt->execute();
        $applications = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $stmtCount = $conn->prepare('SELECT COUNT(*) FROM applications WHERE candidate_id = ?');
        $stmtCount->execute([$decodedToken->id]);
        $totalCount = (int)$stmtCount->fetchColumn();

        $appIds = array_column($applications, 'id');
        $timelinesByApp = [];
        if (!empty($appIds)) {
            $inPlaceholders = implode(',', array_fill(0, count($appIds), '?'));
            $stmtTimeline = $conn->prepare("SELECT id, application_id, status_change, notes, created_at FROM application_timeline WHERE application_id IN ($inPlaceholders) ORDER BY created_at DESC");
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
                'department' => $app['job_department']
            ];
            unset($app['job_title'], $app['job_department']);
            $app = OfferLetterFiles::present($app,false);
        }
        unset($app);

        $response->getBody()->write(json_encode([
            'applications' => $applications,
            'total' => $totalCount
        ]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    } catch (Exception $e) {
        $response->getBody()->write(json_encode(['error' => $e->getMessage()]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
    }
})->add(new AuthMiddleware(['candidate', 'employee']));

$app->get('/api/candidate/applications/{id}/offer-letter', function (Request $request, Response $response, $args) {
    try { return OfferLetterFiles::download((new Database())->getConnection(),$response,(string)$args['id'],(string)$request->getAttribute('user')->id); }
    catch (\Throwable $e) { error_log('Private offer download failed'); return $response->withStatus(503)->withHeader('Cache-Control','no-store'); }
})->add(new AuthMiddleware(['candidate','employee']));

// Apply for a Job
$app->post('/api/candidate/applications', function (Request $request, Response $response, $args) {
    $decodedToken = $request->getAttribute('user');
    $data = $request->getParsedBody();
    
    $jobId = $data['job_id'] ?? null;
    $resumeUrl = $data['resume_url'] ?? null;
    $noticePeriod = $data['notice_period'] ?? null;
    $coverNote = $data['cover_note'] ?? null;
    
    if (!$jobId) {
        $response->getBody()->write(json_encode(['error' => 'Job ID is required']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    }
    
    $db = new Database();
    $conn = $db->getConnection();
    
    try {
        $conn->beginTransaction();

        $stmtInsertApp = $conn->prepare('
            INSERT INTO applications (job_id, candidate_id, resume_url, status, notice_period, cover_note) 
            VALUES (?, ?, ?, \'Applied\', ?, ?) RETURNING id
        ');
        $stmtInsertApp->execute([$jobId, $decodedToken->id, $resumeUrl, $noticePeriod, $coverNote]);
        $newAppId = $stmtInsertApp->fetchColumn();

        $stmtTimeline = $conn->prepare('INSERT INTO application_timeline (application_id, status_change, notes) VALUES (?, \'Applied\', \'Application submitted successfully.\')');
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
            $dashboardLink = !empty($frontendUrl) ? ($frontendUrl . '/candidate/applications') : '/candidate/applications';
            
            $body = str_replace(
                ['{{firstName}}', '{{jobTitle}}', '{{dashboardLink}}', '{{currentYear}}'],
                [$user['firstName'] ?? 'Candidate', $job['title'] ?? 'Job', $dashboardLink, date('Y')],
                $body
            );
        } else {
            $body = "Thank you for applying for the " . ($job['title'] ?? 'Job') . " position. We have received your application.";
        }

        $subject = 'Application Received Successfully - ' . ($job['title'] ?? 'Position');
        
        $stmtQueue = $conn->prepare('INSERT INTO email_queue (to_email, subject, body) VALUES (?, ?, ?)');
        $stmtQueue->execute([$user['email'], $subject, $body]);

        $conn->commit();

        // Get the inserted app
        $stmtGet = $conn->prepare('SELECT id, job_id, candidate_id, resume_url, status, notice_period, cover_note, applied_date, updated_at FROM applications WHERE id = ?');
        $stmtGet->execute([$newAppId]);
        $newApp = $stmtGet->fetch(PDO::FETCH_ASSOC);

        $response->getBody()->write(json_encode(['message' => 'Application submitted', 'application' => $newApp]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    } catch (Exception $e) {
        $conn->rollBack();
        $response->getBody()->write(json_encode(['error' => $e->getMessage()]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
    }
})->add(new AuthMiddleware(['candidate', 'employee']));
