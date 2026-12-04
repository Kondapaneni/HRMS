<?php

use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\ResponseInterface as Response;
use App\Middleware\AuthMiddleware;
use App\Config\Database;
use App\Utils\LoanFiles;
use App\Services\LoanDocuments;
use App\Services\BranchApplicationHistory;

if (!function_exists('getLoanFieldFriendlyLabel')) {
    function getLoanFieldFriendlyLabel($key)
    {
        $labels = [
            'applicant_name' => 'Applicant Name',
            'phone_number' => 'Phone Number',
            'age' => 'Age',
            'gender' => 'Gender',
            'marital_status' => 'Marital Status',
            'father_name' => 'Father Name',
            'mother_name' => 'Mother Name',
            'husband_name' => 'Husband Name',
            'aadhaar_number' => 'Aadhaar Number',
            'own_house' => 'Own House',
            'current_address' => 'Current Address',
            'current_street' => 'Current Street',
            'current_city' => 'Current City',
            'current_state' => 'Current State',
            'current_postal_code' => 'Current PIN Code',
            'permanent_address' => 'Permanent Address',
            'permanent_street' => 'Permanent Street',
            'permanent_city' => 'Permanent City',
            'permanent_state' => 'Permanent State',
            'permanent_postal_code' => 'Permanent PIN Code',
            'employment' => 'Employment Type',
            'job_name' => 'Company / Employer Name',
            'job_address' => 'Employer Address',
            'job_income_per_month' => 'Monthly Salary / Job Income',
            'business_name' => 'Business Name',
            'business_address' => 'Business Address',
            'business_income_per_month' => 'Monthly Business Income',
            'has_co_applicant' => 'Has Co-Applicant',
            'co_applicant_name' => 'Co-Applicant Name',
            'co_relation_with_applicant' => 'Co-Applicant Relation',
            'co_phone_number' => 'Co-Applicant Phone',
            'co_aadhaar_number' => 'Co-Applicant Aadhaar',
            'co_age' => 'Co-Applicant Age',
            'co_gender' => 'Co-Applicant Gender',
            'co_marital_status' => 'Co-Applicant Marital Status',
            'co_father_name' => 'Co-Applicant Father Name',
            'co_mother_name' => 'Co-Applicant Mother Name',
            'co_husband_name' => 'Co-Applicant Husband Name',
            'co_own_house' => 'Co-Applicant Own House',
            'co_current_address' => 'Co-Applicant Current Address',
            'co_current_street' => 'Co-Applicant Current Street',
            'co_current_city' => 'Co-Applicant Current City',
            'co_current_state' => 'Co-Applicant Current State',
            'co_current_postal_code' => 'Co-Applicant PIN Code',
            'co_permanent_address' => 'Co-Applicant Permanent Address',
            'co_permanent_street' => 'Co-Applicant Permanent Street',
            'co_permanent_city' => 'Co-Applicant Permanent City',
            'co_permanent_state' => 'Co-Applicant Permanent State',
            'co_permanent_postal_code' => 'Co-Applicant Permanent PIN Code',
            'co_employment' => 'Co-Applicant Employment',
            'co_job_name' => 'Co-Applicant Employer Name',
            'co_job_address' => 'Co-Applicant Employer Address',
            'co_job_income_per_month' => 'Co-Applicant Monthly Salary',
            'co_business_name' => 'Co-Applicant Business Name',
            'co_business_address' => 'Co-Applicant Business Address',
            'co_business_income_per_month' => 'Co-Applicant Monthly Business Income',
        ];

        foreach ([1, 2, 3] as $gIdx) {
            $pfx = "guarantor_{$gIdx}_";
            $labels[$pfx . 'name'] = "Guarantor {$gIdx} Name";
            $labels[$pfx . 'phone_number'] = "Guarantor {$gIdx} Phone";
            $labels[$pfx . 'aadhaar_number'] = "Guarantor {$gIdx} Aadhaar";
            $labels[$pfx . 'age'] = "Guarantor {$gIdx} Age";
            $labels[$pfx . 'gender'] = "Guarantor {$gIdx} Gender";
            $labels[$pfx . 'marital_status'] = "Guarantor {$gIdx} Marital Status";
            $labels[$pfx . 'father_name'] = "Guarantor {$gIdx} Father Name";
            $labels[$pfx . 'mother_name'] = "Guarantor {$gIdx} Mother Name";
            $labels[$pfx . 'husband_name'] = "Guarantor {$gIdx} Husband Name";
            $labels[$pfx . 'own_house'] = "Guarantor {$gIdx} Own House";
            $labels[$pfx . 'current_address'] = "Guarantor {$gIdx} Current Address";
            $labels[$pfx . 'current_street'] = "Guarantor {$gIdx} Current Street";
            $labels[$pfx . 'current_city'] = "Guarantor {$gIdx} Current City";
            $labels[$pfx . 'current_state'] = "Guarantor {$gIdx} Current State";
            $labels[$pfx . 'current_postal_code'] = "Guarantor {$gIdx} Current PIN Code";
            $labels[$pfx . 'permanent_address'] = "Guarantor {$gIdx} Permanent Address";
            $labels[$pfx . 'permanent_street'] = "Guarantor {$gIdx} Permanent Street";
            $labels[$pfx . 'permanent_city'] = "Guarantor {$gIdx} Permanent City";
            $labels[$pfx . 'permanent_state'] = "Guarantor {$gIdx} Permanent State";
            $labels[$pfx . 'permanent_postal_code'] = "Guarantor {$gIdx} Permanent PIN Code";
            $labels[$pfx . 'employment'] = "Guarantor {$gIdx} Employment";
            $labels[$pfx . 'job_name'] = "Guarantor {$gIdx} Employer Name";
            $labels[$pfx . 'job_address'] = "Guarantor {$gIdx} Employer Address";
            $labels[$pfx . 'job_income_per_month'] = "Guarantor {$gIdx} Monthly Salary";
            $labels[$pfx . 'business_name'] = "Guarantor {$gIdx} Business Name";
            $labels[$pfx . 'business_address'] = "Guarantor {$gIdx} Business Address";
            $labels[$pfx . 'business_income_per_month'] = "Guarantor {$gIdx} Monthly Business Income";
        }

        if (isset($labels[$key])) {
            return $labels[$key];
        }

        return ucwords(str_replace('_', ' ', $key));
    }
}

if (!function_exists('getLoanFieldPerson')) {
    function getLoanFieldPerson($key)
    {
        if (preg_match('/^guarantor_(\d+)_/', $key, $matches)) {
            return "Guarantor {$matches[1]}";
        }

        if (strpos($key, 'co_') === 0) {
            return 'Co-Applicant';
        }

        $applicantFields = [
            'applicant_name', 'phone_number', 'age', 'gender', 'marital_status',
            'father_name', 'mother_name', 'husband_name', 'aadhaar_number',
            'own_house', 'current_address', 'current_street', 'current_city',
            'current_state', 'current_postal_code', 'permanent_address',
            'permanent_street', 'permanent_city', 'permanent_state',
            'permanent_postal_code', 'employment', 'job_name', 'job_address',
            'job_income_per_month', 'business_name', 'business_address',
            'business_income_per_month'
        ];

        return in_array($key, $applicantFields, true) ? 'Applicant' : 'Application';
    }
}
