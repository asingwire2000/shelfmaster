<?php
require __DIR__ . '/bootstrap.php';
require_login();
$user = current_user();

// Access Control: Only Directors, Super Admins, Admin
if (!in_array($user['role'], ['director', 'super_admin', 'admin'])) {
    set_flash('error', 'Access denied. Your role is: ' . html_escape($user['role']));
    redirect('products.php');
}

$summary = [];
$errors = [];

// Handle Template Download
if (isset($_GET['action']) && $_GET['action'] === 'download_template') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="product_import_template.csv"');
    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF)); // BOM
    fputcsv($output, ['Name', 'Category', 'Supplier', 'Buying Price', 'Retail Price', 'Wholesale Price', 'Quantity', 'Products Code']);
    fputcsv($output, ['Coca Cola 500ml', 'Drinks', 'Coca Cola Ltd', '1500', '2000', '1800', '50', 'DRINK-001  (Leave empty for auto-generation)']);
    fclose($output);
    exit;
}

// Handle File Upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['csv_file'])) {
    verify_csrf();

    $file = $_FILES['csv_file'];
    
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $errors[] = 'File upload failed.';
    } elseif (pathinfo($file['name'], PATHINFO_EXTENSION) !== 'csv') {
        $errors[] = 'Only CSV files are allowed.';
    } else {
        $handle = fopen($file['tmp_name'], 'r');
        if ($handle) {
            // Remove BOM if present
            $bom = fread($handle, 3);
            if ($bom !== chr(0xEF).chr(0xBB).chr(0xBF)) {
                rewind($handle);
            }

            // Get Headers
            $headers = fgetcsv($handle);
            // Normalize headers: lowercase, trim
            $headers = array_map(function($h) { return strtolower(trim($h)); }, $headers);
            
            // Expected columns mapping (Index lookup)
            $colName = array_search('name', $headers);
            $colCat = array_search('category', $headers);
            $colSup = array_search('supplier', $headers); // Optional
            $colCost = array_search('buying price', $headers);
            $colSale = array_search('retail price', $headers); // or 'selling price' or 'sale price'
            if ($colSale === false) $colSale = array_search('sale price', $headers);
            if ($colSale === false) $colSale = array_search('selling price', $headers);
            $colWhole = array_search('wholesale price', $headers);
            $colQty = array_search('quantity', $headers);
            $colCode = array_search('products code', $headers);
            if ($colCode === false) $colCode = array_search('code', $headers);

            if ($colName === false) {
                $errors[] = 'CSV must contain a "Name" column.';
            } else {
                $rowNum = 1;
                $imported = 0;
                $skipped = 0;

                while (($row = fgetcsv($handle)) !== false) {
                    $rowNum++;
                    
                    // Skip empty rows
                    if (empty(implode('', $row))) continue;

                    $name = trim($row[$colName]);
                    if (!$name) continue;

                    // Data Extraction
                    $catName = ($colCat !== false) ? trim($row[$colCat]) : '';
                    $supName = ($colSup !== false) ? trim($row[$colSup]) : '';
                    $cost = ($colCost !== false) ? (float)$row[$colCost] : 0;
                    $sale = ($colSale !== false) ? (float)$row[$colSale] : 0;
                    $whole = ($colWhole !== false) ? (float)$row[$colWhole] : 0;
                    $qty = ($colQty !== false) ? (int)$row[$colQty] : 0;
                    // Fix: Handle 'Products Code' column where users might use it or leave it empty for auto-generation
                    $providedCode = ($colCode !== false) ? trim($row[$colCode]) : '';

                    // 1. Resolve Category
                    $catId = null;
                    if ($catName) {
                        $stmt = $pdo->prepare("SELECT id FROM categories WHERE name = ?");
                        $stmt->execute([$catName]);
                        $catId = $stmt->fetchColumn();
                        if (!$catId) {
                            $stmt = $pdo->prepare("INSERT INTO categories (name) VALUES (?)");
                            $stmt->execute([$catName]);
                            $catId = $pdo->lastInsertId();
                        }
                    }

                    // 2. Resolve Supplier
                    $supId = null;
                    if ($supName) {
                        $stmt = $pdo->prepare("SELECT id FROM suppliers WHERE name = ?");
                        $stmt->execute([$supName]);
                        $supId = $stmt->fetchColumn();
                        if (!$supId) {
                            $stmt = $pdo->prepare("INSERT INTO suppliers (name) VALUES (?)");
                            $stmt->execute([$supName]);
                            $supId = $pdo->lastInsertId();
                        }
                    }

                    // 3. Duplicate Check or Generate Code
                    if (!empty($providedCode)) {
                        // Check if provided code exists
                        $stmt = $pdo->prepare("SELECT id FROM products WHERE product_code = ?");
                        $stmt->execute([$providedCode]);
                        if ($stmt->fetch()) {
                            $skipped++; // Code exists, skip to prevent overwrite
                            continue;
                        }
                        $productCode = $providedCode;
                    } else {
                        // Auto-generate unique code
                         $productCode = 'PROD-' . strtoupper(bin2hex(random_bytes(4)));
                    }

                    // 4. Insert Product
                    try {
                        $stmt = $pdo->prepare("
                            INSERT INTO products 
                            (product_code, name, category_id, supplier_id, description, cost_price, sale_price, wholesale_price, quantity_on_hand, reorder_level) 
                            VALUES (:code, :name, :cat, :sup, '', :cost, :sale, :whole, :qty, 0)
                        ");
                        $stmt->execute([
                            'code' => $productCode,
                            'name' => $name,
                            'cat' => $catId,
                            'sup' => $supId,
                            'cost' => $cost,
                            'sale' => $sale,
                            'whole' => $whole,
                            'qty' => $qty
                        ]);
                        $imported++;
                    } catch (Exception $e) {
                         // Fail silently for row, log error?
                         $errors[] = "Row $rowNum Error: " . $e->getMessage();
                    }
                }
                
                $summary = [
                    'imported' => $imported,
                    'skipped' => $skipped
                ];
                set_flash('success', "Import Complete: $imported products added, $skipped duplicates skipped.");
            }
            fclose($handle);
        } else {
            $errors[] = 'Could not open file.';
        }
    }
}

