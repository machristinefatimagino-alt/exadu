<?php
require_once __DIR__ . '/../config/db.php';

$cols = [];
$res = $conn->query("SHOW COLUMNS FROM predictions");
if ($res) {
    while ($r = $res->fetch_assoc()) { $cols[] = $r['Field']; }
}
echo "COLUMNS:\n";
echo implode(", ", $cols) . "\n\n";

$res = $conn->query("SELECT * FROM predictions ORDER BY created_at DESC LIMIT 20");
if ($res) {
    $rows = [];
    while ($r = $res->fetch_assoc()) { $rows[] = $r; }
    echo json_encode($rows, JSON_PRETTY_PRINT);
} else {
    echo "Query failed: " . $conn->error . "\n";
}
