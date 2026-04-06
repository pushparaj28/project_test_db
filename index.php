<?php
require_once 'db.php';
$db = getDB();

$token  = $_GET['token'] ?? '';
$action = $_POST['action'] ?? '';
$error  = '';
$page   = 'home'; // home | test | result

// ── SUBMIT TEST ──────────────────────────────────────────────
if ($action === 'submit' && !empty($_POST['attempt_id'])) {
    $attemptId = (int)$_POST['attempt_id'];
    $attempt   = $db->prepare("SELECT a.*, ti.test_id FROM attempts a JOIN test_invites ti ON a.invite_id=ti.id WHERE a.id=? AND a.status='started'");
    $attempt->execute([$attemptId]);
    $attempt   = $attempt->fetch();

    if ($attempt) {
        $questions = $db->prepare("SELECT * FROM questions WHERE test_id=?");
        $questions->execute([$attempt['test_id']]);
        $questions = $questions->fetchAll();

        $score = 0; $total = 0;
        foreach ($questions as $q) {
            $given = trim(strtolower($_POST['q_' . $q['id']] ?? ''));
            $correct = trim(strtolower($q['correct_answer']));
            $isCorrect = ($given === $correct) ? 1 : 0;
            $marksObtained = $isCorrect ? $q['marks'] : 0;
            $score += $marksObtained;
            $total += $q['marks'];

            $ins = $db->prepare("INSERT INTO answers (attempt_id,question_id,given_answer,is_correct,marks_obtained) VALUES(?,?,?,?,?)");
            $ins->execute([$attemptId, $q['id'], $_POST['q_'.$q['id']] ?? '', $isCorrect, $marksObtained]);
        }
        $pct = $total > 0 ? round($score/$total*100, 2) : 0;
        $db->prepare("UPDATE attempts SET submitted_at=NOW(), score=?, total_marks=?, percentage=?, status='submitted' WHERE id=?")
           ->execute([$score, $total, $pct, $attemptId]);
        $db->prepare("UPDATE test_invites SET status='completed' WHERE id=?")
           ->execute([$attempt['invite_id']]);

        header("Location: index.php?token=$token&result=$attemptId");
        exit;
    }
}

