<?php
/**
 * portfolios.php
 * --------------
 * GET  /api/portfolios.php          → list all active portfolios
 * POST /api/portfolios.php          → create a new portfolio
 *
 * POST body (JSON):
 * {
 *   "portfolio_number": "CD423",
 *   "portfolio_name":   "My New Fund",
 *   "description":      "Optional description"
 * }
 */
require_once '../includes/db.php';

header('Content-Type: application/json');

$method = $_SERVER['REQUEST_METHOD'];

try {
    if ($method === 'GET') {
        // List all active portfolios
        $stmt = $pdo->query(
            "SELECT portfolio_id, portfolio_number, portfolio_name, description, created_at
             FROM portfolio
             WHERE is_active = 1
             ORDER BY portfolio_number ASC"
        );
        echo json_encode(['success' => true, 'portfolios' => $stmt->fetchAll()]);

    } elseif ($method === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true);

        $number      = trim($input['portfolio_number'] ?? '');
        $name        = trim($input['portfolio_name']   ?? '');
        $description = trim($input['description']      ?? '');

        if ($number === '') {
            throw new InvalidArgumentException('portfolio_number is required.');
        }
        if ($name === '') {
            throw new InvalidArgumentException('portfolio_name is required.');
        }

        $stmt = $pdo->prepare(
            "INSERT INTO portfolio (portfolio_number, portfolio_name, description)
             VALUES (?, ?, ?)"
        );
        $stmt->execute([$number, $name, $description]);

        echo json_encode([
            'success'      => true,
            'portfolio_id' => (int) $pdo->lastInsertId(),
        ]);

    } else {
        http_response_code(405);
        echo json_encode(['success' => false, 'error' => 'Method not allowed.']);
    }
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
