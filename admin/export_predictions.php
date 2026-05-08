<?php
session_name('ADMINSESSID');
session_start();

if (!isset($_SESSION['role']) || $_SESSION['role'] != 'admin') {
    header('HTTP/1.1 403 Forbidden');
    echo 'Forbidden';
    exit();
}

require_once __DIR__ . '/../config/db.php';

// detect if predictions.prediction column exists
$has_prediction_col = false;
try {
    $colres = $conn->query("SHOW COLUMNS FROM predictions LIKE 'prediction'");
    if ($colres && $colres->num_rows > 0) { $has_prediction_col = true; }
} catch (Exception $e) {
    $has_prediction_col = false;
}

$q = isset($_GET['q']) ? trim($_GET['q']) : '';
$start = isset($_GET['start']) ? trim($_GET['start']) : '';
$end = isset($_GET['end']) ? trim($_GET['end']) : '';
$prediction = isset($_GET['prediction']) ? trim($_GET['prediction']) : '';

$conditions = [];
if ($q !== '') {
    $q_esc = $conn->real_escape_string($q);
    $conditions[] = "(username LIKE '%" . $q_esc . "%' OR email LIKE '%" . $q_esc . "%')";
}
if ($has_prediction_col && $prediction !== '' && in_array(strtolower($prediction), ['pass','fail'])) {
    $p_esc = $conn->real_escape_string($prediction);
    $conditions[] = "LOWER(prediction) = '" . strtolower($p_esc) . "'";
}
if ($start !== '') {
    $s_esc = $conn->real_escape_string($start);
    $conditions[] = "DATE(created_at) >= '" . $s_esc . "'";
}
if ($end !== '') {
    $e_esc = $conn->real_escape_string($end);
    $conditions[] = "DATE(created_at) <= '" . $e_esc . "'";
}

$where = '';
if (!empty($conditions)) { $where = 'WHERE ' . implode(' AND ', $conditions); }

// build select list depending on whether prediction column exists
if ($has_prediction_col) {
    $select_list = 'id, user_id, username, email, study_hours, previous_score, prediction, created_at';
    $csv_header = ['id','user_id','username','email','study_hours','previous_score','prediction','created_at'];
} else {
    $select_list = 'id, user_id, username, email, study_hours, previous_score, created_at';
    $csv_header = ['id','user_id','username','email','study_hours','previous_score','created_at'];
}

$sql = "SELECT " . $select_list . " FROM predictions " . $where . " ORDER BY created_at DESC";
$res = $conn->query($sql);

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=predictions_export_' . date('Ymd_His') . '.csv');

$out = fopen('php://output', 'w');
fputcsv($out, $csv_header);

if ($res && $res->num_rows > 0) {
    while ($row = $res->fetch_assoc()) {
        if ($has_prediction_col) {
            fputcsv($out, [
                $row['id'], $row['user_id'], $row['username'], $row['email'], $row['study_hours'], $row['previous_score'], $row['prediction'], $row['created_at']
            ]);
        } else {
            fputcsv($out, [
                $row['id'], $row['user_id'], $row['username'], $row['email'], $row['study_hours'], $row['previous_score'], $row['created_at']
            ]);
        }
    }
}

fclose($out);
exit();
