<?php
/**
 * Task Management System (PHP Version)
 * =====================================
 * Run with:  php -S localhost:8000 task_manager.php
 * Then open: http://localhost:8000
 */

// Start native PHP session management (Replaces Python's in-memory global dictionary)
session_start();

// ─── DATA FILES ───────────────────────────────────────────────────────────────
define('USERS_FILE', 'users.json');
define('TASKS_FILE', 'tasks.json');

// ─── EMAIL CONFIG — fill in your details to enable real emails ──────────
define('EMAIL_ADDRESS', 'your_email@gmail.com');
define('EMAIL_PASSWORD', 'your_app_password');
define('EMAIL_ENABLED', false); // Set true after filling above

// ─── HELPERS ──────────────────────────────────────────────────────────────────

function load_data($file) {
    if (file_exists($file)) {
        $content = file_get_contents($file);
        return json_decode($content, true) ?: [];
    }
    return [];
}

function save_data($file, $data) {
    file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT));
}

function hash_password($pw) {
    return hash('sha256', $pw);
}

function now_iso() {
    return (new DateTime('now', new DateTimeZone('UTC')))->format(DateTime::ATOM);
}

function fmt_dt($iso) {
    if (!$iso) return "—";
    try {
        $dt = new DateTime($iso);
        return $dt->format("M d, Y H:i");
    } catch (Exception $e) {
        return $iso;
    }
}

function is_overdue($deadline_iso) {
    if (!$deadline_iso) return false;
    try {
        $dl = new DateTime($deadline_iso);
        $now = new DateTime('now', new DateTimeZone('UTC'));
        return $now > $dl;
    } catch (Exception $e) {
        return false;
    }
}

function get_user() {
    return isset($_SESSION['username']) ? $_SESSION['username'] : null;
}

function make_session($username) {
    $_SESSION['username'] = $username;
}

// ─── EMAIL ────────────────────────────────────────────────────────────────────

function send_email($to_addr, $subject, $body) {
    if (!EMAIL_ENABLED) {
        echo "<pre>\n[EMAIL - not sent, EMAIL_ENABLED=False]\nTo: {$to_addr}\nSubject: {$subject}\n{$body}\n</pre>";
        return "printed to console (EMAIL_ENABLED is False)";
    }
    
    $headers = "From: " . EMAIL_ADDRESS . "\r\n" .
               "Reply-To: " . EMAIL_ADDRESS . "\r\n" .
               "X-Mailer: PHP/" . phpversion();
               
    // Note: Standard PHP mail() uses your local server setup. If utilizing Gmail credentials 
    // like the original Python script, you would typically drop in PHPMailer.
    if (mail($to_addr, $subject, $body, $headers)) {
        return "sent";
    } else {
        return "error: native mail failed configuration";
    }
}

// ─── HTML PAGES ───────────────────────────────────────────────────────────────

