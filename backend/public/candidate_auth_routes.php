<?php

use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\ResponseInterface as Response;
use App\Config\Database;
use App\Utils\RateLimiter;
use Firebase\JWT\JWT;
use Dotenv\Dotenv;

// Registration Route
/** @var \Slim\App $app */
$app->post('/api/candidate/register', function (Request $request, Response $response) {
    $data = json_decode($request->getBody()->getContents(), true);
    $firstName = trim($data['firstName'] ?? '');
    $lastName = trim($data['lastName'] ?? '');
    $email = trim($data['email'] ?? '');
    $password = $data['password'] ?? '';

    if (!$firstName || !$lastName || !$email || !$password) {
        $response->getBody()->write(json_encode(['error' => 'All fields are required']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    }

    if (strlen($password) < 8) {
        $response->getBody()->write(json_encode(['error' => 'Password must be at least 8 characters']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    }

    $db = new Database();
    $conn = $db->getConnection();

    $ip = RateLimiter::getClientIp();
    $action = 'candidate_register';

    // Check rate limit (e.g. max 3 registrations per hour from same IP)
    if (!RateLimiter::reserve($conn, $ip, $action, 3, 60, $email)) {
        $secondsRemaining = RateLimiter::getLockoutRemainingTime($conn, $ip, $action, 3, 60);
        $response->getBody()->write(json_encode([
            'error' => 'Too Many Registration Attempts. Please Try Again Later.',
            'secondsRemaining' => $secondsRemaining
        ]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(429);
    }

    if (!\App\Utils\PasswordValidator::validate($password)) {
        $response->getBody()->write(json_encode(['error' => \App\Utils\PasswordValidator::getPolicyMessage()]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    }

    // Check if email already exists
    $stmt = $conn->prepare('SELECT id FROM users WHERE email = :email');
    $stmt->execute(['email' => $email]);
    if ($stmt->fetch()) {
        $response->getBody()->write(json_encode(['error' => 'Email is already registered']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    }

    // Insert new candidate user
    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    $activationToken = bin2hex(random_bytes(32));

    $stmt = $conn->prepare((
        "\n        INSERT INTO users (\"firstName\", \"lastName\", email, password, role, "
        . "\"isActive\", activation_token_hash, activation_expires_at) \n        VALUES (:first, :last, "
        . ":email, :pass, :role, :active, :token, now()+interval '24 hours')\n        RETURNING id\n    "
    ));

    $stmt->execute([
        'first' => $firstName,
        'last' => $lastName,
        'email' => $email,
        'pass' => $passwordHash,
        'role' => 'candidate',
        'active' => 'false', // Requires email confirmation
        'token' => hash('sha256', $activationToken)
    ]);

    $userId = $stmt->fetchColumn();

    // Queue confirmation email
    $frontendUrl = rtrim($_ENV['FRONTEND_URL'] ?? '', '/');
    $activationLink = !empty($frontendUrl) ? ($frontendUrl . "/candidate/activate?token=" . $activationToken)
        : ("/candidate/activate?token=" . $activationToken);

    // Load and parse HTML template
    $templatePath = __DIR__ . '/../src/Templates/candidate_activate_email.html';
    $emailBody = file_get_contents($templatePath);
    if ($emailBody !== false) {
        $emailBody = str_replace('{{firstName}}', htmlspecialchars($firstName), $emailBody);
        $emailBody = str_replace('{{activationLink}}', htmlspecialchars($activationLink), $emailBody);
        $emailBody = str_replace('{{currentYear}}', date('Y'), $emailBody);
    } else {
        // Fallback simple email
        $emailBody = "Click to activate: $activationLink";
    }

    $queueStmt = $conn->prepare("INSERT INTO email_queue (to_email, subject, body) VALUES (:email, :subject, :body)");
    $queueStmt->execute([
        'email' => $email,
        'subject' => 'Activate your Acme HRMS Candidate Account',
        'body' => $emailBody
    ]);


    $response->getBody()->write(json_encode(['message' =>
        'Registration successful! Please check your email to activate your account.']));
    return $response->withHeader('Content-Type', 'application/json')->withStatus(201);
});

// Activation Route
$app->post('/api/candidate/activate', function (Request $request, Response $response) {
    $data = json_decode($request->getBody()->getContents(), true);
    $token = $data['token'] ?? '';

    if (!is_string($token) || !preg_match('/\A[a-f0-9]{64}\z/', $token)) {
        $response->getBody()->write(json_encode(['error' => 'Activation token is required']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    }

    $db = new Database();
    $conn = $db->getConnection();

    if (!RateLimiter::reserve($conn, RateLimiter::getClientIp(), 'candidate_activate', 8, 15, hash('sha256', $token))) {
        $response->getBody()->write(json_encode(['error' => 'Too many activation attempts.']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(429);
    }
    $stmt = $conn->prepare((
        'UPDATE users SET "isActive"=true, activation_token_hash=NULL,activation_expires_at=NULL WHERE '
        . 'activation_token_hash=? AND activation_expires_at>now() AND role=? AND "isActive"=false '
        . 'RETURNING id'
    ));
    $stmt->execute([hash('sha256', (string)$token),'candidate']);
    if (!$stmt->fetchColumn()) {
        $response->getBody()->write(json_encode(['error' => 'Invalid or expired activation token']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    }

    $response->getBody()->write(json_encode(['message' => 'Account activated successfully! You can now sign in.']));
    return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
});

// Candidate Login
$app->post('/api/candidate/login', function (Request $request, Response $response) {
    $data = json_decode($request->getBody()->getContents(), true);
    $email = $data['email'] ?? '';
    $password = $data['password'] ?? '';

    $db = new Database();
    $conn = $db->getConnection();

    $ip = RateLimiter::getClientIp();
    $action = 'candidate_login';

    // Rate limits
    if (!RateLimiter::reserve($conn, $ip, $action, 5, 15, $email)) {
        $secondsRemaining = RateLimiter::getLockoutRemainingTime($conn, $ip, $action, 5, 15);
        $response->getBody()->write(json_encode([
            'error' => 'Too Many Login Attempts. Please Try Again Later.',
            'secondsRemaining' => $secondsRemaining
        ]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(429);
    }

    $stmt = $conn->prepare((
        'SELECT id, email, password, "firstName", "lastName", role, department, position, "isActive", '
        . '"forcePasswordChange",auth_version FROM users WHERE email = ? AND role = \'candidate\''
    ));
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password'])) {
        $isActive = ($user['isActive'] === true || $user['isActive'] === 'true' || $user['isActive'] === 't'
            || $user['isActive'] == 1);
        if (!$isActive) {
            $response->getBody()->write(json_encode(['error' =>
                'Please activate your account by clicking the link sent to your email.']));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(403);
        }

        $mfaCheck = $conn->prepare('SELECT 1 FROM mfa_secrets WHERE user_id=? AND confirmed=true');
        $mfaCheck->execute([$user['id']]);
        if ($mfaCheck->fetchColumn()) {
            $response->getBody()->write(json_encode(['error' => 'Use the main sign-in page to complete MFA.']));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(403);
        }
        $jwt = \App\Utils\SessionSecurity::issue($conn, $user, 1440);
        unset($user['auth_version']);
        unset($user['password']);

        $response->getBody()->write(json_encode([
            'token' => $jwt,
            'user' => $user
        ]));

        return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
    }

    $response->getBody()->write(json_encode(['error' => 'Invalid email or password']));
    return $response->withHeader('Content-Type', 'application/json')->withStatus(401);
});
