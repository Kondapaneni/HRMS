<?php

use Slim\Factory\AppFactory;
use App\Middleware\AuditMiddleware;
use App\Middleware\AuthMiddleware;
use App\Middleware\PerformanceLoggingMiddleware;
use App\Middleware\GzipMiddleware;
use App\Config\Database;
use Dotenv\Dotenv;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\ResponseInterface as Response;
use Firebase\JWT\JWT;

ini_set('display_errors', '0');
ini_set('log_errors', '1');

require __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/index_declarations.php';

// Load environment variables
$dotenv = Dotenv::createImmutable(__DIR__ . '/..');
$dotenv->safeLoad();

// Set default timezone to IST to match database
date_default_timezone_set('Asia/Kolkata');

// Instantiate App
$app = AppFactory::create();

// Add Body Parsing Middleware for JSON POST requests
$app->addBodyParsingMiddleware();

// Return safe JSON for uncaught API failures, never PHP/SQL details.
$errorMiddleware = $app->addErrorMiddleware(false, true, false);
$errorMiddleware->setDefaultErrorHandler(function (
    Request $request,
    \Throwable $exception,
    bool $displayErrorDetails,
    bool $logErrors,
    bool $logErrorDetails
) use ($app): Response {
    if ($exception instanceof \App\Config\DatabaseUnavailableException) {
        $status = 503;
    } elseif ($exception instanceof \Slim\Exception\HttpException) {
        $status = (int) $exception->getCode();
        if ($status < 400 || $status > 599) {
            $status = 500;
        }
    } else {
        $status = 500;
    }
    $message = match ($status) {
        400 => 'Invalid request.',
        401 => 'Please sign in again.',
        403 => 'You do not have permission to perform this action.',
        404 => 'The requested resource was not found.',
        405 => 'Request method not allowed.',
        429 => 'Too many requests. Please try again later.',
        503 => 'Service temporarily unavailable. Please try again later.',
        default => $status >= 500 ? 'Something went wrong. Please try again later.' : 'Unable to complete the request.',
    };
    if ($status >= 500) {
        error_log('API request failed: ' . get_class($exception) . ' (code ' . $exception->getCode() . ')');
    }
    $response = $app->getResponseFactory()->createResponse($status);
    $response->getBody()->write(json_encode(['error' => $message]));
    return $response->withHeader('Content-Type', 'application/json')->withHeader('Cache-Control', 'no-store');
});

// Sanitize explicit 5xx API responses from legacy route-level catch blocks.
$app->add(function (Request $request, $handler) use ($app) {
    $path = $request->getUri()->getPath();
    $tokenRoutes = ['/api/login', '/api/auth/otp/verify', '/api/auth/mfa/verify', '/api/candidate/login',
        '/api/mfa/confirm'];
    if ($request->getMethod() === 'POST' && in_array($path, $tokenRoutes, true)) {
        $secret = $_ENV['JWT_SECRET'] ?? getenv('JWT_SECRET');
        if (!is_string($secret) || trim($secret) === '') {
            error_log('Authentication configuration missing: JWT_SECRET');
            $safe = $app->getResponseFactory()->createResponse(503);
            $safe->getBody()->write(json_encode(['error' =>
                'Service temporarily unavailable. Please try again later.']));
            return $safe->withHeader('Content-Type', 'application/json')->withHeader('Cache-Control', 'no-store');
        }
    }
    $response = $handler->handle($request);
    if ($request->getMethod() === 'POST' && in_array($path, $tokenRoutes, true)) {
        try {
            $response = \App\Utils\BrowserSession::establish($response, (string)($_ENV['JWT_SECRET'] ?? getenv(
                'JWT_SECRET'
            )));
        } catch (\Throwable $e) {
            error_log('Browser session establishment failed');
            $response = $app->getResponseFactory()->createResponse(503);
            $response->getBody()->write(json_encode(['error' =>
                'Unable to establish a secure session. Please sign in again.']));
            $response = $response->withHeader('Content-Type', 'application/json');
        }
    }
    if ($path === '/api/logout' && in_array($response->getStatusCode(), [200,401], true)) {
        $response = \App\Utils\BrowserSession::clear($response);
    }
    if (str_starts_with($path, '/api/') && $response->getStatusCode() >= 500) {
        $status = $response->getStatusCode();
        $message = $status === 503
            ? 'Service temporarily unavailable. Please try again later.'
            : 'Something went wrong. Please try again later.';
        error_log('API returned HTTP ' . $status);
        $safe = $app->getResponseFactory()->createResponse($status);
        $safe->getBody()->write(json_encode(['error' => $message]));
        return $safe->withHeader('Content-Type', 'application/json')->withHeader('Cache-Control', 'no-store');
    }
    if (
        in_array($path, $tokenRoutes, true) || in_array($path, ['/api/me','/api/logout','/api/change-password',
        '/api/forgot-password','/api/reset-password','/api/accept-employee-invitation','/api/auth/otp/send',
        '/api/candidate/activate','/api/candidate/register'], true) || str_starts_with($path, '/api/mfa/')
    ) {
        return $response->withHeader('Cache-Control', 'no-store');
    }
    return str_starts_with($path, '/api/') ? $response->withHeader('Cache-Control', 'private, no-store') : $response;
});

// Add custom audit middleware
$app->add(new AuditMiddleware());

// Add performance logging middleware
$app->add(new \App\Middleware\PerformanceLoggingMiddleware());

// Add GZIP compression middleware
$app->add(new \App\Middleware\GzipMiddleware());

