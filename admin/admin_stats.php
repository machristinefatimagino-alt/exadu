<?php
session_name('ADMINSESSID');
session_start();

if (!isset($_SESSION['role']) || $_SESSION['role'] != 'admin') {
    http_response_code(403);
    echo json_encode(['error' => 'Forbidden']);
    exit();
}

header('Content-Type: application/json');
require_once __DIR__ . '/../config/db.php';


$days = 30;
$labels = [];
$pass_data = [];
$fail_data = [];
$testfail_data = [];
$cumulative_data = [];
$running_cumulative = 0;

// determine prediction column name once
$pred_column = null;
try {
    $colres = $conn->query("SHOW COLUMNS FROM predictions");
    if ($colres) {
        while ($crow = $colres->fetch_assoc()) {
            $f = $crow['Field'];
            if (in_array($f, ['prediction', 'prediction_result'])) { $pred_column = $f; break; }
        }
    }
} catch (Exception $e) {
    // ignore
}

// Build per-day outcome counts and cumulative net:
// Pass => +1, Fail => -1, Testfail => -0.5
for ($i = $days - 1; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-{$i} days"));
    $labels[] = $d;

    $pass_count = 0;
    $fail_count = 0;
    $testfail_count = 0;

    if ($pred_column) {
        $res = $conn->query("SELECT LOWER(`" . $pred_column . "`) as p, COUNT(*) AS c FROM predictions WHERE DATE(created_at) = '" . $d . "' GROUP BY LOWER(`" . $pred_column . "`)");
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $p = $row['p'];
                $cnt = intval($row['c']);
                if (strpos($p, 'test') !== false) {
                    $testfail_count += $cnt;
                } else if (strpos($p, 'pass') !== false) {
                    $pass_count += $cnt;
                } else if (strpos($p, 'fail') !== false) {
                    $fail_count += $cnt;
                }
            }
        }
    } else {
        // fallback: total count (old behaviour)
        $res = $conn->query("SELECT COUNT(*) AS c FROM predictions WHERE DATE(created_at) = '" . $d . "'");
        $cnt = 0;
        if ($res) { $r = $res->fetch_assoc(); $cnt = intval($r['c']); }
        $pass_count = $cnt;
    }

    $daily_net = ($pass_count * 1.0) - ($fail_count * 1.0) - ($testfail_count * 0.5);
    $running_cumulative += $daily_net;

    $pass_data[] = $pass_count;
    $fail_data[] = $fail_count;
    $testfail_data[] = $testfail_count;
    $cumulative_data[] = $running_cumulative;
}

$dist_labels = [];
$dist_data = [];

if ($pred_column) {
    $dres = $conn->query("SELECT LOWER(`" . $pred_column . "`) as p, COUNT(*) AS c FROM predictions GROUP BY LOWER(`" . $pred_column . "`)");
    if ($dres) {
        while ($drow = $dres->fetch_assoc()) {
            $dist_labels[] = ucfirst($drow['p']);
            $dist_data[] = intval($drow['c']);
        }
    }
}

echo json_encode([
    'trend' => [
        'labels' => $labels,
        'pass' => $pass_data,
        'fail' => $fail_data,
        'testfail' => $testfail_data,
        'cumulative' => $cumulative_data
    ],
    'distribution' => ['labels' => $dist_labels, 'data' => $dist_data]
]);

?>
