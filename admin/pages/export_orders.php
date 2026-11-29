<?php

include '../config/db.php';
require_once '../includes/page_access.php';
require_once '../includes/csrf_helper.php';
require_once __DIR__ . '/../../includes/session.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../auth/login.php");
    exit();
}
pommy_require_page_access($pdo, (int) $_SESSION['admin_id'], 'manage_orders');

$where  = "";
$params = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['selected_orders']) && is_array($_POST['selected_orders'])) {
    pommy_require_csrf('POST');
    $selected_ids = array_map('intval', $_POST['selected_orders']);
    $placeholders = implode(',', array_fill(0, count($selected_ids), '?'));
    $where = "WHERE o.id IN ($placeholders)";
    $params = $selected_ids;
} else {
    $search = isset($_GET['search']) ? trim($_GET['search']) : '';
    if ($search) {
        $where    = "WHERE o.id LIKE ? OR sd.full_name LIKE ?";
        $params[] = "%$search%";
        $params[] = "%$search%";
    }
}

$query = "SELECT o.id, sd.full_name as customer_name, sd.phone_number as customer_phone,
                 sd.city as governorate, sd.street_address as address,
                 o.final_total, o.created_at, o.status
          FROM orders o
          LEFT JOIN shipping_details sd ON o.id = sd.order_id
          $where
          ORDER BY o.created_at DESC";
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

$items_by_order = [];
if (!empty($orders)) {
    $order_ids = array_column($orders, 'id');
    $in = implode(',', array_fill(0, count($order_ids), '?'));
    
    $items_query = "SELECT oi.*, pr.name as prod_name 
                    FROM order_items oi 
                    LEFT JOIN products pr ON oi.product_id = pr.id 
                    WHERE oi.order_id IN ($in)";
    $stmt_items = $pdo->prepare($items_query);
    $stmt_items->execute($order_ids);
    $all_items = $stmt_items->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($all_items as $item) {
        $items_by_order[$item['order_id']][] = $item;
    }
}

$stats_query = "SELECT 
    COUNT(o.id) as total,
    SUM(CASE WHEN o.status = 'pending'   THEN 1 ELSE 0 END) as pending,
    SUM(CASE WHEN o.status = 'delivered' THEN 1 ELSE 0 END) as delivered,
    SUM(CASE WHEN o.status = 'cancelled' THEN 1 ELSE 0 END) as cancelled,
    IFNULL(SUM(CASE WHEN o.status NOT IN ('pending','cancelled') THEN o.final_total ELSE 0 END),0) as total_revenue
    FROM orders o
    LEFT JOIN shipping_details sd ON o.id = sd.order_id
    $where";
$stmt_stats = $pdo->prepare($stats_query);
$stmt_stats->execute($params);
$stats = $stmt_stats->fetch(PDO::FETCH_ASSOC);

$currency = 'EGP';
$decimals = 2;

$egypt_governorates = [
    'Cairo' => t('common.gov_cairo'), 'Giza' => t('common.gov_giza'), 'Alexandria' => t('common.gov_alexandria'), 'Dakahlia' => t('common.gov_dakahlia'),
    'Red Sea' => t('common.gov_red_sea'), 'Beheira' => t('common.gov_beheira'), 'Fayoum' => t('common.gov_fayoum'), 'Gharbia' => t('common.gov_gharbia'),
    'Ismailia' => t('common.gov_ismailia'), 'Menofia' => t('common.gov_menofia'), 'Minya' => t('common.gov_minya'), 'Qaliubia' => t('common.gov_qaliubia'),
    'New Valley' => t('common.gov_new_valley'), 'Suez' => t('common.gov_suez'), 'Aswan' => t('common.gov_aswan'), 'Asyut' => t('common.gov_asyut'),
    'Beni Suef' => t('common.gov_beni_suef'), 'Port Said' => t('common.gov_port_said'), 'Damietta' => t('common.gov_damietta'), 'Sharkia' => t('common.gov_sharkia'),
    'South Sinai' => t('common.gov_south_sinai'), 'Kafr El Sheikh' => t('common.gov_kafr_el_sheikh'), 'Matrouh' => t('common.gov_matrouh'),
    'Luxor' => t('common.gov_luxor'), 'Qena' => t('common.gov_qena'), 'Sohag' => t('common.gov_sohag'), 'North Sinai' => t('common.gov_north_sinai'), 'Helwan' => t('common.gov_helwan')
];