define('STYLE', "
<meta charset='UTF-8'>
<meta name='viewport' content='width=device-width,initial-scale=1'>
<link href='https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;600;700&display=swap' rel='stylesheet'>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'DM Sans',sans-serif;background:#0f1117;color:#e8eaf0;min-height:100vh}
a{color:#7c8cf8;text-decoration:none}
a:hover{text-decoration:underline}
.wrap{max-width:960px;margin:0 auto;padding:24px 16px}
.nav{background:#1a1d2e;padding:14px 24px;display:flex;align-items:center;justify-content:space-between;border-bottom:1px solid #2a2d3e}
.nav .brand{font-weight:700;font-size:1.2rem;color:#fff;display:flex;align-items:center;gap:8px}
.nav-links{display:flex;align-items:center;gap:16px}
.btn{display:inline-block;padding:8px 18px;border-radius:8px;border:none;cursor:pointer;font-size:.9rem;font-family:'DM Sans',sans-serif;font-weight:600;transition:opacity .15s}
.btn:hover{opacity:.85}
.btn-primary{background:#7c8cf8;color:#fff}
.btn-success{background:#22c55e;color:#fff}
.btn-danger{background:#ef4444;color:#fff}
.btn-warning{background:#f59e0b;color:#fff}
.btn-sm{padding:5px 12px;font-size:.8rem}
.btn-outline{background:transparent;border:1px solid #3a3d50;color:#b0b4c8}
.card{background:#1a1d2e;border-radius:12px;padding:24px;border:1px solid #2a2d3e;margin-bottom:16px}
.card h2{margin-bottom:16px;font-size:1.1rem;color:#fff}
.form-group{margin-bottom:16px}
label{display:block;margin-bottom:6px;font-size:.85rem;color:#9094a8}
input,select,textarea{width:100%;padding:10px 14px;background:#0f1117;border:1px solid #2a2d3e;border-radius:8px;color:#e8eaf0;font-size:.9rem;font-family:'DM Sans',sans-serif}
input:focus,select:focus,textarea:focus{outline:none;border-color:#7c8cf8}
textarea{resize:vertical;min-height:80px}
.alert{padding:12px 16px;border-radius:8px;margin-bottom:16px;font-size:.9rem}
.alert-success{background:#14532d;color:#86efac;border:1px solid #16a34a}
.alert-error{background:#450a0a;color:#fca5a5;border:1px solid #dc2626}
.alert-info{background:#172554;color:#93c5fd;border:1px solid #2563eb}
table{width:100%;border-collapse:collapse}
th{text-align:left;padding:10px 12px;font-size:.8rem;color:#9094a8;border-bottom:1px solid #2a2d3e;text-transform:uppercase;letter-spacing:.05em}
td{padding:12px;border-bottom:1px solid #1e2132;font-size:.9rem;vertical-align:middle}
tr:last-child td{border:none}
tr:hover td{background:#1e2132}
.badge{display:inline-block;padding:3px 10px;border-radius:20px;font-size:.75rem;font-weight:600}
.badge-high{background:#450a0a;color:#fca5a5}
.badge-medium{background:#431407;color:#fdba74}
.badge-low{background:#14532d;color:#86efac}
.badge-pending{background:#1e1b4b;color:#a5b4fc}
.badge-in_progress{background:#431407;color:#fdba74}
.badge-completed{background:#14532d;color:#86efac}
.overdue{color:#ef4444;font-weight:600}
.stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:12px;margin-bottom:24px}
.stat{background:#1a1d2e;border-radius:10px;padding:16px;text-align:center;border:1px solid #2a2d3e}
.stat .num{font-size:2rem;font-weight:700}
.stat .lbl{font-size:.75rem;color:#9094a8;margin-top:4px}
.countdown{font-family:monospace;font-size:.85rem;font-weight:600}
#alarm-banner{display:none;position:fixed;top:0;left:0;width:100%;background:#ef4444;color:#fff;text-align:center;padding:14px;font-weight:700;font-size:1rem;z-index:999;animation:pulse 1s infinite}
@keyframes pulse{0%,100%{opacity:1}50%{opacity:.7}}
.row{display:flex;gap:12px;flex-wrap:wrap}
.row .col{flex:1;min-width:200px}
.filters{display:flex;gap:10px;flex-wrap:wrap;margin-bottom:16px}
.filters input,.filters select{width:auto;flex:1;min-width:140px}
</style>
");

function page($title, $body, $username=null) {
    $nav_right = "";
    if ($username) {
        $nav_right = "
        <div class='nav-links'>
            <span style='color:#9094a8;font-size:.9rem'>👤 " . htmlspecialchars($username) . "</span>
            <a href='/tasks/new' class='btn btn-success btn-sm'>+ New Task</a>
            <a href='/logout' class='btn btn-outline btn-sm'>Logout</a>
        </div>";
    }
    $style = STYLE;
    return "<!DOCTYPE html><html><head>{$style}<title>{$title}</title></head><body>
    <div id='alarm-banner' onclick='this.style.display=\"none\"; window._stopAlarm=true;'>
        ⏰ <span id='alarm-text'></span> &nbsp;— 🔔 Click to dismiss &amp; silence
    </div>
    <nav class='nav'>
        <a class='brand' href='/tasks'>✅ Task Manager</a>
        {$nav_right}
    </nav>
    <div class='wrap'>{$body}</div>
    <script>
    const alarmFired = new Set();

    function playAlarmSound() {
        try {
            const ctx = new (window.AudioContext || window.webkitAudioContext)();
            function beep(freq, start, duration) {
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.type = 'square';
                osc.frequency.setValueAtTime(freq, ctx.currentTime + start);
                gain.gain.setValueAtTime(0.4, ctx.currentTime + start);
                gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + start + duration);
                osc.start(ctx.currentTime + start);
                osc.stop(ctx.currentTime + start + duration);
            }
            beep(880, 0.0, 0.3);
            beep(1100, 0.35, 0.3);
            beep(1320, 0.70, 0.5);
            if (!window._stopAlarm) setTimeout(playAlarmSound, 2500);
        } catch(e) { console.log('Audio error:', e); }
    }

    function updateCountdowns() {
        document.querySelectorAll('.countdown[data-dl]').forEach(el => {
            const dl = new Date(el.dataset.dl);
            const diff = Math.floor((dl - Date.now()) / 1000);
            if (diff <= 0) {
                el.textContent = 'EXPIRED';
                el.style.color = '#ef4444';
                const row = el.closest('tr');
                if (row) row.style.borderLeft = '3px solid #ef4444';
                const key = el.dataset.dl;
                if (!alarmFired.has(key)) {
                    alarmFired.add(key);
                    playAlarmSound();
                }
                const banner = document.getElementById('alarm-banner');
                const taskName = el.dataset.name || 'A task';
                document.getElementById('alarm-text').textContent = taskName + ' deadline reached!';
                banner.style.display = 'block';
            } else {
                const d = Math.floor(diff/86400);
                const h = Math.floor((diff%86400)/3600);
                const m = Math.floor((diff%3600)/60);
                const s = diff%60;
                el.textContent = d > 0 ? d+'d '+h+'h '+m+'m' : h > 0 ? h+'h '+m+'m '+s+'s' : m+'m '+s+'s';
                el.style.color = diff < 3600 ? '#ef4444' : diff < 86400 ? '#f59e0b' : '#22c55e';
            }
        });
    }
    updateCountdowns();
    setInterval(updateCountdowns, 1000);
    </script>
    </body></html>";
}

function login_page($msg="") {
    $alert = $msg ? "<div class='alert alert-error'>" . htmlspecialchars($msg) . "</div>" : "";
    return page("Login", "
    <div style='max-width:420px;margin:60px auto'>
        <h1 style='margin-bottom:8px;font-size:1.8rem'>Welcome back 👋</h1>
        <p style='color:#9094a8;margin-bottom:24px'>Login to your Task Manager</p>
        {$alert}
        <div class='card'>
            <form method='POST' action='/login'>
                <div class='form-group'><label>Username</label><input name='username' required autofocus></div>
                <div class='form-group'><label>Password</label><input name='password' type='password' required></div>
                <button class='btn btn-primary' style='width:100%'>Login</button>
            </form>
            <p style='text-align:center;margin-top:16px;font-size:.9rem;color:#9094a8'>
                No account? <a href='/register'>Register here</a>
            </p>
        </div>
    </div>");
}

function register_page($msg="") {
    $alert = $msg ? "<div class='alert alert-error'>" . htmlspecialchars($msg) . "</div>" : "";
    return page("Register", "
    <div style='max-width:420px;margin:60px auto'>
        <h1 style='margin-bottom:8px;font-size:1.8rem'>Create Account</h1>
        <p style='color:#9094a8;margin-bottom:24px'>Join Task Manager today</p>
        {$alert}
        <div class='card'>
            <form method='POST' action='/register'>
                <div class='form-group'><label>Username</label><input name='username' required autofocus></div>
                <div class='form-group'><label>Email (for reminders)</label><input name='email' type='email' required></div>
                <div class='form-group'><label>Password</label><input name='password' type='password' required></div>
                <button class='btn btn-primary' style='width:100%'>Register</button>
            </form>
            <p style='text-align:center;margin-top:16px;font-size:.9rem;color:#9094a8'>
                Have an account? <a href='/login'>Login</a>
            </p>
        </div>
    </div>");
}

function tasks_page($username, $msg="", $msg_type="success", $search="", $status_f="", $priority_f="") {
    $tasks = load_data(TASKS_FILE);
    $my_tasks = [];
    foreach ($tasks as $tid => $t) {
        if (isset($t['username']) && $t['username'] === $username) {
            $my_tasks[$tid] = $t;
        }
    }

    $total = count($my_tasks);
    $pending = 0; $in_prog = 0; $done = 0; $overdue = 0;
    foreach ($my_tasks as $t) {
        if ($t['status'] === 'pending') $pending++;
        if ($t['status'] === 'in_progress') $in_prog++;
        if ($t['status'] === 'completed') $done++;
        if (is_overdue(isset($t['deadline']) ? $t['deadline'] : null) && $t['status'] !== 'completed') $overdue++;
    }

    $alert = $msg ? "<div class='alert alert-{$msg_type}'>" . htmlspecialchars($msg) . "</div>" : "";

    // Apply filters
    $filtered = [];
    foreach ($my_tasks as $tid => $t) {
        if ($search && stripos($t['title'], $search) === false) continue;
        if ($status_f && $t['status'] !== $status_f) continue;
        if ($priority_f && $t['priority'] !== $priority_f) continue;
        $filtered[$tid] = $t;
    }

    // Sort by created_at descending
    uasort($filtered, function($a, $b) {
        return strcmp($b['created_at'], $a['created_at']);
    });

    $rows = "";
    foreach ($filtered as $tid => $t) {
        $deadline = isset($t['deadline']) ? $t['deadline'] : '';
        $overdue_badge = (is_overdue($deadline) && $t['status'] !== 'completed') ? "<span style='color:#ef4444;font-size:.75rem'> OVERDUE</span>" : "";
        $dl_cell = fmt_dt($deadline);
        $cd_cell = ($deadline && $t['status'] !== 'completed') ? "<span class='countdown' data-dl='{$deadline}' data-name='" . htmlspecialchars($t['title'], ENT_QUOTES) . "'></span>" : "—";
        $complete_btn = ($t['status'] !== 'completed') ? "<a href='/tasks/{$tid}/complete' class='btn btn-sm btn-success'>✓</a>" : "";
        
        $prio_cap = ucfirst($t['priority']);
        $stat_title = ucwords(str_replace('_', ' ', $t['status']));

        $rows .= "
        <tr>
            <td><a href='/tasks/{$tid}'><strong>" . htmlspecialchars($t['title']) . "</strong></a>{$overdue_badge}</td>
            <td><span class='badge badge-{$t['priority']}'>{$prio_cap}</span></td>
            <td><span class='badge badge-{$t['status']}'>{$stat_title}</span></td>
            <td style='font-size:.8rem'>{$dl_cell}</td>
            <td class='countdown'>{$cd_cell}</td>
            <td>
                <a href='/tasks/{$tid}/edit' class='btn btn-sm btn-outline'>Edit</a>
                {$complete_btn}
                <a href='/tasks/{$tid}/delete' class='btn btn-sm btn-danger'>✕</a>
            </td>
        </tr>";
    }

    if (!$rows) {
        $rows = "<tr><td colspan='6' style='text-align:center;padding:40px;color:#9094a8'>No tasks found. <a href='/tasks/new'>Create one!</a></td></tr>";
    }

    $sel_pend = $status_f == 'pending' ? 'selected' : '';
    $sel_prog = $status_f == 'in_progress' ? 'selected' : '';
    $sel_comp = $status_f == 'completed' ? 'selected' : '';
    $sel_high = $priority_f == 'high' ? 'selected' : '';
    $sel_med  = $priority_f == 'medium' ? 'selected' : '';
    $sel_low  = $priority_f == 'low' ? 'selected' : '';

    return page("My Tasks", "
    {$alert}
    <div class='stats'>
        <div class='stat'><div class='num'>{$total}</div><div class='lbl'>Total</div></div>
        <div class='stat'><div class='num' style='color:#a5b4fc'>{$pending}</div><div class='lbl'>Pending</div></div>
        <div class='stat'><div class='num' style='color:#fdba74'>{$in_prog}</div><div class='lbl'>In Progress</div></div>
        <div class='stat'><div class='num' style='color:#86efac'>{$done}</div><div class='lbl'>Completed</div></div>
        <div class='stat'><div class='num' style='color:#fca5a5'>{$overdue}</div><div class='lbl'>Overdue</div></div>
    </div>
    <div class='card'>
        <div style='display:flex;justify-content:space-between;align-items:center;margin-bottom:16px'>
            <h2 style='margin:0'>My Tasks</h2>
            <a href='/tasks/new' class='btn btn-success btn-sm'>+ New Task</a>
        </div>
        <form method='GET' action='/tasks' class='filters'>
            <input name='search' placeholder='Search...' value='" . htmlspecialchars($search) . "'>
            <select name='status'>
                <option value=''>All Statuses</option>
                <option {$sel_pend} value='pending'>Pending</option>
                <option {$sel_prog} value='in_progress'>In Progress</option>
                <option {$sel_comp} value='completed'>Completed</option>
            </select>
            <select name='priority'>
                <option value=''>All Priorities</option>
                <option {$sel_high} value='high'>High</option>
                <option {$sel_med} value='medium'>Medium</option>
                <option {$sel_low} value='low'>Low</option>
            </select>
            <button class='btn btn-primary btn-sm'>Filter</button>
            <a href='/tasks' class='btn btn-outline btn-sm'>Clear</a>
        </form>
        <table>
            <thead><tr><th>Title</th><th>Priority</th><th>Status</th><th>Deadline</th><th>Countdown</th><th>Actions</th></tr></thead>
            <tbody>{$rows}</tbody>
        </table>
    </div>", $username);
}

function task_form_page($username, $task=null, $msg="", $tid=null) {
    $action = $task ? "Edit Task" : "New Task";
    $t = $task ?: ["title"=>"","description"=>"","priority"=>"medium","status"=>"pending","deadline"=>""];
    $dl_val = "";
    if (!empty($t['deadline'])) {
        try {
            $dl_val = (new DateTime($t['deadline']))->format("Y-m-%dT%H:%M");
        } catch (Exception $e) {}
    }
    $alert = $msg ? "<div class='alert alert-error'>" . htmlspecialchars($msg) . "</div>" : "";
    $form_action = $tid ? "/tasks/{$tid}/edit" : "/tasks/new";
    
    $sel_low  = $t['priority'] == 'low' ? 'selected' : '';
    $sel_med  = $t['priority'] == 'medium' ? 'selected' : '';
    $sel_high = $t['priority'] == 'high' ? 'selected' : '';
    $sel_pend = $t['status'] == 'pending' ? 'selected' : '';
    $sel_prog = $t['status'] == 'in_progress' ? 'selected' : '';
    $sel_comp = $t['status'] == 'completed' ? 'selected' : '';

    return page($action, "
    <div style='max-width:600px;margin:0 auto'>
        <h1 style='margin-bottom:24px'>{$action}</h1>
        {$alert}
        <div class='card'>
            <form method='POST' action='{$form_action}'>
                <div class='form-group'><label>Title *</label><input name='title' value=\"" . htmlspecialchars($t['title'], ENT_QUOTES) . "\" required></div>
                <div class='form-group'><label>Description</label><textarea name='description'>" . htmlspecialchars($t['description']) . "</textarea></div>
                <div class='row'>
                    <div class='col form-group'>
                        <label>Priority</label>
                        <select name='priority'>
                            <option {$sel_low} value='low'>Low</option>
                            <option {$sel_med} value='medium'>Medium</option>
                            <option {$sel_high} value='high'>High</option>
                        </select>
                    </div>
                    <div class='col form-group'>
                        <label>Status</label>
                        <select name='status'>
                            <option {$sel_pend} value='pending'>Pending</option>
                            <option {$sel_prog} value='in_progress'>In Progress</option>
                            <option {$sel_comp} value='completed'>Completed</option>
                        </select>
                    </div>
                </div>
                <div class='form-group'><label>Deadline</label><input type='datetime-local' name='deadline' value='{$dl_val}'></div>
                <div style='display:flex;gap:10px;margin-top:8px'>
                    <button class='btn btn-primary'>Save Task</button>
                    <a href='/tasks' class='btn btn-outline'>Cancel</a>
                </div>
            </form>
        </div>
    </div>", $username);
}

function task_detail_page($username, $tid) {
    $tasks = load_data(TASKS_FILE);
    if (!isset($tasks[$tid]) || $tasks[$tid]['username'] !== $username) {
        return null;
    }
    $t = $tasks[$tid];
    $users = load_data(USERS_FILE);
    $email = isset($users[$username]['email']) ? $users[$username]['email'] : "";
    $deadline = isset($t['deadline']) ? $t['deadline'] : '';
    $overdue_badge = (is_overdue($deadline) && $t['status'] !== 'completed') ? "<span class='overdue'> ⚠ OVERDUE</span>" : "";
    $dl_str = fmt_dt($deadline);
    
    $cd = "";
    if ($deadline && $t['status'] !== 'completed') {
        $cd = "<div class='countdown' data-dl='{$deadline}' data-name='" . htmlspecialchars($t['title'], ENT_QUOTES) . "' style='font-size:2rem;margin-top:8px'></div>";
    }
    
    $alarm_section = "";
    if ($deadline && $t['status'] !== 'completed') {
        $alarm_section = "
        <div class='card' style='border-color:#f59e0b'>
            <h2>⏰ Alarm System</h2>
            <p style='color:#9094a8;font-size:.9rem'>An alarm will fire automatically when the deadline is reached. You'll see a banner on this page and receive an email if configured.</p>
            {$cd}
        </div>";
    }

    $prio_cap = ucfirst($t['priority']);
    $stat_title = ucwords(str_replace('_', ' ', $t['status']));
    $desc_p = !empty($t['description']) ? "<p style='color:#b0b4c8;line-height:1.6'>" . htmlspecialchars($t['description']) . "</p>" : "<p style='color:#9094a8'>No description.</p>";
    $complete_btn = ($t['status'] !== 'completed') ? "<a href='/tasks/{$tid}/complete' class='btn btn-success'>✓ Mark Complete</a>" : "";
    $email_footer = $email ? "<p style='color:#9094a8;font-size:.8rem;margin-top:10px'>Email will go to: " . htmlspecialchars($email) . "</p>" : '';

    return page($t['title'], "
    <div style='max-width:700px;margin:0 auto'>
        <div style='display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;flex-wrap:wrap;gap:10px'>
            <div>
                <a href='/tasks' style='color:#9094a8;font-size:.9rem'>← Back to tasks</a>
                <h1 style='margin-top:4px'>" . htmlspecialchars($t['title']) . "{$overdue_badge}</h1>
            </div>
            <div style='display:flex;gap:8px'>
                <a href='/tasks/{$tid}/edit' class='btn btn-primary btn-sm'>Edit</a>
                <a href='/tasks/{$tid}/delete' class='btn btn-danger btn-sm'>Delete</a>
            </div>
        </div>
        <div class='card'>
            <div style='display:grid;grid-template-columns:1fr 1fr 1fr;gap:16px;margin-bottom:16px'>
                <div><div style='color:#9094a8;font-size:.8rem;margin-bottom:4px'>Priority</div><span class='badge badge-{$t['priority']}'>{$prio_cap}</span></div>
                <div><div style='color:#9094a8;font-size:.8rem;margin-bottom:4px'>Status</div><span class='badge badge-{$t['status']}'>{$stat_title}</span></div>
                <div><div style='color:#9094a8;font-size:.8rem;margin-bottom:4px'>Deadline</div><strong>{$dl_str}</strong></div>
            </div>
            {$desc_p}
            <div style='margin-top:20px;display:flex;gap:10px;flex-wrap:wrap'>
                {$complete_btn}
                <a href='/tasks/{$tid}/remind' class='btn btn-warning'>📧 Send Email Reminder</a>
            </div>
            {$email_footer}
        </div>
        {$alarm_section}
    </div>", $username);
}

function delete_confirm_page($username, $tid) {
    $tasks = load_data(TASKS_FILE);
    if (!isset($tasks[$tid]) || $tasks[$tid]['username'] !== $username) {
        return null;
    }
    $t = $tasks[$tid];
    return page("Delete Task", "
    <div style='max-width:420px;margin:60px auto;text-align:center'>
        <div class='card' style='border-color:#ef4444'>
            <h2 style='color:#ef4444;margin-bottom:12px'>⚠ Delete Task?</h2>
            <p style='color:#b0b4c8;margin-bottom:24px'>Are you sure you want to delete <strong>\"" . htmlspecialchars($t['title']) . "\"</strong>? This cannot be undone.</p>
            <div style='display:flex;gap:10px;justify-content:center'>
                <form method='POST' action='/tasks/{$tid}/delete'>
                    <button class='btn btn-danger'>Yes, Delete</button>
                </form>
                <a href='/tasks' class='btn btn-outline'>Cancel</a>
            </div>
        </div>
    </div>", $username);
}

// ─── ROUTER ──────────────────────────────────────────────────────────────────

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'];
$user = get_user();

if ($method === 'GET') {
    // Public routes
    if ($path === '/' || $path === '/login') {
        if ($user) { header("Location: /tasks"); exit; }
        echo login_page(); exit;
    }
    if ($path === '/register') {
        if ($user) { header("Location: /tasks"); exit; }
        echo register_page(); exit;
    }
    if ($path === '/logout') {
        $_SESSION = [];
        session_destroy();
        header("Location: /login"); exit;
    }

    // Auth required
    if (!$user) { header("Location: /login"); exit; }

    if ($path === '/tasks') {
        $search = isset($_GET['search']) ? trim($_GET['search']) : "";
        $status = isset($_GET['status']) ? trim($_GET['status']) : "";
        $priority = isset($_GET['priority']) ? trim($_GET['priority']) : "";
        echo tasks_page($user, "", "success", $search, $status, $priority); exit;
    }
    if ($path === '/tasks/new') {
        echo task_form_page($user); exit;
    }

    // Dynamic ID parser
    $parts = explode('/', trim($path, '/'));
    if (count($parts) == 2 && $parts[0] === 'tasks') {
        $tid = $parts[1];
        $html = task_detail_page($user, $tid);
        if (!$html) { header("Location: /tasks"); exit; }
        echo $html; exit;
    }
    if (count($parts) == 3 && $parts[0] === 'tasks' && $parts[2] === 'edit') {
        $tid = $parts[1];
        $tasks = load_data(TASKS_FILE);
        if (!isset($tasks[$tid]) || $tasks[$tid]['username'] !== $user) { header("Location: /tasks"); exit; }
        echo task_form_page($user, $tasks[$tid], "", $tid); exit;
    }
    if (count($parts) == 3 && $parts[0] === 'tasks' && $parts[2] === 'delete') {
        $tid = $parts[1];
        $html = delete_confirm_page($user, $tid);
        if (!$html) { header("Location: /tasks"); exit; }
        echo $html; exit;
    }
    if (count($parts) == 3 && $parts[0] === 'tasks' && $parts[2] === 'complete') {
        $tid = $parts[1];
        $tasks = load_data(TASKS_FILE);
        if (isset($tasks[$tid]) && $tasks[$tid]['username'] === $user) {
            $tasks[$tid]['status'] = 'completed';
            $tasks[$tid]['updated_at'] = now_iso();
            save_data(TASKS_FILE, $tasks);
        }
        header("Location: /tasks"); exit;
    }
    if (count($parts) == 3 && $parts[0] === 'tasks' && $parts[2] === 'remind') {
        $tid = $parts[1];
        $tasks = load_data(TASKS_FILE);
        $users = load_data(USERS_FILE);
        if (isset($tasks[$tid]) && $tasks[$tid]['username'] === $user) {
            $t = $tasks[$tid];
            $email = isset($users[$user]['email']) ? $users[$user]['email'] : '';
            if ($email) {
                $msg_body = "Hi {$user},\n\nReminder for your task:\n\nTitle: {$t['title']}\nPriority: {$t['priority']}\nStatus: {$t['status']}\nDeadline: " . fmt_dt(isset($t['deadline']) ? $t['deadline'] : '') . "\n\n" . (isset($t['description']) ? $t['description'] : '') . "\n\n— Task Manager";
                $result = send_email($email, "Reminder: {$t['title']}", $msg_body);
            }
        }
        header("Location: /tasks/{$tid}"); exit;
    }

    header("Location: /tasks"); exit;
}

if ($method === 'POST') {
    if ($path === '/register') {
        $username = isset($_POST['username']) ? trim($_POST['username']) : '';
        $email    = isset($_POST['email']) ? trim($_POST['email']) : '';
        $password = isset($_POST['password']) ? trim($_POST['password']) : '';
        
        if (!$username || !$password || !$email) {
            echo register_page("All fields are required."); exit;
        }
        $users = load_data(USERS_FILE);
        if (isset($users[$username])) {
            echo register_page("Username already taken."); exit;
        }
        $users[$username] = ["email" => $email, "password" => hash_password($password)];
        save_data(USERS_FILE, $users);
        make_session($username);
        header("Location: /tasks"); exit;
    }

    if ($path === '/login') {
        $username = isset($_POST['username']) ? trim($_POST['username']) : '';
        $password = isset($_POST['password']) ? trim($_POST['password']) : '';
        $users = load_data(USERS_FILE);
        
        if (!isset($users[$username]) || $users[$username]['password'] !== hash_password($password)) {
            echo login_page("Wrong username or password."); exit;
        }
        make_session($username);
        header("Location: /tasks"); exit;
    }

    if (!$user) { header("Location: /login"); exit; }

    if ($path === '/tasks/new') {
        $title    = isset($_POST['title']) ? trim($_POST['title']) : '';
        $desc     = isset($_POST['description']) ? trim($_POST['description']) : '';
        $priority = isset($_POST['priority']) ? trim($_POST['priority']) : '';
        $status   = isset($_POST['status']) ? trim($_POST['status']) : '';
        $deadline = isset($_POST['deadline']) ? trim($_POST['deadline']) : '';
        
        if (!$title) { echo task_form_page($user, null, "Title is required."); exit; }
        
        $tasks = load_data(TASKS_FILE);
        $tid = substr(uniqid(), -8);
        $dl_iso = "";
        if ($deadline) {
            try { $dl_iso = (new DateTime($deadline))->format(DateTime::ATOM); } catch (Exception $e) {}
        }
        $tasks[$tid] = [
            "username" => $user, "title" => $title, "description" => $desc,
            "priority" => $priority, "status" => $status,
            "deadline" => $dl_iso, "created_at" => now_iso(), "updated_at" => now_iso()
        ];
        save_data(TASKS_FILE, $tasks);
        header("Location: /tasks"); exit;
    }

    $parts = explode('/', trim($path, '/'));
    if (count($parts) == 3 && $parts[0] === 'tasks' && $parts[2] === 'edit') {
        $tid = $parts[1];
        $tasks = load_data(TASKS_FILE);
        if (!isset($tasks[$tid]) || $tasks[$tid]['username'] !== $user) { header("Location: /tasks"); exit; }
        
        $title    = isset($_POST['title']) ? trim($_POST['title']) : '';
        $desc     = isset($_POST['description']) ? trim($_POST['description']) : '';
        $priority = isset($_POST['priority']) ? trim($_POST['priority']) : '';
        $status   = isset($_POST['status']) ? trim($_POST['status']) : '';
        $deadline = isset($_POST['deadline']) ? trim($_POST['deadline']) : '';
        
        if (!$title) { echo task_form_page($user, $tasks[$tid], "Title is required.", $tid); exit; }
        
        $dl_iso = "";
        if ($deadline) {
            try { $dl_iso = (new DateTime($deadline))->format(DateTime::ATOM); } catch (Exception $e) {}
        }
        
        $tasks[$tid]['title'] = $title;
        $tasks[$tid]['description'] = $desc;
        $tasks[$tid]['priority'] = $priority;
        $tasks[$tid]['status'] = $status;
        $tasks[$tid]['deadline'] = $dl_iso;
        $tasks[$tid]['updated_at'] = now_iso();
        
        save_data(TASKS_FILE, $tasks);
        header("Location: /tasks"); exit;
    }

    if (count($parts) == 3 && $parts[0] === 'tasks' && $parts[2] === 'delete') {
        $tid = $parts[1];
        $tasks = load_data(TASKS_FILE);
        if (isset($tasks[$tid]) && $tasks[$tid]['username'] === $user) {
            unset($tasks[$tid]);
            save_data(TASKS_FILE, $tasks);
        }
        header("Location: /tasks"); exit;
    }

    header("Location: /tasks"); exit;
}