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
        SELECT id, name, quantity, cost_price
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
    $supplierName = trim((string)($_POST['supplier_name'] ?? ''));
    $user_id = (int)$_SESSION['user_id'];

    if ($customerName !== '' && !is_valid_person_name($customerName)) {
        $_SESSION['error'] = 'Customer name can contain letters, spaces, apostrophes, and hyphens only.';
        header('Location: /Project_IMS/transactions/stock_in.php');
        exit;
    }

    if ($supplierName !== '' && !is_valid_entity_name($supplierName)) {
        $_SESSION['error'] = 'Supplier name can contain letters, spaces, apostrophes, and hyphens only.';
        header('Location: /Project_IMS/transactions/stock_in.php');
        exit;
    }

    if (!is_array($productIds)) {
        $productIds = [$productIds];
        $quantities = [$quantities];
        $unitPrices = [$unitPrices];
        $notesList = [$notesList];
    }

    if (!$productIds) {
        $_SESSION['error'] = 'Please add at least one stock-in item.';
        header('Location: /Project_IMS/transactions/stock_in.php');
        exit;
    }

    try {
        $pdo->beginTransaction();
        $insert = $pdo->prepare("INSERT INTO txns (product_id, type, quantity, unit_price, total_price, notes, user_id, txn_date) VALUES (?, 'in', ?, ?, ?, ?, ?, NOW())");
        $update = $pdo->prepare("UPDATE products SET quantity = quantity + ? WHERE id = ?");

        foreach ($productIds as $index => $rawProductId) {
            $productId = trim((string)$rawProductId);
            $rawQuantity = (string)($quantities[$index] ?? '');
            $rawUnitPrice = (string)($unitPrices[$index] ?? '');
            $quantity = (int)$rawQuantity;
            $unitPrice = (float)$rawUnitPrice;
            $notes = trim((string)($notesList[$index] ?? ''));

            $batchDetails = [];
            if ($customerName !== '') {
                $batchDetails[] = 'Customer: ' . $customerName;
            }
            if ($supplierName !== '') {
                $batchDetails[] = 'Supplier: ' . $supplierName;
            }
            if ($batchDetails) {
                $notes = trim($notes . ($notes !== '' ? ' | ' : '') . implode(' | ', $batchDetails));
            }

            if (!is_valid_integer($productId) || !is_valid_integer($rawQuantity) || !is_valid_decimal($rawUnitPrice)
                || $quantity <= 0 || !is_valid_free_text($notes, 1000)) {
                throw new RuntimeException('Please complete every stock-in item with a product and valid quantity.');
            }

            $totalPrice = $quantity * $unitPrice;
            $insert->execute([$productId, $quantity, $unitPrice, $totalPrice, $notes, $user_id]);
            $update->execute([$quantity, $productId]);
        }

        $pdo->commit();
        $_SESSION['success'] = 'Stock in recorded successfully.';
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $_SESSION['error'] = $exception->getMessage();
    }

    header('Location: /Project_IMS/transactions/stock_in.php');
    exit;
}

