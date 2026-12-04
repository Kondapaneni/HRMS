<?php

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use App\Middleware\AuthMiddleware;
use App\Config\Database;

function fallbackLocalRuleEngine(
    $message,
    $employee,
    $fullName,
    $paidRemaining,
    $paidTotal,
    $paidUsed,
    $unpaidUsed,
    $recentLeaves,
    $todayAtt,
    $monthPresent,
    $monthTotalHours,
    $monthLateCount,
    $latestPayslip,
    $assignedAssets,
    $upcomingHolidays,
    $managerName,
    $resolvedBranch = 'Corporate Office',
    array $bApps = []
) {
    $msg = strtolower(trim($message));

    $canLoan = !empty($bApps['canLoanOrigination']);
    $canSales = !empty($bApps['canSalesOrigination']);
    $canBranch = !empty($bApps['canBranchOperations']);
    $userLoans = $bApps['userLoans'] ?? [];
    $loansStats = $bApps['loansStats'] ?? ['total' => 0, 'by_status' => []];
    $userSales = $bApps['userSales'] ?? [];
    $salesStats = $bApps['salesStats'] ?? ['total' => 0, 'by_status' => []];
    $branchApps = $bApps['branchApps'] ?? [];
    $branchAppsStats = $bApps['branchAppsStats'] ?? ['total' => 0, 'by_status' => []];
    $userAssessments = $bApps['userAssessments'] ?? [];
    $userVideos = $bApps['userVideos'] ?? [];

    // 1. Strict Privacy Guard: Only allow information about THIS logged-in employee
    if (
        str_contains($msg, 'other employee') ||
        str_contains($msg, 'another employee') ||
        str_contains($msg, 'someone else') ||
        str_contains($msg, 'all employee') ||
        str_contains($msg, 'all staff') ||
        str_contains($msg, 'everyone') ||
        str_contains($msg, 'colleague') ||
        str_contains($msg, 'other user') ||
        str_contains($msg, 'other people') ||
        preg_match((
            '/\\b[a-z]+(\'s|’s)\\s+(salary|leaves?|attendance|details|records|info|profile|contact|ph'
            . 'one|email|data|name)\\b/i'
        ), $msg) ||
        (preg_match((
            '/\\b(salary|leaves?|attendance|details|records|info|profile|contact|phone|email|data)\\s+('
            . 'of|for)\\b/i'
        ), $msg) &&
         !preg_match('/\b(me|my|myself|mine)\b/i', $msg)) ||
        (preg_match('/\bwho is\b/i', $msg) && !preg_match('/\b(my|i|me|myself|manager|boss|supervisor)\b/i', $msg))
    ) {
        return "Privacy Notice: For data security and confidentiality, I can only provide information directly "
            . "concerning your own employee records ({$fullName} - {$employee['employeeId']}). I cannot "
            . "display or disclose records of other staff members.";
    }

    // 2. Greetings
    if (preg_match('/\b(hi|hello|hey|good morning|good afternoon|good evening|greetings)\b/i', $msg)) {
        return "Hello **{$employee['firstName']}**.\n\nI am your Acme HRMS Assistant. You can ask me any "
            . "question about your records (e.g. **what is my name**, **my employee ID**, **leave balances**, "
            . "**today\'s attendance**, **salary**, **shift schedule**, **reporting manager**, **assigned "
            . "branch**, or **business apps**).\n\nHow can I help you today?";
    }

    // 3. Name / Identity / Who am I
    if (
        preg_match((
            '/\\b(what is my name|what\'s my name|my name|tell me my name|what name|who am i|who i '
            . 'am|my full name)\\b/i'
        ), $msg) ||
        (str_contains($msg, 'name') && (str_contains($msg, 'my') || str_contains($msg, 'what is') || str_contains(
            $msg,
            'tell me'
        )))
    ) {
        $res = "### Your Identity & Name\n";
        $res .= "* **Full Name**: **{$fullName}**\n";
        $res .= "* **Employee Code / ID**: **{$employee['employeeId']}**\n";
        $res .= "* **Designation**: **{$employee['position']}**\n";
        $res .= "* **Department**: {$employee['department']}\n";
        $res .= "* **Assigned Branch**: {$resolvedBranch}\n";
        return $res;
    }

    // 4. Employee Code / ID
    if (
        preg_match('/\b(employee id|emp id|employee code|emp code|my id|my code|what is my id)\b/i', $msg) ||
        (str_contains($msg, 'id') && (str_contains($msg, 'my') || str_contains($msg, 'employee') || str_contains(
            $msg,
            'code'
        )))
    ) {
        $res = "### Your Employee ID\n";
        $res .= "* **Employee Code / ID**: **{$employee['employeeId']}**\n";
        $res .= "* **Name**: {$fullName}\n";
        $res .= "* **Department**: {$employee['department']}\n";
        return $res;
    }

    // 5. Contact / Email / Phone / Mobile
    if (
        str_contains($msg, 'phone') || str_contains($msg, 'mobile') || str_contains($msg, 'contact') ||
        str_contains($msg, 'email') || str_contains($msg, 'mail')
    ) {
        $res = "### Your Contact Details\n";
        $res .= "* **Name**: {$fullName}\n";
        $res .= "* **Primary / Login Email**: {$employee['email']}\n";
        if (!empty($employee['workEmail'])) {
            $res .= "* **Work Email**: {$employee['workEmail']}\n";
        }
        $res .= "* **Phone / Mobile**: " . ($employee['phone'] ?: 'Not recorded in profile') . "\n";
        if (!empty($employee['emergencyContact'])) {
            $res .= "* **Emergency Contact**: {$employee['emergencyContact']}" . (!empty($employee[
                'emergencyPhone']) ? " ({$employee['emergencyPhone']})" : '') . "\n";
        }
        return $res;
    }

    // 6. Designation / Role / Position / Department
    if (
        str_contains($msg, 'designation') || str_contains($msg, 'position') || str_contains($msg, 'role') ||
        str_contains($msg, 'job title') || str_contains($msg, 'department') || str_contains($msg, 'what do i do') ||
        str_contains($msg, 'my job')
    ) {
        $res = "### Your Role & Department\n";
        $res .= "* **Designation**: **{$employee['position']}**\n";
        $res .= "* **Department**: **{$employee['department']}**\n";
        $res .= "* **Employment Type**: " . ($employee['employmentType'] ?: 'Full-Time') . "\n";
        $res .= "* **Assigned Branch**: {$resolvedBranch}\n";
        $res .= "* **Reporting Manager**: {$managerName}\n";
        return $res;
    }

    // 7. Reporting Manager / Supervisor / Boss
    if (
        str_contains($msg, 'manager') || str_contains($msg, 'boss') || str_contains($msg, 'supervisor') ||
        str_contains($msg, 'report to') || str_contains($msg, 'reporting')
    ) {
        $res = "### Your Reporting Manager\n";
        $res .= "* **Reporting Manager**: **{$managerName}**" . (!empty($employee['managerEmail'])
            ? " ({$employee['managerEmail']})" : '') . "\n";
        $res .= "* **Department**: {$employee['department']}\n";
        $res .= "* **Branch**: {$resolvedBranch}\n";
        return $res;
    }

    // 8. Branch / Location / Workplace
    if (
        str_contains($msg, 'branch') || str_contains($msg, 'barach') || str_contains($msg, 'location') ||
        str_contains($msg, 'office') || str_contains($msg, 'where do i work') || str_contains($msg, 'work place')
    ) {
        $res = "### Assigned Branch & Location\n";
        $res .= "* **Assigned Branch**: **{$resolvedBranch}**\n";
        $res .= "* **Department**: " . ($employee['department'] ?: 'N/A') . "\n";
        $res .= "* **Work Mode**: " . ($employee['workMode'] ?: 'On-site') . "\n";
        return $res;
    }

    // 9. Joining Date / Tenure
    if (
        str_contains($msg, 'join date') || str_contains($msg, 'joining date') || str_contains(
            $msg,
            'date of joining'
        ) ||
        str_contains($msg, 'when did i join') || str_contains($msg, 'anniversary') || str_contains($msg, 'tenure') ||
        str_contains($msg, 'joined')
    ) {
        $res = "### Your Joining Information\n";
        $res .= "* **Date of Joining**: **{$employee['joinDate']}**\n";
        $res .= "* **Employment Type**: " . ($employee['employmentType'] ?: 'Full-Time') . "\n";
        $res .= "* **Current Status**: " . ($employee['status'] ?: 'Active') . "\n";
        return $res;
    }

    // 10. Date of Birth / Birthday / Address / Personal Details
    if (
        str_contains($msg, 'birth') || str_contains($msg, 'dob') || str_contains($msg, 'address') ||
        str_contains($msg, 'blood group') || str_contains($msg, 'gender') || str_contains($msg, 'pan') ||
        str_contains($msg, 'marital status')
    ) {
        $res = "### Your Personal Details\n";
        $res .= "* **Name**: {$fullName}\n";
        if (!empty($employee['dateOfBirth'])) {
            $res .= "* **Date of Birth**: " . date('F j, Y', strtotime($employee['dateOfBirth'])) . "\n";
        }
        if (!empty($employee['bloodGroup'])) {
            $res .= "* **Blood Group**: {$employee['bloodGroup']}\n";
        }
        if (!empty($employee['gender'])) {
            $res .= "* **Gender**: {$employee['gender']}\n";
        }
        if (!empty($employee['maritalStatus'])) {
            $res .= "* **Marital Status**: {$employee['maritalStatus']}\n";
        }
        if (!empty($employee['address'])) {
            $res .= "* **Residential Address**: {$employee['address']}\n";
        }
        if (!empty($employee['panNumber'])) {
            $res .= "* **PAN Number**: {$employee['panNumber']}\n";
        }
        return $res;
    }

    // 11. Work Schedule / Shift / Week Off
    if (
        str_contains($msg, 'shift') || str_contains($msg, 'timing') || str_contains($msg, 'schedule') ||
        str_contains($msg, 'week off') || str_contains($msg, 'weekend') || str_contains($msg, 'work hour') ||
        str_contains($msg, 'working hour')
    ) {
        $res = "### Your Work Schedule\n";
        $res .= "* **Shift Timings**: **" . ($employee['shiftTime'] ?: '09:30 AM - 06:30 PM') . "**\n";
        $res .= "* **Designated Week Off**: **" . ($employee['weekOff'] ?: 'Sunday') . "**\n";
        $res .= "* **Work Mode**: " . ($employee['workMode'] ?: 'On-site') . "\n";
        $res .= "* **Assigned Branch**: **{$resolvedBranch}**\n";
        return $res;
    }

    // 12. Work Mode
    if (
        str_contains($msg, 'work mode') || str_contains($msg, 'remote') || str_contains($msg, 'wfh') ||
        str_contains($msg, 'work from home') || str_contains($msg, 'on-site') || str_contains($msg, 'hybrid')
    ) {
        $res = "### Your Work Mode\n";
        $res .= "* **Work Mode**: **" . ($employee['workMode'] ?: 'On-site') . "**\n";
        $res .= "* **Assigned Branch**: {$resolvedBranch}\n";
        $res .= "* **Shift Timings**: " . ($employee['shiftTime'] ?: '09:30 AM - 06:30 PM') . "\n";
        return $res;
    }

    // 13. Payroll & Salary
    if (
        str_contains($msg, 'salary') || str_contains($msg, 'payslip') || str_contains($msg, 'pay') ||
        str_contains($msg, 'compensation') || str_contains($msg, 'earnings') || str_contains(
            $msg,
            'how much do i earn'
        ) ||
        str_contains($msg, 'ctc') || str_contains($msg, 'take home') || str_contains($msg, 'net pay')
    ) {
        $res = "### Your Payroll & Salary Information\n";
        $res .= "* **Base Salary**: " . ($employee['salary'] ? "₹" . number_format(
            (float)$employee['salary'],
            2
        ) : "Configured by HR") . "\n";
        if ($latestPayslip) {
            $monthName = date('F', mktime(0, 0, 0, (int)$latestPayslip['month'], 10));
            $res .= "* **Latest Payslip ({$monthName} {$latestPayslip['year']})**: Net Pay **₹" . number_format(
                (float)$latestPayslip['netSalary'],
                2
            ) . "** (Status: {$latestPayslip['status']})\n";
            $res .= "\nYou can download the complete PDF breakdown under the **Payroll** tab.";
        } else {
            $res .= "* No published payslips are currently available for download.";
        }
        return $res;
    }

    // 14. Leaves & Balances
    if (
        str_contains($msg, 'leave') || str_contains($msg, 'vacation') || str_contains($msg, 'time off')
        || str_contains($msg, 'holiday balance')
    ) {
        $res = "### Your Leave Summary\n";
        $res .= "* **Remaining Paid Leaves**: **{$paidRemaining}** day(s)\n";
        $res .= "* **Total Annual Quota**: {$paidTotal} days\n";
        $res .= "* **Paid Leaves Used**: {$paidUsed} days\n";
        if ($unpaidUsed > 0) {
            $res .= "* **Unpaid Leaves Used**: {$unpaidUsed} days\n";
        }
        $res .= "\n";

        if (!empty($recentLeaves)) {
            $res .= "**Recent Applications:**\n";
            foreach ($recentLeaves as $l) {
                $res .= "- **{$l['leaveType']}** ({$l['startDate']} to {$l['endDate']}): *{$l['status']}*\n";
            }
        }
        $res .= "\nYou can apply for a new leave request under the **Leaves > Apply Leave** page.";
        return $res;
    }

    // 15. Attendance
    if (
        str_contains($msg, 'attendance') || str_contains($msg, 'punch') || str_contains($msg, 'check in') ||
        str_contains($msg, 'check out') || str_contains($msg, 'checkin') || str_contains($msg, 'checkout') ||
        str_contains($msg, 'hours') || str_contains($msg, 'working hours')
    ) {
        $res = "### Your Attendance Overview\n";
        if ($todayAtt) {
            $res .= "* **Today's Status**: **{$todayAtt['status']}**\n";
            $res .= "* **Punch In**: " . ($todayAtt['checkIn'] ?: 'None recorded') . "\n";
            $res .= "* **Punch Out**: " . ($todayAtt['checkOut'] ?: 'In progress') . "\n";
            $res .= "* **Logged Hours**: " . ($todayAtt['hours'] ? $todayAtt['hours'] . " hrs" : '0 hrs') . "\n\n";
        } else {
            $res .= "* **Today's Status**: You have not punched in yet today.\n\n";
        }

        $res .= "**This Month (" . date('F Y') . "):**\n";
        $res .= "* **Days Present**: {$monthPresent} days\n";
        $res .= "* **Total Hours Logged**: {$monthTotalHours} hours\n";
        if ($monthLateCount > 0) {
            $res .= "* **Late Arrivals**: {$monthLateCount}\n";
        }
        $res .= "\nYou can view your full calendar and punch records under the **Attendance** section.";
        return $res;
    }

    // 16. Complete Profile / Tell me about myself / My details
    if (
        str_contains($msg, 'profile') || str_contains($msg, 'details') || str_contains($msg, 'about me') ||
        str_contains($msg, 'who am i') || str_contains($msg, 'my info') || str_contains($msg, 'my data') ||
        str_contains($msg, 'all my') || str_contains($msg, 'myself') || str_contains($msg, 'my records')
    ) {
        $res = "### Your Complete Employment Profile\n";
        $res .= "* **Full Name**: **{$fullName}**\n";
        $res .= "* **Employee ID**: **{$employee['employeeId']}**\n";
        $res .= "* **Designation**: **{$employee['position']}**\n";
        $res .= "* **Department**: **{$employee['department']}**\n";
        $res .= "* **Email**: {$employee['email']}\n";
        if (!empty($employee['phone'])) {
            $res .= "* **Phone**: {$employee['phone']}\n";
        }
        $res .= "* **Assigned Branch**: **{$resolvedBranch}**\n";
        $res .= "* **Reporting Manager**: **{$managerName}**\n";
        $res .= "* **Joining Date**: {$employee['joinDate']}\n";
        $res .= "* **Employment Type**: " . ($employee['employmentType'] ?: 'Full-Time') . "\n";
        $res .= "* **Shift Timings**: " . ($employee['shiftTime'] ?: '09:30 AM - 06:30 PM') . "\n";
        $res .= "* **Weekly Off**: " . ($employee['weekOff'] ?: 'Sunday') . "\n";
        $res .= "* **Work Mode**: " . ($employee['workMode'] ?: 'On-site') . "\n";
        $res .= "* **Remaining Paid Leaves**: {$paidRemaining} day(s)\n";
        return $res;
    }

    // 17. Business Apps Overview
    if (
        preg_match(
            '/\b(business apps?|my apps?|what apps?|app access|feature access|my permissions?)\b/i',
            $msg
        ) && !str_contains($msg, 'application')
    ) {
        $res = "### Your Business Apps & Feature Access\n";
        $res .= "* **Loans Origination**: " . ($canLoan ? "**Active** ({$loansStats['total']} applications created)"
            : "*No Access*") . "\n";
        $res .= "* **Sales Origination**: " . ($canSales ? "**Active** ({$salesStats['total']} leads registered)"
            : "*No Access*") . "\n";
        $res .= "* **Branch Operations**: " . ($canBranch
            ? "**Active** at {$resolvedBranch} ({$branchAppsStats['total']} applications)" : "*No Access*") . "\n";
        $res .= "* **Assessments**: " . (!empty($userAssessments) ? "**" . count($userAssessments)
            . " Active Assessment(s)**" : "None currently scheduled") . "\n";
        $res .= "* **Training Videos**: " . (!empty($userVideos) ? "**" . count($userVideos) . " Video Module(s)**"
            : "None currently assigned") . "\n";
        $res .= "\nYou can access enabled apps directly from the **Business Apps** section on your sidebar.";
        return $res;
    }

    // 18. Loan Origination
    if (
        str_contains($msg, 'loan') || str_contains($msg, 'origination') || str_contains($msg, 'borrower')
        || str_contains($msg, 'applicant')
    ) {
        if (!$canLoan) {
            return (
                'Notice: You currently do not have access permissions for the **Loan Origination** '
                . 'business app in your employee profile. Please contact your manager or HR '
                . 'administrator to request access.'
            );
        }
        $res = "### Loan Origination Overview\n";
        $res .= "* **Total Applications Created**: **{$loansStats['total']}**\n";
        if (!empty($loansStats['by_status'])) {
            $res .= "* **Status Summary**:\n";
            foreach ($loansStats['by_status'] as $statusName => $count) {
                $res .= "  - {$statusName}: **{$count}**\n";
            }
        }
        if (!empty($userLoans)) {
            $res .= "\n**Recent Loan Applications:**\n";
            foreach (array_slice($userLoans, 0, 5) as $l) {
                $res .=
                    "* **{$l['application_id']}**: {$l['applicant_name']} ({$l['loan_type']}) — "
                        . "*{$l['status']}* ({$l['created_at']})\n";
            }
        }
        $res .= "\nYou can view and manage full loan files in **Business Apps > Loans Origination**.";
        return $res;
    }

    // 19. Sales Origination
    if (
        str_contains($msg, 'sale') || str_contains($msg, 'sales') || str_contains($msg, 'lead') || str_contains(
            $msg,
            'merchant'
        )
    ) {
        if (!$canSales) {
            return (
                'Notice: You currently do not have access permissions for the **Sales Origination** '
                . 'business app in your employee profile. Please contact your manager or HR '
                . 'administrator to request access.'
            );
        }
        $res = "### Sales Origination Pipeline\n";
        $res .= "* **Total Sales Leads**: **{$salesStats['total']}**\n";
        if (!empty($salesStats['by_status'])) {
            $res .= "* **Status Summary**:\n";
            foreach ($salesStats['by_status'] as $statusName => $count) {
                $res .= "  - {$statusName}: **{$count}**\n";
            }
        }
        if (!empty($userSales)) {
            $res .= "\n**Recent Leads:**\n";
            foreach (array_slice($userSales, 0, 5) as $s) {
                $res .= "* **{$s['name']}** ({$s['product_type']}) — *{$s['status']}* (Phone: {$s['phone']})\n";
            }
        }
        $res .= "\nYou can register new leads in **Business Apps > Sales Origination**.";
        return $res;
    }

    // 20. Branch Operations
    if (
        str_contains($msg, 'branch operation') || str_contains($msg, 'branch app') || str_contains(
            $msg,
            'branch review'
        ) || str_contains($msg, 'branch pipeline') || (str_contains($msg, 'branch') && (str_contains(
            $msg,
            'loan'
        ) || str_contains($msg, 'application') || str_contains($msg, 'queue')))
    ) {
        if (!$canBranch) {
            return (
                'Notice: You currently do not have access permissions for the **Branch Operations** '
                . 'business app in your employee profile. Please contact your manager or HR '
                . 'administrator to request access.'
            );
        }
        $res = "### Branch Operations Pipeline\n";
        $res .= "* **Assigned Branch**: **{$resolvedBranch}**\n";
        $res .= "* **Total Applications in Branch Queue**: **{$branchAppsStats['total']}**\n";
        if (!empty($branchApps)) {
            $res .= "\n**Recent Applications at Branch:**\n";
            foreach (array_slice($branchApps, 0, 5) as $ba) {
                $res .=
                    "* **{$ba['application_id']}**: {$ba['applicant_name']} ({$ba['loan_type']}) — *{$ba['status']}*\n";
            }
        }
        $res .= "\nYou can review applications in **Business Apps > Branch Operations**.";
        return $res;
    }

    // 21. Assessments
    if (
        str_contains($msg, 'assessment') || str_contains($msg, 'exam') || str_contains($msg, 'test')
        || str_contains($msg, 'quiz')
    ) {
        $res = "### Your Assessments\n";
        if (!empty($userAssessments)) {
            $res .= "You have **" . count($userAssessments) . "** active assessment(s) assigned:\n";
            foreach ($userAssessments as $a) {
                $res .= "* **{$a['title']}**: Date: " . ($a['assessment_date'] ?: 'Available now')
                    . " | {$a['duration_minutes']} mins | {$a['questions_count']} questions\n";
            }
            $res .= "\nYou can take your assessments under **Business Apps > Assessments**.";
        } else {
            $res .= "You have no active assessments scheduled at this time.";
        }
        return $res;
    }

    // 22. Training Videos
    if (
        str_contains($msg, 'training') || str_contains($msg, 'video') || str_contains($msg, 'course')
        || str_contains($msg, 'lms')
    ) {
        $res = "### Training & Learning Modules\n";
        if (!empty($userVideos)) {
            $completed = count(array_filter($userVideos, fn($v) => !empty($v['is_completed'])));
            $res .= "You have **" . count($userVideos)
                . "** training module(s) assigned (**{$completed}** completed):\n";
            foreach ($userVideos as $v) {
                $statusIcon = !empty($v['is_completed']) ? 'Completed' : 'Pending';
                $res .= "* **{$v['title']}** — [{$statusIcon}]\n";
            }
            $res .= "\nYou can watch training modules under **Business Apps > Training Videos**.";
        } else {
            $res .= "You currently have no training video modules assigned.";
        }
        return $res;
    }

    // 23. Assets / Hardware
    if (
        str_contains($msg, 'asset') || str_contains($msg, 'laptop') || str_contains($msg, 'device') || str_contains(
            $msg,
            'hardware'
        ) || str_contains($msg, 'equipment') || str_contains($msg, 'computer')
    ) {
        $res = "### Assigned Company Assets\n";
        if (!empty($assignedAssets)) {
            foreach ($assignedAssets as $ast) {
                $res .= "* **{$ast['name']}** ({$ast['category']}) - Serial No: `{$ast['serial_number']}`\n";
            }
        } else {
            $res .= "You currently have no physical company assets assigned in the system.\n";
        }
        return $res;
    }

    // 24. Company Holidays
    if (
        str_contains($msg, 'holiday') || str_contains($msg, 'festival') || str_contains($msg, 'calendar')
        || str_contains($msg, 'next holiday')
    ) {
        $res = "### Upcoming Company Holidays\n";
        if (!empty($upcomingHolidays)) {
            foreach ($upcomingHolidays as $h) {
                $formattedDate = date('D, M j, Y', strtotime($h['holidayDate']));
                $res .= "* **{$h['holidayName']}**: {$formattedDate}\n";
            }
        } else {
            $res .= "There are no further holidays scheduled for the current period.";
        }
        return $res;
    }

    // General fallback
    return (
        'I am your Acme HRMS Assistant. I can help you with details regarding your **name and '
        . 'identity**, **employee ID**, **leaves**, **attendance**, **latest payslips**, **business '
        . "apps**, **shift timings**, **assigned assets**, or **upcoming company holidays**.\n\nPlease "
        . 'ask a specific question about your employee records or select one of the suggested options '
        . 'below.'
    );
}
