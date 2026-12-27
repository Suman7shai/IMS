<?php
session_start();
require $_SERVER['DOCUMENT_ROOT'] . '/Project_IMS/includes/db.php';
require $_SERVER['DOCUMENT_ROOT'] . '/Project_IMS/includes/validation.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: /Project_IMS/index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax_search'])) {
    header('Content-Type: application/json; charset=utf-8');
    $suggestionTerm = is_string($_GET['ajax_search']) ? trim($_GET['ajax_search']) : '';

    if (mb_strlen($suggestionTerm) < 2) {
        echo json_encode([]);
        exit;
    }

    $suggestionStmt = $pdo->prepare("
        SELECT id, name, quantity, selling_price
        FROM products
        WHERE name LIKE ?
        ORDER BY name
        LIMIT 8
    ");
    $suggestionStmt->execute(['%' . $suggestionTerm . '%']);
    echo json_encode($suggestionStmt->fetchAll(), JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $productIds = $_POST['product_id'] ?? [];
    $quantities = $_POST['quantity'] ?? [];
    $unitPrices = $_POST['unit_price'] ?? [];
    $notesList = $_POST['notes'] ?? [];
    $customerName = trim((string)($_POST['customer_name'] ?? ''));
    $user_id = (int)$_SESSION['user_id'];

    if ($customerName !== '' && !is_valid_person_name($customerName)) {
        $_SESSION['error'] = 'Customer name can contain letters, spaces, apostrophes, and hyphens only.';
        header('Location: /Project_IMS/transactions/stock_out.php');
        exit;
    }

    if (!is_array($productIds)) {
        $productIds = [$productIds];
        $quantities = [$quantities];
        $unitPrices = [$unitPrices];
        $notesList = [$notesList];
    }

    if (!$productIds) {
        $_SESSION['error'] = 'Please add at least one stock-out item.';
        header('Location: /Project_IMS/transactions/stock_out.php');
        exit;
    }

    $invoiceItems = [];
    try {
        $pdo->beginTransaction();
        $productStmt = $pdo->prepare("SELECT name, quantity FROM products WHERE id = ? FOR UPDATE");
        $insert = $pdo->prepare("INSERT INTO txns (product_id, type, quantity, unit_price, total_price, notes, user_id, txn_date) VALUES (?, 'out', ?, ?, ?, ?, ?, NOW())");
        $update = $pdo->prepare("UPDATE products SET quantity = quantity - ? WHERE id = ?");

        foreach ($productIds as $index => $rawProductId) {
            $productId = trim((string)$rawProductId);
            $rawQuantity = (string)($quantities[$index] ?? '');
            $rawUnitPrice = (string)($unitPrices[$index] ?? '');
            $quantity = (int)$rawQuantity;
            $unitPrice = (float)$rawUnitPrice;
            $notes = trim((string)($notesList[$index] ?? ''));

            if (!is_valid_integer($productId) || !is_valid_integer($rawQuantity) || !is_valid_decimal($rawUnitPrice)
                || $quantity <= 0 || !is_valid_free_text($notes, 1000)) {
                throw new RuntimeException('Please complete every stock-out item with a product and valid quantity.');
            }

            $productStmt->execute([$productId]);
            $product = $productStmt->fetch();
            if (!$product) {
                throw new RuntimeException('One of the selected products was not found.');
            }
            if ((int)$product['quantity'] < $quantity) {
                throw new RuntimeException('Insufficient stock for ' . $product['name'] . '. Available quantity: ' . (int)$product['quantity'] . ' units.');
            }

            $totalPrice = $quantity * $unitPrice;
            $insert->execute([$productId, $quantity, $unitPrice, $totalPrice, $notes, $user_id]);
            $update->execute([$quantity, $productId]);
            $invoiceItems[] = [
                'product_name' => $product['name'],
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'total_price' => $totalPrice,
                'notes' => $notes
            ];
        }

        $pdo->commit();
        $_SESSION['last_stock_out_invoice'] = [
            'customer_name' => $customerName,
            'items' => $invoiceItems
        ];
        $_SESSION['success'] = 'Stock out recorded successfully.';
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $_SESSION['error'] = $exception->getMessage();
    }

    header('Location: /Project_IMS/transactions/stock_out.php');
    exit;
}

$products = $pdo->query("SELECT id, name, quantity, selling_price FROM products ORDER BY name")->fetchAll();
$stockOutTransactions = $pdo->query("SELECT t.*, p.name AS product_name, u.full_name FROM txns t LEFT JOIN products p ON t.product_id = p.id LEFT JOIN users u ON t.user_id = u.id WHERE t.type = 'out' ORDER BY t.txn_date DESC")->fetchAll();
$totalStockOutQuantity = 0;
$totalStockOutAmount = 0;
foreach ($stockOutTransactions as $stockOutTransaction) {
    $totalStockOutQuantity += (int)$stockOutTransaction['quantity'];
    $totalStockOutAmount += (float)($stockOutTransaction['total_price'] ?? 0);
}
$successMessage = $_SESSION['success'] ?? '';
$errorMessage = $_SESSION['error'] ?? '';
$lastStockOutInvoice = $_SESSION['last_stock_out_invoice'] ?? [];
$lastInvoiceCustomer = is_array($lastStockOutInvoice) ? ($lastStockOutInvoice['customer_name'] ?? '') : '';
$lastInvoiceItems = is_array($lastStockOutInvoice) ? ($lastStockOutInvoice['items'] ?? []) : [];
$lastInvoiceQuantity = 0;
$lastInvoiceAmount = 0;
foreach ($lastInvoiceItems as $invoiceItem) {
    $lastInvoiceQuantity += (int)$invoiceItem['quantity'];
    $lastInvoiceAmount += (float)$invoiceItem['total_price'];
}
unset($_SESSION['success'], $_SESSION['error']);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sales | IMS</title>
    <link rel="icon" type="image/png" href="/Project_IMS/assests/img/StockSync-transparent.png">
    <link rel="stylesheet" href="/Project_IMS/assests/css/dashboard.css">
    <link rel="stylesheet" href="/Project_IMS/assests/css/sidebar-submenu.css">
    <link rel="stylesheet" href="/Project_IMS/assests/css/stockout.css">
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
                    <button type="button" class="nav-parent" aria-expanded="false"><span>Products</span><svg class="chevron" width="14" height="14" viewBox="0 0 24 24" fill="none"><path d="M6 9l6 6 6-6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
                    <ul class="submenu">
                        <li><a href="/Project_IMS/products/add.php">Add Product</a></li>
                        <li><a href="/Project_IMS/products/list.php">List Products</a></li>
                    </ul>
                </div>
                <?php if ($_SESSION['role'] === 'admin'): ?>
                <div class="nav-item has-submenu">
                    <button type="button" class="nav-parent" aria-expanded="false"><span>Categories</span><svg class="chevron" width="14" height="14" viewBox="0 0 24 24" fill="none"><path d="M6 9l6 6 6-6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
                    <ul class="submenu">
                        <li><a href="/Project_IMS/categories/add.php">Add Categories</a></li>
                        <li><a href="/Project_IMS/categories/list.php">List Categories</a></li>
                    </ul>
                </div>
                <div class="nav-item has-submenu">
                    <button type="button" class="nav-parent" aria-expanded="false"><span>Suppliers</span><svg class="chevron" width="14" height="14" viewBox="0 0 24 24" fill="none"><path d="M6 9l6 6 6-6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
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
                <strong>Track outgoing stock with real-time updates.</strong>
            </div>
            <a class="logout-btn" id="logoutBtn" href="/Project_IMS/auth/logout.php">Logout</a>
        </aside>

        <div class="dashboard-shell page-shell transaction-page-shell">
            <header class="dashboard-header">
                <div>
                    <p class="eyebrow">Inventory</p>
                    <h1>Sales</h1>
                    <p class="subtitle">Record sales and keep the inventory ledger accurate.</p>
                </div>
                <div class="header-metrics">
                    <div class="metric-card">
                        <span>Available</span>
                        <strong><?= count($products) ?></strong>
                    </div>
                </div>
            </header>

            <?php if ($successMessage): ?>
                <div class="alert success"><?= htmlspecialchars($successMessage) ?></div>
            <?php endif; ?>
            <?php if ($errorMessage): ?>
                <div class="alert error"><?= htmlspecialchars($errorMessage) ?></div>
            <?php endif; ?>

            <section class="form-card">
                <div class="panel-head">
                    <div>
                        <p class="panel-tag">Stock Movement</p>
                        <h2>Record Sale</h2>
                    </div>
                </div>

                <form method="POST">
                    <div class="field customer-field">
                        <label for="customer_name">Customer Name</label>
                        <input type="text" id="customer_name" name="customer_name" placeholder="Enter customer name if available" pattern="[\p{L}][\p{L} '\-]*" title="Use letters, spaces, apostrophes, and hyphens only." maxlength="100">
                    </div>
                    
                    <div class="stock-out-items" id="stockOutItems">
                        <div class="stock-out-item">
                            <div class="field">
                                <label>Product</label>
                                <div class="product-search-field">
                                    <input
                                        type="search"
                                        class="product-search-input"
                                        placeholder="Type at least 2 letters of a product name..."
                                        autocomplete="off"
                                        required
                                    >
                                    <input type="hidden" name="product_id[]" data-product-id>
                                    <ul class="product-suggestions" role="listbox" hidden></ul>
                                </div>
                            </div>
                            <div class="field">
                                <label>Quantity</label>
                                <input type="number" name="quantity[]" min="1" step="1" pattern="\d+" placeholder="e.g. 12" required>
                            </div>
                            <div class="field">
                                <label>Unit Price</label>
                                <input type="number" name="unit_price[]" min="0" step="0.01" pattern="\d+(\.\d{1,2})?" placeholder="0.00" required>
                            </div>
                            <div class="field">
                                <label>Notes</label>
                                <input type="text" name="notes[]" placeholder="Remarks" maxlength="1000" pattern="[\p{L}\p{N}\s.,'&quot;!?()\/&amp;@:#%+\-_]*" required>
                            </div>
                            <button type="button" class="remove-stock-out secondary-btn">Remove</button>
                            <small class="product-availability" aria-live="polite"></small>
                        </div>
                    </div>
                    <button type="button" class="secondary-btn add-stock-out" id="addStockOut">+ Add Another Item</button>

                    <div class="submit-row">
                        <a href="/Project_IMS/dashboard.php" class="secondary-btn">Cancel</a>
                        <button type="submit" class="primary-btn">Save Sale</button>
                    </div>
                </form>
            </section>

            <?php if ($lastInvoiceItems): ?>
            <section class="stock-out-invoice">
                <div class="stock-out-invoice-head">
                    <div>
                        <p class="panel-tag">IMS</p>
                        <h2>StockSync Sales Invoice</h2>
                        <span><?= date('Y-m-d H:i') ?></span>
                    </div>
                    <div class="invoice-customer"><strong>Customer:</strong> <?= htmlspecialchars($lastInvoiceCustomer ?: 'Walk-in Customer') ?></div>
                    <button type="button" class="secondary-btn print-stock-out-btn" id="printInvoiceBtn">Print / Save PDF</button>
                </div>
                <table>
                    <thead>
                        <tr><th>Product</th><th>Qty</th><th>Unit Price</th><th>Total</th><th>Notes</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($lastInvoiceItems as $invoiceItem): ?>
                            <tr>
                                <td><?= htmlspecialchars($invoiceItem['product_name']) ?></td>
                                <td><?= (int)$invoiceItem['quantity'] ?></td>
                                <td>NPR <?= number_format($invoiceItem['unit_price'], 2) ?></td>
                                <td>NPR <?= number_format($invoiceItem['total_price'], 2) ?></td>
                                <td><?= htmlspecialchars($invoiceItem['notes'] ?: '-') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr><td>Grand Total</td><td><?= $lastInvoiceQuantity ?></td><td></td><td>NPR <?= number_format($lastInvoiceAmount, 2) ?></td><td></td></tr>
                    </tfoot>
                </table>
            </section>
            <?php endif; ?>

            <section class="stock-out-history">
                <div class="panel-head">
                    <div>
                        <p class="panel-tag">Sales</p>
                        <h2>History</h2>
                    </div>
                </div>

                <div class="stock-out-table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Product</th>
                                <th>Qty</th>
                                <th>Unit Price</th>
                                <th>Total</th>
                                <th>Notes</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!$stockOutTransactions): ?>
                                <tr><td colspan="6">No stock-out records found.</td></tr>
                            <?php else: ?>
                                <?php foreach ($stockOutTransactions as $stockOutTransaction): ?>
                                    <tr>
                                        <td><?= htmlspecialchars(date('Y-m-d', strtotime($stockOutTransaction['txn_date']))) ?></td>
                                        <td><?= htmlspecialchars($stockOutTransaction['product_name'] ?? 'Unknown Product') ?></td>
                                        <td><?= (int)$stockOutTransaction['quantity'] ?></td>
                                        <td>NPR <?= number_format((float)$stockOutTransaction['unit_price'], 2) ?></td>
                                        <td>NPR <?= number_format((float)$stockOutTransaction['total_price'], 2) ?></td>
                                        <td><?= htmlspecialchars($stockOutTransaction['notes'] ?: '-') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="2">Grand Total</td>
                                <td><?= $totalStockOutQuantity ?></td>
                                <td></td>
                                <td>NPR <?= number_format($totalStockOutAmount, 2) ?></td>
                                <td></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </section>
        </div>
    </div>

    <script src="/Project_IMS/assests/js/dashboard.js"></script>
    <script src="/Project_IMS/assests/js/search.js?v=<?= filemtime(__DIR__ . '/../assests/js/search.js') ?>"></script>
    <script>
        const stockOutItems = document.getElementById('stockOutItems');
        const addStockOut = document.getElementById('addStockOut');
        const firstStockOutItem = stockOutItems.querySelector('.stock-out-item');

        addStockOut.addEventListener('click', () => {
            const newItem = firstStockOutItem.cloneNode(true);
            newItem.querySelectorAll('input').forEach((input) => { input.value = ''; });
            newItem.querySelector('.product-suggestions').replaceChildren();
            newItem.querySelector('.product-suggestions').hidden = true;
            newItem.querySelector('.product-availability').textContent = '';
            stockOutItems.appendChild(newItem);
            window.initializeProductSearch(newItem.querySelector('.product-search-field'));
        });

        stockOutItems.addEventListener('click', (event) => {
            if (!event.target.classList.contains('remove-stock-out')) {
                return;
            }
            const items = stockOutItems.querySelectorAll('.stock-out-item');
            if (items.length > 1) {
                event.target.closest('.stock-out-item').remove();
            }
        });

        const printInvoiceBtn = document.getElementById('printInvoiceBtn');
        if (printInvoiceBtn) {
            printInvoiceBtn.addEventListener('click', () => window.print());
        }
    </script>
</body>
</html>
