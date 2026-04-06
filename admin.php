<?php
session_start();
require_once 'db.php';
$db = getDB();

// ── AUTH ──────────────────────────────────────────────────────
if (isset($_POST['admin_login'])) {
    if ($_POST['password'] === ADMIN_PASS) {
        $_SESSION['admin'] = true;
    } else {
        $loginError = 'Galat password! Dobara try karein.';
    }
}
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: admin.php');
    exit;
}

$isLoggedIn = !empty($_SESSION['admin']);

// ── ACTIONS (only when logged in) ────────────────────────────
$msg = '';
if ($isLoggedIn) {
    $act = $_POST['action'] ?? $_GET['action'] ?? '';

    // Save Test
    if ($act === 'save_test') {
        $tid = (int)($_POST['test_id'] ?? 0);
        $data = [
            $_POST['title'], $_POST['subject'], $_POST['description'],
            (int)$_POST['duration_minutes'], (int)$_POST['pass_marks'],
            isset($_POST['is_active']) ? 1 : 0
        ];
        if ($tid) {
            $db->prepare("UPDATE tests SET title=?,subject=?,description=?,duration_minutes=?,pass_marks=?,is_active=? WHERE id=?")
               ->execute([...$data, $tid]);
            $msg = '✅ Test update ho gaya!';
        } else {
            $db->prepare("INSERT INTO tests (title,subject,description,duration_minutes,pass_marks,is_active) VALUES(?,?,?,?,?,?)")
               ->execute($data);
            $tid = $db->lastInsertId();
            $msg = '✅ Naya test create ho gaya!';
        }
        header("Location: admin.php?page=questions&test_id=$tid&msg=".urlencode($msg)); exit;
    }

    // Save Questions (bulk)
    if ($act === 'save_questions') {
        $testId = (int)$_POST['test_id'];
        // Delete removed questions
        if (!empty($_POST['delete_q'])) {
            foreach ((array)$_POST['delete_q'] as $did) {
                $db->prepare("DELETE FROM questions WHERE id=? AND test_id=?")->execute([(int)$did, $testId]);
            }
        }
        // Update existing
        if (!empty($_POST['q_id'])) {
            foreach ($_POST['q_id'] as $i => $qid) {
                $qid = (int)$qid;
                if (!$qid) continue;
                $db->prepare("UPDATE questions SET question_text=?,type=?,option_a=?,option_b=?,option_c=?,option_d=?,correct_answer=?,marks=?,sort_order=? WHERE id=? AND test_id=?")
                   ->execute([
                       $_POST['q_text'][$i], $_POST['q_type'][$i],
                       $_POST['q_oa'][$i]??'', $_POST['q_ob'][$i]??'', $_POST['q_oc'][$i]??'', $_POST['q_od'][$i]??'',
                       $_POST['q_correct'][$i], (int)$_POST['q_marks'][$i], $i,
                       $qid, $testId
                   ]);
            }
        }
        // Add new
        if (!empty($_POST['nq_text'])) {
            foreach ($_POST['nq_text'] as $i => $qt) {
                if (trim($qt) === '') continue;
                $db->prepare("INSERT INTO questions (test_id,question_text,type,option_a,option_b,option_c,option_d,correct_answer,marks,sort_order) VALUES(?,?,?,?,?,?,?,?,?,?)")
                   ->execute([
                       $testId, $qt, $_POST['nq_type'][$i],
                       $_POST['nq_oa'][$i]??'', $_POST['nq_ob'][$i]??'', $_POST['nq_oc'][$i]??'', $_POST['nq_od'][$i]??'',
                       $_POST['nq_correct'][$i], (int)$_POST['nq_marks'][$i], 9000+$i
                   ]);
            }
        }
        $msg = '✅ Questions save ho gaye!';
        header("Location: admin.php?page=questions&test_id=$testId&msg=".urlencode($msg)); exit;
    }

    // Save Student
    if ($act === 'save_student') {
        $sid = (int)($_POST['student_id'] ?? 0);
        $data = [$_POST['name'], $_POST['email'], $_POST['class'], $_POST['roll_no']];
        if ($sid) {
            $db->prepare("UPDATE students SET name=?,email=?,class=?,roll_no=? WHERE id=?")->execute([...$data,$sid]);
            $msg = '✅ Student update ho gaya!';
        } else {
            $db->prepare("INSERT INTO students (name,email,class,roll_no) VALUES(?,?,?,?)")->execute($data);
            $msg = '✅ Student add ho gaya!';
        }
        header("Location: admin.php?page=students&msg=".urlencode($msg)); exit;
    }

    // Delete Student
    if ($act === 'delete_student' && !empty($_GET['id'])) {
        $db->prepare("DELETE FROM students WHERE id=?")->execute([(int)$_GET['id']]);
        header("Location: admin.php?page=students&msg=".urlencode('🗑️ Student delete ho gaya!')); exit;
    }

    // Delete Test
    if ($act === 'delete_test' && !empty($_GET['id'])) {
        $db->prepare("DELETE FROM tests WHERE id=?")->execute([(int)$_GET['id']]);
        header("Location: admin.php?page=tests&msg=".urlencode('🗑️ Test delete ho gaya!')); exit;
    }

    // Toggle Test Active
    if ($act === 'toggle_test' && !empty($_GET['id'])) {
        $db->prepare("UPDATE tests SET is_active = 1-is_active WHERE id=?")->execute([(int)$_GET['id']]);
        header("Location: admin.php?page=tests"); exit;
    }

    // Send Invites
    if ($act === 'send_invites') {
        $testId = (int)$_POST['test_id'];
        $studentIds = (array)($_POST['student_ids'] ?? []);
        $sent = 0; $skipped = 0;
        foreach ($studentIds as $sid) {
            $sid = (int)$sid;
            // Check existing invite
            $existing = $db->prepare("SELECT id FROM test_invites WHERE test_id=? AND student_id=?");
            $existing->execute([$testId, $sid]);
            if ($existing->fetch()) { $skipped++; continue; }

            $token = generateToken();
            $db->prepare("INSERT INTO test_invites (test_id,student_id,token) VALUES(?,?,?)")->execute([$testId,$sid,$token]);
            $student = $db->prepare("SELECT * FROM students WHERE id=?")->execute([$sid]) ? null : null;
            $student = $db->query("SELECT * FROM students WHERE id=$sid")->fetch();
            $test = $db->query("SELECT title FROM tests WHERE id=$testId")->fetch();
            sendTestEmail($student['email'], $student['name'], $test['title'], $token);
            $sent++;
        }
        $msg = "✅ $sent invite bheja gaya! ($skipped already sent)";
        header("Location: admin.php?page=invites&test_id=$testId&msg=".urlencode($msg)); exit;
    }
}

