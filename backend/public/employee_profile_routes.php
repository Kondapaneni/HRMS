<?php

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use App\Middleware\AuthMiddleware;
use App\Config\Database;

// Get Employee Profile
/** @var \Slim\App $app */
$app->get('/api/employee/profile', function (Request $request, Response $response, $args) {
    $decodedToken = $request->getAttribute('user');
    $db = new Database();
    $conn = $db->getConnection();

    try {
        $stmt = $conn->prepare('
            SELECT e.id, e."employeeId", e."userId", e."firstName", e."lastName", e.email, e.phone, e.address,
                   e.gender, e."maritalStatus", e.nationality, e."dateOfBirth", e."bloodGroup", e."workEmail",
                   e."panNumber", e.department, e.position, e.branch, e.salary, e."employmentType",
                   e."noticePeriod", e."shiftTime", e."workMode", e."weekOff", e."joinDate", e."managerId",
                   e.avatar, e.status, e.timeline, e."geoFenceEnabled", e."webAttendanceEnabled",
                   e."emergencyContact", e."emergencyPhone", e."themePreference",
                   b.name as branch_name
            FROM employee e 
            LEFT JOIN branches b ON e.branch = b.id 
            WHERE e."userId" = ? LIMIT 1
        ');
        $stmt->execute([$decodedToken->id]);
        $employee = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$employee) {
            throw new Exception("Employee profile not found.");
        }

        // We could also fetch manager details, peers, and subordinates here if needed,
        // but for now we just return the employee data directly.
        $team = [
            'manager' => null,
            'peers' => [],
            'subordinates' => []
        ];

        if ($employee['managerId']) {
             $stmtMgr = $conn->prepare((
                 'SELECT id, "employeeId", "firstName", "lastName", position, department, email, '
                 . 'avatar FROM employee WHERE id = ? LIMIT 1'
             ));
             $stmtMgr->execute([$employee['managerId']]);
             $team['manager'] = $stmtMgr->fetch(PDO::FETCH_ASSOC) ?: null;

            if ($team['manager']) {
                $stmtPeers = $conn->prepare((
                    'SELECT id, "employeeId", "firstName", "lastName", position, department, email, '
                    . 'avatar FROM employee WHERE "managerId" = ? AND id != ?'
                ));
                $stmtPeers->execute([$team['manager']['id'], $employee['id']]);
                $team['peers'] = $stmtPeers->fetchAll(PDO::FETCH_ASSOC) ?: [];
            }
        }

        $stmtSubs = $conn->prepare((
            'SELECT id, "employeeId", "firstName", "lastName", position, department, email, avatar '
            . 'FROM employee WHERE "managerId" = ?'
        ));
        $stmtSubs->execute([$employee['id']]);
        $team['subordinates'] = $stmtSubs->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $stmtAssets = $conn->prepare((
            'SELECT id, name, category, serial_number, status, created_at FROM assets WHERE '
            . 'assigned_to = ? ORDER BY created_at DESC'
        ));
        $stmtAssets->execute([$employee['id']]);
        $assets = $stmtAssets->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $response->getBody()->write(json_encode([
            'profile' => $employee,
            'team' => $team,
            'assets' => $assets
        ]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    } catch (Exception $e) {
        $response->getBody()->write(json_encode(['error' => \App\Utils\SafeError::message($e)]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    }
})->add(new AuthMiddleware(['employee']));


// Update Employee Profile
$app->put('/api/employee/profile', function (Request $request, Response $response, $args) {
    $decodedToken = $request->getAttribute('user');
    $data = $request->getParsedBody();

    $firstName = trim($data['firstName'] ?? '');
    $lastName = trim($data['lastName'] ?? '');
    $email = trim($data['email'] ?? '');
    $phone = trim($data['phone'] ?? '');
    $address = trim($data['address'] ?? '');
    $gender = trim($data['gender'] ?? '');
    $maritalStatus = trim($data['maritalStatus'] ?? '');
    $nationality = trim($data['nationality'] ?? '');
    $dateOfBirth = trim($data['dateOfBirth'] ?? '');
    $bloodGroup = trim($data['bloodGroup'] ?? '');
    $emergencyContact = trim($data['emergencyContact'] ?? '');
    $emergencyPhone = trim($data['emergencyPhone'] ?? '');

    if (empty($firstName) || empty($lastName) || empty($email)) {
        $response->getBody()->write(json_encode(['error' => 'First name, last name, and email are required']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    }

    $db = new Database();
    $conn = $db->getConnection();

    try {
        $conn->beginTransaction();
        $identity = $conn->prepare('SELECT email FROM users WHERE id = ? FOR UPDATE');
        $identity->execute([$decodedToken->id]);
        $registeredEmail = $identity->fetchColumn();
        if (!$registeredEmail || $email !== $registeredEmail) {
            $conn->rollBack();
            $response->getBody()->write(json_encode(['error' =>
                'Login email changes require administrator verification.']));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
        }

        $stmtCheck = $conn->prepare('SELECT "userId" FROM employee WHERE "userId" = ?');
        $stmtCheck->execute([$decodedToken->id]);
        if (!$stmtCheck->fetch()) {
            throw new Exception("Employee record not found.");
        }

        $themePref = isset($data['themePreference']) && in_array(
            strtolower(trim($data['themePreference'])),
            ['light', 'dark', 'system']
        )
            ? strtolower(trim($data['themePreference']))
            : null;

        // Update Users Table
        if ($themePref) {
            $stmtUpdateUser = $conn->prepare((
                'UPDATE users SET "firstName" = ?, "lastName" = ?, email = ?, "themePreference" = ? '
                . 'WHERE id = ?'
            ));
            $stmtUpdateUser->execute([$firstName, $lastName, $email, $themePref, $decodedToken->id]);
        } else {
            $stmtUpdateUser = $conn->prepare(
                'UPDATE users SET "firstName" = ?, "lastName" = ?, email = ? WHERE id = ?'
            );
            $stmtUpdateUser->execute([$firstName, $lastName, $email, $decodedToken->id]);
        }

        // Update Employee Table
        if ($themePref) {
            $stmtUpdateEmp = $conn->prepare('
                UPDATE employee 
                SET "firstName" = ?, "lastName" = ?, email = ?, phone = ?, address = ?, gender = ?, 
                    "maritalStatus" = ?, nationality = ?, "dateOfBirth" = ?, "bloodGroup" = ?, 
                    "emergencyContact" = ?, "emergencyPhone" = ?, "themePreference" = ?
                WHERE "userId" = ?
            ');
            $stmtUpdateEmp->execute([
                $firstName, $lastName, $email, $phone, $address, $gender,
                $maritalStatus, $nationality, $dateOfBirth ?: null, $bloodGroup,
                $emergencyContact, $emergencyPhone, $themePref, $decodedToken->id
            ]);
        } else {
            $stmtUpdateEmp = $conn->prepare('
                UPDATE employee 
                SET "firstName" = ?, "lastName" = ?, email = ?, phone = ?, address = ?, gender = ?, 
                    "maritalStatus" = ?, nationality = ?, "dateOfBirth" = ?, "bloodGroup" = ?, 
                    "emergencyContact" = ?, "emergencyPhone" = ?
                WHERE "userId" = ?
            ');
            $stmtUpdateEmp->execute([
                $firstName, $lastName, $email, $phone, $address, $gender,
                $maritalStatus, $nationality, $dateOfBirth ?: null, $bloodGroup,
                $emergencyContact, $emergencyPhone, $decodedToken->id
            ]);
        }

        $conn->commit();
        $response->getBody()->write(json_encode(['message' => 'Profile updated successfully']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    } catch (Exception $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        $response->getBody()->write(json_encode(['error' => \App\Utils\SafeError::message($e)]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    }
})->add(new AuthMiddleware(['employee']));

// Update Employee Avatar
$app->post('/api/employee/profile/avatar', function (Request $request, Response $response, $args) {
    $file = $request->getUploadedFiles()['avatar_file'] ?? null;
    if (!$file instanceof \Psr\Http\Message\UploadedFileInterface) {
        return $response->withStatus(400);
    }
    try {
        $conn = (new Database())->getConnection();
        $owner = \App\Utils\AvatarFiles::employeeOwner($conn, (string)$request->getAttribute('user')->id);
        if ($owner === null) {
            return $response->withStatus(404);
        }
        $path = \App\Utils\AvatarFiles::replace($conn, 'employee', $owner, $file);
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
})->add(new AuthMiddleware(['employee']));

// Get Upcoming Birthdays
$app->get('/api/employee/birthdays', function (Request $request, Response $response, $args) {
    $db = new Database();
    $conn = $db->getConnection();

    try {
        $stmt = $conn->prepare('
            SELECT id, "firstName", "lastName", "dateOfBirth", avatar, department 
            FROM employee 
            WHERE status = \'Active\' AND "dateOfBirth" IS NOT NULL
        ');
        $stmt->execute();
        $employees = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $today = new DateTime();
        $birthdays = [];

        foreach ($employees as $emp) {
            $dob = new DateTime($emp['dateOfBirth']);
            $bdayThisYear = new DateTime($today->format('Y') . '-' . $dob->format('m-d'));

            // If birthday has passed this year, look at next year
            if ($bdayThisYear < new DateTime($today->format('Y-m-d'))) {
                $bdayThisYear->modify('+1 year');
            }

            // Calculate days until birthday
            $daysUntil = $today->diff($bdayThisYear)->days;

            // Only include if within next 30 days
            if ($daysUntil <= 30) {
                $birthdays[] = [
                    'id' => $emp['id'],
                    'name' => $emp['firstName'] . ' ' . $emp['lastName'],
                    'date' => $bdayThisYear->format('Y-m-d'),
                    'avatar' => $emp['avatar'],
                    'department' => $emp['department'],
                    'daysUntil' => $daysUntil
                ];
            }
        }

        // Sort by closest birthday first
        usort($birthdays, function ($a, $b) {
            return $a['daysUntil'] <=> $b['daysUntil'];
        });

        $response->getBody()->write(json_encode(['birthdays' => $birthdays]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    } catch (Exception $e) {
        $response->getBody()->write(json_encode(['error' => \App\Utils\SafeError::message($e)]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    }
})->add(new AuthMiddleware(['employee']));
