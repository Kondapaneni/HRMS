<?php

namespace App\Utils;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\ResponseInterface as Response;

final class BrowserSession
{
    public const COOKIE = '__Host-karyahr_session';
    public static function allowedOrigin(string $origin): bool
    {
        $configured = rtrim((string)($_ENV['FRONTEND_URL'] ?? 'https://karyahr.onrender.com'), '/');
        if (
            $origin === 'https://karyahr.onrender.com' || (str_starts_with($configured, 'https://')
            && $origin === $configured)
        ) {
            return true;
        }
        return ($_ENV['APP_ENV'] ?? 'production') === 'development' &&
            in_array($origin, ['http://localhost:5173','http://localhost:3000','http://127.0.0.1:5173',
                'http://localhost:8080'], true);
    }
    public static function safeMethod(string $method): bool
    {
        return in_array(strtoupper($method), ['GET','HEAD','OPTIONS'], true);
    }
    public static function csrfAllowed(Request $request): bool
    {
        $origin = $request->getHeaderLine('Origin');
        if ($origin !== '' && !self::allowedOrigin($origin)) {
            return false;
        }
        if ($request->getHeaderLine('Sec-Fetch-Site') === 'cross-site') {
            return false;
        }
        return self::safeMethod($request->getMethod()) ||
            $request->getHeaderLine('X-KaryaHR-Request') === '1';
    }
    public static function token(Request $request): ?string
    {
        $cookie = $request->getCookieParams()[self::COOKIE] ?? null;
        return is_string($cookie) && strlen($cookie) <= 4096 && preg_match(
            '/\A[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\z/',
            $cookie
        ) ? $cookie : null;
    }
    public static function cookie(string $token, int $seconds): string
    {
        return self::COOKIE . '=' . $token . '; Path=/; Max-Age=' . max(0, min(86400, $seconds))
            . '; Secure; HttpOnly; SameSite=Strict';
    }
    public static function clear(Response $response): Response
    {
        return $response->withAddedHeader('Set-Cookie', self::cookie('', 0));
    }
    public static function establish(Response $response, string $secret): Response
    {
        if (
            $response->getStatusCode() !== 200 || !str_contains(
                $response->getHeaderLine('Content-Type'),
                'application/json'
            )
        ) {
            return $response;
        }
        $data = json_decode((string)$response->getBody(), true);
        if (!is_array($data) || !isset($data['token'])) {
            return $response;
        }
        $token = $data['token'];
        if (!is_string($token)) {
            throw new \RuntimeException('Session unavailable');
        }
        $claims = JWT::decode($token, new Key($secret, 'HS256'));
        if (($claims->type ?? '') !== 'access' || ($claims->transport ?? '') !== 'cookie' || empty($claims->exp)) {
            throw new \RuntimeException('Session unavailable');
        }
        unset($data['token']);
        $data['sessionEstablished'] = true;
        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, json_encode($data, JSON_THROW_ON_ERROR));
        rewind($stream);
        return $response->withBody(new \Slim\Psr7\Stream($stream))
            ->withoutHeader('Content-Length')->withAddedHeader('Set-Cookie', self::cookie(
                $token,
                (int)$claims->exp - time()
            ))
            ->withHeader('Cache-Control', 'no-store');
    }
}
