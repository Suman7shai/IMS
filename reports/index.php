<?php

session_start();
require $_SERVER['DOCUMENT_ROOT'] . '/Project_IMS/includes/db.php';

if (!isset($_SESSION['user_id'])) {
  header("Location: /Project_IMS/index.php");
  exit;
}

$type = $_GET['type'] ?? '';
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';
$product_id = $_GET['product_id'] ?? '';
$supplier_id = $_GET['supplier_id'] ?? '';

$query = "
    SELECT t.*, p.name AS product_name, p.cost_price, p.selling_price, u.full_name
    FROM txns t
    LEFT JOIN products p ON t.product_id = p.id
    LEFT JOIN users u ON t.user_id = u.id
    WHERE 1 = 1
";
$params = [];

if ($type !== '') {
    $query .= " AND t.type = ?";
    $params[] = strtolower($type);
}

if (!empty($date_from)) {
    $query .= " AND DATE(t.txn_date) >= ?";
    $params[] = $date_from;
}

if (!empty($date_to)) {
    $query .= " AND DATE(t.txn_date) <= ?";
    $params[] = $date_to;
}

if (!empty($product_id)) {
    $query .= " AND t.product_id = ?";
    $params[] = $product_id;
}

if (!empty($supplier_id)) {
    $query .= " AND p.supplier_id = ?";
    $params[] = $supplier_id;
}

$query .= " ORDER BY t.txn_date DESC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$transactions = $stmt->fetchAll();

$total_in = 0;
$total_out = 0;
$total_in_value = 0;
$total_out_value = 0;
$profit_detail_rows = [];

foreach ($transactions as $transaction) {
    $quantity = (int)($transaction['quantity'] ?? 0);
    $value = (float)($transaction['total_price'] ?? 0);

    if (strtolower((string)($transaction['type'] ?? '')) === 'in') {
        $total_in += $quantity;
        $total_in_value += $value;
    } elseif (strtolower((string)($transaction['type'] ?? '')) === 'out') {
        $total_out += $quantity;
        $total_out_value += $value;
        $buyPrice = (float)($transaction['cost_price'] ?? 0);
        $profit_detail_rows[] = [
            'date' => date('Y-m-d', strtotime($transaction['txn_date'])),
            'product_name' => $transaction['product_name'] ?? 'Unknown Product',
            'quantity' => $quantity,
            'buy_price' => $buyPrice,
            'sale_price' => (float)($transaction['unit_price'] ?? 0),
            'cost' => $quantity * $buyPrice,
            'revenue' => $value,
            'profit' => $value - ($quantity * $buyPrice)
        ];
    }
}

$profitDetailTotalCost = array_sum(array_column($profit_detail_rows, 'cost'));
$profitDetailTotalRevenue = array_sum(array_column($profit_detail_rows, 'revenue'));
$profitDetailTotal = array_sum(array_column($profit_detail_rows, 'profit'));

$profitLoss = $total_out_value - $total_in_value;
$profitLossLabel = $profitLoss > 0 ? 'Profit' : ($profitLoss < 0 ? 'Loss' : 'Break-even');
$profitLossClass = $profitLoss > 0 ? 'profit' : ($profitLoss < 0 ? 'loss' : 'break-even');

$products = $pdo->query("SELECT id, name FROM products ORDER BY name")->fetchAll();
$suppliers = $pdo->query("SELECT id, name FROM suppliers ORDER BY name")->fetchAll();

