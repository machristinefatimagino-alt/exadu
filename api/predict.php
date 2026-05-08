<?php
header('Content-Type: application/json');

// use user session namespace for API calls made by user UI
session_name('USERSESSID');
session_start();
// include DB so we can store predictions
require_once __DIR__ . '/../config/db.php';

$input = json_decode(file_get_contents('php://input'), true);
if (!$input) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid JSON input']);
    exit();
}

$hours = isset($input['study_hours']) ? $input['study_hours'] : null;
$score = isset($input['previous_score']) ? $input['previous_score'] : null;

if ($hours === null || $score === null) {
    http_response_code(400);
    echo json_encode(['error' => 'Missing parameters: study_hours and previous_score are required']);
    exit();
}

function find_python_executable() {
    $candidates = ['python', 'python3', 'py'];
    foreach ($candidates as $p) {
        $out = null;
        @exec($p . ' --version 2>&1', $out, $code);
        if ($code === 0 || (is_array($out) && count($out) > 0)) {
            return $p;
        }
    }
    return null;
}

$python = find_python_executable();
if (!$python) {
    http_response_code(500);
    echo json_encode(['error' => 'Python executable not found on server. Install Python and ensure it is in PATH.']);
    exit();
}

$script = __DIR__ . DIRECTORY_SEPARATOR . 'predict_cli.py';
$cmd = escapeshellcmd($python) . ' ' . escapeshellarg($script) . ' ' . escapeshellarg($hours) . ' ' . escapeshellarg($score) . ' 2>&1';

exec($cmd, $output, $return_var);
$out_str = implode("\n", $output);

if ($return_var !== 0) {
    http_response_code(500);
    echo json_encode(['error' => 'Prediction script error: ' . $out_str]);
    exit();
}

$decoded = json_decode($out_str, true);
if ($decoded === null) {
    // Try to find last JSON-like line in output
    $last = null;
    for ($i = count($output) - 1; $i >= 0; $i--) {
        $try = json_decode($output[$i], true);
        if ($try !== null) { $last = $try; break; }
    }
    if ($last === null) {
        http_response_code(500);
        echo json_encode(['error' => 'Invalid response from prediction script: ' . $out_str]);
        exit();
    } else {
        // Use the last JSON-like line as the decoded response and continue
        $decoded = $last;
    }
}

$prediction_text = null;
if (is_array($decoded) && isset($decoded['prediction'])) {
    $prediction_text = $decoded['prediction'];
} elseif (is_string($decoded)) {
    $prediction_text = $decoded;
}

