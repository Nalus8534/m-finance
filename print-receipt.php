<?php
require_once 'config.php';
require_once 'app/bootstrap.php';
checkRole(['admin', 'cashier', 'manager']);

$id = (int)($_GET['id'] ?? 0);
$c = CollectionService::getById($id);
if (!$c) {
    flash('error', 'Collection not found.');
    redirect('collections.php');
}

$stmt = $conn->prepare(
    "SELECT l.loan_code, l.principal_amount, l.interest_rate, c.first_name AS c_first, c.last_name AS c_last,
            c.phone_number, c.customer_code, c.home_address,
            u.first_name AS u_first, u.last_name AS u_last
     FROM collection_transactions ct
     JOIN loans l ON l.loan_id = ct.loan_id
     JOIN customers c ON c.customer_id = ct.customer_id
     LEFT JOIN users u ON u.user_id = ct.received_by
     WHERE ct.collection_id = ?"
);
$stmt->bind_param('i', $id);
$stmt->execute();
$d = $stmt->get_result()->fetch_assoc();

$amountInWords = '';
$fmt = function (float $n): string { return number_format($n, 2); };

$org = SettingsService::get('org_name', 'Microfinance System');
$orgPhone = SettingsService::get('org_phone', '');
$orgAddr = SettingsService::get('org_address', '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Receipt <?php echo Helpers::e($c['payment_code']); ?></title>
    <link rel="stylesheet" href="assets/libs/bootstrap/bootstrap.min.css">
    <link rel="stylesheet" href="assets/libs/fontawesome/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: "Inter", sans-serif; background:#F2F5F9; font-size: .85rem; color:#1E293B; }
        .receipt {
            max-width: 430px; margin: 30px auto; background:#fff;
            border-radius: 1px; box-shadow: 0 10px 30px rgba(15,23,42,.10);
            padding: 28px; border-top: 5px solid #0D9488;
        }
        .r-top { display:flex; justify-content:flex-end; align-items:center; border-bottom:2px dashed #E5EAF0; padding-bottom:14px; }
        .r-kv { display:flex; justify-content:space-between; padding:4px 0; font-size:.82rem; }
        .r-kv .k { color:#64748B; }
        .r-kv .v { font-weight:600; text-align:right; }
        .r-hr { border-top: 2px dashed #E5EAF0; margin:12px 0; }
        .total-row { background:#F0FDFA; border-radius:1px; padding:10px 12px; display:flex; justify-content:space-between; align-items:center; }
        @media print {
            body { background:#fff; }
            .receipt { box-shadow:none; margin:0 auto; max-width:100%; border-radius:0; }
            .no-print { display:none !important; }
        }
    </style>
</head>
<body>
<div class="no-print text-center mb-3">
    <a href="javascript:window.print()" class="btn btn-primary me-1"><i class="fa-solid fa-print me-1"></i>Print</a>
    <a href="javascript:history.back()" class="btn btn-light border"><i class="fa-solid fa-arrow-left me-1"></i>Back</a>
</div>

<div class="receipt">
    <div class="r-top">
        <div class="text-end">
            <strong class="fs-6 d-block"><?php echo Helpers::e($org); ?></strong>
            <small class="text-muted d-block"><?php echo Helpers::e($orgPhone); ?></small>
            <small class="text-muted d-block"><?php echo Helpers::e($orgAddr); ?></small>
        </div>
    </div>

    <h6 class="text-center my-3 fw-bold">OFFICIAL RECEIPT</h6>

    <div class="r-kv"><span class="k">Receipt No:</span><span class="v"><?php echo Helpers::e($c['payment_code']); ?></span></div>
    <div class="r-kv"><span class="k">Date:</span><span class="v"><?php echo date('d M Y H:i', strtotime($c['payment_date'])); ?></span></div>
    <div class="r-kv"><span class="k">Loan:</span><span class="v"><?php echo Helpers::e($d['loan_code']); ?></span></div>
    <div class="r-kv"><span class="k">Customer:</span><span class="v"><?php echo Helpers::e(trim(($d['c_first']) . ' ' . ($d['c_last']))); ?></span></div>
    <div class="r-kv"><span class="k">Customer No:</span><span class="v"><?php echo Helpers::e($d['customer_code']); ?></span></div>
    <div class="r-kv"><span class="k">Paid Via:</span><span class="v"><?php echo Helpers::e(str_replace('_', ' ', $c['payment_method'])); ?> <?php echo $c['reference_number'] ? '(' . Helpers::e($c['reference_number']) . ')' : ''; ?></span></div>

    <div class="r-hr"></div>

    <table class="table table-sm mb-2" style="font-size:.8rem;">
        <thead><tr><th>Item</th><th class="text-end">Amount</th></tr></thead>
        <tbody>
        <tr><td>Principal repayment</td><td class="text-end fw-semibold"><?php echo $fmt((float)$c['principal_amount']); ?></td></tr>
        <tr><td>Interest payment</td><td class="text-end fw-semibold"><?php echo $fmt((float)$c['interest_amount']); ?></td></tr>
        <tr><td>Penalty payment</td><td class="text-end fw-semibold"><?php echo $fmt((float)$c['penalty_amount']); ?></td></tr>
        </tbody>
    </table>

    <div class="total-row">
        <span class="fw-bold">TOTAL RECEIVED (<?php echo Helpers::e(SettingsService::currency()); ?>)</span>
        <span class="fs-5 fw-bold" style="color:#0F766E;"><?php echo $fmt((float)$c['amount']); ?></span>
    </div>

    <div class="r-hr"></div>

    <div class="r-kv"><span class="k">Balance before:</span><span class="v"><?php echo $fmt((float)$c['balance_before']); ?></span></div>
    <div class="r-kv"><span class="k">Balance after:</span><span class="v"><?php echo $fmt((float)$c['balance_after']); ?></span></div>

    <div class="text-center mt-4">
        <div class="mb-4" style="height:34px;">&nbsp;</div>
        <div class="border-top mx-auto" style="width:70%;"></div>
        <small class="text-muted">Received by: <?php echo Helpers::e(trim(($d['u_first'] ?? '') . ' ' . ($d['u_last'] ?? '')) ?: '—'); ?></small>
    </div>

    <p class="text-center text-muted mt-3 mb-0" style="font-size:.7rem;">Thank you for banking with us.</p>
</div>
</body>
</html>