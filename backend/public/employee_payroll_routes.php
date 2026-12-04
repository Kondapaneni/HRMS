<?php

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use App\Middleware\AuthMiddleware;
use App\Config\Database;

// Get Employee Payroll
/** @var \Slim\App $app */
$app->get('/api/employee/payroll', function (Request $request, Response $response, $args) {
    $decodedToken = $request->getAttribute('user');
    $db = new Database();
    $conn = $db->getConnection();

    try {
        $stmt = $conn->prepare((
            'SELECT id, "employeeId", year, month, "netSalary", "detailsJson", "earningsJson", '
            . '"deductionsJson", status FROM payslips WHERE "employeeId" = ? ORDER BY year DESC, month '
            . 'DESC'
        ));
        $stmt->execute([$decodedToken->id]);
        $payslips = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Decode JSON fields for easier consumption by frontend
        foreach ($payslips as &$ps) {
            $ps['details'] = json_decode($ps['detailsJson'], true) ?: [];
            $ps['earnings'] = json_decode($ps['earningsJson'], true) ?: [];
            $ps['deductions'] = json_decode($ps['deductionsJson'], true) ?: [];
            unset($ps['detailsJson'], $ps['earningsJson'], $ps['deductionsJson']);
        }

        return \App\Utils\ApiResponse::json($response, 200, ['payslips' => $payslips]);
    } catch (Exception $e) {
        return \App\Utils\ApiResponse::json($response, 400, ['error' => \App\Utils\SafeError::message($e)]);
    }
})->add(new AuthMiddleware(['employee']));