include __DIR__ . '/includes/header.php';
?>

<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="fw-bold mb-0">Import Products</h2>
            <p class="text-muted small">Bulk add products via CSV</p>
        </div>
        <a href="products.php" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Back to Stock
        </a>
    </div>

    <div class="row justify-content-center">
        <div class="col-md-8">
            <div class="card border-0 shadow-sm">
                <div class="card-body p-4">
                    
                    <?php if ($errors): ?>
                        <div class="alert alert-danger">
                            <ul class="mb-0 ps-3">
                                <?php foreach ($errors as $e): ?>
                                    <li><?php echo html_escape($e); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <div class="alert alert-info">
                        <h6 class="alert-heading fw-bold"><i class="bi bi-info-circle me-2"></i>Instructions</h6>
                        <ol class="mb-0 ps-3 small">
                            <li>Download the sample template below.</li>
                            <li>Fill in your product details. <strong class="text-dark">Name is required.</strong></li>
                            <li><strong>Categories & Suppliers:</strong> Type the name. If it doesn't exist, we will create it for you automatically.</li>
                            <li><strong>Product Code:</strong> If you leave this empty, the system will generate a unique code for you. If you provide a code that already exists, that row will be skipped.</li>
                            <li><strong>Reorder Level:</strong> This field is not included in the import (defaults to 0).</li>
                        </ol>
                    </div>

                    <div class="mb-4 text-center border rounded p-4 bg-light">
                        <p class="mb-3 text-muted">Don't have the format?</p>
                        <a href="import_products.php?action=download_template" class="btn btn-outline-primary">
                            <i class="bi bi-download me-1"></i> Download CSV Template
                        </a>
                    </div>

                    <form method="post" enctype="multipart/form-data">
                        <?php echo csrf_field(); ?>
                        <div class="mb-4">
                            <label class="form-label fw-bold">Upload CSV File</label>
                            <input type="file" name="csv_file" class="form-control form-control-lg" accept=".csv" required>
                        </div>
                        
                        <div class="d-grid">
                            <button type="submit" class="btn btn-primary btn-lg">
                                <i class="bi bi-cloud-upload me-2"></i> Start Import
                            </button>
                        </div>
                    </form>

                </div>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