// ── SHOW RESULT ──────────────────────────────────────────────
if (!empty($_GET['result'])) {
    $page = 'result';
    $attemptId = (int)$_GET['result'];
    $attempt = $db->prepare("
        SELECT a.*, t.title, t.subject, t.pass_marks, s.name as student_name, s.class
        FROM attempts a
        JOIN test_invites ti ON a.invite_id=ti.id
        JOIN tests t ON ti.test_id=t.id
        JOIN students s ON ti.student_id=s.id
        WHERE a.id=?
    ");
    $attempt->execute([$attemptId]);
    $attempt = $attempt->fetch();

    $answers = $db->prepare("
        SELECT an.*, q.question_text, q.option_a, q.option_b, q.option_c, q.option_d,
               q.correct_answer, q.type, q.marks
        FROM answers an JOIN questions q ON an.question_id=q.id
        WHERE an.attempt_id=?
    ");
    $answers->execute([$attemptId]);
    $answers = $answers->fetchAll();
}

// ── LOAD TEST ────────────────────────────────────────────────
elseif (!empty($token)) {
    $invite = $db->prepare("SELECT ti.*, t.title, t.subject, t.description, t.duration_minutes, t.is_active, s.name as student_name, s.email FROM test_invites ti JOIN tests t ON ti.test_id=t.id JOIN students s ON ti.student_id=s.id WHERE ti.token=?");
    $invite->execute([$token]);
    $invite = $invite->fetch();

    if (!$invite) { $error = 'Yeh link galat hai ya expire ho gayi hai.'; }
    elseif (!$invite['is_active']) { $error = 'Yeh test abhi active nahi hai. Teacher se contact karein.'; }
    elseif ($invite['status'] === 'completed') { $error = 'Aapne yeh test pehle hi de diya hai!'; }
    else {
        // Start attempt if not started
        $existingAttempt = $db->prepare("SELECT id FROM attempts WHERE invite_id=? AND status='started'");
        $existingAttempt->execute([$invite['id']]);
        $existingAttempt = $existingAttempt->fetch();

        if (!$existingAttempt) {
            $ins = $db->prepare("INSERT INTO attempts (invite_id) VALUES(?)");
            $ins->execute([$invite['id']]);
            $attemptId = $db->lastInsertId();
            $db->prepare("UPDATE test_invites SET status='attempted' WHERE id=?")->execute([$invite['id']]);
        } else {
            $attemptId = $existingAttempt['id'];
        }

        $questions = $db->prepare("SELECT * FROM questions WHERE test_id=? ORDER BY sort_order, id");
        $questions->execute([$invite['test_id']]);
        $questions = $questions->fetchAll();
        $page = 'test';
    }
}
?>
<!DOCTYPE html>
<html lang="hi">
<head>
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width,initial-scale=1"/>
<title>Online Test Portal</title>
<link href="https://fonts.googleapis.com/css2?family=Baloo+2:wght@400;600;700;800&family=Hind:wght@300;400;500;600&display=swap" rel="stylesheet"/>
<style>
:root {
  --primary: #2563eb;
  --primary-dark: #1d4ed8;
  --success: #16a34a;
  --danger: #dc2626;
  --warn: #d97706;
  --bg: #f0f4ff;
  --card: #ffffff;
  --text: #1e293b;
  --muted: #64748b;
  --border: #e2e8f0;
  --radius: 14px;
  --shadow: 0 4px 24px rgba(37,99,235,0.10);
}
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
html{scroll-behavior:smooth}
body{font-family:'Hind',sans-serif;background:var(--bg);color:var(--text);min-height:100vh}
h1,h2,h3,.num{font-family:'Baloo 2',sans-serif}

/* ── HEADER ── */
.site-header{background:var(--primary);color:#fff;padding:1rem 1.5rem;display:flex;align-items:center;justify-content:space-between;box-shadow:0 2px 12px rgba(37,99,235,0.3)}
.site-header h1{font-size:1.3rem;font-weight:800;letter-spacing:-0.01em}
.site-header span{font-size:0.8rem;opacity:0.8}

/* ── TIMER ── */
#timer-bar{background:#1d4ed8;padding:0.6rem 1.5rem;display:flex;align-items:center;justify-content:space-between;color:#fff;font-size:0.88rem}
#timer-bar.warn{background:#b45309}
#timer-bar.danger{background:#b91c1c;animation:blink 1s infinite}
@keyframes blink{0%,100%{opacity:1}50%{opacity:0.6}}
#timer-display{font-family:'Baloo 2';font-size:1.4rem;font-weight:800;letter-spacing:0.05em}

/* ── MAIN WRAPPER ── */
.wrap{max-width:860px;margin:0 auto;padding:2rem 1rem 4rem}

/* ── WELCOME CARD ── */
.welcome-card{background:var(--card);border-radius:var(--radius);box-shadow:var(--shadow);padding:3rem 2.5rem;text-align:center}
.welcome-card .icon{font-size:4rem;margin-bottom:1rem}
.welcome-card h2{font-size:2rem;margin-bottom:0.5rem;color:var(--primary)}
.welcome-card p{color:var(--muted);margin-bottom:0.3rem;font-size:0.97rem}
.info-pills{display:flex;flex-wrap:wrap;gap:0.6rem;justify-content:center;margin:1.5rem 0}
.pill{background:var(--bg);border:1px solid var(--border);border-radius:100px;padding:0.3rem 1rem;font-size:0.83rem;color:var(--muted);display:flex;align-items:center;gap:0.4rem}
.start-btn{background:var(--primary);color:#fff;border:none;padding:1rem 2.5rem;border-radius:10px;font-size:1.1rem;font-family:'Baloo 2';font-weight:700;cursor:pointer;transition:all 0.2s;margin-top:1rem;width:100%}
.start-btn:hover{background:var(--primary-dark);transform:translateY(-2px);box-shadow:0 8px 24px rgba(37,99,235,0.3)}

/* ── QUESTION CARD ── */
.q-card{background:var(--card);border-radius:var(--radius);box-shadow:var(--shadow);margin-bottom:1.2rem;overflow:hidden;border:2px solid transparent;transition:border-color 0.2s}
.q-card.answered{border-color:#bfdbfe}
.q-header{background:var(--primary);color:#fff;padding:0.7rem 1.2rem;display:flex;align-items:center;gap:0.8rem}
.q-num{background:rgba(255,255,255,0.25);border-radius:50%;width:28px;height:28px;display:flex;align-items:center;justify-content:center;font-family:'Baloo 2';font-weight:800;font-size:0.9rem;flex-shrink:0}
.q-type-badge{background:rgba(255,255,255,0.2);padding:0.15rem 0.6rem;border-radius:100px;font-size:0.7rem;font-weight:600;letter-spacing:0.05em}
.q-marks{margin-left:auto;font-size:0.78rem;opacity:0.85}
.q-body{padding:1.3rem 1.5rem}
.q-text{font-size:1.02rem;font-weight:500;margin-bottom:1.2rem;line-height:1.6}
.options{display:flex;flex-direction:column;gap:0.7rem}
.option-label{display:flex;align-items:center;gap:0.75rem;cursor:pointer;padding:0.75rem 1rem;border:1.5px solid var(--border);border-radius:10px;transition:all 0.2s;font-size:0.95rem}
.option-label:hover{border-color:var(--primary);background:#eff6ff}
.option-label input{accent-color:var(--primary);width:18px;height:18px;flex-shrink:0}
.option-label input:checked ~ .option-text{color:var(--primary);font-weight:600}
.option-label:has(input:checked){border-color:var(--primary);background:#eff6ff}
.opt-letter{width:28px;height:28px;border-radius:50%;background:var(--bg);border:1.5px solid var(--border);display:flex;align-items:center;justify-content:center;font-family:'Baloo 2';font-weight:700;font-size:0.85rem;flex-shrink:0;color:var(--primary)}
.tf-options{display:flex;gap:1rem}
.tf-label{flex:1;display:flex;align-items:center;justify-content:center;gap:0.5rem;cursor:pointer;padding:0.85rem;border:1.5px solid var(--border);border-radius:10px;transition:all 0.2s;font-weight:600;font-size:1rem}
.tf-label:hover{border-color:var(--primary);background:#eff6ff}
.tf-label:has(input:checked){border-color:var(--primary);background:#eff6ff;color:var(--primary)}
.short-answer{width:100%;border:1.5px solid var(--border);border-radius:10px;padding:0.8rem 1rem;font-family:'Hind';font-size:0.95rem;outline:none;resize:vertical;min-height:80px;transition:border-color 0.2s}
.short-answer:focus{border-color:var(--primary)}

/* ── PROGRESS ── */
.progress-wrap{background:var(--card);border-radius:var(--radius);box-shadow:var(--shadow);padding:1rem 1.5rem;margin-bottom:1.5rem;display:flex;align-items:center;gap:1rem;position:sticky;top:0;z-index:50}
.progress-track{flex:1;height:8px;background:var(--border);border-radius:100px;overflow:hidden}
.progress-fill{height:100%;background:linear-gradient(90deg,var(--primary),#60a5fa);border-radius:100px;transition:width 0.4s}
.progress-text{font-size:0.82rem;color:var(--muted);white-space:nowrap;font-weight:600}

/* ── SUBMIT ── */
.submit-area{background:var(--card);border-radius:var(--radius);box-shadow:var(--shadow);padding:1.5rem;text-align:center;margin-top:1.5rem}
.submit-area p{color:var(--muted);font-size:0.9rem;margin-bottom:1rem}
.submit-btn{background:var(--success);color:#fff;border:none;padding:1rem 3rem;border-radius:10px;font-size:1.1rem;font-family:'Baloo 2';font-weight:700;cursor:pointer;transition:all 0.2s;display:inline-flex;align-items:center;gap:0.5rem}
.submit-btn:hover{background:#15803d;transform:translateY(-2px);box-shadow:0 8px 24px rgba(22,163,74,0.3)}
.submit-btn:disabled{background:var(--muted);cursor:not-allowed;transform:none}

/* ── RESULT ── */
.result-card{background:var(--card);border-radius:var(--radius);box-shadow:var(--shadow);padding:2.5rem;text-align:center;margin-bottom:1.5rem}
.result-icon{font-size:5rem;margin-bottom:0.5rem}
.result-score{font-size:4rem;font-weight:800;line-height:1;margin-bottom:0.3rem}
.result-score.pass{color:var(--success)}
.result-score.fail{color:var(--danger)}
.result-label{font-size:1.1rem;color:var(--muted)}
.result-stats{display:flex;flex-wrap:wrap;gap:1rem;justify-content:center;margin:1.5rem 0}
.rstat{background:var(--bg);border-radius:10px;padding:0.8rem 1.5rem;text-align:center;min-width:110px}
.rstat .n{font-family:'Baloo 2';font-size:1.6rem;font-weight:800;color:var(--primary)}
.rstat .l{font-size:0.75rem;color:var(--muted);text-transform:uppercase;letter-spacing:0.05em}
.pass-badge{display:inline-block;background:#dcfce7;color:var(--success);padding:0.4rem 1.2rem;border-radius:100px;font-weight:700;font-size:0.95rem;border:1.5px solid #86efac}
.fail-badge{display:inline-block;background:#fee2e2;color:var(--danger);padding:0.4rem 1.2rem;border-radius:100px;font-weight:700;font-size:0.95rem;border:1.5px solid #fca5a5}

/* ── ANSWER REVIEW ── */
.review-card{background:var(--card);border-radius:var(--radius);box-shadow:var(--shadow);margin-bottom:1rem;overflow:hidden}
.review-header{padding:0.7rem 1.2rem;display:flex;align-items:center;gap:0.7rem;font-size:0.88rem}
.review-header.correct{background:#dcfce7;color:var(--success)}
.review-header.wrong{background:#fee2e2;color:var(--danger)}
.review-body{padding:1rem 1.2rem;font-size:0.93rem}
.review-q{font-weight:600;margin-bottom:0.5rem;line-height:1.5}
.review-ans{display:flex;gap:0.5rem;align-items:flex-start;margin-top:0.4rem;font-size:0.88rem}
.review-ans .label{font-weight:600;white-space:nowrap;min-width:100px}

/* ── ERROR PAGE ── */
.error-card{background:var(--card);border-radius:var(--radius);box-shadow:var(--shadow);padding:3rem;text-align:center}
.error-card .icon{font-size:4rem}
.error-card h2{color:var(--danger);margin:1rem 0 0.5rem}
.error-card p{color:var(--muted)}

/* ── RESPONSIVE ── */
@media(max-width:600px){
  .wrap{padding:1rem 0.8rem 3rem}
  .welcome-card{padding:2rem 1.2rem}
  .q-body{padding:1rem}
  .tf-options{flex-direction:column}
  .result-stats{gap:0.7rem}
  .rstat{min-width:80px;padding:0.6rem 0.8rem}
  .site-header h1{font-size:1rem}
  #timer-display{font-size:1.1rem}
}
</style>
</head>
<body>

<header class="site-header">
  <h1>📝 Pushpendra Sir — Online Test</h1>
  <span>Student Portal</span>
</header>

<?php if ($page === 'test'): ?>
<!-- TIMER BAR -->
<div id="timer-bar">
  <span>⏰ Bacha hua samay:</span>
  <span id="timer-display">--:--</span>
  <span><?= htmlspecialchars($invite['title']) ?></span>
</div>
<?php endif; ?>

<div class="wrap">

<?php if ($error): ?>
  <div class="error-card">
    <div class="icon">⚠️</div>
    <h2>Khed Hai!</h2>
    <p><?= htmlspecialchars($error) ?></p>
  </div>

<?php elseif ($page === 'home'): ?>
  <div class="welcome-card">
    <div class="icon">🎓</div>
    <h2><?= htmlspecialchars($invite['title']) ?></h2>
    <p style="font-size:1.05rem;margin-bottom:0.2rem">Namaste, <strong><?= htmlspecialchars($invite['student_name']) ?></strong> Ji! 👋</p>
    <p><?= htmlspecialchars($invite['description']) ?></p>
    <div class="info-pills">
      <span class="pill">📚 <?= htmlspecialchars($invite['subject']) ?></span>
      <span class="pill">⏱️ <?= $invite['duration_minutes'] ?> minute</span>
      <span class="pill">❓ <?= count($questions) ?> prashn</span>
    </div>
    <div style="background:#fffbeb;border:1.5px solid #fde68a;border-radius:10px;padding:1rem;text-align:left;margin-bottom:1rem">
      <strong>⚠️ Dhyan den:</strong>
      <ul style="margin-top:0.5rem;padding-left:1.2rem;color:var(--muted);font-size:0.9rem;line-height:1.8">
        <li>Ek baar start karne ke baad wapas nahi aa sakte</li>
        <li>Internet connection band na karein</li>
        <li>Samay khatam hone par test automatic submit ho jaayega</li>
        <li>Ek hi baar test de sakte hain</li>
      </ul>
    </div>
    <form method="POST" action="index.php?token=<?= htmlspecialchars($token) ?>">
      <input type="hidden" name="action" value="start"/>
      <button type="submit" class="start-btn" onclick="return confirm('Kya aap test shuru karna chahte hain?')">🚀 Test Shuru Karein</button>
    </form>
  </div>
  <?php
  // Redirect after "start" — reload same page to actually start
  if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action']??'')==='start') {
      header("Location: index.php?token=$token"); exit;
  }
  ?>

<?php elseif ($page === 'test'): ?>
  <div class="progress-wrap" id="progressWrap">
    <div class="progress-track"><div class="progress-fill" id="progressFill" style="width:0%"></div></div>
    <div class="progress-text" id="progressText">0 / <?= count($questions) ?> jawab</div>
  </div>

  <form method="POST" action="index.php?token=<?= htmlspecialchars($token) ?>" id="testForm">
    <input type="hidden" name="action" value="submit"/>
    <input type="hidden" name="attempt_id" value="<?= $attemptId ?>"/>

    <?php foreach ($questions as $i => $q): ?>
    <div class="q-card" id="qcard-<?= $q['id'] ?>">
      <div class="q-header">
        <div class="q-num"><?= $i+1 ?></div>
        <span class="q-type-badge">
          <?= $q['type']==='mcq' ? 'MCQ' : ($q['type']==='truefalse' ? 'Sahi/Galat' : 'Laghu Uttar') ?>
        </span>
        <span class="q-marks"><?= $q['marks'] ?> Ank</span>
      </div>
      <div class="q-body">
        <div class="q-text"><?= htmlspecialchars($q['question_text']) ?></div>

        <?php if ($q['type']==='mcq'): ?>
        <div class="options">
          <?php foreach (['A'=>$q['option_a'],'B'=>$q['option_b'],'C'=>$q['option_c'],'D'=>$q['option_d']] as $letter=>$opt): ?>
          <?php if ($opt): ?>
          <label class="option-label">
            <input type="radio" name="q_<?= $q['id'] ?>" value="<?= $letter ?>" onchange="markAnswered(<?= $q['id'] ?>)"/>
            <span class="opt-letter"><?= $letter ?></span>
            <span class="option-text"><?= htmlspecialchars($opt) ?></span>
          </label>
          <?php endif; ?>
          <?php endforeach; ?>
        </div>

        <?php elseif ($q['type']==='truefalse'): ?>
        <div class="tf-options">
          <label class="tf-label">
            <input type="radio" name="q_<?= $q['id'] ?>" value="true" onchange="markAnswered(<?= $q['id'] ?>)" style="display:none"/>
            ✅ Sahi (True)
          </label>
          <label class="tf-label">
            <input type="radio" name="q_<?= $q['id'] ?>" value="false" onchange="markAnswered(<?= $q['id'] ?>)" style="display:none"/>
            ❌ Galat (False)
          </label>
        </div>

        <?php else: ?>
        <textarea class="short-answer" name="q_<?= $q['id'] ?>" placeholder="Yahan apna jawab likhein..." rows="3" oninput="markAnswered(<?= $q['id'] ?>)"></textarea>
        <?php endif; ?>
      </div>
    </div>
    <?php endforeach; ?>

    <div class="submit-area">
      <p id="unanswered-msg"></p>
      <button type="submit" class="submit-btn" id="submitBtn" onclick="return confirmSubmit()">
        ✅ Test Submit Karein
      </button>
    </div>
  </form>

  <script>
    const totalQ = <?= count($questions) ?>;
    const durationSec = <?= $invite['duration_minutes'] * 60 ?>;
    let timeLeft = durationSec;
    let answered = {};

    function markAnswered(id) {
      answered[id] = true;
      document.getElementById('qcard-'+id).classList.add('answered');
      updateProgress();
    }
    function updateProgress() {
      const cnt = Object.keys(answered).length;
      const pct = Math.round(cnt/totalQ*100);
      document.getElementById('progressFill').style.width = pct+'%';
      document.getElementById('progressText').textContent = cnt+' / '+totalQ+' jawab';
    }

    // Timer
    const timerEl = document.getElementById('timer-display');
    const timerBar = document.getElementById('timer-bar');
    function updateTimer() {
      const m = Math.floor(timeLeft/60).toString().padStart(2,'0');
      const s = (timeLeft%60).toString().padStart(2,'0');
      timerEl.textContent = m+':'+s;
      if (timeLeft <= 60) timerBar.className = 'danger';
      else if (timeLeft <= 300) timerBar.className = 'warn';
      if (timeLeft <= 0) {
        alert('⏰ Samay khatam! Test automatic submit ho raha hai.');
        document.getElementById('testForm').submit();
        return;
      }
      timeLeft--;
      setTimeout(updateTimer, 1000);
    }
    updateTimer();

    function confirmSubmit() {
      const cnt = Object.keys(answered).length;
      const unanswered = totalQ - cnt;
      if (unanswered > 0) {
        return confirm('Aapne '+unanswered+' prashn chhod diye hain. Kya aap phir bhi submit karna chahte hain?');
      }
      return confirm('Kya aap test submit karna chahte hain?');
    }

    // Warn on leave
    window.onbeforeunload = function() { return 'Test chal raha hai! Page band karne se data ja sakta hai.'; };
    document.getElementById('testForm').onsubmit = function() { window.onbeforeunload = null; };
  </script>

<?php elseif ($page === 'result'): ?>
  <?php
    $passed = $attempt['score'] >= $attempt['pass_marks'];
    $pct = $attempt['percentage'];
  ?>
  <div class="result-card">
    <div class="result-icon"><?= $passed ? '🏆' : '📖' ?></div>
    <div class="result-score <?= $passed?'pass':'fail' ?>"><?= $pct ?>%</div>
    <div class="result-label"><?= htmlspecialchars($attempt['student_name']) ?> — <?= htmlspecialchars($attempt['title']) ?></div>
    <div class="result-stats">
      <div class="rstat"><div class="n"><?= $attempt['score'] ?></div><div class="l">Prapt Ank</div></div>
      <div class="rstat"><div class="n"><?= $attempt['total_marks'] ?></div><div class="l">Kul Ank</div></div>
      <div class="rstat"><div class="n"><?= count($answers) ?></div><div class="l">Prashn</div></div>
      <div class="rstat"><div class="n"><?= array_sum(array_column($answers,'is_correct')) ?></div><div class="l">Sahi</div></div>
    </div>
    <div>
      <?php if ($passed): ?>
        <span class="pass-badge">✅ UTTEEN — Badhaai ho!</span>
      <?php else: ?>
        <span class="fail-badge">❌ FAIL — Mehnat karein!</span>
      <?php endif; ?>
    </div>
  </div>

  <h3 style="margin-bottom:1rem;font-family:'Baloo 2'">📋 Uttar Samiksha (Answer Review)</h3>
  <?php foreach ($answers as $i => $a): ?>
  <div class="review-card">
    <div class="review-header <?= $a['is_correct']?'correct':'wrong' ?>">
      <?= $a['is_correct'] ? '✅ Sahi' : '❌ Galat' ?> — <?= $a['marks'] ?> ank
      <?php if ($a['is_correct']): ?> · +<?= $a['marks_obtained'] ?> ank mile<?php endif; ?>
    </div>
    <div class="review-body">
      <div class="review-q"><?= $i+1 ?>. <?= htmlspecialchars($a['question_text']) ?></div>
      <div class="review-ans"><span class="label" style="color:var(--muted)">Aapka jawab:</span>
        <span style="color:<?= $a['is_correct']?'var(--success)':'var(--danger)' ?>;font-weight:600"><?= htmlspecialchars($a['given_answer'] ?: '(koi jawab nahi)') ?></span>
      </div>
      <?php if (!$a['is_correct']): ?>
      <div class="review-ans"><span class="label" style="color:var(--success)">Sahi jawab:</span>
        <span style="color:var(--success);font-weight:600"><?= htmlspecialchars($a['correct_answer']) ?></span>
      </div>
      <?php endif; ?>
    </div>
  </div>
  <?php endforeach; ?>
  <div style="text-align:center;margin-top:1.5rem;color:var(--muted);font-size:0.9rem">
    Dhanyavaad test dene ke liye! 🙏 Pushpendra Sir se apna result confirm karein.
  </div>
<?php endif; ?>
</div>
</body>
</html>
