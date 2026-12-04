<?php

declare(strict_types=1);

namespace App\Utils;

/** Filter the scoped lightweight catalogue before fetching full page records. */
final class LoanApplicationPage
{
    public static function select(array $rows, array $params, bool $branch = false): array
    {
        [$limit,$offset] = Pagination::bounds($params, 10);
        $search = is_string($params['search'] ?? null) ? trim($params['search']) : '';
        $status = is_string($params['status'] ?? null) ? $params['status'] : 'All';
        $type = is_string($params['loan_type'] ?? null) ? $params['loan_type'] : 'All';
        $sort = is_string($params['sort'] ?? null) ? $params['sort'] : 'newest';
        $counts = ['All' => count($rows),'New' => 0,'Created' => 0,'Under Review' => 0,'Approved' => 0,
            'Rejected' => 0,'Draft' => 0];
        $matches = [];
        foreach ($rows as $row) {
            $state = (string)($row['status'] ?: ($branch ? 'Under Review' : 'Draft'));
            $canonical = match (strtolower($state)) {
                'created'=>'Created','under review','under_review'=>'Under Review','approved'=>'Approved',
                    'rejected'=>'Rejected','draft'=>'Draft',default=>null
            };
            if ($canonical !== null) {
                $counts[$canonical]++;
            }
            if ($branch && !empty($row['is_new'])) {
                $counts['New']++;
            }
            if (
                $status !== 'All' && ($status === 'New' ? (!$branch || empty($row['is_new']))
                : $canonical !== $status)
            ) {
                continue;
            }
            $loanType = (string)($row['loan_type'] ?: 'Personal Loan');
            if ($type !== 'All' && $loanType !== $type) {
                continue;
            }
            if ($search !== '') {
                $found = false;
                foreach (['applicant_name','phone_number','application_id','lead_id'] as $key) {
                    if (stripos((string)($row[$key] ?? ''), $search) !== false) {
                        $found = true;
                        break;
                    }
                }
                if (!$found && stripos($loanType, $search) === false) {
                    continue;
                }
            }
            $matches[] = $row;
        }
        usort($matches, static function ($a, $b) use ($sort, $status, $branch) {
            if ($branch && $status === 'New') {
                $order = (strtotime((string)($b['received_at'] ?? '')) ?: 0) <=> (strtotime((string)($a[
                    'received_at'] ?? '')) ?: 0);
            } elseif ($sort === 'name_asc' || $sort === 'name_desc') {
                $order = strcasecmp((string)($a['applicant_name'] ?? ''), (string)($b['applicant_name'] ?? ''));
                if ($sort === 'name_desc') {
                    $order = -$order;
                }
            } else {
                $order = (strtotime((string)($b['created_at'] ?? $b['updated_at'] ?? '')) ?: 0) <=> (strtotime(
                    (string)($a['created_at'] ?? $a['updated_at'] ?? '')
                ) ?: 0);
                if ($sort === 'oldest') {
                    $order = -$order;
                }
            }
            return $order ?: strcmp((string)$a['id'], (string)$b['id']);
        });
        return ['ids' => array_column(array_slice($matches, $offset, $limit), 'id'),'total' => count($matches),
            'counts' => $counts,
            'stats' => ['totalCount' => $counts['All'],'approvedCount' => $counts['Approved'],'inReviewCount' =>
                $counts['Under Review'] + $counts['Created'],'draftCount' => $counts['Draft']]];
    }
    public static function order(array $rows, array $ids): array
    {
        $rank = array_flip(array_map('strval', $ids));
        usort($rows, static fn($a, $b)=>($rank[(string)$a['id']] ?? PHP_INT_MAX) <=> ($rank[(string)$b['id']]
            ?? PHP_INT_MAX));
        return $rows;
    }
    public static function publicResult(array $page): array
    {
        unset($page['ids']);
        return $page;
    }
}
