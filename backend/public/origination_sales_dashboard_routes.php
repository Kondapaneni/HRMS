<?php

use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\ResponseInterface as Response;
use App\Config\Database;

// Sales Origination Dashboard Route Group
$app->group('/api/sales', function (\Slim\Routing\RouteCollectorProxy $group) {

    // Get dashboard stats
    $group->get('/dashboard', function (Request $request, Response $response, $args) {
        $user = $request->getAttribute('user');
        try {
            $db = new Database();
            $conn = $db->getConnection();

            if (!$conn) {
                throw new Exception("Database connection failed");
            }

            // Single query with conditional aggregation for high performance
            $stmt = $conn->prepare("
                SELECT
                    COUNT(*) FILTER (WHERE date_trunc('month', created_at AT TIME ZONE 'Asia/Kolkata') = date_trunc('month', CURRENT_TIMESTAMP AT TIME ZONE 'Asia/Kolkata')) AS total_leads_month,
                    COUNT(*) FILTER (WHERE date_trunc('month', created_at AT TIME ZONE 'Asia/Kolkata') = (date_trunc('month', CURRENT_TIMESTAMP AT TIME ZONE 'Asia/Kolkata') - INTERVAL '1 month')) AS total_leads_last_month,
                    COUNT(*) FILTER (WHERE status IN ('New', 'Active', 'In Progress', 'Contacted', 'Proposal Sent', 'Negotiation')) AS active_opportunities,
                    COUNT(*) FILTER (WHERE status IN ('Converted', 'Won')) AS converted_leads,
                    COUNT(*) FILTER (WHERE date_trunc('month', created_at AT TIME ZONE 'Asia/Kolkata') = date_trunc('month', CURRENT_TIMESTAMP AT TIME ZONE 'Asia/Kolkata') AND (status IN ('New', 'Active', 'In Progress', 'Contacted', 'Proposal Sent', 'Negotiation'))) AS active_this_month,
                    COUNT(*) FILTER (WHERE date_trunc('month', created_at AT TIME ZONE 'Asia/Kolkata') = (date_trunc('month', CURRENT_TIMESTAMP AT TIME ZONE 'Asia/Kolkata') - INTERVAL '1 month') AND (status IN ('New', 'Active', 'In Progress', 'Contacted', 'Proposal Sent', 'Negotiation'))) AS active_last_month,
                    COUNT(*) FILTER (WHERE date_trunc('month', created_at AT TIME ZONE 'Asia/Kolkata') = date_trunc('month', CURRENT_TIMESTAMP AT TIME ZONE 'Asia/Kolkata') AND (status IN ('Converted', 'Won'))) AS converted_this_month,
                    COUNT(*) FILTER (WHERE date_trunc('month', created_at AT TIME ZONE 'Asia/Kolkata') = (date_trunc('month', CURRENT_TIMESTAMP AT TIME ZONE 'Asia/Kolkata') - INTERVAL '1 month') AND (status IN ('Converted', 'Won'))) AS converted_last_month
                FROM public.sale_leads
                WHERE created_by = :uid
            ");
            $stmt->execute([':uid' => $user->id]);
            $counts = $stmt->fetch(PDO::FETCH_ASSOC);

            $stats = \App\Utils\DashboardMetrics::fromCounts($counts ?: []);

            // Daily Trends (Last 7 Days)
            $stmt = $conn->prepare("
                WITH last_7_days AS (
                    SELECT generate_series((CURRENT_TIMESTAMP AT TIME ZONE 'Asia/Kolkata')::date - INTERVAL '6 days', (CURRENT_TIMESTAMP AT TIME ZONE 'Asia/Kolkata')::date, '1 day'::interval)::date AS d
                )
                SELECT
                    to_char(d, 'Dy') as name,
                    COALESCE(SUM(CASE WHEN status NOT IN ('Converted', 'Won') THEN 1 ELSE 0 END), 0) as leads,
                    COALESCE(SUM(CASE WHEN status IN ('Converted', 'Won') THEN 1 ELSE 0 END), 0) as converted
                FROM last_7_days
                LEFT JOIN public.sale_leads ON date(created_at AT TIME ZONE 'Asia/Kolkata') = d AND created_by = :uid
                GROUP BY d
                ORDER BY d ASC;
            ");
            $stmt->execute([':uid' => $user->id]);
            $dailyData = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Monthly Trends (Last 6 Months)
            $stmt = $conn->prepare("
                WITH last_6_months AS (
                    SELECT generate_series(date_trunc('month', (CURRENT_TIMESTAMP AT TIME ZONE 'Asia/Kolkata')::date) - INTERVAL '5 months', date_trunc('month', (CURRENT_TIMESTAMP AT TIME ZONE 'Asia/Kolkata')::date), '1 month'::interval)::date AS m
                )
                SELECT
                    to_char(m, 'Mon') as name,
                    COALESCE(SUM(CASE WHEN status NOT IN ('Converted', 'Won') THEN 1 ELSE 0 END), 0) as leads,
                    COALESCE(SUM(CASE WHEN status IN ('Converted', 'Won') THEN 1 ELSE 0 END), 0) as converted
                FROM last_6_months
                LEFT JOIN public.sale_leads ON date_trunc('month', created_at AT TIME ZONE 'Asia/Kolkata') = m AND created_by = :uid
                GROUP BY m
                ORDER BY m ASC;
            ");
            $stmt->execute([':uid' => $user->id]);
            $monthlyData = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // The two responsive views only render the five newest owner-scoped leads.
            $stmt = $conn->prepare("SELECT id, name, phone, address, status, product_type, created_at FROM public.sale_leads WHERE created_by = :uid ORDER BY created_at DESC, id DESC LIMIT 5");
            $stmt->execute([':uid' => $user->id]);
            $recentLeads = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $response->getBody()->write(json_encode([
                'recentLeads' => $recentLeads,
                'stats' => $stats,
                'dailyData' => array_map(function ($row) {
                    return [
                        'name' => $row['name'],
                        'leads' => (int)$row['leads'],
                        'converted' => (int)$row['converted']
                    ];
                }, $dailyData),
                'monthlyData' => array_map(function ($row) {
                    return [
                        'name' => $row['name'],
                        'leads' => (int)$row['leads'],
                        'converted' => (int)$row['converted']
                    ];
                }, $monthlyData)
            ]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
        } catch (\PDOException $e) {
            error_log('Request failed: ' . get_class($e));
            $response->getBody()->write(json_encode(['error' => 'Database error while fetching sales dashboard data']));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
        } catch (\Exception $e) {
            error_log('Request failed: ' . get_class($e));
            $response->getBody()->write(json_encode(['error' => 'An error occurred while fetching sales dashboard data']));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
        }
    });
})->add(new \App\Middleware\AuthMiddleware(['admin'], 'salesOrigination'));