function formatCurrency($amount) {
    return 'NPR ' . number_format((float)$amount, 2);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports | IMS</title>
    <link rel="icon" type="image/png" href="/Project_IMS/assests/img/StockSync-transparent.png">
    <link rel="stylesheet" href="/Project_IMS/assests/css/dashboard.css">
    <link rel="stylesheet" href="/Project_IMS/assests/css/sidebar-submenu.css">
    <link rel="stylesheet" href="/Project_IMS/assests/css/reports.css">
</head>
<body>
    <div class="dashboard-layout">
        <aside class="sidebar">
            <div class="sidebar-brand">
                <p class="sidebar-kicker">IMS</p>
                <h2>Menu</h2>
                <p>Navigate the dashboard sections faster.</p>
            </div>

            <?php require $_SERVER['DOCUMENT_ROOT'] . '/Project_IMS/includes/sidebar_profile.php'; ?>
            <nav class="sidebar-nav" aria-label="Dashboard menu">
                <a href="/Project_IMS/dashboard.php">Dashboard</a>
                <div class="nav-item has-submenu">
                    <button type="button" class="nav-parent" aria-expanded="false">
                        <span>Products</span>
                        <svg class="chevron" width="14" height="14" viewBox="0 0 24 24" fill="none">
                            <path d="M6 9l6 6 6-6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </button>
                    <ul class="submenu">
                        <li><a href="/Project_IMS/products/add.php">Add Product</a></li>
                        <li><a href="/Project_IMS/products/list.php">List Products</a></li>
                    </ul>
                </div>
                <?php if ($_SESSION['role'] === 'admin'): ?>
                <div class="nav-item has-submenu">
                    <button type="button" class="nav-parent" aria-expanded="false">
                        <span>Categories</span>
                        <svg class="chevron" width="14" height="14" viewBox="0 0 24 24" fill="none">
                            <path d="M6 9l6 6 6-6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </button>
                    <ul class="submenu">
                        <li><a href="/Project_IMS/categories/add.php">Add Categories</a></li>
                        <li><a href="/Project_IMS/categories/list.php">List Categories</a></li>
                    </ul>
                </div>
                <div class="nav-item has-submenu">
                    <button type="button" class="nav-parent" aria-expanded="false">
                        <span>Suppliers</span>
                        <svg class="chevron" width="14" height="14" viewBox="0 0 24 24" fill="none">
                            <path d="M6 9l6 6 6-6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </button>
                    <ul class="submenu">
                        <li><a href="/Project_IMS/suppliers/add.php">Add Suppliers</a></li>
                        <li><a href="/Project_IMS/suppliers/list.php">List Suppliers</a></li>
                    </ul>
                </div>
                <?php endif; ?>
                <a href="/Project_IMS/transactions/stock_in.php">Return Product</a>
                <a href="/Project_IMS/transactions/stock_out.php">Sales</a>
                <a href="/Project_IMS/reports/index.php">Reports</a>
                <?php if ($_SESSION['role'] === 'admin'): ?><a href="/Project_IMS/users/list.php">Users</a><?php endif; ?>
            </nav>

            <div class="sidebar-footer">
                <span>Live Inventory</span>
                <strong>Reports generated from recent stock movements.</strong>
            </div>

            <a class="logout-btn" id="logoutBtn" href="/Project_IMS/auth/logout.php">Logout</a>
        </aside>

        <div class="dashboard-shell report-page-shell">
            <header class="dashboard-header">
                <div>
                    <p class="eyebrow">Reports</p>
                    <h1>Inventory Report</h1>
                    <p class="subtitle">Review stock movement, product activity, and transaction history across your inventory.</p>
                </div>
                <div class="header-metrics">
                    <div class="metric-card">
                        <span>Transactions</span>
                        <strong><?= count($transactions) ?></strong>
                    </div>
                    <div class="metric-card">
                        <span>Generated</span>
                        <strong><?= date('d M Y') ?></strong>
                    </div>
                </div>
            </header>

            <section class="report-summary">
                <article class="stat-card">
                    <span>Total Purchases</span>
                    <strong><?= $total_in ?></strong>
                </article>
                <article class="stat-card">
                    <span>Total Sales</span>
                    <strong><?= $total_out ?></strong>
                </article>
                <article class="stat-card">
                    <span>Net Movement</span>
                    <strong><?= $total_in - $total_out ?></strong>
                </article>
                <article class="stat-card">
                    <span>Report Value</span>
                    <strong><?= formatCurrency($total_in_value + $total_out_value) ?></strong>
                </article>
            </section>

            <?php if ($_SESSION['role'] === 'admin'): ?>
            <section class="profit-details" id="profitDetails">
                <div class="panel-head">
                    <div>
                        <p class="panel-tag">Financial Details</p>
                        <h2>Profit / Loss Breakdown</h2>
                    </div>
                </div>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr><th>Date</th><th>Product</th><th>Qty</th><th>Buy Price</th><th>Sale Price</th><th>Cost</th><th>Revenue</th><th>Profit / Loss</th></tr>
                        </thead>
                        <tbody>
                            <?php if (!$profit_detail_rows): ?>
                                <tr><td colspan="8">No sales transactions available for profit/loss.</td></tr>
                            <?php else: ?>
                                <?php foreach ($profit_detail_rows as $profitRow): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($profitRow['date']) ?></td>
                                        <td><?= htmlspecialchars($profitRow['product_name']) ?></td>
                                        <td><?= $profitRow['quantity'] ?></td>
                                        <td><?= formatCurrency($profitRow['buy_price']) ?></td>
                                        <td><?= formatCurrency($profitRow['sale_price']) ?></td>
                                        <td><?= formatCurrency($profitRow['cost']) ?></td>
                                        <td><?= formatCurrency($profitRow['revenue']) ?></td>
                                        <td class="<?= $profitRow['profit'] >= 0 ? 'profit-positive' : 'profit-negative' ?>"><?= formatCurrency($profitRow['profit']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                        <tfoot>
                            <tr><td colspan="5">Grand Total</td><td><?= formatCurrency($profitDetailTotalCost) ?></td><td><?= formatCurrency($profitDetailTotalRevenue) ?></td><td><?= formatCurrency($profitDetailTotal) ?></td></tr>
                        </tfoot>
                    </table>
                </div>
            </section>
            <?php endif; ?>

            <section class="filter-panel">
                <form method="GET" class="filter-form">
                    <label>
                        Type
                        <select name="type">
                            <option value="">All</option>
                            <option value="in" <?= $type === 'in' ? 'selected' : '' ?>>Return Product</option>
                            <option value="out" <?= $type === 'out' ? 'selected' : '' ?>>Sales</option>
                        </select>
                    </label>

                    <label>
                        Product
                        <select name="product_id">
                            <option value="">All Products</option>
                            <?php foreach ($products as $product): ?>
                                <option value="<?= (int)$product['id'] ?>" <?= $product_id == $product['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($product['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <label>
                        Supplier
                        <select name="supplier_id">
                            <option value="">All Suppliers</option>
                            <?php foreach ($suppliers as $supplier): ?>
                                <option value="<?= (int)$supplier['id'] ?>" <?= $supplier_id == $supplier['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($supplier['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <label>
                        From
                        <input type="date" name="date_from" value="<?= htmlspecialchars($date_from) ?>">
                    </label>

                    <label>
                        To
                        <input type="date" name="date_to" value="<?= htmlspecialchars($date_to) ?>">
                    </label>

                    <button type="submit" class="primary-btn">Generate Report</button>
                </form>
            </section>

            <section class="panel">
                <div class="print-report-header">
                    <div class="print-report-brand">
                        <span>IMS</span>
                        <strong>StockSync</strong>
                    </div>
                    <span class="print-report-title">Report</span>
                </div>
                <div class="panel-head">
                    <div>
                        <p class="panel-tag">Report</p>
                        <h2>Report</h2>
                    </div>
                    <div class="report-actions">
                        <?php if ($_SESSION['role'] === 'admin'): ?>
                            <button type="button" class="primary-btn profit-detail-btn" id="profitDetailBtn">Check Profit / Loss</button>
                        <?php endif; ?>
                        <button type="button" class="print-report-btn" id="printReportBtn">Print / Save PDF</button>
                    </div>
                </div>

                <div class="table-wrap">
                    <table class="report-table">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Product</th>
                                <th>Type</th>
                                <th>Qty</th>
                                <th>Unit Price</th>
                                <th>Total</th>
                                <th>By</th>
                                <th>Notes</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($transactions)): ?>
                                <tr>
                                    <td colspan="8" class="empty-state">No report data found for the selected filters.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($transactions as $transaction): ?>
                                    <tr>
                                        <td><?= htmlspecialchars(date('Y-m-d', strtotime($transaction['txn_date']))) ?></td>
                                        <td><?= htmlspecialchars($transaction['product_name'] ?? 'Unknown Product') ?></td>
                                        <td><span class="type-badge <?= strtolower($transaction['type']) ?>"><?= htmlspecialchars(strtoupper($transaction['type'])) ?></span></td>
                                        <td><?= (int)$transaction['quantity'] ?></td>
                                        <td><?= formatCurrency($transaction['unit_price'] ?? 0) ?></td>
                                        <td><?= formatCurrency($transaction['total_price'] ?? 0) ?></td>
                                        <td><?= htmlspecialchars($transaction['full_name'] ?? 'System') ?></td>
                                        <td><?= htmlspecialchars($transaction['notes'] ?: '—') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                        <tfoot class="screen-total-row">
                            <tr>
                                <td colspan="2">Purchase Total</td>
                                <td>IN</td>
                                <td><?= $total_in ?></td>
                                <td></td>
                                <td><?= formatCurrency($total_in_value) ?></td>
                                <td></td>
                                <td></td>
                            </tr>
                            <tr>
                                <td colspan="2">Sales Total</td>
                                <td>OUT</td>
                                <td><?= $total_out ?></td>
                                <td></td>
                                <td><?= formatCurrency($total_out_value) ?></td>
                                <td></td>
                                <td></td>
                            </tr>
                        </tfoot>
                    </table>
                    <div class="print-total-row">
                        <span>IN Total</span>
                        <span></span>
                        <span><?= $total_in ?></span>
                        <span></span>
                        <span><?= formatCurrency($total_in_value) ?></span>
                        <span>OUT Total</span>
                        <span></span>
                        <span><?= $total_out ?></span>
                        <span></span>
                        <span><?= formatCurrency($total_out_value) ?></span>
                    </div>
                </div>
            </section>
        </div>
    </div>

    <script src="/Project_IMS/assests/js/dashboard.js"></script>
    <script>
        document.getElementById('printReportBtn').addEventListener('click', () => {
            window.print();
        });
        const profitDetailBtn = document.getElementById('profitDetailBtn');
        if (profitDetailBtn) {
            profitDetailBtn.addEventListener('click', () => {
                document.getElementById('profitDetails').classList.toggle('show');
            });
        }
    </script>
</body>
</html>
