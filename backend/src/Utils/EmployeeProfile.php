<?php

namespace App\Utils;

final class EmployeeProfile
{
    public const REQUIRED = ['firstName','lastName','email','phone','department','position','branch','joinDate',
        'salary','gender','maritalStatus','nationality','address','panNumber','dateOfBirth','bloodGroup',
        'workEmail','employmentType','noticePeriod','shiftTime','workMode','weekOff','emergencyContact',
        'emergencyPhone'];

    public static function validate(array $input): array
    {
        $profile = [];
        foreach (self::REQUIRED as $field) {
            $value = $input[$field] ?? null;
            if ($field === 'salary' || $field === 'noticePeriod') {
                if (
                    (!is_string($value) && !is_int($value) && !is_float($value)) || !is_numeric($value)
                    || !is_finite((float)$value) || (float)$value < 0
                ) {
                    throw new \InvalidArgumentException('A valid ' . $field . ' is required.');
                }
                $value = (string)$value;
                if ($field === 'noticePeriod' && (!ctype_digit($value) || strlen($value) > 9)) {
                    throw new \InvalidArgumentException('A valid notice period is required.');
                }
            }
            if (!is_string($value) || trim($value) === '') {
                throw new \InvalidArgumentException($field . ' is required.');
            }
            $value = trim($value);
            if (strlen($value) > ($field === 'address' ? 4000 : 500)) {
                throw new \InvalidArgumentException($field . ' is too long.');
            }
            $profile[$field] = $value;
        }
        foreach (['email','workEmail'] as $field) {
            if (!filter_var($profile[$field], FILTER_VALIDATE_EMAIL)) {
                throw new \InvalidArgumentException('Enter a valid ' . $field . '.');
            }
        }
        $profile['email'] = strtolower($profile['email']);
        foreach (['joinDate','dateOfBirth'] as $field) {
            $v = $profile[$field];
            if (
                !preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $v, $parts) || !checkdate(
                    (int)$parts[2],
                    (int)$parts[3],
                    (int)$parts[1]
                ) || ($field === 'dateOfBirth' && $v > date('Y-m-d'))
            ) {
                throw new \InvalidArgumentException('Invalid ' . $field . '.');
            }
        }
        $options = ['gender' => ['Male','Female','Other'],'maritalStatus' => ['Single','Married','Divorced',
            'Widowed'],'bloodGroup' => ['A+','A-','B+','B-','AB+','AB-','O+','O-'],'employmentType' => ['full-time',
            'part-time','freelancer'],'workMode' => ['office','remote','hybrid'],'weekOff' => ['Sunday','Monday',
            'Saturday']];
        foreach ($options as $field => $values) {
            $i = array_search(strtolower($profile[$field]), array_map('strtolower', $values), true);
            if ($i === false) {
                throw new \InvalidArgumentException('Invalid ' . $field . '.');
            }
            $profile[$field] = $values[$i];
        }
        $manager = $input['managerId'] ?? null;
        if ($manager !== null && !is_string($manager)) {
            throw new \InvalidArgumentException('Invalid reporting manager.');
        }
        $profile['managerId'] = is_string($manager) && trim($manager) !== '' ? trim($manager) : null;
        foreach (['branch','managerId'] as $field) {
            if (
                $profile[$field] !== null && !preg_match(
                    '/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/i',
                    $profile[$field]
                )
            ) {
                throw new \InvalidArgumentException('Invalid ' . $field . '.');
            }
        }
        return $profile;
    }

    public static function validateReferences(\PDO $conn, array $profile, ?string $employeeId = null): void
    {
        $stmt = $conn->prepare('SELECT id FROM branches WHERE id=?');
        $stmt->execute([$profile['branch']]);
        if (!$stmt->fetchColumn()) {
            throw new \InvalidArgumentException('The selected branch does not exist.');
        }
        $stmt = $conn->prepare('SELECT id FROM shift_times WHERE "shiftLabel"=?');
        $stmt->execute([$profile['shiftTime']]);
        if (!$stmt->fetchColumn()) {
            throw new \InvalidArgumentException('The selected shift does not exist.');
        }
        if ($profile['managerId'] !== null) {
            if ($employeeId !== null && strtolower($employeeId) === strtolower($profile['managerId'])) {
                throw new \InvalidArgumentException('An employee cannot report to themselves.');
            }
            $stmt = $conn->prepare('SELECT id FROM employee WHERE id=? AND status=\'active\'');
            $stmt->execute([$profile['managerId']]);
            if (!$stmt->fetchColumn()) {
                throw new \InvalidArgumentException('The selected reporting manager is unavailable.');
            }
        }
    }
}
