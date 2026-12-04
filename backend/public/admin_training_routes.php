<?php

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use App\Middleware\AuthMiddleware;
use App\Config\Database;
use App\Utils\PrivateMedia;
use App\Utils\TrainingFiles;

/** @var \Slim\App $app */

// GET /api/admin/training/videos - List all training videos
$app->get('/api/admin/training/videos', function (Request $request, Response $response, $args) {
    $db = new Database();
    $conn = $db->getConnection();
    $params = $request->getQueryParams();
    [$limit,$offset] = \App\Utils\Pagination::bounds($params);
    $search = trim($params['search'] ?? '');

    $conditions = [];
    $queryParams = [];
    if (!empty($search)) {
        $conditions[] = 'tv.title ILIKE ?';
        $queryParams = ['%' . $search . '%'];
    }

    $assignment = (
        'CASE WHEN jsonb_typeof(tv.assigned_employee_ids)=\'array\' THEN '
        . 'jsonb_array_length(tv.assigned_employee_ids) ELSE 0 END'
    );
    if (($params['assignment'] ?? '') === 'Assigned') {
        $conditions[] = "({$assignment}) > 0";
    }
    if (($params['assignment'] ?? '') === 'Open') {
        $conditions[] = "({$assignment}) = 0";
    }
    $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';

    try {
        $sql = "
            SELECT tv.id, tv.title, tv.video_url, tv.created_by, tv.assigned_employee_ids, tv.created_at, "
                . "tv.updated_at, u.\"firstName\", u.\"lastName\"\x20
            FROM training_videos tv
            LEFT JOIN users u ON tv.created_by = u.id
            {$where}
            ORDER BY tv.created_at DESC, tv.id DESC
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
        $videos = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $countSql = "SELECT COUNT(*) FROM training_videos tv {$where}";
        $stmtCount = $conn->prepare($countSql);
        $paramIndex = 1;
        foreach ($queryParams as $p) {
            $stmtCount->bindValue($paramIndex++, $p);
        }
        $stmtCount->execute();
        $totalCount = (int)$stmtCount->fetchColumn();
        $stats = array_map(
            'intval',
            $conn->query("SELECT COUNT(*) AS total, COUNT(*) FILTER (WHERE ({$assignment}) > 0) AS \"assignedCourses\",
            (SELECT COUNT(DISTINCT enrolled.value) FROM training_videos v CROSS JOIN LATERAL "
                . "jsonb_array_elements_text(CASE WHEN jsonb_typeof(v.assigned_employee_ids)='array' THEN "
                . "v.assigned_employee_ids ELSE '[]'::jsonb END) enrolled(value)) AS \"enrolledStaff\"
            FROM training_videos tv")->fetch(PDO::FETCH_ASSOC)
        );

        foreach ($videos as &$video) {
            $video = TrainingFiles::present($video, true);
            if (!empty($video['assigned_employee_ids']) && is_string($video['assigned_employee_ids'])) {
                $video['assigned_employee_ids'] = json_decode($video['assigned_employee_ids'], true);
            } else {
                $video['assigned_employee_ids'] = [];
            }
        }
        unset($video);

        $response->getBody()->write(json_encode([
            'data' => $videos,
            'videos' => $videos,
            'total' => $totalCount,
            'stats' => $stats
        ]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    } catch (\Exception $e) {
        $response->getBody()->write(json_encode(['error' => \App\Utils\SafeError::message($e)]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
    }
})->add(new AuthMiddleware(['admin'], 'canAdminAssessments'));

// POST /api/admin/training/videos - authenticated multipart upload
$app->post('/api/admin/training/videos', function (Request $request, Response $response, $args) {
    $user = $request->getAttribute('user');
    $data = $request->getParsedBody() ?? [];
    $file = $request->getUploadedFiles()['video_file'] ?? null;
    $title = is_array($data) && is_string($data['title'] ?? null) ? trim($data['title']) : '';
    if (
        $title === '' || strlen($title) > 200 || !$file instanceof \Psr\Http\Message\UploadedFileInterface
        || !empty($data['video_url'])
    ) {
        $response->getBody()->write(json_encode(['error' => 'Provide a title and a video file, not a URL.']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    }
    $conn = (new Database())->getConnection();
    try {
        ini_set('memory_limit', '256M');
        $key = PrivateMedia::upload($conn, 'training_videos', (string)$user->id, $file);
        $stmt = $conn->prepare((
            'INSERT INTO public.training_videos (title,video_url,created_by,assigned_employee_ids) '
            . 'VALUES (?,?,?,\'[]\'::jsonb)'
        ));
        $stmt->execute([$title,$key,$user->id]);
        $response->getBody()->write(json_encode(['message' => 'Video added successfully']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(201);
    } catch (\InvalidArgumentException $e) {
        $response->getBody()->write(json_encode(['error' => \App\Utils\SafeError::message($e)]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    } catch (\Throwable $e) {
        error_log('Private training upload failed');
        $response->getBody()->write(json_encode(['error' => 'Video upload unavailable.']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(503);
    }
})->add(new AuthMiddleware(['admin'], 'canAdminAssessments'));

$app->get('/api/admin/training/videos/{id}/file', function (Request $request, Response $response, $args) {
    try {
        $conn = (new Database())->getConnection();
        $key = TrainingFiles::key($conn, (string)$args['id'], null);
        if ($key === null) {
            return $response->withStatus(404)->withHeader('Cache-Control', 'no-store');
        }
        ini_set('memory_limit', '256M');
        return PrivateMedia::deliver($conn, $response, 'training_videos', $key);
    } catch (\Throwable $e) {
        return $response->withStatus(503)->withHeader('Cache-Control', 'no-store');
    }
})->add(new AuthMiddleware(['admin'], 'canAdminAssessments'));

// DELETE /api/admin/training/videos/{id} - Delete a training video
$app->delete('/api/admin/training/videos/{id}', function (Request $request, Response $response, $args) {
    $id = $args['id'];
    $db = new Database();
    $conn = $db->getConnection();

    try {
        $stmt = $conn->prepare('DELETE FROM public.training_videos WHERE id::text=? RETURNING video_url');
        $stmt->execute([$id]);
        $key = $stmt->fetchColumn();
        if (!$key) {
            return $response->withStatus(404);
        }
        PrivateMedia::remove($conn, 'training_videos', (string)$key);

        $response->getBody()->write(json_encode(['message' => 'Video deleted successfully']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    } catch (\Exception $e) {
        $response->getBody()->write(json_encode(['error' => \App\Utils\SafeError::message($e)]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
    }
})->add(new AuthMiddleware(['admin'], 'canAdminAssessments'));

// PUT /api/admin/training/videos/{id}/assign - Assign employees to a video
$app->put('/api/admin/training/videos/{id}/assign', function (Request $request, Response $response, $args) {
    $id = $args['id'];
    $data = json_decode($request->getBody()->getContents(), true);

    $assignedEmployeeIds = isset($data['assigned_employee_ids']) ? json_encode($data['assigned_employee_ids']) : '[]';

    $db = new Database();
    $conn = $db->getConnection();

    try {
        $stmt = $conn->prepare('UPDATE training_videos SET assigned_employee_ids = ? WHERE id = ?');
        $stmt->execute([$assignedEmployeeIds, $id]);

        $response->getBody()->write(json_encode(['message' => 'Employees assigned successfully']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    } catch (\Exception $e) {
        $response->getBody()->write(json_encode(['error' => \App\Utils\SafeError::message($e)]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
    }
})->add(new AuthMiddleware(['admin'], 'canAdminAssessments'));
