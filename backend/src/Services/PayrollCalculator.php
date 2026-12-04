<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final class PayrollCalculator
{
    private const CONFIG = [
        'basic_percentage' => 40.0,
        'hra_percentage' => 20.0,
        'conveyance_allowance' => 1600.00,
        'pf_percentage' => 0.12,
        'employee_esi_percentage' => 0.0075,
        'employer_esi_percentage' => 0.0325,
        'esi_threshold' => 20000.00,
    ];

    public static function validPeriod(int $year, int $month): bool
    {
        return $year >= 1000 && $year <= 9999 && $month >= 1 && $month <= 12;
    }

    /** Date-only payroll period, independent of the server's local timezone. */
    public static function month(int $year, int $month): array
    {
        if (!self::validPeriod($year, $month)) {
            throw new InvalidArgumentException('Invalid payroll period');
        }

        $start = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month), new DateTimeZone('UTC'));
        return [$start->format('Y-m-d'), $start->format('Y-m-t'), (int) $start->format('t')];
    }

    /** Return null for a person who joined after the selected month. */
    public static function employmentPeriod(string $monthStart, string $monthEnd, ?string $joinDate): ?array
    {
        if ($joinDate && $joinDate > $monthEnd) {
            return null;
        }
        $start = $joinDate && $joinDate > $monthStart ? $joinDate : $monthStart;
        $zone = new DateTimeZone('UTC');
        $days = (new DateTimeImmutable($start, $zone))->diff(new DateTimeImmutable($monthEnd, $zone))->days;
        return [$start, (int) $days + 1];
    }

    /** Preserve the existing payroll formula; tax and contribution policy is unchanged. */
    public static function calculate(
        array $employee,
        int $actualPayableDays,
        int $totalWorkingDays,
        int $unpaidLeaveDays,
        int $missingDays
    ): array {
        $salary = (float) ($employee['salary'] ?? 0);
        $config = self::CONFIG;
        $lossOfPayDays = min($unpaidLeaveDays + $missingDays, $totalWorkingDays);
        $payableDays = max(0, $totalWorkingDays - $lossOfPayDays);

        $adjustedSalary = 0.0;
        $conveyance = 0.0;

        if ($actualPayableDays > 0) {
            $adjustedSalary = round($salary * ($payableDays / $actualPayableDays), 2);
            $conveyance = round($config['conveyance_allowance'] * ($payableDays / $actualPayableDays), 2);
        }

        $basicSalary = floor($adjustedSalary * ($config['basic_percentage'] / 100) * 100) / 100;
        $hra = round($adjustedSalary * ($config['hra_percentage'] / 100), 2);
        $medical = round($adjustedSalary - ($basicSalary + $hra + $conveyance), 2);

        $pfAmount = (int) round($basicSalary * $config['pf_percentage']);
        $professionalTax = ($salary <= 20000.0) ? 150 : 200;

        $employeeEsi = ($salary <= $config['esi_threshold'])
            ? (int) round($adjustedSalary * $config['employee_esi_percentage']) : 0;
        $employerEsi = ($salary <= $config['esi_threshold'])
            ? (int) ceil($adjustedSalary * $config['employer_esi_percentage']) : 0;
        $totalEsi = $employeeEsi + $employerEsi;

        $totalDeductions = $pfAmount + $totalEsi + $professionalTax;
        $netSalary = (int) floor(max(0, $adjustedSalary - $totalDeductions));

        $earnings = [
            ['label' => 'Basic Salary', 'value' => $basicSalary],
            ['label' => 'HRA', 'value' => $hra],
            ['label' => 'Conveyance', 'value' => $conveyance],
            ['label' => 'Medical Allowance', 'value' => $medical]
        ];

        $deductions = [
            ['label' => 'Provident Fund', 'value' => $pfAmount],
            ['label' => 'Employee ESI', 'value' => $employeeEsi],
            ['label' => 'Employer ESI', 'value' => $employerEsi],
            ['label' => 'Professional Tax', 'value' => $professionalTax]
        ];

        $details = [
            'employeeNumber' => $employee['employeeId'],
            'dateJoined' => !empty($employee['joinDate']) ? date('d M Y', strtotime($employee['joinDate'])) : 'N/A',
            'designation' => $employee['position'] ?? '',
            'monthlySalary' => $salary,
            'actualPayableDays' => $actualPayableDays,
            'totalWorkingDays' => $totalWorkingDays,
            'lossOfPayDays' => $lossOfPayDays,
            'daysPayable' => $payableDays,
            'dateOfBirth' => !empty($employee['dateOfBirth'])
                ? date('d M Y', strtotime($employee['dateOfBirth'])) : 'N/A',
            'panNumber' => !empty($employee['panNumber']) ? $employee['panNumber'] : 'N/A',
            'location' => !empty($employee['branch_name']) ? $employee['branch_name'] : 'N/A',
            'paymentMode' => 'Bank Transfer'
        ];

        return [$earnings, $deductions, $details, $netSalary];
    }
}