// Browser boundary: reject cross-origin requests before any business operation.
$app->add(function (Request $request, $handler) use ($app) {
    $origin = $request->getHeaderLine('Origin');
    $path = $request->getUri()->getPath();
    if (str_starts_with($path, '/api/') && !\App\Utils\BrowserSession::csrfAllowed($request)) {
        $response = $app->getResponseFactory()->createResponse(403);
        $response->getBody()->write(json_encode(['error' =>
            'Request origin or verification header is not permitted.']));
        $response = $response->withHeader('Content-Type', 'application/json')->withHeader('Cache-Control', 'no-store');
    } else {
        $response = $handler->handle($request);
    }
    $response = $response->withoutHeader('Access-Control-Allow-Origin')->withoutHeader(
        'Access-Control-Allow-Credentials'
    );
    if ($origin !== '' && \App\Utils\BrowserSession::allowedOrigin($origin)) {
        $response = $response->withHeader('Access-Control-Allow-Origin', $origin)
            ->withHeader('Access-Control-Allow-Credentials', 'true')
            ->withHeader('Access-Control-Allow-Headers', 'Content-Type, Accept, Authorization, X-KaryaHR-Request')
            ->withHeader('Access-Control-Allow-Methods', 'GET, HEAD, POST, PUT, DELETE, PATCH, OPTIONS')
            ->withAddedHeader('Vary', 'Origin');
    }
    return $response->withHeader('X-Frame-Options', 'SAMEORIGIN')
        ->withHeader('X-Content-Type-Options', 'nosniff')
        ->withHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains')
        ->withHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->withHeader('Permissions-Policy', 'camera=(self), geolocation=(self), microphone=(), payment=()');
});

// Handle preflight OPTIONS requests for CORS
$app->options('/{routes:.+}', function ($request, $response, $args) {
    return $response;
});

// Routes
$app->get('/', function ($request, $response, $args) {
    $response->getBody()->write(json_encode(['status' => 'API is running']));
    return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
});

// App version check endpoint (supports CORS for all origins)
$app->get('/version.json', function (Request $request, Response $response, $args) {
    $versionFile = __DIR__ . '/version.json';
    if (file_exists($versionFile)) {
        $content = file_get_contents($versionFile);
        $response->getBody()->write($content);
    } else {
        $response->getBody()->write(json_encode([
            'version' => time() * 1000,
            'semver' => 'v1.0.0',
            'commit' => 'live'
        ]));
    }
    return $response
        ->withHeader('Content-Type', 'application/json')
        ->withHeader('Access-Control-Allow-Methods', 'GET, OPTIONS');
});

use App\Utils\RateLimiter;

