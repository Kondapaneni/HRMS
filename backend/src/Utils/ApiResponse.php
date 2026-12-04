<?php

declare(strict_types=1);

namespace App\Utils;

use Psr\Http\Message\ResponseInterface;
use Throwable;

/** JSON response contract without changing route-specific payloads or status codes. */
final class ApiResponse
{
    public static function json(
        ResponseInterface $response,
        int $status,
        array $body,
        int $flags = 0
    ): ResponseInterface {
        $response->getBody()->write(json_encode($body, $flags | JSON_THROW_ON_ERROR));
        return $response
            ->withStatus($status)
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('Cache-Control', 'no-store');
    }

    public static function error(ResponseInterface $response, int $status, string $message): ResponseInterface
    {
        return self::json($response, $status, ['error' => $message]);
    }

    public static function failure(ResponseInterface $response, int $status, Throwable $error): ResponseInterface
    {
        return self::error($response, $status, SafeError::message($error));
    }
}