$products = $pdo->query("SELECT id, name, quantity, cost_price FROM products ORDER BY name")->fetchAll();
$suppliers = $pdo->query("SELECT name FROM suppliers ORDER BY name")->fetchAll();
$stockInTransactions = $pdo->query("SELECT t.*, p.name AS product_name, u.full_name FROM txns t LEFT JOIN products p ON t.product_id = p.id LEFT JOIN users u ON t.user_id = u.id WHERE t.type = 'in' ORDER BY t.txn_date DESC")->fetchAll();
$totalStockInQuantity = 0;
$totalStockInAmount = 0;
foreach ($stockInTransactions as $stockInTransaction) {
    $totalStockInQuantity += (int)$stockInTransaction['quantity'];
    $totalStockInAmount += (float)($stockInTransaction['total_price'] ?? 0);
}
$successMessage = $_SESSION['success'] ?? '';
$errorMessage = $_SESSION['error'] ?? '';
unset($_SESSION['success'], $_SESSION['error']);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Return Product | IMS</title>
    <link rel="icon" type="image/png" href="/Project_IMS/assests/img/StockSync-transparent.png">
    <link rel="stylesheet" href="/Project_IMS/assests/css/dashboard.css">
    <link rel="stylesheet" href="/Project_IMS/assests/css/sidebar-submenu.css">
    <link rel="stylesheet" href="/Project_IMS/assests/css/stockin.css">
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
                <strong>Track incoming stock with instant updates.</strong>
            </div>
            <a class="logout-btn" id="logoutBtn" href="/Project_IMS/auth/logout.php">Logout</a>
        </aside>

        <div class="dashboard-shell page-shell transaction-page-shell">
            <header class="dashboard-header">
                <div>
                    <p class="eyebrow">Inventory</p>
                    <h1>Return Product</h1>
                    <p class="subtitle">Record returned products and update warehouse stock in one step.</p>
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
                        <h2>Return Product</h2>
                    </div>
                </div>

                <form method="POST">
                    <div class="form-grid stock-in-party-fields">
                        <div class="field">
                            <label for="supplier_name">Supplier Name</label>
                            <select id="supplier_name" name="supplier_name">
                                <option value="">Select supplier</option>
                                <?php foreach ($suppliers as $supplier): ?>
                                    <option value="<?= htmlspecialchars($supplier['name']) ?>"><?= htmlspecialchars($supplier['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field">
                            <label for="customer_name">Customer Name</label>
                            <input type="text" id="customer_name" name="customer_name" placeholder="Enter customer name" pattern="[\p{L}][\p{L} '\-]*" title="Use letters, spaces, apostrophes, and hyphens only." maxlength="100">
                        </div>
                    </div>

                    <div class="stock-in-items" id="stockInItems">
                        <div class="stock-in-item">
                        <div class="field">
                            <label>Product</label>
                            <div class="product-search-field" data-stock-label="Current">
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
                            <input type="number" name="quantity[]" min="1" step="1" pattern="\d+" placeholder="e.g. 25" required>
                        </div>

                        <div class="field">
                            <label>Unit Price</label>
                            <input type="number" name="unit_price[]" min="0" step="0.01" pattern="\d+(\.\d{1,2})?" placeholder="0.00" required>
                        </div>

                        <div class="field">
                            <label>Notes</label>
                            <input type="text" name="notes[]" placeholder="Remarks" maxlength="1000" pattern="[\p{L}\p{N}\s.,'&quot;!?()\/&amp;@:#%+\-_]*" required>
                        </div>
                        <button type="button" class="remove-stock-in secondary-btn">Remove</button>
                        <small class="product-availability" aria-live="polite"></small>
                        </div>
                    </div>
                    <button type="button" class="secondary-btn add-stock-in" id="addStockIn">+ Add Another Item</button>

                    <div class="submit-row">
                        <a href="/Project_IMS/dashboard.php" class="secondary-btn">Cancel</a>
                        <button type="submit" class="primary-btn">Save Return</button>
                    </div>
                </form>
            </section>

            <section class="stock-in-history">
                <div class="panel-head">
                    <div>
                        <p class="panel-tag">Return Product</p>
                        <h2>History</h2>
                    </div>
                </div>

                <div class="stock-in-table-wrap">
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
                            <?php if (!$stockInTransactions): ?>
                                <tr><td colspan="6">No stock-in records found.</td></tr>
                            <?php else: ?>
                                <?php foreach ($stockInTransactions as $stockInTransaction): ?>
                                    <tr>
                                        <td><?= htmlspecialchars(date('Y-m-d', strtotime($stockInTransaction['txn_date']))) ?></td>
                                        <td><?= htmlspecialchars($stockInTransaction['product_name'] ?? 'Unknown Product') ?></td>
                                        <td><?= (int)$stockInTransaction['quantity'] ?></td>
                                        <td>NPR <?= number_format((float)$stockInTransaction['unit_price'], 2) ?></td>
                                        <td>NPR <?= number_format((float)$stockInTransaction['total_price'], 2) ?></td>
                                        <td><?= htmlspecialchars($stockInTransaction['notes'] ?: '-') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="2">Grand Total</td>
                                <td><?= $totalStockInQuantity ?></td>
                                <td></td>
                                <td>NPR <?= number_format($totalStockInAmount, 2) ?></td>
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
        const stockInItems = document.getElementById('stockInItems');
        const addStockIn = document.getElementById('addStockIn');
        const firstStockInItem = stockInItems.querySelector('.stock-in-item');

        addStockIn.addEventListener('click', () => {
            const newItem = firstStockInItem.cloneNode(true);
            newItem.querySelectorAll('input').forEach((input) => { input.value = ''; });
            newItem.querySelector('.product-suggestions').replaceChildren();
            newItem.querySelector('.product-suggestions').hidden = true;
            newItem.querySelector('.product-availability').textContent = '';
            stockInItems.appendChild(newItem);
            window.initializeProductSearch(newItem.querySelector('.product-search-field'));
        });

        stockInItems.addEventListener('click', (event) => {
            if (event.target.classList.contains('remove-stock-in')) {
                const items = stockInItems.querySelectorAll('.stock-in-item');
                if (items.length > 1) {
                    event.target.closest('.stock-in-item').remove();
                }
            }
        });

    </script>
</body>
</html>
