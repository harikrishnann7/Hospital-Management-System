<?php
declare(strict_types=1);

require __DIR__.'/bootstrap.php';

$finance = reportRows('financial')[0];

$selected = is_string($_GET['report']??null)
    ? $_GET['report'] : 'all';

if ($selected!=='all' && !isset($reportQueries[$selected])) {
    http_response_code(403);
    exit('Report unavailable.');
}

$rate = (float)$finance['billed']>0
    ? (float)$finance['collected']/
      (float)$finance['billed']*100
    : 0;

$sections = [
    'revenue'=>'Monthly Payment Collections',
    'payment_methods'=>'Payment Method Distribution',
    'invoice_status'=>'Invoice Status'
];

if ($role==='admin') {

    $sections += [
        'appointments'=>'Appointment Status',
        'doctors'=>'Doctor Activity',
        'departments'=>'Department Distribution',
        'patients'=>'Monthly Patient Registrations',
        'doctor_status'=>'Doctor Account Status'
    ];
}

$chartFields = [
    'revenue'=>'revenue',
    'payment_methods'=>'collected',
    'invoice_status'=>'total',
    'appointments'=>'total',
    'doctors'=>'appointments',
    'departments'=>'doctors',
    'patients'=>'registrations',
    'doctor_status'=>'total'
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Reports & Analytics | HMS</title>
<link rel="stylesheet" href="/assets/css/hms.css">

<style>
.report-grid {
    display:grid;
    grid-template-columns:repeat(auto-fit,minmax(min(100%,420px),1fr));
    gap:22px;
    margin-top:25px;
}
.report-card {
    min-width:0;
    padding:24px;
}
.report-heading {
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:10px;
    flex-wrap:wrap;
    margin-bottom:20px;
}
.report-heading h2 {
    font-size:19px;
    margin:0;
}
.chart-row {
    margin:16px 0;
}
.chart-label {
    display:flex;
    justify-content:space-between;
    gap:12px;
    font-size:14px;
    margin-bottom:7px;
}
.chart-track {
    background:#e2e8f0;
    height:14px;
    border-radius:6px;
    overflow:hidden;
}
.chart-fill {
    background:linear-gradient(90deg,#176b87,#14b8a6);
    height:100%;
    border-radius:6px;
}
.report-toolbar {
    display:flex;
    align-items:center;
    justify-content:space-between;
    flex-wrap:wrap;
    gap:12px;
    margin:25px 0;
}
.report-toolbar select {
    padding:12px;
    border:1px solid #cbd5e1;
    border-radius:8px;
    font:inherit;
}
.report-note {
    color:#64748b;
    font-size:13px;
}
@media print {
    .hms-global-nav,.hms-breadcrumb,.no-print {
        display:none!important;
    }
    body {background:white}
    .report-grid {display:block}
    .report-card {
        break-inside:avoid;
        margin-bottom:20px;
        box-shadow:none;
    }
    .chart-fill {
        print-color-adjust:exact;
        -webkit-print-color-adjust:exact;
    }
}
</style>
</head>
<body>

<?php require '/var/www/hms/app/views/navigation.php'; ?>

<main class="hms-content">

<section class="welcome-banner">
<h1>Reports &amp; Analytics</h1>
<p>Live hospital operations and financial reporting.</p>
<p>Data source: Amazon RDS MySQL</p>
</section>

<div class="report-toolbar no-print">

<form method="GET">

<select name="report" onchange="this.form.submit()">

<option value="all">All Reports</option>

<?php foreach ($sections as $key=>$heading): ?>

<option value="<?= e($key) ?>"
<?= $selected===$key?'selected':'' ?>>

<?= e($heading) ?>

</option>

<?php endforeach; ?>

</select>

</form>

<div style="display:flex;gap:10px;flex-wrap:wrap">

<button class="hms-btn" onclick="window.print()">
Print Report
</button>

<a class="hms-btn hms-btn-secondary"
href="/reports/index.php">
Refresh
</a>

</div>
</div>

<?php if ($selected==='all'): ?>

<?php if ($role==='admin'): ?>

<h2 class="section-title">Hospital Overview</h2>

<div class="stats-grid">

<?php foreach (reportRows('overview') as $stat): ?>

<div class="stat-card">
<div class="stat-label"><?= e($stat['module']) ?></div>
<div class="stat-number blue">
<?= (int)$stat['total'] ?>
</div>
</div>

<?php endforeach; ?>

</div>

<?php endif; ?>

<h2 class="section-title">Financial Performance</h2>

<div class="stats-grid">

<?php foreach ([
    'Total Billed'=>reportMoney($finance['billed']),
    'Total Collected'=>reportMoney($finance['collected']),
    'Outstanding Balance'=>reportMoney($finance['outstanding']),
    'Collection Rate'=>number_format($rate,1).'%',
    'Active Invoices'=>(string)$finance['invoices']
] as $name=>$value): ?>

<div class="stat-card">
<div class="stat-label"><?= e($name) ?></div>
<div class="stat-number"><?= e($value) ?></div>
</div>

<?php endforeach; ?>

</div>

<div class="no-print" style="margin:15px 0">

<a class="hms-btn"
href="/reports/export.php?type=financial">
Export Financial Summary
</a>

<?php if ($role==='admin'): ?>

<a class="hms-btn hms-btn-secondary"
href="/reports/export.php?type=overview">
Export Hospital Overview
</a>

<?php endif; ?>

</div>

<?php endif; ?>

<div class="report-grid">

<?php foreach ($sections as $key=>$heading):

if ($selected!=='all' && $selected!==$key) {
    continue;
}

$rows = reportRows($key);
$field = $chartFields[$key];

$maximum = 1;

foreach ($rows as $reportRow) {
    $maximum = max(
        $maximum,
        (float)$reportRow[$field]
    );
}
?>

<section class="hms-card report-card">

<div class="report-heading">

<h2><?= e($heading) ?></h2>

<a class="hms-btn hms-btn-secondary no-print"
href="/reports/export.php?type=<?= e($key) ?>">
CSV
</a>

</div>

<?php if (!$rows): ?>

<p class="report-note">No records available.</p>

<?php else: ?>

<?php foreach ($rows as $reportRow):

$label = (string)reset($reportRow);
$value = (float)$reportRow[$field];

$width = max(0,min(100,$value/$maximum*100));

$isMoney = in_array(
    $field,['revenue','collected'],true
);
?>

<div class="chart-row">

<div class="chart-label">

<span><?= e(ucwords(str_replace('_',' ',$label))) ?></span>

<strong>
<?= $isMoney
    ? reportMoney($value)
    : number_format($value,0) ?>
</strong>

</div>

<div class="chart-track">
<div class="chart-fill"
style="width:<?= $width ?>%">
</div>
</div>

</div>

<?php endforeach; ?>

<div class="table-wrapper" style="margin-top:25px">

<table class="hms-table">

<thead>
<tr>

<?php foreach (array_keys($rows[0]) as $column): ?>

<th><?= e(reportTitle($column)) ?></th>

<?php endforeach; ?>

</tr>
</thead>

<tbody>

<?php foreach ($rows as $reportRow): ?>

<tr>

<?php foreach ($reportRow as $column=>$value): ?>

<td>
<?= in_array($column,['revenue','collected'],true)
    ? reportMoney($value)
    : e((string)$value) ?>
</td>

<?php endforeach; ?>

</tr>

<?php endforeach; ?>

</tbody>
</table>

</div>

<?php endif; ?>

<?php if ($key==='doctors'): ?>
<p class="report-note">
Appointment counts measure activity, not clinical quality.
</p>
<?php endif; ?>

<?php if (in_array($key,['revenue','patients'],true)): ?>
<p class="report-note">
Latest 12 months containing records.
</p>
<?php endif; ?>

</section>

<?php endforeach; ?>

</div>

<p class="report-note">
Generated: <?= e(date('d M Y H:i:s T')) ?>
</p>

<footer class="hms-footer">
Hospital Management System &copy; 2026 Harikrishnan S
</footer>

</main>
</body>
</html>
