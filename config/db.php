<?php

$host = "localhost";
$username = "exadu";
$password = "exadu@bisu";
$database = "student_db";  
$conn = new mysqli($host, $username, $password, $database);

// Check connection
if ($conn->connect_error) {
    die("❌ Connection failed: " . $conn->connect_error);
}

?>
