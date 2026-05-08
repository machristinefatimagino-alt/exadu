
<?php
session_name('USERSESSID');
session_start();

if (!isset($_SESSION['role'])) {
    header("Location: ../index.php");
    exit();
}

if ($_SESSION['role'] != 'user') {
    header("Location: ../admin/dashboard.php");
    exit();
}

require_once __DIR__ . '/../config/db.php';

$user_id = isset($_SESSION['user_id']) ? intval($_SESSION['user_id']) : null;
$username = null;
if ($user_id) {
    $ures = $conn->query("SELECT username FROM users WHERE id = " . $user_id . " LIMIT 1");
    if ($ures && $ures->num_rows > 0) {
        $urow = $ures->fetch_assoc();
        $username = $urow['username'];
    }
}

$recent_preds = [];
if ($user_id) {
    $rres = $conn->query("SELECT * FROM predictions WHERE user_id = " . $user_id . " ORDER BY created_at DESC LIMIT 10");
    if ($rres) {
        while ($r = $rres->fetch_assoc()) { $recent_preds[] = $r; }
    }
}

// Normalize column names and shorten date for display
if (!empty($recent_preds)) {
    foreach ($recent_preds as $k => $row) {
        // map alternate column names
        if (!isset($row['previous_score']) && isset($row['previous_exam_score'])) {
            $recent_preds[$k]['previous_score'] = $row['previous_exam_score'];
        }
        if (!isset($row['prediction']) && isset($row['prediction_result'])) {
            $recent_preds[$k]['prediction'] = $row['prediction_result'];
        }
        // format created_at shorter: YYYY-MM-DD HH:MM
        if (!empty($row['created_at'])) {
            $ts = strtotime($row['created_at']);
            if ($ts !== false) {
                $recent_preds[$k]['created_at_formatted'] = date('Y-m-d H:i', $ts);
            } else {
                $recent_preds[$k]['created_at_formatted'] = $row['created_at'];
            }
        } else {
            $recent_preds[$k]['created_at_formatted'] = '-';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Student Predictor</title>
    <link rel="stylesheet" href="../assets/style.css">
    <link rel="icon" href="../img/predex.png" type="image/png">
</head>
<body>

    <header class="top-nav">
        <div class="nav-inner">
            <div class="top-brand">
                <img src="../img/predex.png" alt="PREDEX logo">
                <span>PREDEX</span>
            </div>

            <div class="nav-actions">
                <?php if (isset($_SESSION['user_id'])): ?>
                    <a href="../logout.php" class="btn btn-logout">Logout</a>
                <?php else: ?>
                    <a href="../index.php" class="btn btn-secondary">Login</a>
                    <a href="../register.php" class="btn btn-secondary">Register</a>
                <?php endif; ?>
            </div>
        </div>
    </header>

    <main class="page">
        <div class="page-header">
            <div>
                <div class="title">Student Predictor</div>
                <div class="subtitle">Enter study hours and previous score to predict pass/fail</div>
            </div>
            <div class="user-welcome" style="color:rgba(255,255,255,0.9);">
                <?php if ($username): ?>
                    Hello, <?php echo htmlspecialchars($username); ?>
                <?php endif; ?>
            </div>
        </div>

        <div class="main-grid">
            <section class="form-panel panel">
                <form id="predictForm" onsubmit="event.preventDefault(); predict();">
                    <div class="form-group">
                        <label class="form-label">Study Hours (per day)</label>
                        <input type="number" step="any" id="hours" placeholder="e.g. 3.5" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Previous Exam Score (%)</label>
                        <input type="number" step="any" id="score" placeholder="e.g. 72" required>
                    </div>

                    <button id="predictBtn" class="btn btn-primary" type="submit">Predict</button>
                    <div id="alerts"></div>
                    <div id="result" class="mt-20"></div>
                </form>
            </section>

            <aside class="history-panel panel">
                <div class="title" style="margin-bottom:12px;color:white;font-weight:600;">Your Recent Predictions</div>

                <?php if (!empty($recent_preds)): ?>
                    <div class="data-table">
                        <table>
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Date</th>
                                    <th>Study Hours</th>
                                    <th>Prev. Score</th>
                                    <th>Prediction</th>
                                </tr>
                            </thead>
                            <tbody id="historyBody">
                            <?php $i = 1; foreach ($recent_preds as $r): ?>
                                    <tr>
                                        <td><?php echo $i++; ?></td>
                                        <td><?php echo htmlspecialchars(!empty($r['created_at_formatted']) ? $r['created_at_formatted'] : ($r['created_at'] ?? '-')); ?></td>
                                        <td><?php echo htmlspecialchars(isset($r['study_hours']) && $r['study_hours'] !== null ? $r['study_hours'] : '-'); ?></td>
                                        <td><?php echo htmlspecialchars(isset($r['previous_score']) && $r['previous_score'] !== null ? $r['previous_score'] : '-'); ?></td>
                                        <td><?php echo htmlspecialchars(!empty($r['prediction']) ? $r['prediction'] : '-'); ?></td>
                                    </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="alert alert-info">No predictions yet — make your first prediction to see it here.</div>
                <?php endif; ?>
            </aside>
        </div>
    </main>

    <script>
    function prependHistoryRow(prediction, hours, score) {
        const tbody = document.getElementById('historyBody');
        if (!tbody) return;

        // increment existing indexes
        const rows = tbody.querySelectorAll('tr');
        rows.forEach(r => {
            const first = r.querySelector('td');
            if (first) {
                const n = parseInt(first.innerText) || 0;
                first.innerText = n + 1;
            }
        });

        const tr = document.createElement('tr');
        const now = new Date();
        const dateStr = now.toLocaleString();

        tr.innerHTML = `
            <td>1</td>
            <td>${dateStr}</td>
            <td>${hours}</td>
            <td>${score}</td>
            <td>${prediction}</td>
        `;

        if (tbody.firstChild) {
            tbody.insertBefore(tr, tbody.firstChild);
        } else {
            tbody.appendChild(tr);
        }

        // keep max 10 rows
        const allRows = tbody.querySelectorAll('tr');
        if (allRows.length > 10) {
            tbody.removeChild(tbody.lastChild);
        }
    }

    async function predict() {
        const btn = document.getElementById('predictBtn');
        const alerts = document.getElementById('alerts');
        const resultEl = document.getElementById('result');
        alerts.innerHTML = '';
        resultEl.innerHTML = '';

        const hours = parseFloat(document.getElementById('hours').value);
        const score = parseFloat(document.getElementById('score').value);

        if (isNaN(hours) || isNaN(score)) {
            alerts.innerHTML = '<div class="alert alert-error">Please enter valid numbers for both fields.</div>';
            return;
        }

        btn.classList.add('loading');
        btn.disabled = true;

        try {
            const res = await fetch('../api/predict.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ study_hours: hours, previous_score: score })
            });

            const data = await res.json();

            if (!res.ok) {
                alerts.innerHTML = '<div class="alert alert-error">' + (data.error || 'Prediction failed') + '</div>';
            } else if (data.prediction) {
                const passed = data.prediction.toLowerCase() === 'pass';
                resultEl.innerHTML = `
                    <div class="prediction-result">
                        <div class="result-icon ${passed ? 'pass' : 'fail'}">${passed ? '✅' : '❌'}</div>
                        <div class="result-text">${data.prediction}</div>
                        <div class="result-details">Based on study hours: ${hours} and previous score: ${score}</div>
                    </div>
                `;

                // only update history table if the server persisted the prediction
                if (data.saved) {
                    prependHistoryRow(data.prediction, hours, score);
                } else {
                    alerts.innerHTML = '<div class="alert alert-info">Prediction shown but not saved to your account (session may have expired).</div>';
                }
            } else {
                alerts.innerHTML = '<div class="alert alert-error">Unexpected response from server.</div>';
            }

        } catch (err) {
            alerts.innerHTML = '<div class="alert alert-error">Error: ' + err.message + '</div>';
        } finally {
            btn.classList.remove('loading');
            btn.disabled = false;
        }
    }
    </script>

</body>
</html>