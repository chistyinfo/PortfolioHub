<?php
/**
 * transactions.php
 * ----------------
 * GET  /api/transactions.php?action=buys[&portfolio_id=X]
 * GET  /api/transactions.php?action=sells[&portfolio_id=X]
 * POST /api/transactions.php?action=buy
 * POST /api/transactions.php?action=sell
 *
 * POST buy body (JSON):
 * {
 *   "portfolio_id": 1,      ← required (e.g. portfolio CD420 has id=1)
 *   "code_id":      3,      ← required (stock from the code table)
 *   "quantity":     10,
 *   "price":        182.50,
 *   "date":         "2026-06-06",
 *   "remark":       "optional"
 * }
 *
 * POST sell body (JSON) — same shape, no portfolio_id validation needed
 * beyond holding the stock in that portfolio.
 */
require_once '../includes/db.php';
require_once '../includes/PortfolioCalculator.php';

header('Content-Type: application/json');

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

// ── GET: ledger queries ──────────────────────────────────────────────────────
if ($method === 'GET') {
    try {
        $portfolioId = isset($_GET['portfolio_id']) ? (int) $_GET['portfolio_id'] : null;

        if ($action === 'buys') {
            if ($portfolioId !== null) {
                $stmt = $pdo->prepare(
                    "SELECT * FROM v_buy_ledger
                     WHERE portfolio_id = (
                         SELECT portfolio_id FROM portfolio WHERE portfolio_id = ? LIMIT 1
                     )"
                );
                // Use portfolio_number join path via the view isn't available directly;
                // query asset_buy directly for a portfolio filter:
                $stmt = $pdo->prepare(
                    "SELECT b.buy_id, p.portfolio_number, p.portfolio_name,
                            c.code_number, c.company_name,
                            b.asset_quantity, b.asset_buy_price, b.total,
                            b.transaction_date, b.buy_remark, b.created_at
                     FROM asset_buy b
                     JOIN portfolio p ON p.portfolio_id = b.portfolio_id
                     JOIN code      c ON c.code_id      = b.code_id
                     WHERE b.portfolio_id = ?
                     ORDER BY b.transaction_date DESC, b.created_at DESC"
                );
                $stmt->execute([$portfolioId]);
            } else {
                $stmt = $pdo->query("SELECT * FROM v_buy_ledger");
            }
            echo json_encode(['success' => true, 'data' => $stmt->fetchAll()]);

        } elseif ($action === 'sells') {
            if ($portfolioId !== null) {
                $stmt = $pdo->prepare(
                    "SELECT s.sell_id, p.portfolio_number, p.portfolio_name,
                            c.code_number, c.company_name,
                            s.asset_quantity, s.asset_sell_price, s.total,
                            s.realized_profit, s.transaction_date, s.sell_remark, s.created_at
                     FROM asset_sell s
                     JOIN portfolio p ON p.portfolio_id = s.portfolio_id
                     JOIN code      c ON c.code_id      = s.code_id
                     WHERE s.portfolio_id = ?
                     ORDER BY s.transaction_date DESC, s.created_at DESC"
                );
                $stmt->execute([$portfolioId]);
            } else {
                $stmt = $pdo->query("SELECT * FROM v_sell_ledger");
            }
            echo json_encode(['success' => true, 'data' => $stmt->fetchAll()]);

        } else {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Invalid action. Use buys or sells.']);
        }
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// ── POST: buy / sell ─────────────────────────────────────────────────────────
if ($method === 'POST') {
    $input      = json_decode(file_get_contents('php://input'), true);
    $calculator = new PortfolioCalculator($pdo);

    try {
        // --- Validate required fields ---
        $portfolioId = isset($input['portfolio_id']) ? (int) $input['portfolio_id'] : 0;
        $codeId      = isset($input['code_id'])      ? (int) $input['code_id']      : 0;
        $qty         = isset($input['quantity'])      ? (float) $input['quantity']   : 0;
        $price       = isset($input['price'])         ? (float) $input['price']      : 0;
        $date        = trim($input['date']   ?? '');
        $remark      = trim($input['remark'] ?? '');

        if ($portfolioId <= 0) throw new InvalidArgumentException('portfolio_id is required.');
        if ($codeId      <= 0) throw new InvalidArgumentException('code_id is required.');
        if ($qty         <= 0) throw new InvalidArgumentException('quantity must be > 0.');
        if ($price       <= 0) throw new InvalidArgumentException('price must be > 0.');
        if ($date        === '') throw new InvalidArgumentException('date is required.');

        // Verify the portfolio exists and is active
        $stmt = $pdo->prepare("SELECT portfolio_id FROM portfolio WHERE portfolio_id = ? AND is_active = 1");
        $stmt->execute([$portfolioId]);
        if (!$stmt->fetch()) {
            throw new InvalidArgumentException("Portfolio ID {$portfolioId} not found or inactive.");
        }

        // Verify the code exists and is active
        $stmt = $pdo->prepare("SELECT code_id FROM code WHERE code_id = ? AND is_active = 1");
        $stmt->execute([$codeId]);
        if (!$stmt->fetch()) {
            throw new InvalidArgumentException("Code ID {$codeId} not found or inactive.");
        }

        $total = round($qty * $price, 2);

        $pdo->beginTransaction();

        // ── BUY ─────────────────────────────────────────────────────────
        if ($action === 'buy') {
            $stmt = $pdo->prepare(
                "INSERT INTO asset_buy
                    (portfolio_id, code_id, asset_quantity, asset_buy_price, total, transaction_date, buy_remark)
                 VALUES (?, ?, ?, ?, ?, ?, ?)"
            );
            $stmt->execute([$portfolioId, $codeId, $qty, $price, $total, $date, $remark]);

            // Recalculate holding for this (portfolio, stock)
            $calculator->recalculate($portfolioId, $codeId);

        // ── SELL ─────────────────────────────────────────────────────────
        } elseif ($action === 'sell') {
            // Check holding exists and has enough quantity
            $stmt = $pdo->prepare(
                "SELECT holding_id, asset_quantity
                 FROM holding
                 WHERE portfolio_id = ? AND code_id = ?"
            );
            $stmt->execute([$portfolioId, $codeId]);
            $holding = $stmt->fetch();

            if (!$holding || (float) $holding['asset_quantity'] < $qty) {
                $available = $holding ? (float) $holding['asset_quantity'] : 0;
                throw new RuntimeException(
                    "Insufficient quantity. Requested {$qty}, available {$available}."
                );
            }

            // Realized profit BEFORE inserting the sell (avg price is still current)
            $realizedProfit = $calculator->calculateRealizedProfit($portfolioId, $codeId, $qty, $price);

            $stmt = $pdo->prepare(
                "INSERT INTO asset_sell
                    (portfolio_id, code_id, asset_quantity, asset_sell_price, total,
                     realized_profit, transaction_date, sell_remark)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $stmt->execute([
                $portfolioId, $codeId, $qty, $price, $total,
                $realizedProfit, $date, $remark,
            ]);

            // Recalculate holding
            $calculator->recalculate($portfolioId, $codeId);

        } else {
            $pdo->rollBack();
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Invalid action. Use buy or sell.']);
            exit;
        }

        $pdo->commit();
        echo json_encode(['success' => true]);

    } catch (InvalidArgumentException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

http_response_code(405);
echo json_encode(['success' => false, 'error' => 'Method not allowed.']);