// Login endpoint
$app->post('/api/login', function (Request $request, Response $response, $args) {
    $data = $request->getParsedBody();
    $email = $data['email'] ?? '';
    $password = $data['password'] ?? '';

    $db = new Database();
    $conn = $db->getConnection();

    if (!$conn) {
        $response->getBody()->write(json_encode(['error' => 'Database connection error']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
    }

    $ip = RateLimiter::getClientIp();
    $action = 'login';

    // Fetch dynamic settings from global_settings
    $stmt = $conn->query((
        'SELECT login_rate_limit_attempts, login_rate_limit_window, session_timeout FROM '
        . 'global_settings ORDER BY id ASC LIMIT 1'
    ));
    $settings = $stmt->fetch(PDO::FETCH_ASSOC);
    $maxAttempts = $settings['login_rate_limit_attempts'] ?? 5;
    $windowMinutes = $settings['login_rate_limit_window'] ?? 15;
    $sessionTimeout = $settings['session_timeout'] ?? '30';

    if (!RateLimiter::reserve($conn, $ip, $action, $maxAttempts, $windowMinutes, $email)) {
        $secondsRemaining = RateLimiter::remainingFor($conn, $ip, $action, $maxAttempts, $windowMinutes, $email);
        $response->getBody()->write(json_encode([
            'error' => "Too Many Login Attempts. Please Try Again Later.",
            'secondsRemaining' => $secondsRemaining ?? 60
        ]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(429);
    }

    $stmt = $conn->prepare((
        "\n        SELECT u.id, u.email, u.password, u.\"firstName\", u.\"lastName\", u.role, "
        . 'u.department, u.position, u."isActive", u."forcePasswordChange", u."themePreference", '
        . "u.\"mfaEnabled\", u.auth_version\n        FROM users u\n        WHERE u.email = ?\n    "
    ));
    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($user && password_verify($password, $user['password'])) {
        $isActive = ($user['isActive'] === true || $user['isActive'] === 'true' || $user['isActive'] === 't'
            || $user['isActive'] == 1);
        if (!$isActive) {
            $response->getBody()->write(json_encode(['error' =>
                'Your account has been deactivated. Please contact your administrator.']));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(403);
        }

        // Require confirmed MFA even if the permission flag is stale.
        {
            $mfaStmt = $conn->prepare('SELECT confirmed FROM mfa_secrets WHERE user_id = ? AND confirmed = true');
            $mfaStmt->execute([$user['id']]);
            $hasConfirmedMfa = (bool)$mfaStmt->fetchColumn();

        if ($hasConfirmedMfa) {
            $mfaToken = \App\Utils\SessionSecurity::issue($conn, $user, 5, false, true);

            $response->getBody()->write(json_encode([
                'mfaRequired' => true,
                'mfaToken' => $mfaToken,
                'email' => $user['email']
            ]));
            return $response
                ->withHeader('Content-Type', 'application/json')
                ->withStatus(200);
        }
        }

        $jwt = \App\Utils\SessionSecurity::issue($conn, $user, $sessionTimeout);
        unset($user['auth_version']);

        unset($user['password']); // Don't return password hash

        $faStmt = $conn->prepare((
            'SELECT "canAttendance", "canLeave", "canPayroll", "canExpenses", "canEmployees", '
            . '"canRecruitment", "canAssets", "canLoanOrigination", "canSalesOrigination", '
            . '"canBranchOperations", "canAdminAssessments" FROM user_feature_access WHERE "userId" = ?'
        ));
        $faStmt->execute([$user['id']]);
        $fa = $faStmt->fetch(PDO::FETCH_ASSOC);

        if ($fa) {
            $user['featureAccess'] = [
                'canAttendance' => (bool)$fa['canAttendance'],
                'canLeave' => (bool)$fa['canLeave'],
                'canPayroll' => (bool)$fa['canPayroll'],
                'canExpenses' => (bool)($fa['canExpenses'] ?? false),
                'canEmployees' => (bool)$fa['canEmployees'],
                'canRecruitment' => (bool)$fa['canRecruitment'],
                'canAssets' => (bool)$fa['canAssets'],
                'canLoanOrigination' => (bool)$fa['canLoanOrigination'],
                'canSalesOrigination' => (bool)($fa['canSalesOrigination'] ?? false),
                'canBranchOperations' => (bool)($fa['canBranchOperations'] ?? false),
                'canAdminAssessments' => (bool)($fa['canAdminAssessments'] ?? false),
            ];
        }

        $response->getBody()->write(json_encode([
            'token' => $jwt,
            'user' => $user
        ]));


        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus(200);
    }


    $response->getBody()->write(json_encode(['error' => 'Invalid email or password']));
    return $response->withHeader('Content-Type', 'application/json')->withStatus(401);
});

// Send Email OTP for Login
$app->post('/api/auth/otp/send', function (Request $request, Response $response, $args) {
    $rawBody = (string)$request->getBody();
    $data = json_decode($rawBody, true) ?: $request->getParsedBody() ?: [];
    $email = trim($data['email'] ?? '');

    if (!$email) {
        $response->getBody()->write(json_encode(['error' => 'Email address is required']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    }

    $db = new Database();
    $conn = $db->getConnection();

    $ip = RateLimiter::getClientIp();
    $action = 'otp_send';

    // Rate limit check: max 5 OTP requests per 10 minutes
    if (!RateLimiter::reserve($conn, $ip, $action, 5, 10, $email)) {
        $secondsRemaining = RateLimiter::remainingFor($conn, $ip, $action, 5, 10, $email);
        $response->getBody()->write(json_encode([
            'error' => "Too many verification attempts. Please wait before requesting another code.",
            'secondsRemaining' => $secondsRemaining ?? 60
        ]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(429);
    }


    // Verify user exists and is active
    $stmt = $conn->prepare((
        'SELECT id, email, "firstName", "lastName", "isActive", auth_version FROM users WHERE '
        . 'LOWER(email) = LOWER(?)'
    ));
    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user || !in_array($user['isActive'], [true,1,'1','true','t'], true)) {
        $response->getBody()->write(json_encode(['status' => 'success',
            'message' => 'If an eligible account exists, a verification code will be sent.']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    }

    // Generate 6-digit cryptographically secure OTP
    $otp = strval(random_int(100000, 999999));
    $expiresAt = date('Y-m-d H:i:s', strtotime('+10 minutes'));

    // Save only a keyed digest in users, in the same transaction as the queued message.
    $conn->beginTransaction();
    $updateStmt = $conn->prepare((
        'UPDATE users SET otp_code=public.auth_otp_digest(id,?),otp_expires_at=now()+interval \'10 '
        . 'minutes\' WHERE id=? AND auth_version=? AND "isActive"=true'
    ));
    $updateStmt->execute([$otp,$user['id'],$user['auth_version']]);
    if ($updateStmt->rowCount() !== 1) {
        $conn->rollBack();
        $response->getBody()->write(json_encode(['status' => 'success',
            'message' => 'If an eligible account exists, a verification code will be sent.']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    }

    // Load and render OTP email template
    $templatePath = __DIR__ . '/../src/Templates/otp_login_email.html';
    $emailBody = '';
    if (file_exists($templatePath)) {
        $emailBody = file_get_contents($templatePath);
        $emailBody = str_replace('{{firstName}}', htmlspecialchars($user['firstName'] ?? 'Employee'), $emailBody);
        $emailBody = str_replace('{{otpCode}}', $otp, $emailBody);
        $emailBody = str_replace('{{currentYear}}', date('Y'), $emailBody);
    } else {
        $emailBody = "Your KaryaHR verification code is: {$otp}. It expires in 10 minutes.";
    }

    // Insert into email_queue
    $queueStmt = $conn->prepare('INSERT INTO email_queue (to_email, subject, body) VALUES (?, ?, ?)');
    $queueStmt->execute([
        $user['email'],
        "{$otp} is your KaryaHR verification code",
        $emailBody
    ]);

    $conn->commit();
    $response->getBody()->write(json_encode([
        'status' => 'success',
        'message' => 'If an eligible account exists, a verification code will be sent.'
    ]));
    return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
});

// Verify Email OTP and Sign In
$app->post('/api/auth/otp/verify', function (Request $request, Response $response, $args) {
    $rawBody = (string)$request->getBody();
    $data = json_decode($rawBody, true) ?: $request->getParsedBody() ?: [];
    $email = trim($data['email'] ?? '');
    $otp = trim($data['otp'] ?? '');

    if (!$email || !$otp) {
        $response->getBody()->write(json_encode(['error' => 'Email and verification code are required']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    }

    $db = new Database();
    $conn = $db->getConnection();

    $ip = RateLimiter::getClientIp();
    $action = 'otp_verify';

    // Rate limit check
    if (!RateLimiter::reserve($conn, $ip, $action, 6, 15, $email)) {
        $secondsRemaining = RateLimiter::remainingFor($conn, $ip, $action, 6, 15, $email);
        $response->getBody()->write(json_encode([
            'error' => "Too Many Login Attempts. Please Try Again Later.",
            'secondsRemaining' => $secondsRemaining ?? 60
        ]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(429);
    }

    $stmt = $conn->prepare((
        "\n        SELECT u.id, u.email, u.\"firstName\", u.\"lastName\", u.role, u.department, "
        . 'u.position, u."isActive", u."forcePasswordChange", u."themePreference", u.otp_code, '
        . "u.otp_expires_at, u.auth_version\n        FROM users u\n        WHERE LOWER(u.email) = "
        . "LOWER(?)\n    "
    ));
    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user || !in_array($user['isActive'], [true,1,'1','true','t'], true) || !preg_match('/\A[0-9]{6}\z/', $otp)) {
        $response->getBody()->write(json_encode(['error' => 'Invalid or expired verification code.']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(401);
    }

    // OTP matched! Clear OTP immediately
    $clearStmt = $conn->prepare((
        'UPDATE users SET otp_code = NULL, otp_expires_at = NULL WHERE id = ? AND otp_code = '
        . 'public.auth_otp_digest(id,?) AND otp_expires_at > CURRENT_TIMESTAMP AND "isActive" = true AND '
        . 'auth_version = ?'
    ));
    $clearStmt->execute([$user['id'], $otp,$user['auth_version']]);
    if ($clearStmt->rowCount() !== 1) {
        $response->getBody()->write(json_encode(['error' => 'Invalid or expired verification code.']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(401);
    }
    $mfaStmt = $conn->prepare('SELECT 1 FROM mfa_secrets WHERE user_id = ? AND confirmed = true');
    $mfaStmt->execute([$user['id']]);
    if ($mfaStmt->fetchColumn()) {
        $pending = \App\Utils\SessionSecurity::issue($conn, $user, 5, false, true);
        $response->getBody()->write(json_encode(['mfaRequired' => true,'mfaToken' => $pending,'email' => $user[
            'email']]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    }

    // Fetch session settings
    $settingsStmt = $conn->query('SELECT session_timeout FROM global_settings ORDER BY id ASC LIMIT 1');
    $settings = $settingsStmt->fetch(PDO::FETCH_ASSOC);
    $sessionTimeout = $settings['session_timeout'] ?? '30';

    $jwt = \App\Utils\SessionSecurity::issue($conn, $user, $sessionTimeout);
    unset($user['auth_version']);

    unset($user['otp_code'], $user['otp_expires_at']);

    // Fetch feature access
    $faStmt = $conn->prepare((
        'SELECT "canAttendance", "canLeave", "canPayroll", "canExpenses", "canEmployees", '
        . '"canRecruitment", "canAssets", "canLoanOrigination", "canSalesOrigination", '
        . '"canBranchOperations", "canAdminAssessments" FROM user_feature_access WHERE "userId" = ?'
    ));
    $faStmt->execute([$user['id']]);
    $fa = $faStmt->fetch(PDO::FETCH_ASSOC);

    if ($fa) {
        $user['featureAccess'] = [
            'canAttendance' => (bool)$fa['canAttendance'],
            'canLeave' => (bool)$fa['canLeave'],
            'canPayroll' => (bool)$fa['canPayroll'],
            'canExpenses' => (bool)($fa['canExpenses'] ?? false),
            'canEmployees' => (bool)$fa['canEmployees'],
            'canRecruitment' => (bool)$fa['canRecruitment'],
            'canAssets' => (bool)$fa['canAssets'],
            'canLoanOrigination' => (bool)$fa['canLoanOrigination'],
            'canSalesOrigination' => (bool)($fa['canSalesOrigination'] ?? false),
            'canBranchOperations' => (bool)($fa['canBranchOperations'] ?? false),
            'canAdminAssessments' => (bool)($fa['canAdminAssessments'] ?? false),
        ];
    }


    $response->getBody()->write(json_encode([
        'token' => $jwt,
        'user' => $user
    ]));
    return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
});

$app->post('/api/logout', function (Request $request, Response $response, $args) {
    $token = $request->getAttribute('user');
    $conn = (new Database())->getConnection();
    $stmt = $conn->prepare((
        'UPDATE auth_sessions SET revoked_at=now() WHERE token_id=? AND user_id=? AND revoked_at IS '
        . 'NULL'
    ));
    $stmt->execute([$token->jti,$token->id]);
    $response->getBody()->write(json_encode(['message' => 'Logged out']));
    return $response
        ->withHeader('Content-Type', 'application/json')
        ->withStatus(200);
})->add(new AuthMiddleware());

// Get global news headlines & maintenance status (Public)
$app->get('/api/news', function (Request $request, Response $response, $args) {
    $db = new Database();
    $conn = $db->getConnection();

    $stmt = $conn->query((
        'SELECT news_headlines, maintenance_mode, maintenance_message FROM global_settings ORDER BY id '
        . 'ASC LIMIT 1'
    ));
    $settings = $stmt->fetch(PDO::FETCH_ASSOC);
    $headlines = isset($settings['news_headlines']) ? json_decode($settings['news_headlines'], true) : [];
    $maintenanceMode = \App\Middleware\AuthMiddleware::maintenanceEnabled($settings['maintenance_mode'] ?? false);
    $maintenanceMessage = $settings['maintenance_message'] ?? '';

    $response->getBody()->write(json_encode([
        'news_headlines' => $headlines,
        'maintenance_mode' => $maintenanceMode,
        'maintenance_message' => $maintenanceMessage
    ]));
    return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
});

// Get current user profile endpoint (Protected)
$app->get('/api/me', function (Request $request, Response $response, $args) {
    $decodedToken = $request->getAttribute('user');

    $db = new Database();
    $conn = $db->getConnection();

    $stmt = $conn->prepare((
        "\n        SELECT u.id, u.email, u.\"firstName\", u.\"lastName\", u.role, u.department, "
        . 'u.position, u."isActive", u."forcePasswordChange", u."themePreference", e.avatar, '
        . 'e."employeeId", e."geoFenceEnabled", e."webAttendanceEnabled", '
        . "e.branch AS cache_branch,\n               "
        . 'fa."canAttendance", fa."canLeave", fa."canPayroll", fa."canExpenses", fa."canEmployees", '
        . 'fa."canRecruitment", fa."canAssets", fa."canLoanOrigination", fa."canSalesOrigination", '
        . "fa.\"canBranchOperations\", fa.\"canAdminAssessments\"\n        FROM users u \n        LEFT "
        . "JOIN employee e ON u.id = e.\"userId\" \n        LEFT JOIN user_feature_access fa ON u.id = "
        . "fa.\"userId\"\n        WHERE u.id = ?\n    "
    ));
    $stmt->execute([$decodedToken->id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($user) {
        $stmtSettings = $conn->query(
            'SELECT admin_avatar, news_headlines FROM global_settings ORDER BY id ASC LIMIT 1'
        );
        $settings = $stmtSettings->fetch(PDO::FETCH_ASSOC);

        if ($user['role'] === 'admin' && !empty($settings['admin_avatar'])) {
            $user['avatar'] = $settings['admin_avatar'];
        }

        if ($user['role'] === 'candidate') {
            $s = $conn->prepare('SELECT avatar_url FROM public.candidate_profiles WHERE user_id=?');
            $s->execute([$decodedToken->id]);
            $user['avatar'] = $s->fetchColumn() ?: null;
        }
        $user['news_headlines'] = isset($settings['news_headlines']) ? json_decode(
            $settings['news_headlines'],
            true
        ) : [];

        if (isset($user['canAttendance'])) {
            $user['featureAccess'] = [
                'canAttendance' => (bool)$user['canAttendance'],
                'canLeave' => (bool)$user['canLeave'],
                'canPayroll' => (bool)$user['canPayroll'],
                'canExpenses' => (bool)($user['canExpenses'] ?? false),
                'canEmployees' => (bool)$user['canEmployees'],
                'canRecruitment' => (bool)$user['canRecruitment'],
                'canAssets' => (bool)$user['canAssets'],
                'canLoanOrigination' => (bool)$user['canLoanOrigination'],
                'canSalesOrigination' => (bool)($user['canSalesOrigination'] ?? false),
                'canBranchOperations' => (bool)($user['canBranchOperations'] ?? false),
                'canAdminAssessments' => (bool)($user['canAdminAssessments'] ?? false),
            ];
        }
        unset(
            $user['canAttendance'],
            $user['canLeave'],
            $user['canPayroll'],
            $user['canExpenses'],
            $user['canEmployees'],
            $user['canRecruitment'],
            $user['canAssets'],
            $user['canLoanOrigination'],
            $user['canSalesOrigination'],
            $user['canBranchOperations'],
            $user['canAdminAssessments']
        );

        // Non-credential cache scope: changes when the session or access scope changes.
        $user['sessionCacheScope'] = hash('sha256', json_encode([
            $decodedToken->jti, $user['id'], $user['email'], $user['role'], $user['department'],
            $user['position'], $user['employeeId'], $user['cache_branch'], $user['featureAccess'] ?? [],
            $user['forcePasswordChange'], $user['geoFenceEnabled'], $user['webAttendanceEnabled'],
        ], JSON_THROW_ON_ERROR));
        $user['sessionRemainingSeconds'] = max(0, (int)$decodedToken->exp - time());
        unset($user['cache_branch']);

        $response->getBody()->write(json_encode($user));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    }

    $response->getBody()->write(json_encode(['error' => 'User not found']));
    return $response->withHeader('Content-Type', 'application/json')->withStatus(404);
})->add(new AuthMiddleware());

// Update Theme Preference (Protected - any authenticated user)
$app->put('/api/user/theme', function (Request $request, Response $response, $args) {
    $decodedToken = $request->getAttribute('user');
    $body = $request->getParsedBody();
    $theme = strtolower(trim($body['theme'] ?? $body['themePreference'] ?? 'system'));

    if (!in_array($theme, ['light', 'dark', 'system'])) {
        $response->getBody()->write(json_encode(['error' =>
            'Invalid theme preference. Allowed values: light, dark, system']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    }

    $db = new Database();
    $conn = $db->getConnection();

    try {
        $stmtUser = $conn->prepare(
            'UPDATE users SET "themePreference" = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?'
        );
        $stmtUser->execute([$theme, $decodedToken->id]);

        $stmtEmp = $conn->prepare((
            'UPDATE employee SET "themePreference" = ?, updated_at = CURRENT_TIMESTAMP WHERE "userId" '
            . '= ?'
        ));
        $stmtEmp->execute([$theme, $decodedToken->id]);

        $response->getBody()->write(json_encode([
            'success' => true,
            'themePreference' => $theme,
            'message' => 'Theme preference saved successfully'
        ]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    } catch (Exception $e) {
        $response->getBody()->write(json_encode(['error' => \App\Utils\SafeError::message($e)]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
    }
})->add(new AuthMiddleware());

// Change password endpoint (Protected)
$app->put('/api/change-password', function (Request $request, Response $response, $args) {
    $decodedToken = $request->getAttribute('user');
    $data = $request->getParsedBody();
    $newPassword = $data['newPassword'] ?? '';

    if (empty($newPassword)) {
        $response->getBody()->write(json_encode(['error' => 'New password is required']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    }

    if (!\App\Utils\PasswordValidator::validate($newPassword)) {
        $response->getBody()->write(json_encode(['error' => \App\Utils\PasswordValidator::getPolicyMessage()]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    }

    $db = new Database();
    $conn = $db->getConnection();

    try {
        if (
            !RateLimiter::reserve(
                $conn,
                RateLimiter::getClientIp(),
                'change_password',
                5,
                15,
                (string)$decodedToken->id
            )
        ) {
            $response->getBody()->write(json_encode(['error' => 'Too many password change attempts.']));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(429);
        }
        $check = $conn->prepare('SELECT password,"forcePasswordChange" FROM users WHERE id=?');
        $check->execute([$decodedToken->id]);
        $current = $check->fetch(PDO::FETCH_ASSOC);
        if (
            !$current || (!in_array($current['forcePasswordChange'], [true,1,'1','t','true'], true) &&
            !password_verify((string)($data['currentPassword'] ?? ''), $current['password']))
        ) {
            $response->getBody()->write(json_encode(['error' => 'Current password is required.']));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
        }
        $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);

        $stmt = $conn->prepare((
            'UPDATE users SET password = ?, "forcePasswordChange" = false, reset_token=NULL, '
            . 'reset_token_expires=NULL, otp_code=NULL, otp_expires_at=NULL WHERE id = ? AND '
            . 'auth_version = ?'
        ));
        $stmt->execute([$hashedPassword, $decodedToken->id,$decodedToken->ver]);
        if ($stmt->rowCount() !== 1) {
            $response->getBody()->write(json_encode(['error' => 'Session changed. Sign in again.']));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(401);
        }

        $userStmt = $conn->prepare('SELECT role FROM users WHERE id = ?');
        $userStmt->execute([$decodedToken->id]);
        $user = $userStmt->fetch(PDO::FETCH_ASSOC);

        $response->getBody()->write(json_encode([
            'message' => 'Password updated successfully',
            'role' => $user['role']
        ]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    } catch (Exception $e) {
        $response->getBody()->write(json_encode(['error' => 'Failed to update password']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
    }
})->add(new AuthMiddleware());

require __DIR__ . '/employee_attendance_routes.php';
require __DIR__ . '/employee_leave_routes.php';
require __DIR__ . '/employee_payroll_routes.php';
require __DIR__ . '/employee_profile_routes.php';
require __DIR__ . '/employee_performance_routes.php';
require __DIR__ . '/employee_expenses_routes.php';
require __DIR__ . '/employee_assessments_routes.php';
require __DIR__ . '/employee_training_routes.php';
require __DIR__ . '/employee_chatbot_routes.php';
require __DIR__ . '/admin_chatbot_routes.php';
require __DIR__ . '/mfa_routes.php';

require __DIR__ . '/admin_dashboard_routes.php';
require __DIR__ . '/admin_employees_routes.php';
require __DIR__ . '/admin_expenses_routes.php';
require __DIR__ . '/admin_attendance_routes.php';
require __DIR__ . '/admin_holidays_routes.php';
require __DIR__ . '/admin_leave_routes.php';
require __DIR__ . '/admin_payroll_routes.php';
require __DIR__ . '/admin_assets_routes.php';
require __DIR__ . '/admin_audit_routes.php';
require __DIR__ . '/admin_feature_access_routes.php';
require __DIR__ . '/admin_performance_routes.php';
require __DIR__ . '/admin_settings_routes.php';
require __DIR__ . '/admin_recruitment_routes.php';
require __DIR__ . '/admin_assessments_routes.php';
require __DIR__ . '/admin_training_routes.php';
require __DIR__ . '/admin_reports_routes.php';
require __DIR__ . '/candidate_auth_routes.php';
require __DIR__ . '/candidate_recruitment_routes.php';
require __DIR__ . '/origination_loans_dashboard_routes.php';
require __DIR__ . '/origination_loans_leads_routes.php';
require __DIR__ . '/origination_loans_member_routes.php';
require __DIR__ . '/origination_loans_application_routes.php';
require __DIR__ . '/origination_activities_routes.php';
require __DIR__ . '/origination_sales_dashboard_routes.php';
require __DIR__ . '/origination_sales_leads_routes.php';
require __DIR__ . '/branch_operations_dashboard_routes.php';
require __DIR__ . '/branch_operations_application_routes.php';

// Request Password Reset
$app->post('/api/forgot-password', function (Request $request, Response $response) {
    $data = json_decode($request->getBody()->getContents(), true);
    $email = $data['email'] ?? '';

    if (!$email) {
        $response->getBody()->write(json_encode(['error' => 'Email is required']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    }

    $db = new Database();
    $conn = $db->getConnection();

    $ip = RateLimiter::getClientIp();
    $action = 'forgot_password';

    // Fetch dynamic rate limits from global_settings
    $stmt = $conn->query((
        'SELECT forgot_password_rate_limit_attempts, forgot_password_rate_limit_window FROM '
        . 'global_settings ORDER BY id ASC LIMIT 1'
    ));
    $settings = $stmt->fetch(PDO::FETCH_ASSOC);
    $maxAttempts = $settings['forgot_password_rate_limit_attempts'] ?? 3;
    $windowMinutes = $settings['forgot_password_rate_limit_window'] ?? 60;

    if (!RateLimiter::reserve($conn, $ip, $action, $maxAttempts, $windowMinutes, $email)) {
        $secondsRemaining = RateLimiter::remainingFor($conn, $ip, $action, $maxAttempts, $windowMinutes, $email);
        $response->getBody()->write(json_encode([
            'error' => "Too Many Reset Attempts. Please Try Again Later.",
            'secondsRemaining' => $secondsRemaining ?? 60
        ]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(429);
    }


    // Check if user exists
    $stmt = $conn->prepare((
        'SELECT id,email,auth_version,"firstName","lastName" FROM users WHERE '
        . 'LOWER(email)=LOWER(:email) AND "isActive" = true'
    ));
    $stmt->execute(['email' => $email]);
    $user = $stmt->fetch();

    if ($user) {
        // Generate secure token
        $token = bin2hex(random_bytes(32)); // 64 chars
        $expires = date('Y-m-d H:i:s', strtotime('+1 hour'));

        // Store a SHA-256 digest of the high-entropy reset token, never the raw token.
        $conn->beginTransaction();
        $updateStmt = $conn->prepare((
            'UPDATE users SET reset_token=:token,reset_token_expires=now()+interval \'1 hour\' WHERE '
            . 'id=:id AND auth_version=:version AND "isActive"=true'
        ));
        $updateStmt->execute(['token' => 'v1:' . hash('sha256', $token),'id' => $user['id'],'version' => $user[
            'auth_version']]);
        if ($updateStmt->rowCount() !== 1) {
            $conn->rollBack();
            $response->getBody()->write(json_encode(['message' =>
                'If an account with that email exists, a password reset link has been sent.']));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
        }

        // Build reset link from environment variable
        $frontendUrl = rtrim($_ENV['FRONTEND_URL'] ?? '', '/');
        $resetLink = !empty($frontendUrl) ? ($frontendUrl . "/reset-password?token=" . $token)
            : ("/reset-password?token=" . $token);

        // Load and prepare email template
        $templatePath = __DIR__ . '/../src/Templates/reset_password.html';
        $emailContent = '';
        if (file_exists($templatePath)) {
            $emailContent = file_get_contents($templatePath);
            $emailContent = str_replace('{{resetLink}}', $resetLink, $emailContent);
            $emailContent = str_replace('{{currentYear}}', date('Y'), $emailContent);
        } else {
            $emailContent = "Please click this link to reset your password: " . $resetLink;
        }

        // Queue email
        $queueStmt = $conn->prepare(
            "INSERT INTO email_queue (to_email, subject, body) VALUES (:email, :subject, :body)"
        );
        $queueStmt->execute([
            'email' => $user['email'],
            'subject' => 'Password Reset - KaryaHR',
            'body' => $emailContent
        ]);
        $conn->commit();
    }

    // Always return success even if email not found (security best practice)
    $response->getBody()->write(json_encode(['message' =>
        'If an account with that email exists, a password reset link has been sent.']));
    return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
});

// Execute Password Reset
$app->post('/api/reset-password', function (Request $request, Response $response) {
    $data = json_decode($request->getBody()->getContents(), true);
    $token = $data['token'] ?? '';
    $newPassword = $data['newPassword'] ?? '';

    if (
        !is_string($token) || !preg_match('/\A[a-f0-9]{64}\z/', $token) || !is_string($newPassword) || strlen(
            $newPassword
        ) < 8
    ) {
        $response->getBody()->write(json_encode(['error' =>
            'Valid token and a password of at least 8 characters are required']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    }

    $db = new Database();
    $conn = $db->getConnection();

    if (
        !RateLimiter::reserve($conn, RateLimiter::getClientIp(), 'password_reset_verify', 8, 15, hash(
            'sha256',
            $token
        ))
    ) {
        $response->getBody()->write(json_encode(['error' => 'Too many password reset attempts.']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(429);
    }
    $token = 'v1:' . hash('sha256', $token);

    // Find valid token
    $stmt = $conn->prepare((
        'SELECT id, role FROM users WHERE reset_token = :token AND reset_token_expires > '
        . 'CURRENT_TIMESTAMP AND "isActive" = true'
    ));
    $stmt->execute(['token' => $token]);
    $user = $stmt->fetch();

    if (!$user) {
        $response->getBody()->write(json_encode(['error' => 'Invalid or expired password reset token']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    }

    if (!\App\Utils\PasswordValidator::validate($newPassword)) {
        $response->getBody()->write(json_encode(['error' => \App\Utils\PasswordValidator::getPolicyMessage()]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    }

    // Hash new password
    $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);

    // Update password and clear token
    $updateStmt = $conn->prepare((
        'UPDATE users SET password = :hash, reset_token = NULL, reset_token_expires = NULL, '
        . 'otp_code=NULL, otp_expires_at=NULL, "forcePasswordChange" = false WHERE id = :id AND '
        . 'reset_token = :token AND reset_token_expires > CURRENT_TIMESTAMP AND "isActive" = true'
    ));
    $updateStmt->execute([
        'hash' => $passwordHash,
        'id' => $user['id'],
        'token' => $token
    ]);
    if ($updateStmt->rowCount() !== 1) {
        $response->getBody()->write(json_encode(['error' => 'Invalid or expired password reset token']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    }

    $response->getBody()->write(json_encode([
        'message' => 'Password has been successfully reset',
        'role' => $user['role']
    ]));
    return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
});

// Accept an employee invitation and set the first password in one atomic update.
$app->post('/api/accept-employee-invitation', function (Request $request, Response $response) {
    $data = $request->getParsedBody();
    $token = $data['token'] ?? '';
    $password = $data['newPassword'] ?? '';
    if (!is_string($token) || !preg_match('/\A[a-f0-9]{64}\z/', $token) || !is_string($password)) {
        $response->getBody()->write(json_encode(['error' => 'Invalid invitation or password.']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    }
    $db = new Database();
    $conn = $db->getConnection();
    $digest = hash('sha256', $token);
    if (!RateLimiter::reserve($conn, RateLimiter::getClientIp(), 'employee_invitation_accept', 8, 15, $digest)) {
        $response->getBody()->write(json_encode(['error' => 'Too many invitation attempts.']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(429);
    }
    if (!\App\Utils\PasswordValidator::validate($password)) {
        $response->getBody()->write(json_encode(['error' => \App\Utils\PasswordValidator::getPolicyMessage()]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    }
    try {
        $conn->beginTransaction();
        // Lock the pending invitation; only one acceptance can create the account.
        $stmt = $conn->prepare((
            'SELECT id,email,profile FROM employee_invitations WHERE token_hash=? AND expires_at>now() '
            . 'FOR UPDATE'
        ));
        $stmt->execute([$digest]);
        $invitation = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($invitation) {
            $profile = \App\Utils\EmployeeProfile::validate(json_decode(
                $invitation['profile'],
                true,
                512,
                JSON_THROW_ON_ERROR
            ));
            if ($profile['email'] !== $invitation['email']) {
                throw new \InvalidArgumentException('Invalid invitation.');
            }
            \App\Utils\EmployeeProfile::validateReferences($conn, $profile);
            $existing = $conn->prepare('SELECT 1 FROM users WHERE lower(btrim(email))=?');
            $existing->execute([$profile['email']]);
            if ($existing->fetchColumn()) {
                throw new \InvalidArgumentException('An account already exists. Contact your HR administrator.');
            }
            $user = $conn->prepare((
                'INSERT INTO users '
                . '(email,password,"firstName","lastName",role,department,position,"forcePasswordChange",'
                . '"isActive") VALUES (?,?,?,?,\'employee\',?,?,false,true) RETURNING id'
            ));
            $user->execute([$profile['email'],password_hash($password, PASSWORD_DEFAULT),$profile['firstName'],
                $profile['lastName'],$profile['department'],$profile['position']]);
            $userId = $user->fetchColumn();
            $employee = ['employeeId' => 'EMP-' . strtoupper(bin2hex(random_bytes(6))),'userId' => $userId,
                'status' => 'active'] + $profile;
            // All dynamic identifiers originate from the fixed profile allowlist.
            $columns = array_map(static fn($key)=>'"' . $key . '"', array_keys($employee));
            $insert = $conn->prepare('INSERT INTO employee (' . implode(',', $columns) . ') VALUES (' . implode(
                ',',
                array_fill(0, count($employee), '?')
            ) . ')');
            $insert->execute(array_values($employee));
            $consume = $conn->prepare('DELETE FROM employee_invitations WHERE id=?');
            $consume->execute([$invitation['id']]);
            if ($consume->rowCount() !== 1) {
                throw new \RuntimeException('Invitation consumption failed.');
            }
            $conn->commit();
            \App\Utils\Cache::delete('dashboard_stats');
        } else {
            $conn->rollBack();
            // Compatibility for invitations issued before the new staging table.
            // auth_version=1 limits invitations to unchanged, newly created accounts.
            // A deactivated, reassigned, or identity-changed account cannot be reactivated by an old invitation.
            $stmt = $conn->prepare((
                'UPDATE users u SET password = ?, "isActive" = true, "forcePasswordChange" = false, '
                . 'activation_token_hash = NULL, activation_expires_at = NULL, reset_token = NULL, '
                . 'reset_token_expires = NULL, otp_code = NULL, otp_expires_at = NULL WHERE '
                . 'u.activation_token_hash = ? AND u.activation_expires_at > now() AND u.role = '
                . '\'employee\' AND u."isActive" = false AND u.auth_version = 1 AND EXISTS (SELECT 1 '
                . 'FROM employee e WHERE e."userId" = u.id AND e.status = \'active\') RETURNING u.id'
            ));
            $stmt->execute([password_hash($password, PASSWORD_DEFAULT), $digest]);
            if (!$stmt->fetchColumn()) {
                $response->getBody()->write(json_encode(['error' =>
                    'Invalid or expired invitation. Please contact your HR administrator.']));
                return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
            }
        }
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
        error_log('Employee invitation acceptance failed: ' . get_class($e) . ' (code ' . $e->getCode() . ')');
        $response->getBody()->write(json_encode(['error' =>
            'Unable to accept the invitation. Contact your HR administrator or try again.']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
    }
    $response->getBody()->write(json_encode(['message' => 'Invitation accepted. You can now sign in.']));
    return $response->withHeader('Content-Type', 'application/json')->withHeader(
        'Cache-Control',
        'no-store'
    )->withStatus(200);
});

// Resume proxy route for clean URLs
$app->get('/Resume/{filename:.+}', function (Request $request, Response $response, $args) {
    return $response->withStatus(404)->withHeader('Cache-Control', 'no-store');
});

// Job Description proxy route for clean URLs
$app->get('/Job-Description/{filename:.+}', function (Request $request, Response $response, $args) {
    return $response->withStatus(404)->withHeader('Cache-Control', 'no-store');
});

// Offer Letter proxy route for clean URLs
$app->get('/Offer-Letter/{filename:.+}', function (Request $request, Response $response, $args) {
    return $response->withStatus(404)->withHeader('Cache-Control', 'no-store');
});



// Record-scoped private avatars. Never redirect to public storage.
$app->get('/api/media/avatars/{kind}/{id}/{version}', function (Request $request, Response $response, $args) {
    try {
        $conn = (new Database())->getConnection();
        $key = \App\Utils\AvatarFiles::readKey(
            $conn,
            $request->getAttribute('user'),
            $args['kind'],
            $args['id'],
            $args['version']
        );
        if ($key === null) {
            return $response->withStatus(404)->withHeader('Cache-Control', 'no-store');
        }
        return \App\Utils\PrivateMedia::deliver($conn, $response, 'avatars', $key);
    } catch (\Throwable $e) {
        return $response->withStatus(503)->withHeader('Cache-Control', 'no-store');
    }
})->add(new \App\Middleware\AuthMiddleware(['admin','employee','candidate']));
$app->get('/Avatar/{filename:.+}', function (Request $request, Response $response, $args) {
    return $response->withStatus(404)->withHeader('Cache-Control', 'no-store');
});

// Holiday proxy route
$app->get('/Holiday/{filename:.+}', function (Request $request, Response $response, $args) {
    return $response->withHeader('Cache-Control', 'no-store')->withStatus(404);
});

// Attendance proxy route
$app->get('/Attendance/{filename:.+}', function (Request $request, Response $response, $args) {
    return $response->withStatus(404)->withHeader('Cache-Control', 'no-store');
});

// Legacy candidate document URLs must never serve a private document.
$app->get('/Candidate-Document/{filename:.+}', function (Request $request, Response $response, $args) {
    return $response->withHeader('Cache-Control', 'no-store')->withStatus(404);
});

// Bills proxy route
$app->get('/Bills/{filename:.+}', function (Request $request, Response $response, $args) {
    return $response->withHeader('Cache-Control', 'no-store')->withStatus(404);
});


// Loan Document proxy route
$app->get('/Loan-Document/{filename:.+}', function (Request $request, Response $response, $args) {
    return $response->withStatus(404)->withHeader('Cache-Control', 'no-store');
});

// Loan Signature proxy route
$app->get('/Loan-Signature/{filename:.+}', function (Request $request, Response $response, $args) {
    return $response->withStatus(404)->withHeader('Cache-Control', 'no-store');
});

// Legacy public video URLs must not expose private files.
$app->get('/Training-Video/{filename:.+}', function (Request $request, Response $response, $args) {
    return $response->withStatus(404)->withHeader('Cache-Control', 'no-store');
});

// Run app
$app->run();
