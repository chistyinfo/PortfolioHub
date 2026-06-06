<?php
/**
 * GET /api/dashboard.php
 * GET /api/dashboard.php?portfolio_id=1   ← filter to one portfolio
 *
 * Returns KPI summary + holdings table for the dashboard.
 */
require_once '../includes/db.php';

header('Content-Type: application/json');

try {
    $portfolioId = isset($_GET['portfolio_id']) ? (int) $_GET['portfolio_id'] : null;

    if ($portfolioId !== null) {
        // ── Single-portfolio KPIs ──────────────────────────────────────
        $stmt = $pdo->prepare("SELECT * FROM v_dashboard_kpis WHERE portfolio_id = ?");
        $stmt->execute([$portfolioId]);
        $kpis = $stmt->fetch();

        // ── Holdings for this portfolio ───────────────────────────────
        $stmt = $pdo->prepare("SELECT * FROM v_portfolio_summary WHERE portfolio_number = (
            SELECT portfolio_number FROM portfolio WHERE portfolio_id = ? LIMIT 1
        )");
        $stmt->execute([$portfolioId]);
        $holdings = $stmt->fetchAll();

    } else {
        // ── All portfolios KPIs (one row per portfolio) ───────────────
        $stmt = $pdo->query("SELECT * FROM v_dashboard_kpis ORDER BY portfolio_number");
        $kpis = $stmt->fetchAll();

        // ── All holdings ──────────────────────────────────────────────
        $stmt = $pdo->query("SELECT * FROM v_portfolio_summary ORDER BY portfolio_number, code_number");
        $holdings = $stmt->fetchAll();
    }

    echo json_encode([
        'success'  => true,
        'kpis'     => $kpis,
        'holdings' => $holdings,
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
