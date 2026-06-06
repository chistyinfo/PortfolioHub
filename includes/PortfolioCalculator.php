<?php
/**
 * PortfolioCalculator
 * -------------------
 * Recalculates the `holding` snapshot for one (portfolio, stock) pair
 * after every buy or sell transaction.
 *
 * Key design points
 * -----------------
 * • A "portfolio" (e.g. CD420) is the top-level account.
 * • A "holding" is one row per (portfolio_id × code_id) pair.
 * • Weighted Average Cost (WAC) is used for avg buy price.
 * • Realized profit = (sell_price − avg_cost_at_time_of_sale) × qty_sold.
 * • market_price on the holding row is set externally (price feed / manual).
 *   If it is 0 we still keep the cost-basis figures correct.
 *
 * Compatible with PHP 7.1+
 */
class PortfolioCalculator
{
    /** @var PDO */
    private $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    // ----------------------------------------------------------------
    // Public API
    // ----------------------------------------------------------------

    /**
     * Recalculate the holding snapshot for the given portfolio + stock.
     * Call this inside the same transaction as the buy/sell insert.
     *
     * @param int $portfolio_id
     * @param int $code_id
     */
    public function recalculate(int $portfolio_id, int $code_id): void
    {
        // --- 1. Sum all buys for this portfolio + stock -----------------
        $stmt = $this->pdo->prepare(
            "SELECT COALESCE(SUM(asset_quantity), 0)                AS total_buy_qty,
                    COALESCE(SUM(asset_quantity * asset_buy_price), 0) AS total_buy_cost
             FROM asset_buy
             WHERE portfolio_id = ? AND code_id = ?"
        );
        $stmt->execute([$portfolio_id, $code_id]);
        $buyTotals = $stmt->fetch();

        $totalBuyQty  = (float) $buyTotals['total_buy_qty'];
        $totalBuyCost = (float) $buyTotals['total_buy_cost'];

        // --- 2. Sum all sells for this portfolio + stock ----------------
        $stmt = $this->pdo->prepare(
            "SELECT COALESCE(SUM(asset_quantity), 0) AS total_sell_qty
             FROM asset_sell
             WHERE portfolio_id = ? AND code_id = ?"
        );
        $stmt->execute([$portfolio_id, $code_id]);
        $sellTotals = $stmt->fetch();

        $totalSellQty = (float) $sellTotals['total_sell_qty'];

        // --- 3. Derived figures ----------------------------------------
        $currentQty  = $totalBuyQty - $totalSellQty;
        $avgBuyPrice = $totalBuyQty > 0 ? ($totalBuyCost / $totalBuyQty) : 0.0;
        $totalInvested = $currentQty * $avgBuyPrice;   // cost basis of remaining shares

        // --- 4. Fetch current market price from the holding row (if any)
        $stmt = $this->pdo->prepare(
            "SELECT holding_id, asset_market_price
             FROM holding
             WHERE portfolio_id = ? AND code_id = ?"
        );
        $stmt->execute([$portfolio_id, $code_id]);
        $holding = $stmt->fetch();

        $marketPrice = $holding ? (float) $holding['asset_market_price'] : 0.0;
        $marketValue = $currentQty * $marketPrice;
        $profitLoss  = $marketValue - $totalInvested;
        $gainPct     = $totalInvested > 0 ? ($profitLoss / $totalInvested) * 100.0 : 0.0;

        // --- 5. Upsert the holding row ----------------------------------
        if ($holding) {
            $stmt = $this->pdo->prepare(
                "UPDATE holding
                 SET asset_quantity   = ?,
                     asset_avg_price  = ?,
                     total_invested   = ?,
                     market_value     = ?,
                     profit_loss      = ?,
                     gain_pct         = ?
                 WHERE holding_id = ?"
            );
            $stmt->execute([
                $currentQty,
                $avgBuyPrice,
                $totalInvested,
                $marketValue,
                $profitLoss,
                $gainPct,
                $holding['holding_id'],
            ]);
        } else {
            // First buy for this (portfolio, stock) — create the holding row
            $stmt = $this->pdo->prepare(
                "INSERT INTO holding
                    (portfolio_id, code_id, asset_quantity, asset_avg_price,
                     asset_market_price, total_invested, market_value, profit_loss, gain_pct)
                 VALUES (?, ?, ?, ?, 0, ?, 0, ?, ?)"
            );
            $stmt->execute([
                $portfolio_id,
                $code_id,
                $currentQty,
                $avgBuyPrice,
                $totalInvested,
                $profitLoss,
                $gainPct,
            ]);
        }
    }

    /**
     * Calculate realized profit for a sell before the sell row is inserted.
     * Uses the current weighted-average cost from the holding snapshot.
     *
     * @param int   $portfolio_id
     * @param int   $code_id
     * @param float $sellQty
     * @param float $sellPrice
     * @return float
     */
    public function calculateRealizedProfit(
        int $portfolio_id,
        int $code_id,
        float $sellQty,
        float $sellPrice
    ): float {
        $stmt = $this->pdo->prepare(
            "SELECT asset_avg_price FROM holding WHERE portfolio_id = ? AND code_id = ?"
        );
        $stmt->execute([$portfolio_id, $code_id]);
        $row = $stmt->fetch();

        $avgCost = $row ? (float) $row['asset_avg_price'] : 0.0;
        return ($sellPrice - $avgCost) * $sellQty;
    }

    /**
     * Update the market price for a holding and refresh market_value,
     * profit_loss, and gain_pct. Call this when a price feed updates.
     *
     * @param int   $portfolio_id
     * @param int   $code_id
     * @param float $marketPrice
     */
    public function updateMarketPrice(int $portfolio_id, int $code_id, float $marketPrice): void
    {
        $stmt = $this->pdo->prepare(
            "SELECT holding_id, asset_quantity, total_invested
             FROM holding WHERE portfolio_id = ? AND code_id = ?"
        );
        $stmt->execute([$portfolio_id, $code_id]);
        $holding = $stmt->fetch();

        if (!$holding) {
            return; // Nothing to update
        }

        $qty           = (float) $holding['asset_quantity'];
        $totalInvested = (float) $holding['total_invested'];
        $marketValue   = $qty * $marketPrice;
        $profitLoss    = $marketValue - $totalInvested;
        $gainPct       = $totalInvested > 0 ? ($profitLoss / $totalInvested) * 100.0 : 0.0;

        $stmt = $this->pdo->prepare(
            "UPDATE holding
             SET asset_market_price = ?,
                 market_value       = ?,
                 profit_loss        = ?,
                 gain_pct           = ?
             WHERE holding_id = ?"
        );
        $stmt->execute([
            $marketPrice,
            $marketValue,
            $profitLoss,
            $gainPct,
            $holding['holding_id'],
        ]);
    }
}