// ── FETCH DATA ────────────────────────────────────────────────
$page    = $_GET['page'] ?? 'dashboard';
$testId  = (int)($_GET['test_id'] ?? 0);
$msg     = $msg ?: urldecode($_GET['msg'] ?? '');

if ($isLoggedIn) {
    $tests   = $db->query("SELECT t.*, COUNT(DISTINCT ti.id) as invite_count, COUNT(DISTINCT a.id) as attempt_count FROM tests t LEFT JOIN test_invites ti ON t.id=ti.test_id LEFT JOIN attempts a ON ti.id=a.invite_id AND a.status='submitted' GROUP BY t.id ORDER BY t.created_at DESC")->fetchAll();
    $students = $db->query("SELECT * FROM students ORDER BY class, name")->fetchAll();

    if ($testId) {
        $currentTest = $db->prepare("SELECT * FROM tests WHERE id=?");
        $currentTest->execute([$testId]);
        $currentTest = $currentTest->fetch();
        $questions = $db->prepare("SELECT * FROM questions WHERE test_id=? ORDER BY sort_order, id");
        $questions->execute([$testId]);
        $questions = $questions->fetchAll();
    }

    // Results data
    if ($page === 'results') {
        $filterTest = (int)($_GET['filter_test'] ?? 0);
        $resultsQ = "SELECT a.*, t.title as test_title, t.pass_marks, s.name as student_name, s.class, s.roll_no, s.email
                     FROM attempts a JOIN test_invites ti ON a.invite_id=ti.id JOIN tests t ON ti.test_id=t.id JOIN students s ON ti.student_id=s.id
                     WHERE a.status='submitted'" . ($filterTest ? " AND ti.test_id=$filterTest" : "") . " ORDER BY a.submitted_at DESC";
        $results = $db->query($resultsQ)->fetchAll();
    }

    // Invites
    if ($page === 'invites' && $testId) {
        $invites = $db->prepare("SELECT ti.*, s.name, s.email, s.class, a.score, a.total_marks, a.percentage, a.status as attempt_status FROM test_invites ti JOIN students s ON ti.student_id=s.id LEFT JOIN attempts a ON ti.id=a.invite_id WHERE ti.test_id=? ORDER BY ti.sent_at DESC");
        $invites->execute([$testId]);
        $invites = $invites->fetchAll();
    }

    // Dashboard stats
    $stats = $db->query("SELECT (SELECT COUNT(*) FROM tests) as total_tests, (SELECT COUNT(*) FROM students) as total_students, (SELECT COUNT(*) FROM attempts WHERE status='submitted') as total_attempts, (SELECT IFNULL(ROUND(AVG(percentage),1),0) FROM attempts WHERE status='submitted') as avg_score")->fetch();
}
?>
<!DOCTYPE html>
<html lang="hi">
<head>
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width,initial-scale=1"/>
<title>Admin Panel — Test Portal</title>
<link href="https://fonts.googleapis.com/css2?family=Baloo+2:wght@400;600;700;800&family=Hind:wght@300;400;500;600&display=swap" rel="stylesheet"/>
<style>
:root{
  --primary:#2563eb;--primary-dark:#1d4ed8;--success:#16a34a;--danger:#dc2626;--warn:#d97706;
  --sidebar:#1e293b;--sidebar-hover:#334155;--bg:#f1f5f9;--card:#fff;--text:#1e293b;
  --muted:#64748b;--border:#e2e8f0;--radius:12px;--shadow:0 2px 16px rgba(0,0,0,0.08);
}
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
html{scroll-behavior:smooth}
body{font-family:'Hind',sans-serif;background:var(--bg);color:var(--text);min-height:100vh;display:flex}
h1,h2,h3,.num{font-family:'Baloo 2',sans-serif}
a{color:inherit;text-decoration:none}

