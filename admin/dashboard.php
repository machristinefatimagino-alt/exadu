<?php
// use a dedicated admin session name so admin sessions don't collide with user sessions in the same browser
session_name('ADMINSESSID');
session_start();

if (!isset($_SESSION['role']) || $_SESSION['role'] != 'admin') {
    header("Location: ../index.php");
    exit();
}

require_once __DIR__ . '/../config/db.php';
// Ensure predictions table exists (safe to run)
$create_sql = "CREATE TABLE IF NOT EXISTS predictions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL,
    username VARCHAR(100) NULL,
    email VARCHAR(150) NULL,
    study_hours DOUBLE,
    previous_score DOUBLE,
    prediction VARCHAR(20),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
$conn->query($create_sql);

// Stats
$users_count = 0;
$res = $conn->query("SELECT COUNT(*) AS c FROM users");
if ($res) { $row = $res->fetch_assoc(); $users_count = intval($row['c']); }

$pred_count = 0;
$res = $conn->query("SELECT COUNT(*) AS c FROM predictions");
if ($res) { $row = $res->fetch_assoc(); $pred_count = intval($row['c']); }

$pred_col = null;
$prev_col = null;
try {
    $colres = $conn->query("SHOW COLUMNS FROM predictions");
    if ($colres) {
        while ($crow = $colres->fetch_assoc()) {
            $f = $crow['Field'];
            if (in_array($f, ['prediction', 'prediction_result'])) { $pred_col = $f; }
            if (in_array($f, ['previous_score', 'previous_exam_score'])) { $prev_col = $f; }
        }
    }
} catch (Exception $e) {
    // ignore
}

$pass_count = 0;
if ($pred_col) {
    $res = $conn->query("SELECT COUNT(*) AS c FROM predictions WHERE LOWER(`" . $pred_col . "`) = 'pass'");
    if ($res) { $row = $res->fetch_assoc(); $pass_count = intval($row['c']); }
}

$pass_rate = $pred_count ? round(($pass_count / $pred_count) * 100, 1) : 0;

$active_today = 0;
$res = $conn->query("SELECT COUNT(DISTINCT user_id) AS c FROM predictions WHERE DATE(created_at) = CURDATE()");
if ($res) { $row = $res->fetch_assoc(); $active_today = intval($row['c']); }

