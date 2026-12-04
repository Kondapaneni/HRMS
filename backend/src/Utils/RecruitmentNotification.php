<?php

namespace App\Utils;

final class RecruitmentNotification
{
    public const STATUSES = ['Applied','Shortlisted','Rejected','1st Round Interview','2nd Round Interview',
        '3rd Round Interview','Final Round Interview','Interview','Selected','Hired','Converted to Employee'];
    public static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
    public static function render(string $status, string $name, string $title, string $notes, string $origin): array
    {
        if (!in_array($status, self::STATUSES, true)) {
            throw new \InvalidArgumentException('Invalid recruitment status.');
        }
        if (!BrowserSession::allowedOrigin($origin) || !str_starts_with($origin, 'https://')) {
            $origin = 'https://karyahr.onrender.com';
        }
        $subject = 'Update on your application for ' . str_replace(["\r","\n"], ' ', substr($title, 0, 180));
        $safeTitle = self::escape($title);
        $safeStatus = self::escape($status);
        $message = '<p>Your application for <strong>' . $safeTitle . '</strong> has been updated to <strong>'
            . $safeStatus . '</strong>.</p>';
        if ($status === 'Shortlisted') {
            $message = '<p>You have been shortlisted for <strong>' . $safeTitle . '</strong>.</p>';
        }
        if ($status === 'Rejected') {
            $message = '<p>Thank you for applying for <strong>' . $safeTitle
                . '</strong>. We are unable to progress your application at this time.</p>';
        }
        if (str_contains($status, 'Interview')) {
            $message = '<p>You have been invited to a <strong>' . $safeStatus . '</strong> for ' . $safeTitle . '.</p>';
        }
        if ($notes !== '') {
            $message .= '<p>' . nl2br(self::escape($notes), false) . '</p>';
        }
        $body = (
            '<div style="font-family:Arial,sans-serif;max-width:600px;margin:auto"><h2>Application '
            . 'update</h2><p>Hi '
        ) . self::escape($name ?: 'Candidate') . ',</p>' . $message . '<p><a href="' . self::escape($origin
            . '/candidate/applications') . '">View application</a></p><p>Best regards,<br>KaryaHR Team</p></div>';
        return [$subject,$body];
    }
}
