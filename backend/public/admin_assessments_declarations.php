<?php

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use App\Middleware\AuthMiddleware;
use App\Config\Database;
use App\Utils\AssessmentConstants;

function queueAssessmentAssignedEmail($conn, $assessmentId, $employeeIds)
{
    if (empty($employeeIds) || !is_array($employeeIds)) {
        return;
    }

    try {
        $stmtA = $conn->prepare((
            'SELECT title, duration_minutes, passing_percentage, questions_count, max_attempts FROM '
            . 'assessments WHERE id = ?'
        ));
        $stmtA->execute([$assessmentId]);
        $assessment = $stmtA->fetch(PDO::FETCH_ASSOC);
        if (!$assessment) {
            return;
        }

        $templatePath = __DIR__ . '/../src/Templates/assessment_assigned_email.html';
        if (!file_exists($templatePath)) {
            return;
        }
        $rawTemplate = file_get_contents($templatePath);

        $frontendUrl = rtrim($_ENV['FRONTEND_URL'] ?? '', '/');
        $assessmentLink = !empty($frontendUrl) ? ($frontendUrl . '/employee/assessments') : '/employee/assessments';

        $placeholders = implode(',', array_fill(0, count($employeeIds), '?'));
        $stmtUsers = $conn->prepare(
            "SELECT id, \"firstName\", \"lastName\", email FROM users WHERE id IN ($placeholders) AND email IS "
                . "NOT NULL AND email != ''"
        );
        $stmtUsers->execute(array_values($employeeIds));
        $users = $stmtUsers->fetchAll(PDO::FETCH_ASSOC);

        $stmtQueue = $conn->prepare('INSERT INTO email_queue (to_email, subject, body) VALUES (?, ?, ?)');

        foreach ($users as $u) {
            $employeeName = trim(($u['firstName'] ?? '') . ' ' . ($u['lastName'] ?? ''));
            if (empty($employeeName)) {
                $employeeName = 'Employee';
            }

            $body = $rawTemplate;
            $body = str_replace('{{employeeName}}', htmlspecialchars($employeeName), $body);
            $body = str_replace('{{assessmentTitle}}', htmlspecialchars($assessment['title'] ?? 'Assessment'), $body);
            $body = str_replace('{{durationMinutes}}', htmlspecialchars((string)($assessment['duration_minutes']
                ?? 30)), $body);
            $body = str_replace('{{passingScore}}', htmlspecialchars((string)($assessment['passing_percentage']
                ?? 70)), $body);
            $body = str_replace('{{totalQuestions}}', htmlspecialchars((string)($assessment['questions_count']
                ?? 0)), $body);
            $body = str_replace('{{maxAttempts}}', htmlspecialchars((string)($assessment['max_attempts'] ?? 1)), $body);
            $body = str_replace('{{assessmentLink}}', htmlspecialchars($assessmentLink), $body);
            $body = str_replace('{{currentYear}}', date('Y'), $body);

            $subject = "New Assessment Assigned: " . ($assessment['title'] ?? 'Assessment');
            $stmtQueue->execute([$u['email'], $subject, $body]);
        }
    } catch (\Exception $e) {
        error_log('Request failed: ' . get_class($e));
    }
}