// Recent predictions preview (safe even if prediction column missing)
$recent = [];
$rres = $conn->query("SELECT * FROM predictions ORDER BY created_at DESC LIMIT 10");
if ($rres) {
    while ($r = $rres->fetch_assoc()) {
        // normalize column names to expected keys for display
        if (!isset($r['prediction']) && isset($r['prediction_result'])) { $r['prediction'] = $r['prediction_result']; }
        if (!isset($r['previous_score']) && isset($r['previous_exam_score'])) { $r['previous_score'] = $r['previous_exam_score']; }
        if (!isset($r['username'])) {
            if (isset($r['user_id']) && $r['user_id']) { $r['username'] = 'User#' . $r['user_id']; }
            else { $r['username'] = null; }
        }
        $recent[] = $r;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>PREDEX - Admin Dashboard</title>
    <link rel="stylesheet" href="../assets/style.css">
    <link rel="icon" href="../img/predex.png" type="image/png">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>

    <header class="top-nav">
        <div class="nav-inner">
            <div class="top-brand">
                <img src="../img/predex.png" alt="PREDEX logo">
                <span>PREDEX</span>
            </div>

            <div class="nav-actions">
                <a href="export_predictions.php" class="btn btn-secondary">Export CSV</a>
                <a href="../logout.php" class="btn btn-logout">Logout</a>
            </div>
        </div>
    </header>

    <main class="page">
        <div class="page-header">
            <div>
                <div class="title">Admin Dashboard</div>
                <div class="subtitle">Overview of users and predictions</div>
            </div>
            <div class="user-welcome" style="color:rgba(255,255,255,0.9);">Welcome, Admin</div>
        </div>

        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon">👥</div>
                <div class="stat-value"><?php echo $users_count; ?></div>
                <div class="stat-label">Users</div>
            </div>

            <div class="stat-card">
                <div class="stat-icon">📊</div>
                <div class="stat-value"><?php echo $pred_count; ?></div>
                <div class="stat-label">Predictions</div>
            </div>

            <div class="stat-card">
                <div class="stat-icon">✅</div>
                <div class="stat-value"><?php echo $pass_rate; ?>%</div>
                <div class="stat-label">Pass Rate</div>
            </div>

            <div class="stat-card">
                <div class="stat-icon">📅</div>
                <div class="stat-value"><?php echo $active_today; ?></div>
                <div class="stat-label">Active Today</div>
            </div>
        </div>

        <div style="display:flex;align-items:center;justify-content:flex-end;gap:12px;margin-bottom:8px;">
            <button id="autoRefreshToggle" class="btn btn-secondary" style="width:auto;padding:8px 12px;">Auto-refresh: Off</button>
            <span id="lastUpdated" style="color:rgba(255,255,255,0.7);font-size:13px;"></span>
        </div>

        <div class="chart-row">
            <div class="chart-card">
                <div style="font-weight:700;color:white;margin-bottom:8px;">Predictions (Last 30 days)</div>
                <canvas id="trendChart"></canvas>
            </div>

            <div class="chart-card">
                <div style="font-weight:700;color:white;margin-bottom:8px;">Pass / Fail</div>
                <div id="distSummary" style="display:flex;gap:12px;align-items:center;margin-bottom:8px;color:white;font-size:14px;"></div>
                <canvas id="distChart"></canvas>
            </div>
        </div>

        <div style="margin-top:22px;">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:8px;">
                <div style="color:rgba(255,255,255,0.9);font-weight:600;">Recent Predictions</div>
            </div>

            <?php if (!empty($recent)): ?>
                <div class="data-table">
                    <table>
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Date</th>
                                <th>User</th>
                                <th>Study Hours</th>
                                <th>Prev. Score</th>
                                <th>Prediction</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $i=1; foreach($recent as $r): ?>
                            <tr>
                                <td><?php echo $i++; ?></td>
                                <td><?php echo htmlspecialchars($r['created_at'] ?: '-'); ?></td>
                                <td><?php echo htmlspecialchars($r['username'] ?: 'Guest'); ?></td>
                                <td><?php echo htmlspecialchars(isset($r['study_hours']) && $r['study_hours'] !== null ? $r['study_hours'] : '-'); ?></td>
                                <td><?php echo htmlspecialchars(isset($r['previous_score']) && $r['previous_score'] !== null ? $r['previous_score'] : '-'); ?></td>
                                <td><?php echo htmlspecialchars(!empty($r['prediction']) ? $r['prediction'] : '-'); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="alert alert-info">No recent predictions.</div>
            <?php endif; ?>
        </div>

    </main>

    <script>
    // Fetch stats for charts
    async function loadStats() {
        try {
            const res = await fetch('admin_stats.php', { credentials: 'same-origin' });
            const json = await res.json();

            // Trend and distribution chart rendering + auto-refresh support
            const trendCtx = document.getElementById('trendChart').getContext('2d');
            const distCtx = document.getElementById('distChart').getContext('2d');

            // Keep chart instances global so we can update them on refresh
            if (typeof window.trendChartGlobal === 'undefined') window.trendChartGlobal = null;
            if (typeof window.distChartGlobal === 'undefined') window.distChartGlobal = null;

            function renderCharts(json) {
                // Trend chart: three series for Pass / Fail / Testfail
                const labels = json.trend.labels || [];
                const passData = Array.isArray(json.trend.pass) ? json.trend.pass : new Array(labels.length).fill(0);
                const failData = Array.isArray(json.trend.fail) ? json.trend.fail : new Array(labels.length).fill(0);
                const testData = Array.isArray(json.trend.testfail) ? json.trend.testfail : new Array(labels.length).fill(0);
                const cumulativeData = Array.isArray(json.trend.cumulative) ? json.trend.cumulative : new Array(labels.length).fill(0);
                const trendData = {
                    labels: labels,
                    datasets: [
                        {
                            label: 'Pass',
                            data: passData,
                            borderColor: '#10b981',
                            backgroundColor: 'rgba(16,185,129,0.12)',
                            tension: 0.25,
                            fill: false,
                            borderWidth: 2,
                            pointRadius: 2,
                            pointHoverRadius: 4,
                            pointBackgroundColor: '#10b981',
                            yAxisID: 'y'
                        },
                        {
                            label: 'Fail',
                            data: failData,
                            borderColor: '#ef4444',
                            backgroundColor: 'rgba(239,68,68,0.08)',
                            tension: 0.25,
                            fill: false,
                            borderDash: [8, 4],
                            borderWidth: 2,
                            pointRadius: 2,
                            pointHoverRadius: 4,
                            pointBackgroundColor: '#ef4444',
                            yAxisID: 'y'
                        },
                        {
                            label: 'Testfail',
                            data: testData,
                            borderColor: '#f59e0b',
                            backgroundColor: 'rgba(245,158,11,0.08)',
                            tension: 0.25,
                            fill: false,
                            borderDash: [3, 3],
                            borderWidth: 2,
                            pointRadius: 2,
                            pointHoverRadius: 4,
                            pointBackgroundColor: '#f59e0b',
                            yAxisID: 'y'
                        },
                        {
                            label: 'Cumulative Net',
                            data: cumulativeData,
                            borderColor: '#059669',
                            backgroundColor: 'rgba(5,150,105,0.06)',
                            tension: 0.2,
                            fill: false,
                            borderDash: [10, 6],
                            borderWidth: 3,
                            pointRadius: 3,
                            pointHoverRadius: 5,
                            pointBackgroundColor: '#059669',
                            pointBorderColor: '#ffffff',
                            pointBorderWidth: 1,
                            yAxisID: 'yCumulative'
                        }
                    ]
                };

                const trendOptions = {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { labels: { color: 'white' } },
                        tooltip: {
                            titleColor: 'white',
                            bodyColor: 'white',
                            callbacks: {
                                afterBody: function(tooltipItems) {
                                    if (!tooltipItems || tooltipItems.length === 0) return '';
                                    const dataIndex = tooltipItems[0].dataIndex;
                                    const cumulativeValue = cumulativeData[dataIndex] ?? 0;
                                    return `Cumulative Net: ${cumulativeValue}`;
                                }
                            }
                        }
                    },
                    scales: {
                        x: { ticks: { color: 'white' }, grid: { color: 'rgba(255,255,255,0.06)' } },
                        y: {
                            position: 'left',
                            ticks: { color: 'white' },
                            title: { display: true, text: 'Daily Count', color: 'white' },
                            grid: { color: 'rgba(255,255,255,0.06)' }
                        },
                        yCumulative: {
                            position: 'right',
                            ticks: { color: '#c4b5fd' },
                            title: { display: true, text: 'Cumulative Net', color: '#c4b5fd' },
                            grid: { drawOnChartArea: false }
                        }
                    }
                };

                if (!window.trendChartGlobal) {
                    window.trendChartGlobal = new Chart(trendCtx, { type: 'line', data: trendData, options: trendOptions });
                } else {
                    // Recreate chart to ensure the datasets match exactly
                    try { window.trendChartGlobal.destroy(); } catch (e) {}
                    window.trendChartGlobal = new Chart(trendCtx, { type: 'line', data: trendData, options: trendOptions });
                }

                // Distribution chart - map labels to colors: test->yellow, pass->green, fail->red
                const labelToColor = (label) => {
                    const l = (label || '').toString().toLowerCase();
                    if (l.includes('test')) return '#f59e0b';
                    if (l.includes('pass')) return '#10b981';
                    if (l.includes('fail')) return '#ef4444';
                    return '#9ca3af';
                };

                const bgColors = Array.isArray(json.distribution.labels) ? json.distribution.labels.map(labelToColor) : [];

                const distData = {
                    labels: json.distribution.labels,
                    datasets: [{ data: json.distribution.data, backgroundColor: bgColors }]
                };

                const distOptions = { responsive: true, maintainAspectRatio: false, plugins: { legend: { labels: { color: 'white' } }, tooltip: { titleColor: 'white', bodyColor: 'white' } } };

                if (!window.distChartGlobal) {
                    window.distChartGlobal = new Chart(distCtx, { type: 'doughnut', data: distData, options: distOptions });
                } else {
                    window.distChartGlobal.data.labels = distData.labels;
                    window.distChartGlobal.data.datasets[0].data = distData.datasets[0].data;
                    window.distChartGlobal.data.datasets[0].backgroundColor = distData.datasets[0].backgroundColor;
                    window.distChartGlobal.update();
                }

                // Populate pass/fail summary
                const distSummary = document.getElementById('distSummary');
                distSummary.innerHTML = '';
                if (Array.isArray(json.distribution.labels) && json.distribution.labels.length > 0) {
                    for (let i = 0; i < json.distribution.labels.length; i++) {
                        const label = json.distribution.labels[i] || 'Unknown';
                        const value = (json.distribution.data && json.distribution.data[i]) ? json.distribution.data[i] : 0;
                        const color = labelToColor(label);

                        const item = document.createElement('div');
                        item.style.display = 'flex';
                        item.style.alignItems = 'center';
                        item.style.gap = '8px';

                        const dot = document.createElement('span');
                        dot.style.width = '12px';
                        dot.style.height = '12px';
                        dot.style.borderRadius = '50%';
                        dot.style.display = 'inline-block';
                        dot.style.background = color;

                        const text = document.createElement('span');
                        text.style.color = 'white';
                        text.innerText = `${label}: ${value}`;

                        item.appendChild(dot);
                        item.appendChild(text);
                        distSummary.appendChild(item);
                    }
                } else {
                    distSummary.innerText = 'No pass/fail data available';
                }

                // update last updated timestamp
                const lastEl = document.getElementById('lastUpdated');
                if (lastEl) lastEl.innerText = 'Last updated: ' + new Date().toLocaleTimeString();
            }

            // initial render
            renderCharts(json);

        } catch (err) {
            console.error('Failed to load admin stats', err);
        }
    }

    loadStats();

    // Auto-refresh toggle logic
    (function() {
        let autoRefresh = false;
        let refreshTimer = null;
        const toggleBtn = document.getElementById('autoRefreshToggle');

        function setAutoRefresh(enabled) {
            autoRefresh = enabled;
            toggleBtn.textContent = 'Auto-refresh: ' + (enabled ? 'On' : 'Off');
            if (enabled) {
                if (refreshTimer) clearInterval(refreshTimer);
                refreshTimer = setInterval(() => { loadStats(); }, 5000);
            } else {
                if (refreshTimer) { clearInterval(refreshTimer); refreshTimer = null; }
            }
        }

        toggleBtn.addEventListener('click', () => setAutoRefresh(!autoRefresh));
        // start off
        setAutoRefresh(false);
    })();

    </script>

</body>
</html>