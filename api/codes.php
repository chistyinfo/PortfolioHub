<?php
/**
 * GET /api/codes.php
 * Returns all active stock codes for dropdowns.
 */
require_once '../includes/db.php';

header('Content-Type: application/json');

try {
    $stmt = $pdo->query(
        "SELECT code_id, code_number, company_name, sector
         FROM code
         WHERE is_active = 1
         ORDER BY code_number ASC"
    );
    echo json_encode(['success' => true, 'codes' => $stmt->fetchAll()]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
