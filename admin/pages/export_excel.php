<?php
session_start();
require_once '../config/db.php';
require_once '../includes/page_access.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../auth/login.php");
    exit();
}

$current_admin_id = (int)$_SESSION['admin_id'];
pommy_require_page_access($pdo, $current_admin_id, 'manage_orders');

$search_query = trim($_GET['q'] ?? '');
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';
$status_filter = trim($_GET['status_filter'] ?? '');
$donem = $_GET['donem'] ?? 'gun';

$cairoTz = new DateTimeZone('Africa/Cairo');
$utcTz = new DateTimeZone('UTC');

if (empty($date_from) && empty($date_to)) {
    $cairoToday = new DateTime('today', $cairoTz);
    $cairoStart = clone $cairoToday;
    if ($donem === 'ay') {
        $cairoStart->modify('first day of this month');
    } elseif ($donem === 'yil') {
        $cairoStart->modify('first day of January this year');
    }
    $date_from = $cairoStart->format('Y-m-d');
    $date_to = (new DateTime('today', $cairoTz))->format('Y-m-d');
} else {
    if (empty($date_from)) $date_from = date('Y-m-d');
    if (empty($date_to)) $date_to = date('Y-m-d');
}

$startObj = new DateTime($date_from . ' 00:00:00', $cairoTz);
$endObj = new DateTime($date_to . ' 23:59:59', $cairoTz);

$utcFrom = (clone $startObj)->setTimezone($utcTz)->format('Y-m-d H:i:s');
$utcTo = (clone $endObj)->setTimezone($utcTz)->format('Y-m-d H:i:s');

$search_sql = "";
$params = [$utcFrom, $utcTo];

if (!empty($search_query)) {
    $clean_order_id = preg_replace('/[^0-9]/', '', $search_query);
    $search_sql .= " AND (o.id = ? OR sd.full_name LIKE ? OR u.full_name LIKE ? OR sd.phone_number LIKE ? OR u.phone LIKE ?)";
    $params[] = $clean_order_id !== '' ? (int)$clean_order_id : 0;
    $params[] = "%$search_query%";
    $params[] = "%$search_query%";
    $params[] = "%$search_query%";
    $params[] = "%$search_query%";
}

$status_sql = "";
if (!empty($status_filter)) {
    if ($status_filter === 'confirmed') {
        $status_sql = " AND o.status NOT IN ('pending', 'cancelled')";
    } elseif ($status_filter === 'pending') {
        $status_sql = " AND o.status = 'pending'";
    } elseif ($status_filter === 'cancelled') {
        $status_sql = " AND o.status = 'cancelled'";
    }
}

$stmt_orders = $pdo->prepare("
    SELECT o.id as order_number, o.final_total as total_amount, o.status, o.created_at,
           COALESCE(sd.full_name, u.full_name, 'زائر') as customer_name,
           COALESCE(sd.phone_number, u.phone, '---') as customer_phone,
           COALESCE(sd.city, '---') as city
    FROM orders o
    LEFT JOIN shipping_details sd ON o.id = sd.order_id
    LEFT JOIN users u ON o.user_id = u.id
    WHERE o.created_at >= ? AND o.created_at <= ? {$search_sql} {$status_sql}
    ORDER BY o.created_at DESC
");
$stmt_orders->execute($params);
$orders = $stmt_orders->fetchAll(PDO::FETCH_ASSOC);

$filename = "orders_report_" . date('Y-m-d') . ".xls";

header("Content-Type: application/vnd.ms-excel; charset=utf-8");
header("Content-Disposition: attachment; filename=\"$filename\"");
echo "\xEF\xBB\xBF"; 
?>
<html dir="rtl">
<head>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
<style>
    table { border-collapse: collapse; width: 100%; }
    th, td { border: 1px solid #ddd; padding: 8px; text-align: center; font-family: 'Cairo', sans-serif; }
    th { background-color: #000; color: #fff; font-weight: bold; }
</style>
</head>
<body>
<table>
    <thead>
        <tr>
            <th>رقم الطلب</th>
            <th>اسم العميل</th>
            <th>رقم الهاتف</th>
            <th>المدينة</th>
            <th>الحالة</th>
            <th>الإجمالي</th>
            <th>تاريخ الطلب</th>
        </tr>
    </thead>
    <tbody>
        <?php if (!empty($orders)): ?>
            <?php foreach ($orders as $row): 
                $status_text = $row['status'];
                if ($row['status'] == 'delivered') { $status_text = 'تم التوصيل'; }
                elseif ($row['status'] == 'pending') { $status_text = 'قيد الانتظار'; }
                elseif ($row['status'] == 'processing') { $status_text = 'قيد التجهيز'; }
                elseif ($row['status'] == 'shipped') { $status_text = 'تم الشحن'; }
                elseif ($row['status'] == 'cancelled') { $status_text = 'ملغي'; }
                else { $status_text = 'مؤكد'; }
            ?>
            <tr>
                <td style="mso-number-format:'\@';">#ORD-<?php echo str_pad($row['order_number'], 5, '0', STR_PAD_LEFT); ?></td>
                <td><?php echo htmlspecialchars($row['customer_name']); ?></td>
                <td style="mso-number-format:'\@';"><?php echo htmlspecialchars($row['customer_phone']); ?></td>
                <td><?php echo htmlspecialchars($row['city']); ?></td>
                <td><?php echo $status_text; ?></td>
                <td><?php echo number_format($row['total_amount'], 2); ?></td>
                <td><?php echo $row['created_at']; ?></td>
            </tr>
            <?php endforeach; ?>
        <?php else: ?>
            <tr>
                <td colspan="7">لا توجد بيانات متاحة</td>
            </tr>
        <?php endif; ?>
    </tbody>
</table>
</body>
</html>