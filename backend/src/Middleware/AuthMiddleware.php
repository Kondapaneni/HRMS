<?php

namespace App\Middleware;

use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\RequestHandlerInterface as RequestHandler;
use Psr\Http\Message\ResponseInterface as Response;
use Slim\Psr7\Response as SlimResponse;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Exception;
use App\Config\Database;

class AuthMiddleware
{
    private $requiredRoles;
    private $requiredFeature;

    /**
     * @param array $requiredRoles
     * @param string|array|null $requiredFeature
     */
    public function __construct(array $requiredRoles = [], $requiredFeature = null)
    {
        $this->requiredRoles = $requiredRoles;
        $this->requiredFeature = $requiredFeature;
    }

    public function __invoke(Request $request, RequestHandler $handler): Response
    {
        $authHeader = $request->getHeader('Authorization');
        $token = null;
        if (count($authHeader) === 1 && preg_match('/\ABearer ([A-Za-z0-9_.-]+)\z/i',$authHeader[0],$parts)) {
            $token = $parts[1];
        }

        if (empty($token)) {
            return $this->unauthorizedResponse("Missing Authorization Token");
        }

        $secret = $_ENV['JWT_SECRET'] ?? getenv('JWT_SECRET') ?? '';

        try {
            $decoded = JWT::decode($token, new Key($secret, 'HS256'));
        } catch (\Throwable $e) {
            return $this->unauthorizedResponse("Invalid or expired session. Please sign in again.");
        }

        // A challenge token is never an API access token.
        if (($decoded->type ?? '') !== 'access') {
            return $this->unauthorizedResponse("Complete authentication before accessing the application.");
        }
        if (!is_string($decoded->id ?? null) || !preg_match('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/i', $decoded->id) ||
            !is_string($decoded->role ?? null) || !isset($decoded->exp, $decoded->iat) ||
            ($decoded->iss ?? '') !== 'acme_hrms') {
            return $this->unauthorizedResponse("Invalid session. Please sign in again.");
        }
        try {
            $conn = (new Database())->getConnection();
            if (!$conn) throw new \RuntimeException('Identity unavailable');
            if (!\App\Utils\SessionSecurity::valid($conn,$decoded,'access')) return $this->unauthorizedResponse("Session expired or revoked. Please sign in again.");
            $stmt = $conn->prepare('SELECT email, role, "isActive", "forcePasswordChange",
                EXISTS(SELECT 1 FROM mfa_secrets m WHERE m.user_id=users.id AND m.confirmed=true) AS mfa_configured
                FROM users WHERE id = ?');
            $stmt->execute([$decoded->id]);
            $identity = $stmt->fetch();
            if (!$identity) return $this->unauthorizedResponse("User account not found.");
            if (!in_array($identity['isActive'], [true,1,'1','true','t'], true))
                return $this->forbiddenResponse("Your account has been deactivated. Please contact your administrator.");
            if ($identity['role'] !== $decoded->role || $identity['email'] !== ($decoded->email ?? ''))
                return $this->unauthorizedResponse("Account changed. Please sign in again.");
            if (in_array($identity['mfa_configured'], [true,1,'1','true','t'], true) && ($decoded->mfa ?? false) !== true)
                return $this->unauthorizedResponse("MFA verification required. Please sign in again.");
        } catch (\Throwable $e) {
            error_log('AuthMiddleware: identity verification unavailable');
            $response = new SlimResponse();
            $response->getBody()->write(json_encode(['error'=>'Identity service temporarily unavailable.']));
            return $response->withHeader('Content-Type','application/json')->withStatus(503);
        }

        if (in_array($identity['forcePasswordChange'],[true,1,'1','true','t'],true) &&
            !in_array($request->getUri()->getPath(), ['/api/me','/api/change-password','/api/logout'],true)) {
            return $this->forbiddenResponse("Password change required.");
        }

        // Check roles if specified
        $roleAllowed = false;
        if ((empty($this->requiredRoles) && !$this->requiredFeature) || in_array($decoded->role, $this->requiredRoles,true)) {
            $roleAllowed = true;
        }

        if (!$roleAllowed && $this->requiredFeature && $decoded->role === 'employee') {
            try {
                $db = new Database();
                $conn = $db->getConnection();
                if ($conn) {
                    $features = is_array($this->requiredFeature) ? $this->requiredFeature : [$this->requiredFeature];
                    foreach ($features as $feature) {
                        $featureCol = str_starts_with($feature, 'can') ? $feature : ('can' . ucfirst($feature));
                        if (!preg_match('/\Acan[A-Za-z0-9]+\z/', $featureCol)) continue;
                        // Feature names are server-defined.
                        $stmtCheck = $conn->prepare("SELECT \"$featureCol\" FROM user_feature_access WHERE \"userId\" = :uid");
                        $stmtCheck->execute([':uid' => $decoded->id]);
                        $fa = $stmtCheck->fetch();
                        if ($fa && in_array($fa[$featureCol], [true,1,'1','true','t'], true)) {
                            $roleAllowed = true;
                            break;
                        }
                    }
                }
            } catch (Exception $e) {
                error_log("AuthMiddleware: Failed to check feature access: " . $e->getMessage());
            }
        }

        if (!$roleAllowed) {
            $featureStr = is_array($this->requiredFeature) ? implode(' or ', $this->requiredFeature) : $this->requiredFeature;
            return $this->forbiddenResponse("Insufficient permissions. Required roles: " . implode(', ', $this->requiredRoles) . ($this->requiredFeature ? " or feature access: {$featureStr}" : ""));
        }

        // Append decoded token to request attributes
        $request = $request->withAttribute('user', $decoded);

        // Set Postgres session variables for audit triggers
        try {
            $db = new Database();
            $conn = $db->getConnection();
            if ($conn) {
                $stmt = $conn->prepare("
                    SELECT 
                        set_config('app.current_user_id', :uid, false),
                        set_config('app.current_user_email', :email, false),
                        set_config('app.current_user_role', :role, false),
                        set_config('app.ip_address', :ip, false),
                        set_config('app.user_agent', :ua, false),
                        set_config('app.session_id', :sid, false)
                ");
                $stmt->execute([
                    ':uid' => $decoded->id ?? '',
                    ':email' => $decoded->email ?? '',
                    ':role' => $decoded->role ?? '',
                    ':ip' => $_SERVER['REMOTE_ADDR'] ?? '',
                    ':ua' => $_SERVER['HTTP_USER_AGENT'] ?? '',
                    ':sid' => hash('sha256',$decoded->jti)
                ]);
            }
        } catch (Exception $e) {
            // Log but don't block the request — audit is non-critical
            error_log("AuthMiddleware: Failed to set audit context: " . $e->getMessage());
        }

        return $handler->handle($request);
    }

    private function unauthorizedResponse(string $message): Response
    {
        $response = new SlimResponse();
        $response->getBody()->write(json_encode(['error' => $message]));
        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus(401);
    }

    private function forbiddenResponse(string $message): Response
    {
        $response = new SlimResponse();
        $response->getBody()->write(json_encode(['error' => $message]));
        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus(403);
    }
}