/* ── LOGIN ── */
.login-wrap{min-height:100vh;display:flex;align-items:center;justify-content:center;width:100%;background:linear-gradient(135deg,#1e293b,#2563eb)}
.login-box{background:#fff;border-radius:20px;padding:3rem 2.5rem;width:100%;max-width:420px;box-shadow:0 20px 60px rgba(0,0,0,0.3);text-align:center}
.login-box .logo{font-size:3.5rem;margin-bottom:0.5rem}
.login-box h2{font-size:1.6rem;margin-bottom:0.3rem;color:var(--primary)}
.login-box p{color:var(--muted);font-size:0.9rem;margin-bottom:2rem}
.login-box input{width:100%;border:1.5px solid var(--border);border-radius:10px;padding:0.85rem 1rem;font-family:'Hind';font-size:1rem;outline:none;margin-bottom:1rem;transition:border-color 0.2s}
.login-box input:focus{border-color:var(--primary)}
.login-box button{width:100%;background:var(--primary);color:#fff;border:none;padding:0.9rem;border-radius:10px;font-size:1.05rem;font-family:'Baloo 2';font-weight:700;cursor:pointer;transition:all 0.2s}
.login-box button:hover{background:var(--primary-dark);transform:translateY(-2px)}
.login-err{background:#fee2e2;color:var(--danger);padding:0.7rem 1rem;border-radius:8px;font-size:0.88rem;margin-bottom:1rem}

/* ── LAYOUT ── */
.sidebar{width:240px;background:var(--sidebar);color:#fff;display:flex;flex-direction:column;min-height:100vh;flex-shrink:0;position:fixed;top:0;left:0;bottom:0;z-index:200;transition:transform 0.3s}
.sidebar-brand{padding:1.5rem;border-bottom:1px solid rgba(255,255,255,0.08)}
.sidebar-brand h2{font-size:1.15rem;font-weight:800;color:#fff}
.sidebar-brand p{font-size:0.75rem;color:rgba(255,255,255,0.5);margin-top:0.2rem}
.sidebar-nav{flex:1;padding:1rem 0;overflow-y:auto}
.nav-item{display:flex;align-items:center;gap:0.75rem;padding:0.75rem 1.5rem;color:rgba(255,255,255,0.65);font-size:0.9rem;transition:all 0.2s;cursor:pointer;border-left:3px solid transparent}
.nav-item:hover,.nav-item.active{background:var(--sidebar-hover);color:#fff;border-left-color:var(--primary)}
.nav-icon{font-size:1.1rem;width:22px;text-align:center}
.sidebar-footer{padding:1rem 1.5rem;border-top:1px solid rgba(255,255,255,0.08)}
.sidebar-footer a{color:rgba(255,255,255,0.5);font-size:0.82rem;display:flex;align-items:center;gap:0.5rem}
.sidebar-footer a:hover{color:#fff}

.main{margin-left:240px;flex:1;display:flex;flex-direction:column;min-height:100vh}
.topbar{background:#fff;border-bottom:1px solid var(--border);padding:1rem 2rem;display:flex;align-items:center;justify-content:space-between;gap:1rem;position:sticky;top:0;z-index:100}
.topbar h1{font-size:1.3rem;font-weight:800}
.page-content{padding:2rem;flex:1}

/* Hamburger for mobile */
.ham-btn{display:none;background:none;border:none;cursor:pointer;font-size:1.4rem;padding:0.2rem}
.sidebar-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,0.5);z-index:199}

/* ── CARDS / STATS ── */
.stats-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:1.2rem;margin-bottom:2rem}
.stat-card{background:var(--card);border-radius:var(--radius);padding:1.5rem;box-shadow:var(--shadow);display:flex;align-items:center;gap:1rem}
.stat-icon{width:52px;height:52px;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:1.6rem;flex-shrink:0}
.stat-num{font-size:2rem;font-weight:800;line-height:1}
.stat-label{font-size:0.78rem;color:var(--muted);text-transform:uppercase;letter-spacing:0.04em}

/* ── TABLE ── */
.table-card{background:var(--card);border-radius:var(--radius);box-shadow:var(--shadow);overflow:hidden;margin-bottom:1.5rem}
.table-head{padding:1.2rem 1.5rem;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;gap:1rem;flex-wrap:wrap}
.table-head h3{font-size:1.05rem;font-weight:700}
table{width:100%;border-collapse:collapse}
thead tr{background:var(--bg)}
th,td{padding:0.75rem 1.2rem;text-align:left;font-size:0.88rem;border-bottom:1px solid var(--border);vertical-align:middle}
th{font-weight:600;color:var(--muted);font-size:0.78rem;text-transform:uppercase;letter-spacing:0.05em}
tbody tr:hover{background:#f8faff}
tbody tr:last-child td{border-bottom:none}

/* ── BUTTONS ── */
.btn{display:inline-flex;align-items:center;gap:0.4rem;padding:0.5rem 1rem;border-radius:8px;font-size:0.85rem;font-family:'Hind';font-weight:600;cursor:pointer;border:none;transition:all 0.2s;text-decoration:none;white-space:nowrap}
.btn-primary{background:var(--primary);color:#fff}.btn-primary:hover{background:var(--primary-dark)}
.btn-success{background:var(--success);color:#fff}.btn-success:hover{background:#15803d}
.btn-danger{background:var(--danger);color:#fff}.btn-danger:hover{background:#b91c1c}
.btn-outline{background:#fff;color:var(--primary);border:1.5px solid var(--primary)}.btn-outline:hover{background:#eff6ff}
.btn-sm{padding:0.3rem 0.7rem;font-size:0.78rem;border-radius:6px}
.btn-warn{background:#f59e0b;color:#fff}.btn-warn:hover{background:#d97706}

/* ── BADGES ── */
.badge{display:inline-flex;align-items:center;padding:0.2rem 0.65rem;border-radius:100px;font-size:0.75rem;font-weight:600;white-space:nowrap}
.badge-green{background:#dcfce7;color:var(--success)}
.badge-red{background:#fee2e2;color:var(--danger)}
.badge-blue{background:#dbeafe;color:var(--primary)}
.badge-gray{background:#f1f5f9;color:var(--muted)}

/* ── FORMS ── */
.form-card{background:var(--card);border-radius:var(--radius);box-shadow:var(--shadow);padding:1.8rem;margin-bottom:1.5rem}
.form-card h3{font-size:1.05rem;font-weight:700;margin-bottom:1.3rem;padding-bottom:0.8rem;border-bottom:1px solid var(--border)}
.form-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:1rem}
.form-group{display:flex;flex-direction:column;gap:0.4rem}
.form-group label{font-size:0.82rem;color:var(--muted);font-weight:600;letter-spacing:0.03em}
.form-group input,.form-group select,.form-group textarea{border:1.5px solid var(--border);border-radius:8px;padding:0.7rem 0.9rem;font-family:'Hind';font-size:0.92rem;outline:none;transition:border-color 0.2s;background:#fff;color:var(--text)}
.form-group input:focus,.form-group select:focus,.form-group textarea:focus{border-color:var(--primary)}
.form-group textarea{resize:vertical;min-height:70px}
.full{grid-column:1/-1}
.form-actions{display:flex;gap:0.8rem;margin-top:1.2rem;flex-wrap:wrap}

/* ── QUESTION BUILDER ── */
.q-builder{background:var(--card);border-radius:var(--radius);box-shadow:var(--shadow);margin-bottom:1rem;overflow:hidden;border:2px solid transparent;transition:border-color 0.2s}
.q-builder:hover{border-color:#bfdbfe}
.q-builder-head{background:var(--bg);padding:0.75rem 1.2rem;display:flex;align-items:center;gap:0.8rem;border-bottom:1px solid var(--border)}
.q-builder-body{padding:1.2rem}
.q-builder-body .form-grid{grid-template-columns:1fr 1fr}
.options-grid{display:grid;grid-template-columns:1fr 1fr;gap:0.6rem;margin-top:0.5rem}

/* ── ALERT MSG ── */
.alert{padding:0.9rem 1.2rem;border-radius:10px;font-size:0.9rem;margin-bottom:1.5rem;font-weight:500}
.alert-success{background:#dcfce7;color:var(--success);border:1px solid #86efac}
.alert-danger{background:#fee2e2;color:var(--danger);border:1px solid #fca5a5}

/* ── CHECKBOXES ── */
.check-list{display:flex;flex-direction:column;gap:0.5rem;max-height:300px;overflow-y:auto;border:1px solid var(--border);border-radius:8px;padding:0.8rem}
.check-item{display:flex;align-items:center;gap:0.7rem;padding:0.4rem 0.3rem;cursor:pointer;border-radius:6px;font-size:0.9rem;transition:background 0.15s}
.check-item:hover{background:var(--bg)}
.check-item input{accent-color:var(--primary);width:16px;height:16px}

/* ── RESULT CARDS ── */
.result-row-pass td:first-child{border-left:3px solid var(--success)}
.result-row-fail td:first-child{border-left:3px solid var(--danger)}

/* ── RESPONSIVE ── */
@media(max-width:900px){
  .sidebar{transform:translateX(-100%)}
  .sidebar.open{transform:translateX(0)}
  .sidebar-overlay.open{display:block}
  .main{margin-left:0}
  .ham-btn{display:block}
  .page-content{padding:1rem}
  .stats-grid{grid-template-columns:1fr 1fr}
  th:nth-child(n+4),td:nth-child(n+4){display:none}
}
@media(max-width:500px){
  .stats-grid{grid-template-columns:1fr}
  .topbar{padding:0.8rem 1rem}
  .form-grid{grid-template-columns:1fr}
  .options-grid{grid-template-columns:1fr}
  th:nth-child(n+3),td:nth-child(n+3){display:none}
}
</style>
</head>
<body>

<?php if (!$isLoggedIn): ?>
<!-- ── LOGIN PAGE ── -->
<div class="login-wrap">
  <div class="login-box">
    <div class="logo">🏫</div>
    <h2>Teacher Login</h2>
    <p>Pushpendra Sir ka Online Test Portal</p>
    <?php if (!empty($loginError)): ?>
      <div class="login-err">⚠️ <?= htmlspecialchars($loginError) ?></div>
    <?php endif; ?>
    <form method="POST">
      <input type="password" name="password" placeholder="🔑 Admin Password dalein" required autofocus/>
      <button type="submit" name="admin_login">Login Karein →</button>
    </form>
  </div>
</div>

<?php else: ?>
<!-- ── SIDEBAR ── -->
<aside class="sidebar" id="sidebar">
  <div class="sidebar-brand">
    <h2>🏫 Test Portal</h2>
    <p>Pushpendra Sir</p>
  </div>
  <nav class="sidebar-nav">
    <?php
    $navItems = [
      ['dashboard','📊','Dashboard'],
      ['tests','📝','Mere Tests'],
      ['students','👥','Students'],
      ['results','🏆','Results'],
    ];
    foreach ($navItems as [$p,$ic,$label]):
    ?>
    <a href="admin.php?page=<?= $p ?>" class="nav-item <?= $page===$p?'active':'' ?>">
      <span class="nav-icon"><?= $ic ?></span><?= $label ?>
    </a>
    <?php endforeach; ?>
  </nav>
  <div class="sidebar-footer">
    <a href="admin.php?logout=1">🚪 Logout</a>
  </div>
</aside>
<div class="sidebar-overlay" id="overlay" onclick="closeSidebar()"></div>

<!-- ── MAIN ── -->
<div class="main">
  <div class="topbar">
    <button class="ham-btn" onclick="openSidebar()">☰</button>
    <h1>
      <?php $titles=['dashboard'=>'Dashboard','tests'=>'Tests Manage Karein','students'=>'Students','results'=>'Results & Reports','questions'=>'Questions Edit Karein','invites'=>'Invite Bhejein'];
      echo $titles[$page] ?? 'Admin Panel'; ?>
    </h1>
    <div style="display:flex;gap:0.6rem;flex-wrap:wrap">
      <?php if ($page==='tests'): ?>
        <a href="admin.php?page=tests&action=new" class="btn btn-primary">➕ Naya Test</a>
      <?php elseif ($page==='students'): ?>
        <a href="#addStudentForm" class="btn btn-primary">➕ Student Add</a>
      <?php elseif ($page==='questions' && $testId): ?>
        <a href="admin.php?page=invites&test_id=<?= $testId ?>" class="btn btn-success">📧 Invite Bhejein</a>
      <?php endif; ?>
    </div>
  </div>

  <div class="page-content">
    <?php if ($msg): ?>
      <div class="alert alert-success"><?= htmlspecialchars($msg) ?></div>
    <?php endif; ?>

    <?php
    // ═══════════════════════════════════════════════════════
    // DASHBOARD
    // ═══════════════════════════════════════════════════════
    if ($page === 'dashboard'):
    ?>
    <div class="stats-grid">
      <div class="stat-card">
        <div class="stat-icon" style="background:#dbeafe">📝</div>
        <div><div class="stat-num"><?= $stats['total_tests'] ?></div><div class="stat-label">Total Tests</div></div>
      </div>
      <div class="stat-card">
        <div class="stat-icon" style="background:#dcfce7">👥</div>
        <div><div class="stat-num"><?= $stats['total_students'] ?></div><div class="stat-label">Students</div></div>
      </div>
      <div class="stat-card">
        <div class="stat-icon" style="background:#fef9c3">✅</div>
        <div><div class="stat-num"><?= $stats['total_attempts'] ?></div><div class="stat-label">Attempts</div></div>
      </div>
      <div class="stat-card">
        <div class="stat-icon" style="background:#fce7f3">📈</div>
        <div><div class="stat-num"><?= $stats['avg_score'] ?>%</div><div class="stat-label">Avg Score</div></div>
      </div>
    </div>

    <div class="table-card">
      <div class="table-head"><h3>Recent Tests</h3><a href="admin.php?page=tests" class="btn btn-outline btn-sm">Sab dekhein</a></div>
      <table>
        <thead><tr><th>Test Name</th><th>Subject</th><th>Invites</th><th>Attempts</th><th>Status</th><th>Action</th></tr></thead>
        <tbody>
        <?php foreach (array_slice($tests,0,5) as $t): ?>
          <tr>
            <td><strong><?= htmlspecialchars($t['title']) ?></strong></td>
            <td><?= htmlspecialchars($t['subject']) ?></td>
            <td><?= $t['invite_count'] ?></td>
            <td><?= $t['attempt_count'] ?></td>
            <td><?= $t['is_active'] ? '<span class="badge badge-green">Active</span>' : '<span class="badge badge-gray">Inactive</span>' ?></td>
            <td><a href="admin.php?page=questions&test_id=<?= $t['id'] ?>" class="btn btn-outline btn-sm">Edit</a></td>
          </tr>
        <?php endforeach; ?>
        <?php if (empty($tests)): ?><tr><td colspan="6" style="text-align:center;color:var(--muted);padding:2rem">Koi test nahi — pehle test create karein!</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>

    <?php
    // ═══════════════════════════════════════════════════════
    // TESTS LIST + EDIT FORM
    // ═══════════════════════════════════════════════════════
    elseif ($page === 'tests'):
      $editing = null;
      if (!empty($_GET['edit'])) {
        $editing = $db->prepare("SELECT * FROM tests WHERE id=?");
        $editing->execute([(int)$_GET['edit']]);
        $editing = $editing->fetch();
      }
    ?>
    <!-- Test Form -->
    <div class="form-card">
      <h3><?= $editing ? '✏️ Test Edit Karein' : '➕ Naya Test Banayein' ?></h3>
      <form method="POST" action="admin.php">
        <input type="hidden" name="action" value="save_test"/>
        <?php if ($editing): ?><input type="hidden" name="test_id" value="<?= $editing['id'] ?>"/><?php endif; ?>
        <div class="form-grid">
          <div class="form-group full"><label>Test ka Naam</label><input type="text" name="title" value="<?= htmlspecialchars($editing['title']??'') ?>" placeholder="jaise: Chapter 3 Math Test" required/></div>
          <div class="form-group"><label>Subject / Vishay</label><input type="text" name="subject" value="<?= htmlspecialchars($editing['subject']??'') ?>" placeholder="Math, Science, Hindi..." required/></div>
          <div class="form-group"><label>Duration (minutes)</label><input type="number" name="duration_minutes" value="<?= $editing['duration_minutes']??30 ?>" min="5" max="180" required/></div>
          <div class="form-group"><label>Pass Marks</label><input type="number" name="pass_marks" value="<?= $editing['pass_marks']??5 ?>" min="0" required/></div>
          <div class="form-group"><label>Description (optional)</label><textarea name="description" placeholder="Test ke baare mein likhein..."><?= htmlspecialchars($editing['description']??'') ?></textarea></div>
          <div class="form-group" style="justify-content:flex-end;padding-top:1.5rem">
            <label style="display:flex;align-items:center;gap:0.5rem;cursor:pointer;font-size:0.95rem">
              <input type="checkbox" name="is_active" <?= ($editing['is_active']??1)?'checked':'' ?> style="accent-color:var(--primary);width:18px;height:18px"/>
              Test Active Rakhen
            </label>
          </div>
        </div>
        <div class="form-actions">
          <button type="submit" class="btn btn-primary"><?= $editing?'💾 Update Karein':'➕ Create & Questions Add Karein' ?></button>
          <?php if ($editing): ?><a href="admin.php?page=tests" class="btn btn-outline">Cancel</a><?php endif; ?>
        </div>
      </form>
    </div>

    <!-- Tests Table -->
    <div class="table-card">
      <div class="table-head"><h3>Sare Tests (<?= count($tests) ?>)</h3></div>
      <table>
        <thead><tr><th>Test</th><th>Subject</th><th>Duration</th><th>Invites</th><th>Attempts</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($tests as $t): ?>
          <tr>
            <td><strong><?= htmlspecialchars($t['title']) ?></strong><br><small style="color:var(--muted)"><?= date('d M Y',strtotime($t['created_at'])) ?></small></td>
            <td><?= htmlspecialchars($t['subject']) ?></td>
            <td><?= $t['duration_minutes'] ?> min</td>
            <td><?= $t['invite_count'] ?></td>
            <td><?= $t['attempt_count'] ?></td>
            <td><a href="admin.php?page=tests&action=toggle_test&id=<?= $t['id'] ?>" class="badge <?= $t['is_active']?'badge-green':'badge-red' ?>"><?= $t['is_active']?'✅ Active':'❌ Inactive' ?></a></td>
            <td style="display:flex;gap:0.4rem;flex-wrap:wrap">
              <a href="admin.php?page=questions&test_id=<?= $t['id'] ?>" class="btn btn-outline btn-sm">✏️ Questions</a>
              <a href="admin.php?page=invites&test_id=<?= $t['id'] ?>" class="btn btn-success btn-sm">📧 Send</a>
              <a href="admin.php?page=results&filter_test=<?= $t['id'] ?>" class="btn btn-warn btn-sm">📊 Results</a>
              <a href="admin.php?page=tests&edit=<?= $t['id'] ?>" class="btn btn-outline btn-sm">⚙️</a>
              <a href="admin.php?page=tests&action=delete_test&id=<?= $t['id'] ?>" class="btn btn-danger btn-sm" onclick="return confirm('Test delete karein? Sare data jayega!')">🗑️</a>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if(empty($tests)): ?><tr><td colspan="7" style="text-align:center;color:var(--muted);padding:2rem">Koi test nahi!</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>

    <?php
    // ═══════════════════════════════════════════════════════
    // QUESTIONS EDITOR
    // ═══════════════════════════════════════════════════════
    elseif ($page === 'questions' && $testId && $currentTest):
    ?>
    <div style="background:#dbeafe;border:1px solid #93c5fd;border-radius:10px;padding:0.9rem 1.2rem;margin-bottom:1.2rem;display:flex;align-items:center;gap:0.8rem">
      <span style="font-size:1.2rem">📝</span>
      <div><strong><?= htmlspecialchars($currentTest['title']) ?></strong> — <?= htmlspecialchars($currentTest['subject']) ?> | <?= count($questions) ?> questions | <?= $currentTest['duration_minutes'] ?> min</div>
      <a href="admin.php?page=invites&test_id=<?= $testId ?>" class="btn btn-success btn-sm" style="margin-left:auto">📧 Invite Bhejein</a>
    </div>

    <form method="POST" action="admin.php">
      <input type="hidden" name="action" value="save_questions"/>
      <input type="hidden" name="test_id" value="<?= $testId ?>"/>

      <!-- Existing questions -->
      <?php foreach ($questions as $i => $q): ?>
      <div class="q-builder" id="qb-<?= $q['id'] ?>">
        <div class="q-builder-head">
          <span style="font-family:'Baloo 2';font-weight:700">Q<?= $i+1 ?></span>
          <span class="badge <?= $q['type']==='mcq'?'badge-blue':($q['type']==='truefalse'?'badge-green':'badge-gray') ?>"><?= strtoupper($q['type']) ?></span>
          <span style="color:var(--muted);font-size:0.82rem"><?= $q['marks'] ?> ank</span>
          <label style="margin-left:auto;display:flex;align-items:center;gap:0.4rem;cursor:pointer;font-size:0.82rem;color:var(--danger)">
            <input type="checkbox" name="delete_q[]" value="<?= $q['id'] ?>"/> Hatayein
          </label>
        </div>
        <div class="q-builder-body">
          <input type="hidden" name="q_id[]" value="<?= $q['id'] ?>"/>
          <div class="form-grid" style="grid-template-columns:1fr auto auto">
            <div class="form-group"><label>Question</label><textarea name="q_text[]" rows="2" required><?= htmlspecialchars($q['question_text']) ?></textarea></div>
            <div class="form-group"><label>Type</label>
              <select name="q_type[]" onchange="toggleOptions(this)">
                <option value="mcq" <?= $q['type']==='mcq'?'selected':'' ?>>MCQ</option>
                <option value="truefalse" <?= $q['type']==='truefalse'?'selected':'' ?>>True/False</option>
                <option value="short" <?= $q['type']==='short'?'selected':'' ?>>Short Answer</option>
              </select>
            </div>
            <div class="form-group"><label>Marks</label><input type="number" name="q_marks[]" value="<?= $q['marks'] ?>" min="1" max="10" style="width:70px"/></div>
          </div>
          <div class="options-grid mcq-opts" <?= $q['type']!=='mcq'?'style="display:none"':'' ?>>
            <div class="form-group"><label>Option A</label><input type="text" name="q_oa[]" value="<?= htmlspecialchars($q['option_a']??'') ?>"/></div>
            <div class="form-group"><label>Option B</label><input type="text" name="q_ob[]" value="<?= htmlspecialchars($q['option_b']??'') ?>"/></div>
            <div class="form-group"><label>Option C</label><input type="text" name="q_oc[]" value="<?= htmlspecialchars($q['option_c']??'') ?>"/></div>
            <div class="form-group"><label>Option D</label><input type="text" name="q_od[]" value="<?= htmlspecialchars($q['option_d']??'') ?>"/></div>
          </div>
          <div class="form-group" style="max-width:300px;margin-top:0.7rem">
            <label>Sahi Jawab (Correct Answer)</label>
            <input type="text" name="q_correct[]" value="<?= htmlspecialchars($q['correct_answer']) ?>" placeholder="MCQ ke liye: A/B/C/D | T/F | ya short text" required/>
          </div>
        </div>
      </div>
      <?php endforeach; ?>

      <!-- New question template -->
      <div id="newQuestionsContainer"></div>

      <div style="display:flex;gap:1rem;margin-bottom:1.5rem;flex-wrap:wrap">
        <button type="button" onclick="addQuestion('mcq')" class="btn btn-outline">➕ MCQ Question</button>
        <button type="button" onclick="addQuestion('truefalse')" class="btn btn-outline">➕ True/False</button>
        <button type="button" onclick="addQuestion('short')" class="btn btn-outline">➕ Short Answer</button>
      </div>

      <div class="form-actions">
        <button type="submit" class="btn btn-primary">💾 Sare Questions Save Karein</button>
        <a href="admin.php?page=tests" class="btn btn-outline">← Back</a>
      </div>
    </form>

    <?php
    // ═══════════════════════════════════════════════════════
    // STUDENTS
    // ═══════════════════════════════════════════════════════
    elseif ($page === 'students'):
    ?>
    <!-- Add Student Form -->
    <div class="form-card" id="addStudentForm">
      <h3>➕ Student Add / Edit Karein</h3>
      <?php
      $editS = null;
      if (!empty($_GET['edit'])) {
        $editS = $db->prepare("SELECT * FROM students WHERE id=?");
        $editS->execute([(int)$_GET['edit']]);
        $editS = $editS->fetch();
      }
      ?>
      <form method="POST" action="admin.php">
        <input type="hidden" name="action" value="save_student"/>
        <?php if ($editS): ?><input type="hidden" name="student_id" value="<?= $editS['id'] ?>"/><?php endif; ?>
        <div class="form-grid">
          <div class="form-group"><label>Naam</label><input type="text" name="name" value="<?= htmlspecialchars($editS['name']??'') ?>" placeholder="Student ka poora naam" required/></div>
          <div class="form-group"><label>Email</label><input type="email" name="email" value="<?= htmlspecialchars($editS['email']??'') ?>" placeholder="student@email.com" required/></div>
          <div class="form-group"><label>Class</label><input type="text" name="class" value="<?= htmlspecialchars($editS['class']??'') ?>" placeholder="Class 8A, 9B..."/></div>
          <div class="form-group"><label>Roll No.</label><input type="text" name="roll_no" value="<?= htmlspecialchars($editS['roll_no']??'') ?>" placeholder="R001"/></div>
        </div>
        <div class="form-actions">
          <button type="submit" class="btn btn-primary"><?= $editS?'💾 Update':'➕ Add Student' ?></button>
          <?php if ($editS): ?><a href="admin.php?page=students" class="btn btn-outline">Cancel</a><?php endif; ?>
        </div>
      </form>
    </div>

    <!-- Bulk Import hint -->
    <div style="background:#fffbeb;border:1px solid #fde68a;border-radius:10px;padding:1rem 1.2rem;margin-bottom:1.2rem;font-size:0.88rem;color:var(--warn)">
      💡 <strong>Tip:</strong> Ek ek student add karein, ya phir database mein CSV import kar sakte hain.
    </div>

    <div class="table-card">
      <div class="table-head"><h3>Sare Students (<?= count($students) ?>)</h3></div>
      <table>
        <thead><tr><th>Naam</th><th>Email</th><th>Class</th><th>Roll No</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($students as $s): ?>
          <tr>
            <td><strong><?= htmlspecialchars($s['name']) ?></strong></td>
            <td><?= htmlspecialchars($s['email']) ?></td>
            <td><?= htmlspecialchars($s['class']) ?></td>
            <td><?= htmlspecialchars($s['roll_no']) ?></td>
            <td style="display:flex;gap:0.4rem">
              <a href="admin.php?page=students&edit=<?= $s['id'] ?>#addStudentForm" class="btn btn-outline btn-sm">✏️ Edit</a>
              <a href="admin.php?page=students&action=delete_student&id=<?= $s['id'] ?>" class="btn btn-danger btn-sm" onclick="return confirm('Delete?')">🗑️</a>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if(empty($students)): ?><tr><td colspan="5" style="text-align:center;color:var(--muted);padding:2rem">Koi student nahi!</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>

    <?php
    // ═══════════════════════════════════════════════════════
    // SEND INVITES
    // ═══════════════════════════════════════════════════════
    elseif ($page === 'invites' && $testId && $currentTest):
    ?>
    <div style="background:#dcfce7;border:1px solid #86efac;border-radius:10px;padding:0.9rem 1.2rem;margin-bottom:1.5rem">
      📧 Test: <strong><?= htmlspecialchars($currentTest['title']) ?></strong> ke liye students ko invite bhejein. Email mein test link automatically aayega.
    </div>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:1.5rem">
      <div class="form-card">
        <h3>📧 Naya Invite Bhejein</h3>
        <form method="POST" action="admin.php">
          <input type="hidden" name="action" value="send_invites"/>
          <input type="hidden" name="test_id" value="<?= $testId ?>"/>
          <p style="color:var(--muted);font-size:0.88rem;margin-bottom:0.8rem">Students select karein:</p>
          <div class="check-list">
            <?php foreach ($students as $s): ?>
            <label class="check-item">
              <input type="checkbox" name="student_ids[]" value="<?= $s['id'] ?>"/>
              <span>
                <strong><?= htmlspecialchars($s['name']) ?></strong>
                <small style="color:var(--muted);display:block"><?= htmlspecialchars($s['email']) ?> | <?= htmlspecialchars($s['class']) ?></small>
              </span>
            </label>
            <?php endforeach; ?>
          </div>
          <div class="form-actions" style="margin-top:1rem">
            <button type="submit" class="btn btn-success">📧 Email Bhejein</button>
            <button type="button" onclick="selectAll()" class="btn btn-outline">Sab Select</button>
          </div>
        </form>
      </div>

      <div class="table-card">
        <div class="table-head"><h3>Bheje Gaye Invites</h3></div>
        <table>
          <thead><tr><th>Student</th><th>Status</th><th>Test Link</th></tr></thead>
          <tbody>
          <?php if(!empty($invites)): foreach ($invites as $inv): ?>
            <tr>
              <td><strong><?= htmlspecialchars($inv['name']) ?></strong><br><small style="color:var(--muted)"><?= htmlspecialchars($inv['class']) ?></small></td>
              <td>
                <?php if($inv['attempt_status']==='submitted'): ?>
                  <span class="badge badge-green">✅ <?= $inv['percentage'] ?>%</span>
                <?php elseif($inv['status']==='attempted'): ?>
                  <span class="badge badge-blue">🔄 Started</span>
                <?php else: ?>
                  <span class="badge badge-gray">📧 Sent</span>
                <?php endif; ?>
              </td>
              <td><a href="index.php?token=<?= $inv['token'] ?>" target="_blank" class="btn btn-outline btn-sm">🔗 Link</a></td>
            </tr>
          <?php endforeach; else: ?>
            <tr><td colspan="3" style="text-align:center;color:var(--muted);padding:2rem">Abhi koi invite nahi bheja</td></tr>
          <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <?php
    // ═══════════════════════════════════════════════════════
    // RESULTS
    // ═══════════════════════════════════════════════════════
    elseif ($page === 'results'):
    ?>
    <div style="display:flex;gap:1rem;margin-bottom:1.5rem;flex-wrap:wrap;align-items:center">
      <span style="color:var(--muted);font-size:0.88rem">Filter karein:</span>
      <?php foreach ($tests as $t): ?>
        <a href="admin.php?page=results&filter_test=<?= $t['id'] ?>" class="btn btn-sm <?= ($_GET['filter_test']??0)==$t['id']?'btn-primary':'btn-outline' ?>"><?= htmlspecialchars($t['title']) ?></a>
      <?php endforeach; ?>
      <a href="admin.php?page=results" class="btn btn-sm btn-outline">Sab</a>
    </div>

    <div class="table-card">
      <div class="table-head">
        <h3>Results (<?= count($results) ?> attempts)</h3>
        <?php if (!empty($results)):
          $avg = round(array_sum(array_column($results,'percentage'))/count($results),1);
          $passed = count(array_filter($results, fn($r) => $r['score']>=$r['pass_marks']));
        ?>
          <span style="font-size:0.85rem;color:var(--muted)">Avg: <strong><?= $avg ?>%</strong> | Pass: <strong style="color:var(--success)"><?= $passed ?></strong> | Fail: <strong style="color:var(--danger)"><?= count($results)-$passed ?></strong></span>
        <?php endif; ?>
      </div>
      <table>
        <thead><tr><th>Student</th><th>Test</th><th>Score</th><th>%</th><th>Status</th><th>Date</th></tr></thead>
        <tbody>
        <?php foreach ($results as $r):
          $pass = $r['score'] >= $r['pass_marks'];
        ?>
          <tr class="<?= $pass?'result-row-pass':'result-row-fail' ?>">
            <td>
              <strong><?= htmlspecialchars($r['student_name']) ?></strong>
              <small style="display:block;color:var(--muted)"><?= htmlspecialchars($r['class']) ?> | <?= htmlspecialchars($r['email']) ?></small>
            </td>
            <td><?= htmlspecialchars($r['test_title']) ?></td>
            <td><strong><?= $r['score'] ?></strong>/<?= $r['total_marks'] ?></td>
            <td><strong style="color:<?= $pass?'var(--success)':'var(--danger)' ?>"><?= $r['percentage'] ?>%</strong></td>
            <td><?= $pass ? '<span class="badge badge-green">✅ PASS</span>' : '<span class="badge badge-red">❌ FAIL</span>' ?></td>
            <td style="font-size:0.8rem;color:var(--muted)"><?= date('d M Y H:i',strtotime($r['submitted_at'])) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if(empty($results)): ?><tr><td colspan="6" style="text-align:center;color:var(--muted);padding:2rem">Abhi koi result nahi</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>

    <?php endif; ?>
  </div><!-- page-content -->
</div><!-- main -->

<script>
// Sidebar mobile
function openSidebar(){
  document.getElementById('sidebar').classList.add('open');
  document.getElementById('overlay').classList.add('open');
}
function closeSidebar(){
  document.getElementById('sidebar').classList.remove('open');
  document.getElementById('overlay').classList.remove('open');
}

// Select all students
function selectAll(){
  document.querySelectorAll('.check-list input[type=checkbox]').forEach(c=>c.checked=true);
}

// Add new question dynamically
let nqCount = 0;
function addQuestion(type){
  nqCount++;
  const c = document.getElementById('newQuestionsContainer');
  const div = document.createElement('div');
  div.className = 'q-builder';
  const mcqOpts = type==='mcq' ? `
    <div class="options-grid">
      <div class="form-group"><label>Option A</label><input type="text" name="nq_oa[]"/></div>
      <div class="form-group"><label>Option B</label><input type="text" name="nq_ob[]"/></div>
      <div class="form-group"><label>Option C</label><input type="text" name="nq_oc[]"/></div>
      <div class="form-group"><label>Option D</label><input type="text" name="nq_od[]"/></div>
    </div>` : `<input type="hidden" name="nq_oa[]" value=""/><input type="hidden" name="nq_ob[]" value=""/><input type="hidden" name="nq_oc[]" value=""/><input type="hidden" name="nq_od[]" value=""/>`;

  div.innerHTML = `
    <div class="q-builder-head">
      <span style="font-family:'Baloo 2';font-weight:700">Naya Q</span>
      <span class="badge badge-blue">${type.toUpperCase()}</span>
      <button type="button" onclick="this.closest('.q-builder').remove()" style="margin-left:auto;background:none;border:none;cursor:pointer;color:var(--danger);font-size:1rem">🗑️ Hatao</button>
    </div>
    <div class="q-builder-body">
      <input type="hidden" name="nq_type[]" value="${type}"/>
      <div class="form-group" style="margin-bottom:0.8rem"><label>Question</label><textarea name="nq_text[]" rows="2" required placeholder="Question yahan likhein..."></textarea></div>
      ${mcqOpts}
      <div style="display:flex;gap:1rem;margin-top:0.7rem;flex-wrap:wrap">
        <div class="form-group"><label>Sahi Jawab</label><input type="text" name="nq_correct[]" placeholder="${type==='mcq'?'A/B/C/D':(type==='truefalse'?'true / false':'short answer text')}" required/></div>
        <div class="form-group"><label>Marks</label><input type="number" name="nq_marks[]" value="1" min="1" max="10" style="width:80px"/></div>
      </div>
    </div>`;
  c.appendChild(div);
  div.scrollIntoView({behavior:'smooth', block:'center'});
}
</script>
<?php endif; ?>
</body>
</html>
