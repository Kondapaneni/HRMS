<?php

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use App\Middleware\AuthMiddleware;
use App\Config\Database;

function streamCsvOutput(Response $response, $filename, $stmt)
{
    $response = $response
        ->withHeader('Content-Type', 'text/csv; charset=utf-8')
        ->withHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
        ->withHeader('Cache-Control', 'no-store')->withHeader('Pragma', 'no-cache')
        ->withHeader('Expires', '0');

    $stream = fopen('php://temp', 'r+');

    // Fetch first row to get column headers
    $firstRow = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($firstRow) {
        // Write headers
        fputcsv($stream, array_keys($firstRow));
        // Write first row data
        fputcsv($stream, array_values($firstRow));

        // Write remaining rows
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            fputcsv($stream, array_values($row));
        }
    } else {
        fputcsv($stream, ['No data found']);
    }

    rewind($stream);
    $response->getBody()->write(stream_get_contents($stream));
    fclose($stream);

    return $response->withStatus(200);
}
