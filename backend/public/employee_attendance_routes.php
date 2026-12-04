<?php

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use App\Middleware\AuthMiddleware;
use App\Config\Database;
use App\Utils\RateLimiter;

// Get Employee Attendance History
/** @var \Slim\App $app */
$app->get('/api/employee/attendance', function (Request $request, Response $response, $args) {
    $decodedToken = $request->getAttribute('user');
    $params = $request->getQueryParams();
    $month = $params['month'] ?? date('Y-m'); // Default to current month if not provided

    $db = new Database();
    $conn = $db->getConnection();

    if ($month) {
        $startDate = $month . '-01';
        $endDate = date('Y-m-t', strtotime($startDate));

        $stmt = $conn->prepare((
            "\n            SELECT a.id, a.\"employeeId\", a.date, a.\"checkIn\", a.\"checkOut\", "
            . 'a.hours, a.status, a."isRegularized", a."checkInPhoto", a."checkOutPhoto", '
            . 'a."checkInLat", a."checkInLng", a."checkInAddress", a."checkOutLat", a."checkOutLng", '
            . 'a."checkOutAddress", a."createdAt", a."updatedAt", e."shiftTime", s."startTime" as '
            . "\"shiftStartTime\", s.\"endTime\" as \"shiftEndTime\" \n            FROM attendance a \n  "
            . "          JOIN employee e ON a.\"employeeId\" = e.\"userId\" \n            LEFT JOIN "
            . "shift_times s ON e.\"shiftTime\" = s.\"shiftLabel\"\n            WHERE a.\"employeeId\" = "
            . "? AND a.date >= ? AND a.date <= ? \n            ORDER BY a.date DESC\n        "
        ));
        $stmt->execute([$decodedToken->id, $startDate, $endDate]);
    } else {
        $stmt = $conn->prepare((
            "\n            SELECT a.id, a.\"employeeId\", a.date, a.\"checkIn\", a.\"checkOut\", "
            . 'a.hours, a.status, a."isRegularized", a."checkInPhoto", a."checkOutPhoto", '
            . 'a."checkInLat", a."checkInLng", a."checkInAddress", a."checkOutLat", a."checkOutLng", '
            . 'a."checkOutAddress", a."createdAt", a."updatedAt", e."shiftTime", s."startTime" as '
            . "\"shiftStartTime\", s.\"endTime\" as \"shiftEndTime\" \n            FROM attendance a \n  "
            . "          JOIN employee e ON a.\"employeeId\" = e.\"userId\" \n            LEFT JOIN "
            . "shift_times s ON e.\"shiftTime\" = s.\"shiftLabel\"\n            WHERE a.\"employeeId\" = "
            . "? \n            ORDER BY a.date DESC \n            LIMIT 30\n        "
        ));
        $stmt->execute([$decodedToken->id]);
    }

    $history = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $response->getBody()->write(json_encode($history));
    return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
})->add(new AuthMiddleware(['employee']));