$status_map = [
    'delivered'  => t('common.status_delivered'),
    'pending'    => t('common.status_pending'),
    'processing' => t('common.status_processing'),
    'shipped'    => t('common.status_shipped'),
    'cancelled'  => t('common.status_cancelled'),
];

$filename = 'orders_' . date('Y-m-d_His') . '.xlsx';

function xe($v) {
    return htmlspecialchars((string)$v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

function cell_s($col, $row, $value, $styleId) {
    if ($value === '') {
        return "<c r=\"{$col}{$row}\" s=\"{$styleId}\"/>"; 
    }
    $v = xe($value);
    return "<c r=\"{$col}{$row}\" s=\"{$styleId}\" t=\"inlineStr\"><is><t>{$v}</t></is></c>";
}


$COLS  = ['A','B','C','D','E','F','G','H','I','J','K','L'];
$WIDTHS= [16, 25, 18, 15, 30, 28, 12, 10, 18, 14, 12, 14]; 

$row = 1;
$sheet_rows = '';
$merge_ranges = [];
$merge_ranges[] = 'A1:L1'; 

$sheet_rows .= "<row r=\"{$row}\" ht=\"38\" customHeight=\"1\">";
$sheet_rows .= cell_s('A', $row, t('export_orders.sheet_title') . ' — ' . t('common.brand_name'), 0);
for ($c = 1; $c < count($COLS); $c++) {
    $sheet_rows .= "<c r=\"{$COLS[$c]}{$row}\" s=\"0\"/>";
}
$sheet_rows .= "</row>";

$row = 2;
$headers = [
    t('export_orders.col_order_number'),
    t('export_orders.col_customer_name'),
    t('common.phone'),
    t('export_orders.col_governorate'),
    t('export_orders.col_address'),
    t('common.product'),
    t('export_orders.col_size'),
    t('common.quantity'),
    t('export_orders.col_order_total') . " ($currency)",
    t('export_orders.col_order_date'),
    t('export_orders.col_order_time'),
    t('common.status'),
];
$sheet_rows .= "<row r=\"{$row}\" ht=\"28\" customHeight=\"1\">";
foreach ($COLS as $i => $col) {
    $sheet_rows .= cell_s($col, $row, $headers[$i], 1);
}
$sheet_rows .= "</row>";

$row = 3;
foreach ($orders as $idx => $o) {
    $isOdd  = ($idx % 2 === 0);
    $baseS  = $isOdd ? 2 : 3;

    $order_num  = '#ORD-' . str_pad($o['id'], 5, '0', STR_PAD_LEFT);
    $cust_name  = $o['customer_name'] ?? t('export_orders.customer_not_available');
    $cust_phone = $o['customer_phone'] ?? '---';
    $govKey     = $o['governorate'] ?? '';
    $govName    = $egypt_governorates[$govKey] ?? ($govKey ? $govKey : '---');
    $address    = $o['address'] ?? '---';
    $total      = $currency . ' ' . number_format((float)$o['final_total'], $decimals);
    $date       = date('Y-m-d', strtotime($o['created_at']));
    $time       = date('h:i A', strtotime($o['created_at']));
    $status_ar  = $status_map[$o['status']] ?? $o['status'];

    $status_style_map = [
        'delivered'  => 5,
        'pending'    => 6,
        'cancelled'  => 7,
        'processing' => 8,
        'shipped'    => 9,
    ];
    $statusS = $status_style_map[$o['status']] ?? $baseS;

    $items = !empty($items_by_order[$o['id']]) ? $items_by_order[$o['id']] : [];
    $item_count = count($items) > 0 ? count($items) : 1;
    
    $start_row = $row;
    $end_row = $row + $item_count - 1;
    
    
    if ($item_count > 1) {
        $cols_to_merge = ['A','B','C','D','E','I','J','K','L'];
        foreach ($cols_to_merge as $colM) {
            $merge_ranges[] = "{$colM}{$start_row}:{$colM}{$end_row}";
        }
    }

    if (empty($items)) {
        
        $sheet_rows .= "<row r=\"{$row}\" ht=\"26\" customHeight=\"1\">";
        $sheet_rows .= cell_s('A', $row, $order_num,  4);
        $sheet_rows .= cell_s('B', $row, $cust_name,  $baseS);
        $sheet_rows .= cell_s('C', $row, $cust_phone, $baseS);
        $sheet_rows .= cell_s('D', $row, $govName,    $baseS);
        $sheet_rows .= cell_s('E', $row, $address,    $baseS);
        $sheet_rows .= cell_s('F', $row, t('export_orders.no_products_label'), $baseS);
        $sheet_rows .= cell_s('G', $row, '---',       $baseS);
        $sheet_rows .= cell_s('H', $row, '---',       $baseS);
        $sheet_rows .= cell_s('I', $row, $total,      $baseS);
        $sheet_rows .= cell_s('J', $row, $date,       $baseS);
        $sheet_rows .= cell_s('K', $row, $time,       $baseS);
        $sheet_rows .= cell_s('L', $row, $status_ar,  $statusS);
        $sheet_rows .= "</row>";
        $row++;
    } else {
        foreach ($items as $i_idx => $item) {
            $p_name = $item['prod_name'] ?? t('export_orders.product_not_available');
            $size   = (!empty($item['selected_size']) && strtolower(trim($item['selected_size'])) !== 'null') ? $item['selected_size'] : '---';
            $qty    = $item['quantity'] ?? 1;
            
            $sheet_rows .= "<row r=\"{$row}\" ht=\"26\" customHeight=\"1\">";
            
            if ($i_idx == 0) {
                
                $sheet_rows .= cell_s('A', $row, $order_num,  4);
                $sheet_rows .= cell_s('B', $row, $cust_name,  $baseS);
                $sheet_rows .= cell_s('C', $row, $cust_phone, $baseS);
                $sheet_rows .= cell_s('D', $row, $govName,    $baseS);
                $sheet_rows .= cell_s('E', $row, $address,    $baseS);
                $sheet_rows .= cell_s('F', $row, $p_name,     $baseS);
                $sheet_rows .= cell_s('G', $row, $size,       $baseS);
                $sheet_rows .= cell_s('H', $row, $qty,        $baseS);
                $sheet_rows .= cell_s('I', $row, $total,      $baseS);
                $sheet_rows .= cell_s('J', $row, $date,       $baseS);
                $sheet_rows .= cell_s('K', $row, $time,       $baseS);
                $sheet_rows .= cell_s('L', $row, $status_ar,  $statusS);
            } else {
                
                $sheet_rows .= cell_s('A', $row, '', 4);
                $sheet_rows .= cell_s('B', $row, '', $baseS);
                $sheet_rows .= cell_s('C', $row, '', $baseS);
                $sheet_rows .= cell_s('D', $row, '', $baseS);
                $sheet_rows .= cell_s('E', $row, '', $baseS);
                $sheet_rows .= cell_s('F', $row, $p_name, $baseS);
                $sheet_rows .= cell_s('G', $row, $size, $baseS);
                $sheet_rows .= cell_s('H', $row, $qty, $baseS);
                $sheet_rows .= cell_s('I', $row, '', $baseS);
                $sheet_rows .= cell_s('J', $row, '', $baseS);
                $sheet_rows .= cell_s('K', $row, '', $baseS);
                $sheet_rows .= cell_s('L', $row, '', $statusS);
            }
            $sheet_rows .= "</row>";
            $row++;
        }
    }
}


$mergeCellsXml = '';
if (!empty($merge_ranges)) {
    $mergeCellsXml .= '<mergeCells count="' . count($merge_ranges) . '">';
    foreach ($merge_ranges as $ref) {
        $mergeCellsXml .= '<mergeCell ref="' . $ref . '"/>';
    }
    $mergeCellsXml .= '</mergeCells>';
}

$col_defs = '';
foreach ($COLS as $i => $col) {
    $col_defs .= '<col min="' . ($i+1) . '" max="' . ($i+1) . '" width="' . $WIDTHS[$i] . '" customWidth="1"/>';
}

$sheet1_xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"
           xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
<sheetViews><sheetView rightToLeft="1" workbookViewId="0"/></sheetViews>
<cols>' . $col_defs . '</cols>
<sheetData>' . $sheet_rows . '</sheetData>
' . $mergeCellsXml . '
</worksheet>';

$stats_rows = '';
$stats_rows .= '<row r="1" ht="30" customHeight="1">';
$stats_rows .= cell_s('A', 1, t('common.description'),  10);
$stats_rows .= cell_s('B', 1, t('export_orders.stats_col_value'), 10);
$stats_rows .= '</row>';

$stats_data = [
    [t('export_orders.stat_total_orders'),      (int)$stats['total']],
    [t('export_orders.stat_total_revenue') . " ($currency)", $currency . ' ' . number_format((float)$stats['total_revenue'], $decimals)],
    [t('export_orders.stat_pending'),         (int)$stats['pending']],
    [t('export_orders.stat_completed'),        (int)$stats['delivered']],
    [t('export_orders.stat_cancelled'),         (int)$stats['cancelled']],
];

foreach ($stats_data as $si => $sd) {
    $srow  = $si + 2;
    $isRev = ($si === 1); 
    $sBase = $isRev ? 13 : ($si % 2 === 0 ? 11 : 12);
    $sVal  = $isRev ? 13 : ($si % 2 === 0 ? 11 : 12);
    $stats_rows .= "<row r=\"{$srow}\" ht=\"26\" customHeight=\"1\">";
    $stats_rows .= cell_s('A', $srow, $sd[0], $sBase);
    $stats_rows .= cell_s('B', $srow, $sd[1], $sVal);
    $stats_rows .= "</row>";
}

$sheet2_xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"
           xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
<sheetViews><sheetView rightToLeft="1" workbookViewId="0"/></sheetViews>
<cols>
  <col min="1" max="1" width="30" customWidth="1"/>
  <col min="2" max="2" width="24" customWidth="1"/>
</cols>
<sheetData>' . $stats_rows . '</sheetData>
</worksheet>';

$styles_xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
  <fonts count="8">
    <font><sz val="16"/><b/><color rgb="FFFFFFFF"/><name val="Arial"/></font>
    <font><sz val="10"/><b/><color rgb="FFFFFFFF"/><name val="Arial"/></font>
    <font><sz val="10"/><color rgb="FF000000"/><name val="Arial"/></font>   
    <font><sz val="10"/><b/><color rgb="FF000000"/><name val="Arial"/></font>
    <font><sz val="10"/><b/><color rgb="FF065F46"/><name val="Arial"/></font>
    <font><sz val="10"/><b/><color rgb="FF92400E"/><name val="Arial"/></font>
    <font><sz val="10"/><b/><color rgb="FF991B1B"/><name val="Arial"/></font>
    <font><sz val="11"/><b/><color rgb="FFFFFFFF"/><name val="Arial"/></font>
  </fonts>
  <fills count="13">
    <fill><patternFill patternType="none"/></fill>
    <fill><patternFill patternType="gray125"/></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FF000000"/></patternFill></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FF1F2937"/></patternFill></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FFF9FAFB"/></patternFill></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FFD1FAE5"/></patternFill></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FFFEF9C3"/></patternFill></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FFFEE2E2"/></patternFill></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FFFED7AA"/></patternFill></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FFEDE9FE"/></patternFill></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FFFFFFFF"/></patternFill></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FF374151"/></patternFill></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FFF3F4F6"/></patternFill></fill>
  </fills>
  <borders count="2">
    <border><left/><right/><top/><bottom/><diagonal/></border>
    <border>
      <left style="thin"><color rgb="FFD1D5DB"/></left>
      <right style="thin"><color rgb="FFD1D5DB"/></right>
      <top style="thin"><color rgb="FFD1D5DB"/></top>
      <bottom style="thin"><color rgb="FFD1D5DB"/></bottom>
      <diagonal/>
    </border>
  </borders>
  <cellStyleXfs count="1">
    <xf numFmtId="0" fontId="0" fillId="0" borderId="0"/>
  </cellStyleXfs>
  <cellXfs count="14">
    <xf numFmtId="0" fontId="0" fillId="2" borderId="1" xfId="0">
      <alignment horizontal="center" vertical="center" readingOrder="2"/>
    </xf>
    <xf numFmtId="0" fontId="1" fillId="3" borderId="1" xfId="0">
      <alignment horizontal="center" vertical="center" readingOrder="2"/>
    </xf>
    <xf numFmtId="0" fontId="2" fillId="10" borderId="1" xfId="0">
      <alignment horizontal="center" vertical="center" readingOrder="2"/>
    </xf>
    <xf numFmtId="0" fontId="2" fillId="4" borderId="1" xfId="0">
      <alignment horizontal="center" vertical="center" readingOrder="2"/>
    </xf>
    <xf numFmtId="0" fontId="3" fillId="10" borderId="1" xfId="0">
      <alignment horizontal="center" vertical="center" readingOrder="2"/>
    </xf>
    <xf numFmtId="0" fontId="4" fillId="5" borderId="1" xfId="0">
      <alignment horizontal="center" vertical="center" readingOrder="2"/>
    </xf>
    <xf numFmtId="0" fontId="5" fillId="6" borderId="1" xfId="0">
      <alignment horizontal="center" vertical="center" readingOrder="2"/>
    </xf>
    <xf numFmtId="0" fontId="6" fillId="7" borderId="1" xfId="0">
      <alignment horizontal="center" vertical="center" readingOrder="2"/>
    </xf>
    <xf numFmtId="0" fontId="5" fillId="8" borderId="1" xfId="0">
      <alignment horizontal="center" vertical="center" readingOrder="2"/>
    </xf>
    <xf numFmtId="0" fontId="2" fillId="9" borderId="1" xfId="0">
      <alignment horizontal="center" vertical="center" readingOrder="2"/>
    </xf>
    <xf numFmtId="0" fontId="7" fillId="11" borderId="1" xfId="0">
      <alignment horizontal="center" vertical="center" readingOrder="2"/>
    </xf>
    <xf numFmtId="0" fontId="2" fillId="10" borderId="1" xfId="0">
      <alignment horizontal="center" vertical="center" readingOrder="2"/>
    </xf>
    <xf numFmtId="0" fontId="2" fillId="12" borderId="1" xfId="0">
      <alignment horizontal="center" vertical="center" readingOrder="2"/>
    </xf>
    <xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0">
      <alignment horizontal="center" vertical="center" readingOrder="2"/>
    </xf>
  </cellXfs>
</styleSheet>';

$zip_file = tempnam(sys_get_temp_dir(), 'xlsx_');

$zip = new ZipArchive();
$zip->open($zip_file, ZipArchive::CREATE | ZipArchive::OVERWRITE);

$zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
  <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
  <Default Extension="xml"  ContentType="application/xml"/>
  <Override PartName="/xl/workbook.xml"            ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
  <Override PartName="/xl/worksheets/sheet1.xml"   ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
  <Override PartName="/xl/worksheets/sheet2.xml"   ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
  <Override PartName="/xl/styles.xml"              ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>
  <Override PartName="/xl/sharedStrings.xml"       ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>
</Types>');

$zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
</Relationships>');

$zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"
          xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
  <bookViews><workbookView activeTab="0"/></bookViews>
  <sheets>
    <sheet name="' . xe(t('nav.orders')) . '"      sheetId="1" r:id="rId1"/>
    <sheet name="' . xe(t('export_orders.stats_sheet_name')) . '"  sheetId="2" r:id="rId2"/>
  </sheets>
</workbook>');

$zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet"    Target="worksheets/sheet1.xml"/>
  <Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet"    Target="worksheets/sheet2.xml"/>
  <Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles"       Target="styles.xml"/>
  <Relationship Id="rId4" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>
</Relationships>');

$zip->addFromString('xl/worksheets/sheet1.xml', $sheet1_xml);
$zip->addFromString('xl/worksheets/sheet2.xml', $sheet2_xml);
$zip->addFromString('xl/styles.xml',             $styles_xml);
$zip->addFromString('xl/sharedStrings.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="0" uniqueCount="0"/>');

$zip->close();

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . filesize($zip_file));
header('Cache-Control: max-age=0');

readfile($zip_file);
unlink($zip_file);
exit();