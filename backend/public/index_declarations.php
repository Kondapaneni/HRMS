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
use App\Utils\RateLimiter;

function getMimeType($filename)
{
    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    switch ($ext) {
        case 'pdf':
            return 'application/pdf';
        case 'png':
            return 'image/png';
        case 'jpg':
        case 'jpeg':
            return 'image/jpeg';
        case 'gif':
            return 'image/gif';
        case 'webp':
            return 'image/webp';
        case 'webm':
            return 'video/webm';
        case 'mp4':
            return 'video/mp4';
        default:
            return 'application/octet-stream';
    }
}

function streamSupabaseFile($supabaseUrl, Response $response, $filename, $disposition = 'inline')
{
    $context = stream_context_create(["http" => ["method" => "GET", "header" => "User-Agent: PHP\r\n"]]);
    $stream = @fopen($supabaseUrl, 'rb', false, $context);

    if (!$stream) {
        $response->getBody()->write("File not found.");
        return $response->withStatus(404);
    }

    $slimStream = new \Slim\Psr7\Stream($stream);

    return $response
        ->withBody($slimStream)
        ->withHeader('Content-Type', getMimeType($filename))
        ->withHeader('Content-Disposition', $disposition . '; filename="' . basename($filename) . '"')
        ->withHeader('Cache-Control', 'private, no-store')
        ->withHeader('X-Content-Type-Options', 'nosniff');
}
