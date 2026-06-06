# PortfolioHub

A modern web application for managing your stock portfolio. Track buy/sell transactions, calculate profits/losses, and monitor your investments in real-time.

## Features

- **Dashboard**: View portfolio summary with KPIs (total investment, market value, profit/loss)
- **Portfolio Tracking**: Real-time portfolio calculations with weighted average cost basis
- **Buy Transactions**: Record stock purchases with date, quantity, and price
- **Sell Transactions**: Record stock sales and track realized profits/losses
- **Transaction Ledgers**: View complete history of all buy and sell transactions
- **Automatic Calculations**: Portfolio metrics are automatically recalculated on each transaction

## Technology Stack

- **Backend**: PHP 7.1.9+
- **Database**: MySQL 5.7+
- **Frontend**: HTML5, CSS3, Vanilla JavaScript (ES6+)
- **Architecture**: RESTful API

## Installation

### Prerequisites

- PHP 7.1.9 or higher with PDO MySQL extension
- MySQL 5.7 or higher
- Web server (Apache, Nginx, or PHP built-in server)

### Setup Instructions

1. **Create the database**:
   ```bash
   mysql -u root -p < portfolio_schema_fixed.sql
   ```

2. **Configure database connection** (if needed):
   Edit `includes/db.php` and update connection parameters.

3. **Run the application**:
   ```bash
   cd /path/to/portfoliohub
   php -S localhost:8000
   ```

4. **Access the application**:
   Open your browser and navigate to `http://localhost:8000`

## Project Structure

```
portfoliohub/
├── index.html              # Main HTML file
├── api/
│   ├── dashboard.php       # Dashboard data endpoint
│   ├── codes.php           # Stock codes endpoint
│   └── transactions.php    # Buy/Sell transaction endpoints
├── includes/
│   ├── db.php              # Database connection
│   └── PortfolioCalculator.php  # Portfolio calculation logic
├── css/
│   └── style.css           # Application styles
├── js/
│   └── app.js              # Frontend logic
└── README.md               # This file
```

## API Endpoints

### Dashboard
- **GET** `/api/dashboard.php` - Get KPIs and portfolio summary

### Stock Codes
- **GET** `/api/codes.php` - Get list of available stock codes

### Transactions
- **GET** `/api/transactions.php?action=buys` - Get buy transaction ledger
- **GET** `/api/transactions.php?action=sells` - Get sell transaction ledger
- **POST** `/api/transactions.php?action=buy` - Record a buy transaction
- **POST** `/api/transactions.php?action=sell` - Record a sell transaction

## Database Schema

### Tables

- **code**: Master list of stock codes (AAPL, TSLA, etc.)
- **portfolio**: Current holding state for each stock
- **asset_buy**: Immutable ledger of buy transactions
- **asset_sell**: Immutable ledger of sell transactions

### Views

- **v_portfolio_summary**: Current portfolio with all metrics
- **v_buy_ledger**: Buy transaction history
- **v_sell_ledger**: Sell transaction history with realized profits
- **v_dashboard_kpis**: Dashboard key performance indicators

## Usage

1. **Dashboard**: View your current portfolio at a glance
2. **Buy Asset**: Click "Buy Asset" to record a new purchase
3. **Sell Asset**: Click "Sell Asset" to record a sale
4. **Ledgers**: View complete transaction history

## Features in Detail

### Portfolio Calculations

- **Weighted Average Cost**: Calculated from all buy transactions
- **Market Value**: Current quantity × market price
- **Profit/Loss**: Market value − total invested cost
- **Gain %**: (Profit/Loss ÷ Total Investment) × 100

### Realized Profit Calculation

When you sell shares, the realized profit is calculated as:
- Realized Profit = (Sell Price − Average Cost) × Quantity Sold

## Sample Data

The application comes with sample data for 5 stocks:
- AAPL (Apple Inc.)
- TSLA (Tesla Inc.)
- GOOGL (Alphabet Inc.)
- MSFT (Microsoft Corporation)
- AMZN (Amazon.com Inc.)

## Notes

- All transactions are immutable (append-only ledger)
- Portfolio metrics are automatically recalculated on each transaction
- Prices support up to 4 decimal places
- Quantities support up to 4 decimal places

## License

This project is provided as-is for educational and personal use.
