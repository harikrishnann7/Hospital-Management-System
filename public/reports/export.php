<?php
declare(strict_types=1);

require __DIR__.'/bootstrap.php';

$type = is_string($_GET['type']??null)
    ? $_GET['type'] : '';

if (!isset($reportQueries[$type])) {
    http_response_code(403);
    exit('Report unavailable.');
}

$rows = reportRows($type);

$filename = 'HMS-'.$type.'-'.date('Ymd').'.csv';

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="'.$filename.'"');
header('X-Content-Type-Options: nosniff');

$output = fopen('php://output','w');

fwrite($output,"\xEF\xBB\xBF");

if ($rows) {

    fputcsv($output,array_keys($rows[0]),',','"','');

    foreach ($rows as $row) {

        $safe = [];

        foreach ($row as $value) {

            $value = (string)$value;

            if (preg_match('/^[\s]*[=+\-@]/u',$value)
                && !is_numeric($value)) {
                $value = "'".$value;
            }

            $safe[] = $value;
        }

        fputcsv($output,$safe,',','"','');
    }

} else {
    fputcsv($output,['No records available'],',','"','');
}

fclose($output);
exit;