// Employee Attendance Punch (Check In / Check Out / Punch)
$app->post('/api/employee/attendance/punch', function (Request $request, Response $response, $args) {
    $decodedToken = $request->getAttribute('user');
    $data = $request->getParsedBody();
    $action = $data['action'] ?? ''; // 'check-in', 'check-out', 'punch'
    $lat = $data['latitude'] ?? null;
    $lng = $data['longitude'] ?? null;
    $address = $data['address'] ?? null;
    $photoUrl = $data['photo'] ?? null;
    $file = $request->getUploadedFiles()['file'] ?? null;
    if (
        !in_array($action, ['check-in','check-out','punch'], true) ||
        ($file && !($file instanceof \Psr\Http\Message\UploadedFileInterface)) ||
        ($file && !empty($photoUrl)) ||
        (!empty($photoUrl) && !in_array($photoUrl, ['Web Checkin','Web Checkout','Web Punch','Tracker'], true)) ||
        ($photoUrl === 'Tracker' && $action !== 'punch')
    ) {
        $response->getBody()->write(json_encode(['error' => 'Invalid attendance photo or action.']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    }

    // Retired native clients must not submit automatic GPS punches.
    if (is_string($photoUrl) && strcasecmp(trim($photoUrl), 'Tracker') === 0) {
        return \App\Utils\ApiResponse::json(
            $response,
            410,
            ['error' => 'Automatic background tracking is no longer supported.']
        );
    }

    // Reject malformed coordinates before using them in the geocoding URL or database.
    if (($lat !== null || $lng !== null) && !\App\Utils\AttendanceLocation::coordinates($lat, $lng)) {
        $response->getBody()->write(json_encode(['error' => 'Invalid location coordinates.']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    }
    if ($lat !== null && $lng !== null) {
        $lat = (float)$lat;
        $lng = (float)$lng;
    }
    $conn = (new Database())->getConnection();
    $policy = $conn->prepare('SELECT "geoFenceEnabled" FROM employee WHERE "userId"=?');
    $policy->execute([$decodedToken->id]);
    $employee = $policy->fetch(PDO::FETCH_ASSOC);
    if (!$employee) {
        return $response->withStatus(403);
    }
    // Current schema contains company-wide fences, not branch-specific assignments.
    // Check-in and check-out require a fence when enabled; intermediate location
    // reports are intentionally allowed outside the fence (field-work workflow).
    if (
        in_array($action, ['check-in','check-out'], true) &&
        in_array($employee['geoFenceEnabled'], [true,1,'1','t','true'], true)
    ) {
        $fences = $conn->query('SELECT latitude, longitude, radius FROM geofences')->fetchAll(PDO::FETCH_ASSOC);
        if (!\App\Utils\AttendanceLocation::inside($lat, $lng, $fences)) {
            $response->getBody()->write(json_encode(['error' =>
                'You must be inside an authorized attendance location.']));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(403);
        }
    }

    // If no photo provided (web attendance), store descriptive text label
    if (empty($photoUrl)) {
        if ($action === 'check-in') {
            $photoUrl = 'Web Checkin';
        } elseif ($action === 'check-out') {
            $photoUrl = 'Web Checkout';
        } elseif ($action === 'punch') {
            $photoUrl = 'Web Punch';
        }
    }

    // Only fetch Google Geocoding API if address is empty and API key is present
    if ($lat !== null && $lng !== null && empty($address)) {
        $apiKey = $_ENV['GOOGLE_GEOCODING_API_KEY'] ?? '';
        if ($apiKey) {
            $ctx = stream_context_create(['http' => ['timeout' => 1.5,'follow_location' => 0,'max_redirects' => 0],
                'ssl' => ['verify_peer' => true,'verify_peer_name' => true]]);
            $url = "https://maps.googleapis.com/maps/api/geocode/json?latlng={$lat},{$lng}&key={$apiKey}";
            $geocodeResponse = @file_get_contents($url, false, $ctx);
            if ($geocodeResponse) {
                $geocodeData = json_decode($geocodeResponse, true);
                if (!empty($geocodeData['results'][0]['formatted_address'])) {
                    $address = $geocodeData['results'][0]['formatted_address'];
                }
            }
        }
    }

    $today = date('Y-m-d');
    $now = date('Y-m-d H:i:s');

    // Store a validated camera image only through the authenticated request.
    try {
        if ($file) {
            if (
                !\App\Utils\RateLimiter::reserve(
                    $conn,
                    \App\Utils\RateLimiter::getClientIp(),
                    'attendance_photo_upload',
                    30,
                    10,
                    $decodedToken->id
                )
            ) {
                return $response->withStatus(429);
            }
            $photoUrl = \App\Utils\PrivateMedia::upload($conn, 'attendance', $decodedToken->id, $file);
        }
    } catch (\InvalidArgumentException $e) {
        $response->getBody()->write(json_encode(['error' => \App\Utils\SafeError::message($e)]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    } catch (\Throwable $e) {
        return $response->withStatus(503);
    }

    try {
        $conn->beginTransaction();

        // An invitation can be accepted before employment starts, but attendance cannot.
        $stmtEmp = $conn->prepare((
            'SELECT e."shiftTime", s."startTime", s."endTime" FROM employee e LEFT JOIN shift_times s '
            . 'ON e."shiftTime" = s."shiftLabel" WHERE e."userId" = ? AND e."joinDate" IS NOT NULL AND '
            . 'CAST(e."joinDate" AS DATE) <= CAST(? AS DATE)'
        ));
        $stmtEmp->execute([$decodedToken->id, $today]);
        $empShift = $stmtEmp->fetch(PDO::FETCH_ASSOC);
        if (!$empShift) {
            $conn->rollBack();
            return \App\Utils\ApiResponse::json(
                $response,
                422,
                ['error' => 'Attendance is available from your joining date.']
            );
        }

        $shiftStartTime = $empShift && !empty($empShift['startTime']) ? $empShift['startTime'] : null;
        $shiftEndTime = $empShift && !empty($empShift['endTime']) ? $empShift['endTime'] : null;

        $stmt = $conn->prepare((
            'SELECT id, "employeeId", date, status, "checkIn", "checkOut", hours, "isRegularized", '
            . '"checkInPhoto", "checkOutPhoto", "checkInLat", "checkInLng", "checkInAddress", '
            . '"checkOutLat", "checkOutLng", "checkOutAddress" FROM attendance WHERE "employeeId" = ? '
            . 'AND date = ? LIMIT 1'
        ));
        $stmt->execute([$decodedToken->id, $today]);
        $record = $stmt->fetch();

        if ($action === 'check-in') {
            // Check if employee is on an approved leave today
            $stmtLeave = $conn->prepare((
                'SELECT id FROM leaves WHERE "employeeId" = ? AND status = \'approved\' AND '
                . '"startDate" <= ? AND "endDate" >= ? LIMIT 1'
            ));
            $stmtLeave->execute([$decodedToken->id, $today, $today]);
            if ($stmtLeave->fetch()) {
                throw new \InvalidArgumentException('You Are On An Approved Leave Today. Cannot Check In.');
            }

            $status = 'present';
            if ($shiftStartTime) {
                $checkInTimeStr = date('H:i:s', strtotime($now));
                if ($checkInTimeStr > $shiftStartTime) {
                    $status = 'present (late)';
                }
            }

            if ($record) {
                if (in_array(strtolower($record['status']), ['weekend', 'holiday'])) {
                    $stmtUpdate = $conn->prepare((
                        "\n                        UPDATE attendance SET \"checkIn\" = ?, status = ?, "
                        . '"checkInLat" = ?, "checkInLng" = ?, "checkInAddress" = ?, "checkInPhoto" = ?, '
                        . "\"updatedAt\" = CURRENT_TIMESTAMP\n                        WHERE id = ?\n     "
                        . '               '
                    ));
                    $stmtUpdate->execute([$now, $status, $lat, $lng, $address, $photoUrl, $record['id']]);
                } else {
                    throw new \InvalidArgumentException('Already checked in for today.');
                }
            } else {
                $stmtInsert = $conn->prepare((
                    "\n                    INSERT INTO attendance (\"employeeId\", date, \"checkIn\", "
                    . "status, \"checkInLat\", \"checkInLng\", \"checkInAddress\", \"checkInPhoto\")\n   "
                    . "                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)\n                "
                ));
                $stmtInsert->execute([$decodedToken->id, $today, $now, $status, $lat, $lng, $address, $photoUrl]);
            }
        } elseif ($action === 'check-out') {
            if (!$record || !$record['checkIn']) {
                throw new \InvalidArgumentException('Cannot check out without checking in first.');
            }
            if ($record['checkOut']) {
                throw new \InvalidArgumentException('Already checked out for today.');
            }

            $currentStatus = strtolower($record['status']);
            $newStatus = $currentStatus;

            if ($shiftEndTime && strpos($currentStatus, 'present') !== false) {
                $checkOutTimeStr = date('H:i:s', strtotime($now));
                $isEarly = ($checkOutTimeStr < $shiftEndTime);

                if ($isEarly) {
                    if (strpos($currentStatus, '(late)') !== false) {
                        $newStatus = 'present (early+late)';
                    } elseif ($currentStatus === 'present') {
                        $newStatus = 'present (early)';
                    }
                }
            }

            // Calculate hours
            $checkInTime = strtotime($record['checkIn']);
            $checkOutTime = strtotime($now);
            $hours = round(($checkOutTime - $checkInTime) / 3600, 2);

            $stmtUpdate = $conn->prepare((
                "\n                UPDATE attendance SET \"checkOut\" = ?, status = ?, hours = ?, "
                . '"checkOutLat" = ?, "checkOutLng" = ?, "checkOutAddress" = ?, "checkOutPhoto" = ?, '
                . "\"updatedAt\" = CURRENT_TIMESTAMP\n                WHERE id = ?\n            "
            ));
            $stmtUpdate->execute([$now, $newStatus, $hours, $lat, $lng, $address, $photoUrl, $record['id']]);
        } elseif ($action === 'punch') {
            if (!$record || !$record['checkIn']) {
                throw new \InvalidArgumentException('Cannot punch without checking in first.');
            }
            if ($record['checkOut']) {
                throw new \InvalidArgumentException('Cannot punch after checking out.');
            }

            // Record intermediate punch
            $stmtPunch = $conn->prepare((
                'INSERT INTO attendance_punches ("attendanceId", "employeeId", "punchTime", latitude, '
                . 'longitude, address, photo) VALUES (?, ?, ?, ?, ?, ?, ?)'
            ));
            $stmtPunch->execute([$record['id'], $decodedToken->id, $now, $lat, $lng, $address, $photoUrl]);
        } else {
            throw new \InvalidArgumentException('Invalid action.');
        }

        // Fetch the fresh updated record for immediate UI sync
        $stmtUpdated = $conn->prepare((
            'SELECT id, "employeeId", date, status, "checkIn", "checkOut", hours, "isRegularized", '
            . '"checkInPhoto", "checkOutPhoto", "checkInLat", "checkInLng", "checkInAddress", '
            . '"checkOutLat", "checkOutLng", "checkOutAddress" FROM attendance WHERE "employeeId" = ? '
            . 'AND date = ? LIMIT 1'
        ));
        $stmtUpdated->execute([$decodedToken->id, $today]);
        $updatedRecord = $stmtUpdated->fetch(PDO::FETCH_ASSOC);

        $conn->commit();
        $response->getBody()->write(json_encode([
            'message' => 'Punch successful',
            'time' => $now,
            'attendance' => $updatedRecord
        ]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    } catch (Exception $e) {
        $conn->rollBack();
        return \App\Utils\ApiResponse::json($response, 400, ['error' => \App\Utils\SafeError::message($e)]);
    }
})->add(new AuthMiddleware(['employee']));

// Get Maps Rate Limit Status
$app->get('/api/employee/maps-rate-limit-status', function (Request $request, Response $response, $args) {
    $db = new Database();
    $conn = $db->getConnection();
    $ip = RateLimiter::getClientIp();
    $action = 'load_map';

    try {
        $stmtLimit = $conn->query((
            'SELECT maps_rate_limit_attempts, maps_rate_limit_window FROM global_settings ORDER BY id '
            . 'ASC LIMIT 1'
        ));
        $settings = $stmtLimit->fetch(PDO::FETCH_ASSOC);
        $maxAttempts = $settings['maps_rate_limit_attempts'] ?? 5;
        $windowMinutes = $settings['maps_rate_limit_window'] ?? 10;

        $secondsRemaining = RateLimiter::getLockoutRemainingTime($conn, $ip, $action, $maxAttempts, $windowMinutes);

        $response->getBody()->write(json_encode([
            'locked' => $secondsRemaining !== null,
            'secondsRemaining' => $secondsRemaining
        ]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    } catch (Exception $e) {
        return \App\Utils\ApiResponse::json($response, 500, ['error' => \App\Utils\SafeError::message($e)]);
    }
})->add(new AuthMiddleware(['employee']));

// Get Geofences
$app->get('/api/employee/geofences', function (Request $request, Response $response, $args) {
    $decodedToken = $request->getAttribute('user');
    $db = new Database();
    $conn = $db->getConnection();

    $ip = RateLimiter::getClientIp();
    $action = 'load_map';

    try {
        // Fetch dynamic rate limits
        $stmtLimit = $conn->query((
            'SELECT maps_rate_limit_attempts, maps_rate_limit_window FROM global_settings ORDER BY id '
            . 'ASC LIMIT 1'
        ));
        $settings = $stmtLimit->fetch(PDO::FETCH_ASSOC);
        $maxAttempts = $settings['maps_rate_limit_attempts'] ?? 5;
        $windowMinutes = $settings['maps_rate_limit_window'] ?? 10;

        if (
            !RateLimiter::reserve($conn, $ip, $action, $maxAttempts, $windowMinutes, (string)($decodedToken->id
            ?? ""))
        ) {
            return \App\Utils\ApiResponse::json(
                $response,
                429,
                ['error' => "Too many map loads. Please try again in {$windowMinutes} minutes."]
            );
        }


        $stmt = $conn->query('SELECT id, name, latitude, longitude, radius FROM geofences ORDER BY id ASC');
        $geofences = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $apiKey = \App\Utils\MapsBrowserKey::value();

        $stmtEmp = $conn->prepare('SELECT "geoFenceEnabled" FROM employee WHERE "userId" = ?');
        $stmtEmp->execute([$decodedToken->id]);
        $emp = $stmtEmp->fetch(PDO::FETCH_ASSOC);

        $response->getBody()->write(json_encode([
            'geofences' => $geofences,
            'googleMapsApiKey' => $apiKey,
            'geoFenceEnabled' => $emp ? $emp['geoFenceEnabled'] : false
        ]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    } catch (Exception $e) {
        return \App\Utils\ApiResponse::json($response, 500, ['error' => \App\Utils\SafeError::message($e)]);
    }
})->add(new AuthMiddleware(['employee']));

// Get Employee Holidays
$app->get('/api/employee/holidays', function (Request $request, Response $response, $args) {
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
        return \App\Utils\ApiResponse::json($response, 500, ['error' => \App\Utils\SafeError::message($e)]);
    }
})->add(new AuthMiddleware(['employee']));


// Attendance photos are retrieved only through their exact attendance/punch record.
$app->get('/api/attendance-files/{id}/{kind}', function (Request $request, Response $response, $args) {
    $actor = $request->getAttribute('user');
    $conn = (new Database())->getConnection();
    $sql = match ($args['kind']) {
        'check-in'=>'SELECT "employeeId" AS owner,"checkInPhoto" AS photo FROM attendance WHERE id::text=?',
        'check-out'=>'SELECT "employeeId" AS owner,"checkOutPhoto" AS photo FROM attendance WHERE id::text=?',
        'punch'=>'SELECT "employeeId" AS owner,photo FROM attendance_punches WHERE id::text=?',
        default=>null
    };
    if ($sql === null) {
        return $response->withStatus(404)->withHeader('Cache-Control', 'no-store');
    }
    $q = $conn->prepare($sql);
    $q->execute([(string)$args['id']]);
    $row = $q->fetch(PDO::FETCH_ASSOC);
    if (!$row || !\App\Utils\PrivateMedia::owned('attendance', (string)$row['photo'], (string)$row['owner'])) {
        return $response->withStatus(404)->withHeader('Cache-Control', 'no-store');
    }
    if ($actor->id !== $row['owner']) {
        if (!\App\Utils\AccessPolicy::hasFeature($conn, $actor, 'attendance')) {
            return $response->withStatus(404)->withHeader('Cache-Control', 'no-store');
        }
        $scope = \App\Utils\HierarchyHelper::getReportingScope($conn, $actor);
        if (!\App\Utils\HierarchyHelper::isEmployeeAllowed($scope, (string)$row['owner'])) {
            return $response->withStatus(404)->withHeader('Cache-Control', 'no-store');
        }
    }
    if (
        !\App\Utils\RateLimiter::reserve(
            $conn,
            \App\Utils\RateLimiter::getClientIp(),
            'attendance_photo_read',
            100,
            10,
            $actor->id
        )
    ) {
        return $response->withStatus(429);
    }
    try {
        return \App\Utils\PrivateMedia::deliver($conn, $response, 'attendance', $row['photo']);
    } catch (\Throwable $e) {
        return $response->withStatus(503);
    }
})->add(new AuthMiddleware(['employee','admin']));
