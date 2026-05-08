<?php
require_once __DIR__ . '/../config/db.php';

$res = $conn->query("SELECT id, username, email FROM users ORDER BY id LIMIT 10");
if ($res) {
    $rows = [];
    while ($r = $res->fetch_assoc()) { $rows[] = $r; }
    echo json_encode($rows, JSON_PRETTY_PRINT);
} else {
    echo "Query failed: " . $conn->error . "\n";
}
