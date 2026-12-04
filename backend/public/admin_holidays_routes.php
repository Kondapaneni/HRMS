<?php

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use App\Middleware\AuthMiddleware;
use App\Config\Database;

// GET /api/admin/holidays - Get all holidays or filter by month
/** @var \Slim\App $app */
$app->get('/api/admin/holidays', function (Request $request, Response $response, $args) {
    $db = new Database();
    $conn = $db->getConnection();
    $params = $request->getQueryParams();
    $month = $params['month'] ?? ''; // e.g. '2026-05'

    try {
        $sql = (
            'SELECT "id", "holidayDate", "holidayName", "holidayImage", "isActive" FROM '
            . 'company_holidays WHERE "isActive" = 1'
        );
        $bindings = [];

        if ($month) {
            $startDate = $month . '-01';
            $endDate = date('Y-m-d', strtotime($startDate . ' +1 month'));
            $sql .= ' AND "holidayDate" >= ? AND "holidayDate" < ?';
            $bindings[] = $startDate;
            $bindings[] = $endDate;
        }

        $sql .= ' ORDER BY "holidayDate" ASC';

        $stmt = $conn->prepare($sql);
        $stmt->execute($bindings);
        $holidays = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $response->getBody()->write(json_encode($holidays));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    } catch (\Exception $e) {
        $response->getBody()->write(json_encode(['error' => \App\Utils\SafeError::message($e)]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
    }
})->add(new AuthMiddleware(['admin'], 'attendance'));

// Save a holiday and, optionally, a new private banner. Never accept a client URL.
$app->post('/api/admin/holidays', function (Request $request, Response $response, $args) {
    $conn = (new Database())->getConnection();
    $actor = $request->getAttribute('user');
    $data = $request->getParsedBody() ?? [];
    $date = $data['date'] ?? '';
    $name = $data['name'] ?? '';
    $file = $request->getUploadedFiles()['file'] ?? null;
    if (
        !is_string($date) || !preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $date) || !is_string($name) || trim($name) === '' ||
        !checkdate((int)substr($date, 5, 2), (int)substr($date, 8, 2), (int)substr(
            $date,
            0,
            4
        )) || array_key_exists('image', $data)
    ) {
        $response->getBody()->write(json_encode(['error' => 'Valid date and name are required.']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    }
    if ($file && !($file instanceof \Psr\Http\Message\UploadedFileInterface)) {
        return $response->withStatus(400);
    }
    try {
        $newKey = null;
        if ($file) {
            if (
                !\App\Utils\RateLimiter::reserve(
                    $conn,
                    \App\Utils\RateLimiter::getClientIp(),
                    'holiday_file_upload',
                    20,
                    10,
                    $actor->id
                )
            ) {
                return $response->withStatus(429);
            }
            $newKey = \App\Utils\PrivateMedia::upload($conn, 'holidays', $actor->id, $file);
        }
        $conn->beginTransaction();
        $lock = $conn->prepare('SELECT pg_advisory_xact_lock(hashtext(?))');
        $lock->execute(['holiday:' . $date]);
        $q = $conn->prepare('SELECT id,"holidayImage" FROM company_holidays WHERE "holidayDate"=? LIMIT 1 FOR UPDATE');
        $q->execute([$date]);
        $existing = $q->fetch(PDO::FETCH_ASSOC);
        $oldKey = $existing['holidayImage'] ?? null;
        if ($existing) {
            $q = $conn->prepare('UPDATE company_holidays SET "holidayName"=?,"isActive"=1,"holidayImage"=? WHERE id=?');
            $q->execute([trim($name),$newKey ?? $oldKey,$existing['id']]);
        } else {
            if ($newKey === null) {
                $conn->rollBack();
                $response->getBody()->write(json_encode(['error' => 'Holiday image is required.']));
                return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
            }
            $q = $conn->prepare((
                'INSERT INTO '
                . 'company_holidays(id,"holidayDate","holidayName","holidayImage","isActive") '
                . 'VALUES(gen_random_uuid(),?,?,?,1)'
            ));
            $q->execute([$date,trim($name),$newKey]);
        }
        $conn->commit();
        if ($newKey !== null && is_string($oldKey)) {
            $q = $conn->prepare('SELECT 1 FROM company_holidays WHERE "holidayImage"=? LIMIT 1');
            $q->execute([$oldKey]);
            if (!$q->fetchColumn()) {
                \App\Utils\PrivateMedia::remove($conn, 'holidays', $oldKey);
            }
        }
        \App\Utils\Cache::delete('dashboard_stats');
        $response->getBody()->write(json_encode(['message' => 'Holiday saved successfully']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    } catch (\InvalidArgumentException $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        $response->getBody()->write(json_encode(['error' => \App\Utils\SafeError::message($e)]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    } catch (\Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        error_log('Holiday save failed; private object reconciliation may be required');
        return $response->withStatus(503);
    }
})->add(new AuthMiddleware(['admin'], 'attendance'));

$app->get('/api/holiday-files/{id}', function (Request $request, Response $response, $args) {
    $actor = $request->getAttribute('user');
    $conn = (new Database())->getConnection();
    $q = $conn->prepare('SELECT "holidayImage","isActive" FROM company_holidays WHERE id::text=?');
    $q->execute([(string)$args['id']]);
    $row = $q->fetch(PDO::FETCH_ASSOC);
    if (!$row || ((int)$row['isActive'] !== 1 && !\App\Utils\AccessPolicy::hasFeature($conn, $actor, 'attendance'))) {
        return $response->withStatus(404)->withHeader('Cache-Control', 'no-store');
    }
    if (
        !\App\Utils\RateLimiter::reserve(
            $conn,
            \App\Utils\RateLimiter::getClientIp(),
            'holiday_file_read',
            150,
            10,
            $actor->id
        )
    ) {
        return $response->withStatus(429);
    }
    try {
        return \App\Utils\PrivateMedia::deliver($conn, $response, 'holidays', (string)$row['holidayImage']);
    } catch (\Throwable $e) {
        return $response->withStatus(503);
    }
})->add(new AuthMiddleware(['admin','employee']));

// DELETE /api/admin/holidays/{date}
$app->delete('/api/admin/holidays/{date}', function (Request $request, Response $response, $args) {
    $db = new Database();
    $conn = $db->getConnection();
    $date = $args['date'];

    try {
        $stmt = $conn->prepare('UPDATE company_holidays SET "isActive" = 0 WHERE "holidayDate" = ?');
        $stmt->execute([$date]);

        $response->getBody()->write(json_encode(['message' => 'Holiday deleted successfully']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    } catch (\Exception $e) {
        $response->getBody()->write(json_encode(['error' => \App\Utils\SafeError::message($e)]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
    }
})->add(new AuthMiddleware(['admin'], 'attendance'));

// GET /api/admin/holidays/archived
$app->get('/api/admin/holidays/archived', function (Request $request, Response $response, $args) {
    $db = new Database();
    $conn = $db->getConnection();

    try {
        $stmt = $conn->prepare((
            'SELECT "id", "holidayDate", "holidayName", "holidayImage", "isActive" FROM '
            . 'company_holidays WHERE "isActive" = 0 ORDER BY "holidayDate" DESC'
        ));
        $stmt->execute();
        $holidays = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $response->getBody()->write(json_encode($holidays));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    } catch (\Exception $e) {
        $response->getBody()->write(json_encode(['error' => \App\Utils\SafeError::message($e)]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
    }
})->add(new AuthMiddleware(['admin'], 'attendance'));

// PUT /api/admin/holidays/{date}/restore
$app->put('/api/admin/holidays/{date}/restore', function (Request $request, Response $response, $args) {
    $db = new Database();
    $conn = $db->getConnection();
    $date = $args['date'];

    try {
        $stmt = $conn->prepare('UPDATE company_holidays SET "isActive" = 1 WHERE "holidayDate" = ?');
        $stmt->execute([$date]);

        \App\Utils\Cache::delete('dashboard_stats');
        $response->getBody()->write(json_encode(['message' => 'Holiday restored successfully']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    } catch (\Exception $e) {
        $response->getBody()->write(json_encode(['error' => \App\Utils\SafeError::message($e)]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
    }
})->add(new AuthMiddleware(['admin'], 'attendance'));
