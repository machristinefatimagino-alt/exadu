<?php
include "config/db.php";

if (isset($_POST['login'])) {

    $email = $_POST['email'];
    $password = $_POST['password'];

    $sql = "SELECT * FROM users WHERE email='$email'";
    $result = $conn->query($sql);

    if ($result->num_rows > 0) {

        $row = $result->fetch_assoc();

        if (password_verify($password, $row['password'])) {

            // Set session name based on role so admin and user sessions can coexist in the same browser
            if ($row['role'] === 'admin') {
                session_name('ADMINSESSID');
            } else {
                session_name('USERSESSID');
            }
            session_start();

            $_SESSION['user_id'] = $row['id'];
            $_SESSION['role'] = $row['role'];

            // ROLE CHECK
            if ($row['role'] == 'admin') {
                header("Location: admin/dashboard.php");
            } else {
                header("Location: user/home.php");
            }

        } else {
            echo "❌ Wrong password";
        }

    } else {
        echo "❌ Email not found";
    }
}
?>