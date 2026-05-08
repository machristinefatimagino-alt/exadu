<?php
session_name('USERSESSID');
session_start();
include "config/db.php";

$alert = '';

if (isset($_POST['register'])) {
    $lastname = $_POST['lastname'];
    $firstname = $_POST['firstname'];
    $middlename = $_POST['middlename'];
    $gender = $_POST['gender'];
    $birthdate = $_POST['birthdate'];
    $email = $_POST['email'];
    $username = $_POST['username'];
    $password = $_POST['password'];
    $confirm = $_POST['confirm_password'];

    if ($password !== $confirm) {
        $alert = '<div class="alert alert-error">❌ Passwords do not match</div>';
    } else {
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);

        $sql = "INSERT INTO users 
        (lastname, firstname, middlename, gender, birthdate, email, username, password)
        VALUES 
        ('$lastname', '$firstname', '$middlename', '$gender', '$birthdate', '$email', '$username', '$hashed_password')";

        if ($conn->query($sql)) {
            $alert = '<div class="alert alert-success">✅ Registered successfully</div>';
        } else {
            $alert = '<div class="alert alert-error">❌ Error: ' . $conn->error . '</div>';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Predictor - Register</title>
    <link rel="stylesheet" href="assets/style.css">
    <link rel="icon" href="img/predex.png" type="image/png">
</head>
<body>

    <header class="top-nav">
        <div class="nav-inner">
            <div class="top-brand">
                <img src="img/predex.png" alt="PREDEX logo">
                <span>PREDEX</span>
            </div>

            <div class="nav-actions">
                <?php if (isset($_SESSION['user_id'])): ?>
                    <a href="logout.php" class="btn btn-logout">Logout</a>
                <?php else: ?>
                    <a href="index.php" class="btn btn-secondary">Login</a>
                    <a href="register.php" class="btn btn-secondary">Register</a>
                <?php endif; ?>
            </div>
        </div>
    </header>

    <div class="container">
        <div class="card">
            <div class="brand">
                <div class="brand-icon">🎓</div>
            </div>

            <h2>Create Account</h2>
            <p class="subtitle">Create an account to access the student predictor</p>

            <?php echo $alert; ?>

            <form method="POST" action="register.php" id="registerForm">
                <div class="form-group">
                    <label class="form-label">Last Name</label>
                    <input type="text" name="lastname" placeholder="Last Name" required>
                </div>

                <div class="form-group">
                    <label class="form-label">First Name</label>
                    <input type="text" name="firstname" placeholder="First Name" required>
                </div>

                <div class="form-group">
                    <label class="form-label">Middle Name</label>
                    <input type="text" name="middlename" placeholder="Middle Name">
                </div>

                <div class="form-group">
                    <label class="form-label">Gender</label>
                    <select name="gender" required>
                        <option value="">Select Gender</option>
                        <option>Male</option>
                        <option>Female</option>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label">Birthdate</label>
                    <input type="date" name="birthdate" required>
                </div>

                <div class="form-group">
                    <label class="form-label">Email Address</label>
                    <input type="email" name="email" placeholder="Email" required>
                </div>

                <div class="form-group">
                    <label class="form-label">Username</label>
                    <input type="text" name="username" placeholder="Username" required>
                </div>

                <div class="form-group">
                    <label class="form-label">Password</label>
                    <input type="password" name="password" placeholder="Password" required>
                </div>

                <div class="form-group">
                    <label class="form-label">Confirm Password</label>
                    <input type="password" name="confirm_password" placeholder="Confirm Password" required>
                </div>

                <button type="submit" name="register" class="btn btn-primary">Register</button>
            </form>

            <p class="link-text">
                Already have an account?
                <a href="index.php">Login here</a>
            </p>
        </div>
    </div>

    <script>
        document.getElementById('registerForm').addEventListener('submit', function(e) {
            const btn = this.querySelector('button[type="submit"]');
            btn.classList.add('loading');
            btn.textContent = '';
        });
    </script>
</body>
</html>