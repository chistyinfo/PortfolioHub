const App = {
    async init() {
        this.renderDashboard();
        this.setupEventListeners();
        this.loadCodes();
    },

    async fetchData(url) {
        const response = await fetch(url);
        return await response.json();
    },

    async postData(url, data) {
        const response = await fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(data)
        });
        return await response.json();
    },

    formatCurrency(value) {
        return new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' }).format(value);
    },

    formatPercent(value) {
        return new Intl.NumberFormat('en-US', { style: 'percent', minimumFractionDigits: 2 }).format(value / 100);
    },

    async renderDashboard() {
        const result = await this.fetchData('api/dashboard.php');
        if (!result.success) return;

        const kpis = result.kpis;
        document.getElementById('kpi-holdings').textContent = kpis.active_holdings || 0;
        document.getElementById('kpi-investment').textContent = this.formatCurrency(kpis.total_investment || 0);
        document.getElementById('kpi-value').textContent = this.formatCurrency(kpis.current_market_value || 0);
        
        const pl = document.getElementById('kpi-pl');
        pl.textContent = `${this.formatCurrency(kpis.total_profit_loss || 0)} (${this.formatPercent(kpis.overall_gain_pct || 0)})`;
        pl.className = `stat-value ${kpis.total_profit_loss >= 0 ? 'positive' : 'negative'}`;

        const tbody = document.getElementById('portfolio-body');
        tbody.innerHTML = result.portfolio.map(item => `
            <tr>
                <td><strong>${item.code_number}</strong><br><small>${item.company_name}</small></td>
                <td>${parseFloat(item.asset_quantity).toFixed(2)}</td>
                <td>${this.formatCurrency(item.asset_avg_price)}</td>
                <td>${this.formatCurrency(item.asset_market_price)}</td>
                <td>${this.formatCurrency(item.market_value)}</td>
                <td class="${item.profit_loss >= 0 ? 'positive' : 'negative'}">
                    ${this.formatCurrency(item.profit_loss)}<br>
                    <small>${this.formatPercent(item.gain_pct)}</small>
                </td>
            </tr>
        `).join('');
    },

    async loadCodes() {
        const result = await this.fetchData('api/codes.php');
        if (result.success) {
            const options = result.codes.map(c => `<option value="${c.code_id}">${c.code_number} - ${c.company_name}</option>`).join('');
            document.getElementById('buy-code').innerHTML = options;
            document.getElementById('sell-code').innerHTML = options;
        }
    },

    async renderLedgers() {
        const buys = await this.fetchData('api/transactions.php?action=buys');
        const sells = await this.fetchData('api/transactions.php?action=sells');

        if (buys.success) {
            document.getElementById('buy-ledger-body').innerHTML = buys.data.map(b => `
                <tr>
                    <td>${b.transaction_date}</td>
                    <td>${b.code_number}</td>
                    <td>${parseFloat(b.asset_quantity).toFixed(2)}</td>
                    <td>${this.formatCurrency(b.asset_buy_price)}</td>
                    <td>${this.formatCurrency(b.total)}</td>
                </tr>
            `).join('');
        }

        if (sells.success) {
            document.getElementById('sell-ledger-body').innerHTML = sells.data.map(s => `
                <tr>
                    <td>${s.transaction_date}</td>
                    <td>${s.code_number}</td>
                    <td>${parseFloat(s.asset_quantity).toFixed(2)}</td>
                    <td>${this.formatCurrency(s.asset_sell_price)}</td>
                    <td>${this.formatCurrency(s.total)}</td>
                    <td class="${s.realized_profit >= 0 ? 'positive' : 'negative'}">${this.formatCurrency(s.realized_profit)}</td>
                </tr>
            `).join('');
        }
    },

    setupEventListeners() {
        document.querySelectorAll('.nav-link').forEach(link => {
            link.addEventListener('click', (e) => {
                e.preventDefault();
                const view = e.target.getAttribute('data-view');
                this.switchView(view);
            });
        });

        document.getElementById('buy-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            const formData = new FormData(e.target);
            const data = Object.fromEntries(formData.entries());
            const res = await this.postData('api/transactions.php?action=buy', data);
            if (res.success) {
                e.target.reset();
                this.switchView('dashboard');
            } else {
                alert(res.error);
            }
        });

        document.getElementById('sell-form').addEventListener('submit', async (e) => {
            e.preventDefault();
            const formData = new FormData(e.target);
            const data = Object.fromEntries(formData.entries());
            const res = await this.postData('api/transactions.php?action=sell', data);
            if (res.success) {
                e.target.reset();
                this.switchView('dashboard');
            } else {
                alert(res.error);
            }
        });
    },

    switchView(view) {
        document.querySelectorAll('.view').forEach(v => v.style.display = 'none');
        const viewEl = document.getElementById(`${view}-view`);
        if (viewEl) viewEl.style.display = 'block';
        document.querySelectorAll('.nav-link').forEach(l => {
            if (l.getAttribute('data-view') === view) {
                l.classList.add('active');
            } else {
                l.classList.remove('active');
            }
        });

        if (view === 'dashboard') this.renderDashboard();
        if (view === 'ledger') this.renderLedgers();
    }
};

document.addEventListener('DOMContentLoaded', () => App.init());
