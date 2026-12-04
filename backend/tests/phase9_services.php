<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\Services\BranchApplicationHistory;
use App\Services\LoanDocuments;
use App\Services\PayrollCalculator;
use App\Utils\ApiResponse;
use Slim\Psr7\Factory\ResponseFactory;

$checks = 0;
function verify(bool $condition, string $label): void
{
    global $checks;
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $label);
    }
    $checks++;
}

foreach (['UTC', 'Asia/Kolkata', 'America/Los_Angeles', 'Pacific/Auckland'] as $zone) {
    date_default_timezone_set($zone);
    verify(PayrollCalculator::month(2028, 2) === ['2028-02-01', '2028-02-29', 29], 'Leap month ' . $zone);
    verify(
        PayrollCalculator::employmentPeriod('2028-02-01', '2028-02-29', '2028-02-15') === ['2028-02-15', 15],
        'Joining-date proration ' . $zone
    );
}
verify(!PayrollCalculator::validPeriod(2026, 13), 'Invalid period');
verify(
    PayrollCalculator::employmentPeriod('2026-01-01', '2026-01-31', '2026-02-01') === null,
    'Pre-joining month rejected'
);
$employee = ['employeeId' => 'CI-only', 'salary' => 25000, 'joinDate' => '2026-01-01'];
[$earnings, $deductions, $details, $net] = PayrollCalculator::calculate($employee, 31, 31, 0, 0);
verify($net === 23600 && $details['daysPayable'] === 31, 'Preserve existing full-pay calculation');
verify(array_sum(array_column($earnings, 'value')) === 25000.0, 'Earnings reconcile to gross');
verify(array_sum(array_column($deductions, 'value')) === 1400, 'Deductions reconcile');
$employee['salary'] = 20000;
[$earnings, $deductions, $details, $net] = PayrollCalculator::calculate($employee, 31, 31, 0, 0);
verify($net === 18090, 'Preserve existing lower salary formula');
[, , $details, $net] = PayrollCalculator::calculate($employee, 31, 16, 20, 1);
verify($net === 0 && $details['daysPayable'] === 0 && $details['lossOfPayDays'] === 16, 'Cap loss of pay');
$id = '10000000-0000-4000-8000-000000000001';
$other = '10000000-0000-4000-8000-000000000002';
$old = str_repeat('a', 48);
$new = str_repeat('b', 48);
$docs = [
    $id => [
        ['slot_key' => 'applicant_photo', 'url' => "$id/$new.webp", 'created_at' => '2026-01-02T00:00:00Z'],
        ['slot_key' => 'applicant_photo', 'url' => "$id/$old.webp", 'created_at' => '2026-01-01T00:00:00Z'],
        ['slot_key' => 'co_applicant_photo', 'url' => "$other/$new.webp", 'created_at' => '2026-01-03T00:00:00Z'],
        ['slot_key' => 'unknown', 'url' => "$id/$new.webp", 'created_at' => '2026-01-03T00:00:00Z'],
    ],
];
$presented = LoanDocuments::resolve($docs, $id);
verify(count($presented) === 1, 'Wrong owner and invalid slot excluded');
verify(
    $presented['applicant_photo']['url'] === "/api/media/loan-applications/$id/documents/applicant_photo/$new",
    'Latest valid slot uses protected media endpoint'
);
verify(LoanDocuments::resolve($docs, $other) === [], 'No cross-application fallback');
$received = '2026-01-01T00:00:00.123456Z';
$timeline = [
    ['stage' => 'Branch Operations', 'timestamp' => '2025-12-31T00:00:00Z'],
    ['stage' => 'Branch Operations', 'timestamp' => $received],
    ['stage' => 'Approved', 'timestamp' => '2026-01-02T00:00:00Z'],
];
verify(
    BranchApplicationHistory::timestampKey(BranchApplicationHistory::transferTimestamp($timeline))
        === BranchApplicationHistory::timestampKey($received),
    'Last transfer event, not approval'
);
verify(!BranchApplicationHistory::isUnseen($received, '2026-01-01T05:30:00.123456+05:30'), 'Equivalent offset read');
verify(BranchApplicationHistory::isUnseen($received, '2026-01-01T00:00:00.123455Z'), 'Microsecond newer transfer');
verify(!BranchApplicationHistory::isUnseen('invalid', null), 'Invalid transfer does not mark unread');
$log = ['id' => 'a', 'changes' => '{"name":"updated"}', 'created_at' => $received];
$resolved = BranchApplicationHistory::resolveAuditLogs(['app:code' => [$log], "row:$id" => [$log]], 'code', $id);
verify(count($resolved) === 1 && $resolved[0]['changes']['name'] === 'updated', 'Audit log deduplication');
$response = ApiResponse::json((new ResponseFactory())->createResponse(), 201, ['message' => 'saved']);
verify($response->getStatusCode() === 201, 'Preserve status code');
verify($response->getHeaderLine('Content-Type') === 'application/json', 'JSON content type');
verify($response->getHeaderLine('Cache-Control') === 'no-store', 'No private response storage');
verify(json_decode((string) $response->getBody(), true) === ['message' => 'saved'], 'Preserve response shape');
$error = ApiResponse::failure((new ResponseFactory())->createResponse(), 400, new RuntimeException('SQLSTATE secret'));
verify(!str_contains((string) $error->getBody(), 'SQLSTATE'), 'Internal failure is sanitized');
echo json_encode(['phase09BackendServiceChecks' => $checks]) . PHP_EOL;
