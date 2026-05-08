<?php
session_name('USERSESSID');
session_start();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Predictor - Login</title>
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
            <!-- Brand Logo -->
            <div class="brand">
                <div class="brand-icon">🎓</div>
            </div>

            <h2>Welcome Back</h2>
            <p class="subtitle">Sign in to access your student predictor dashboard</p>

            <?php if (isset($_SESSION['register_success'])): ?>
                <div class="alert alert-success">
                    ✅ Registration successful! Please login to continue.
                </div>
                <?php unset($_SESSION['register_success']); ?>
            <?php endif; ?>

            <?php if (isset($_SESSION['logout_success'])): ?>
                <div class="alert alert-info">
                    👋 You have been logged out successfully.
                </div>
                <?php unset($_SESSION['logout_success']); ?>
            <?php endif; ?>

            <?php if (isset($_SESSION['login_error'])): ?>
                <div class="alert alert-error">
                    ❌ <?php echo $_SESSION['login_error']; ?>
                </div>
                <?php unset($_SESSION['login_error']); ?>
            <?php endif; ?>

            <form method="POST" action="login.php" id="loginForm">
                <div class="form-group">
                    <label class="form-label">Email Address</label>
                    <input type="email" name="email" placeholder="Enter your email" required>
                </div>

                <div class="form-group">
                    <label class="form-label">Password</label>
                    <input type="password" name="password" placeholder="Enter your password" required>
                </div>

                <button type="submit" name="login" class="btn btn-primary">
                    Sign In
                </button>
            </form>

            <p class="link-text">
                Don't have an account?
                <a href="register.php">Create one now</a>
            </p>
        </div>
    </div>

    <script>
        document.getElementById('loginForm').addEventListener('submit', function(e) {
            const btn = this.querySelector('button[type="submit"]');
            btn.classList.add('loading');
            btn.textContent = '';
        });
    </script>
</body>
</html>