// attempt to persist prediction to the database (adapt to actual table columns)
$saved = false;
$saved_id = null;
$saved_error = null;
try {
    // ensure table exists (attempt to create a compatible schema if table missing)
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

    $user_id = isset($_SESSION['user_id']) ? intval($_SESSION['user_id']) : null;
    $username = null;
    $email = null;

    if ($user_id === null) {
        // skip persisting when user not logged in (table requires a valid user_id)
        $log_dir = __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'logs';
        if (!is_dir($log_dir)) { @mkdir($log_dir, 0755, true); }
        $log_file = $log_dir . DIRECTORY_SEPARATOR . 'predict_debug.log';
        $log_entry = date('c') . " | SKIP_INSERT_NOT_LOGGED_IN | PYTHON_OUTPUT: " . $out_str . PHP_EOL . str_repeat('-',80) . PHP_EOL;
        file_put_contents($log_file, $log_entry, FILE_APPEND);
        $saved = false;
        $saved_error = 'not_logged_in';
    } else {
        if ($user_id) {
            $ures = $conn->query("SELECT username, email FROM users WHERE id=" . $user_id . " LIMIT 1");
            if ($ures && $ures->num_rows > 0) {
                $urow = $ures->fetch_assoc();
                $username = $urow['username'];
                $email = $urow['email'];
            }
        }

        $hours_val = floatval($hours);
        $score_val = floatval($score);
        $username_esc = $conn->real_escape_string($username ?? '');
        $email_esc = $conn->real_escape_string($email ?? '');
        $pred_esc = $conn->real_escape_string($prediction_text ?? '');

        // detect existing columns and build INSERT dynamically
        $cols = [];
        $cres = $conn->query("SHOW COLUMNS FROM predictions");
        if ($cres) {
            while ($crow = $cres->fetch_assoc()) { $cols[] = $crow['Field']; }
        }

        $insertCols = [];
        $insertVals = [];

        if (in_array('user_id', $cols)) {
            $insertCols[] = 'user_id';
            $insertVals[] = intval($user_id);
        }
        if (in_array('username', $cols)) {
            $insertCols[] = 'username';
            $insertVals[] = "'" . $username_esc . "'";
        }
        if (in_array('email', $cols)) {
            $insertCols[] = 'email';
            $insertVals[] = "'" . $email_esc . "'";
        }
        if (in_array('study_hours', $cols)) {
            $insertCols[] = 'study_hours';
            $insertVals[] = $hours_val;
        }
        if (in_array('previous_score', $cols)) {
            $insertCols[] = 'previous_score';
            $insertVals[] = $score_val;
        } elseif (in_array('previous_exam_score', $cols)) {
            $insertCols[] = 'previous_exam_score';
            $insertVals[] = $score_val;
        }

        if (in_array('prediction', $cols)) {
            $insertCols[] = 'prediction';
            $insertVals[] = "'" . $pred_esc . "'";
        } elseif (in_array('prediction_result', $cols)) {
            $insertCols[] = 'prediction_result';
            $insertVals[] = "'" . $pred_esc . "'";
        }

        if (count($insertCols) > 0) {
            $sql = "INSERT INTO predictions (" . implode(',', $insertCols) . ") VALUES (" . implode(',', $insertVals) . ")";
            $res = $conn->query($sql);

            // append debug log for insert attempts
            $log_dir = __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'logs';
            if (!is_dir($log_dir)) { @mkdir($log_dir, 0755, true); }
            $log_file = $log_dir . DIRECTORY_SEPARATOR . 'predict_debug.log';
            $log_entry = date('c') . " | INSERT_SQL: " . $sql . PHP_EOL;
            if ($conn->error) { $log_entry .= "ERROR: " . $conn->error . PHP_EOL; }
            else { $log_entry .= "OK: affected_rows=" . $conn->affected_rows . PHP_EOL; }
            $log_entry .= "PYTHON_OUTPUT: " . $out_str . PHP_EOL . str_repeat('-',80) . PHP_EOL;
            file_put_contents($log_file, $log_entry, FILE_APPEND);

            if ($res && $conn->affected_rows > 0) {
                $saved = true;
                $saved_id = $conn->insert_id;
            } else {
                $saved = false;
                $saved_error = $conn->error ?: 'no_rows_affected';
            }
        } else {
            // nothing to insert - log this
            $log_dir = __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'logs';
            if (!is_dir($log_dir)) { @mkdir($log_dir, 0755, true); }
            $log_file = $log_dir . DIRECTORY_SEPARATOR . 'predict_debug.log';
            $log_entry = date('c') . " | NO_INSERT: detected_cols=" . implode(',', $cols) . " | PYTHON_OUTPUT: " . $out_str . PHP_EOL . str_repeat('-',80) . PHP_EOL;
            file_put_contents($log_file, $log_entry, FILE_APPEND);
            $saved = false;
            $saved_error = 'no_insert_columns';
        }
    }
} catch (Exception $e) {
    // don't fail the prediction if DB logging fails; just continue
}

// Build response including saved status
$out = [];
if (is_array($decoded)) { $out = $decoded; }
else { $out = ['prediction' => $prediction_text]; }
$out['saved'] = $saved;
if ($saved) { $out['saved_id'] = $saved_id; }
if (!$saved && $saved_error) { $out['saved_error'] = $saved_error; }

echo json_encode($out);
// also write the final response to the system temp folder for investigation
@file_put_contents(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'predict_out.json', date('c') . " | RESP: " . json_encode($out) . PHP_EOL, FILE_APPEND);

?>
