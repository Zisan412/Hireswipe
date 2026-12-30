<?php
require __DIR__ . '/config.php';
require __DIR__ . '/demo_data.php';
require __DIR__ . '/jobs_store.php';
require __DIR__ . '/hire_store.php';
require_once __DIR__ . '/notification_store.php';

$user = require_login();
if ($user['onboarding_status'] !== 'completed') redirect(next_screen($user));

$uid        = (int)$user['id'];
$role       = (string)$user['role'];
$isEmployer = $role === 'employer';
$p          = profile_get($isEmployer ? 'employer' : 'employee', $uid) ?? [];
csrf_field();

$all = $isEmployer ? demo_candidates() : array_merge(job_cards(), demo_jobs());
$ids = array_column($all, 'id');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'notifications_read') {
        notification_mark_read($uid);
        header('Content-Type: application/json');
        echo json_encode(['ok' => true]);
        exit;
    }

    if ($action === 'notification_settings') {
        notification_save_master($uid, isset($_POST['master_notifications']) && $_POST['master_notifications'] === '1');
        notification_save_settings($uid, $role, (array)($_POST['notifications'] ?? []));
        redirect('profile.php#notifications');
    }

    if ($action === 'reset') {
        swipe_reset($uid, $role);
        redirect('home.php');
    }

    if ($action === 'swipe') {
        $id  = (string)($_POST['id'] ?? '');
        $dir = (string)($_POST['dir'] ?? '');
        if (in_array($id, $ids, true) && in_array($dir, ['accept', 'reject'], true)) {
            swipe_record($uid, $role, $id, $dir);

            // Mutual-match interview creation for posted jobs (id format "pj{jobId}")
            if (!$isEmployer && $dir === 'accept' && preg_match('/^pj(\d+)$/', $id, $m)) {
                $jobId = (int)$m[1];
                $s = store_load();
                $job = $s['jobs'][$jobId] ?? null;
                if ($job && empty($job['deleted_at'])) {
                    $empUid = (int)$job['employer_uid'];
                    $existingAppId = null;
                    foreach ($s['applications'] ?? [] as $aid => $a) {
                        if ((int)$a['employee_uid'] === $uid && (int)$a['job_id'] === $jobId) {
                            $existingAppId = $aid;
                            break;
                        }
                    }
                    $now = date('Y-m-d H:i:s');
                    if ($existingAppId !== null) {
                        $s['applications'][$existingAppId]['employee_interested'] = true;
                        $s['applications'][$existingAppId]['applied_flag'] = true;
                        $s['applications'][$existingAppId]['updated_at'] = $now;
                        $matched = !empty($s['applications'][$existingAppId]['employer_interested']);
                    } else {
                        $aid = $s['next_id']++;
                        $s['applications'][$aid] = [
                            'id'                  => $aid,
                            'employee_uid'        => $uid,
                            'employer_uid'        => $empUid,
                            'job_id'              => $jobId,
                            'applied_flag'        => true,
                            'employee_interested' => true,
                            'employer_interested' => false,
                            'created_at'          => $now,
                            'updated_at'          => $now,
                        ];
                        $matched = false;
                    }
                    if ($matched) {
                        interview_create($s, $uid, $empUid, $jobId);
                    }
                    store_save($s);
                    notification_add($empUid, 'application', 'New applicant', ($p['name'] ?? $user['name']) . ' is interested in ' . $job['title'] . '.');
                    if ($matched) {
                        notification_add($uid, 'match_found', 'Match found!', 'Your interview for ' . $job['title'] . ' is ready.');
                        notification_add($empUid, 'match_found', 'Match found!', 'Interview created with ' . ($p['name'] ?? $user['name']) . '.');
                    }
                }
            }
        }
        header('Content-Type: application/json');
        echo json_encode(['ok' => true]);
        exit;
    }

    header('Content-Type: application/json');
    echo json_encode(['ok' => true]);
    exit;
}

$done = swipe_get_all($uid, $role);

// Also hide already-applied jobs on job seeker Home (D4)
$appliedCardIds = [];
if (!$isEmployer) {
    foreach (applied_by($uid) as $a) {
        if (!empty($a['job_id'])) {
            $appliedCardIds['pj' . (int)$a['job_id']] = true;
        }
    }
}

$cards    = array_values(array_filter($all, fn($c) => !isset($done[$c['id']]) && !isset($appliedCardIds[$c['id']])));
$accepted = count(array_filter($done, fn($d) => $d === 'accept'));
$rejected = count($done) - $accepted;
$notes    = notification_list($uid);
$unread   = notification_unread_count($uid);

$boot = [
    'csrf'   => $_SESSION['csrf'],
    'cards'  => $cards,
    'stats'  => ['accepted' => $accepted, 'rejected' => $rejected],
    'labels' => $isEmployer ? ['accept' => 'Accept', 'reject' => 'Reject'] : ['accept' => 'Interested', 'reject' => 'Not interested'],
];

$ic = fn(string $d) => '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';
$filterLocs = array_values(array_unique(array_filter(array_column($all, 'loc'))));
sort($filterLocs);
$filterInds = array_values(array_unique(array_filter(array_column($all, 'ind'))));
sort($filterInds);
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Home · HireSwipe</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,600;12..96,700&family=DM+Sans:wght@400;500;600&display=swap">
  <link rel="stylesheet" href="assets/style.css">
  <link rel="stylesheet" href="assets/home.css?v=<?= filemtime(__DIR__ . '/assets/home.css') ?>">
</head>
<body class="home">
<div class="app">
  <header class="top">
    <a class="brand" href="home.php">Hire<b>Swipe</b></a>
    <nav class="topnav" aria-label="Main">
      <?php if ($isEmployer): ?>
        <a class="nl" href="search.php"><?= $ic('<circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/>') ?>Search</a>
        <a class="nl" href="jobs.php"><?= $ic('<rect x="3" y="3" width="18" height="18" rx="3"/><path d="M12 8v8M8 12h8"/>') ?>Post Job</a>
      <?php else: ?>
        <button class="nl" type="button" data-tab="search"><?= $ic('<circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/>') ?>Search</button>
        <a class="nl" href="apply.php"><?= $ic('<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 8h8M8 12h8M8 16h5"/>') ?>Apply</a>
      <?php endif; ?>
      <a class="nl" href="interviews.php"><?= $ic('<rect x="3" y="6" width="13" height="12" rx="2"/><path d="M16 10l5-3v10l-5-3z"/>') ?>Interview</a>
      <div class="nwrap">
        <button class="nl" type="button" id="bell" aria-haspopup="true" aria-expanded="false">
          <?= $ic('<path d="M6 9a6 6 0 0 1 12 0c0 6 2 7 2 7H4s2-1 2-7"/><path d="M10 20a2 2 0 0 0 4 0"/>') ?>Notifications
          <?php if ($unread): ?><span class="badge" id="badge"><?= $unread ?></span><?php endif; ?>
        </button>
        <div class="drawer" id="notif" aria-label="Notifications">
          <h2>Notifications</h2>
          <?php if (empty($notes)): ?>
            <div class="empty"><b>No data found</b><p>You are all caught up.</p></div>
          <?php else: ?>
            <?php foreach ($notes as $n): ?>
              <div class="note <?= empty($n['is_read']) ? 'unread' : '' ?>">
                <div class="note-icon"><?= e($n['icon'] ?? '🔔') ?></div>
                <div class="note-content">
                  <b><?= e($n['title']) ?></b>
                  <p><?= e($n['message']) ?></p>
                  <small><?= e($n['time']) ?></small>
                </div>
              </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </div>
      <a class="nl" href="profile.php"><?= $ic('<circle cx="12" cy="8" r="4"/><path d="M4 21c1-4 4-6 8-6s7 2 8 6"/>') ?>Profile</a>
    </nav>
  </header>

  <main>
    <section class="tab active" id="tab-home">
      <div class="swipe" id="deck"></div>
      <div class="actions" id="actions">
        <button class="act no" type="button" id="btn-reject"><span><?= $ic('<path d="M6 6l12 12M18 6L6 18"/>') ?></span><?= e($boot['labels']['reject']) ?></button>
        <button class="act yes" type="button" id="btn-accept"><span><?= $ic('<path d="M5 12.5l4.5 4.5L19 7.5"/>') ?></span><?= e($boot['labels']['accept']) ?></button>
      </div>
    </section>

    <section class="tab" id="tab-search">
      <h1><?= $isEmployer ? 'Search candidates' : 'Search jobs' ?></h1>
      <div class="filters">
        <div class="field grow"><span class="lbl">Search</span>
          <input type="text" id="q" placeholder="<?= $isEmployer ? 'Search by name or location…' : 'Search by job title, company or location…' ?>" autocomplete="off">
        </div>
        <div class="field"><span class="lbl">Location</span>
          <select id="f-loc" aria-label="Filter by location"><option value="">All locations</option>
            <?php foreach ($filterLocs as $v): ?><option value="<?= e($v) ?>"><?= e($v) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="field"><span class="lbl">Industry</span>
          <select id="f-ind" aria-label="Filter by industry"><option value="">All industries</option>
            <?php foreach ($filterInds as $v): ?><option value="<?= e($v) ?>"><?= e($v) ?></option><?php endforeach; ?>
          </select>
        </div>
        <button type="button" id="f-clear" class="clear">Clear</button>
      </div>
      <p class="count" id="count"></p>
      <div class="list" id="results"></div>
    </section>
  </main>

  <div class="toast" id="toast" role="status"></div>
</div>
<script>window.HS = <?= json_encode($boot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;</script>
<script src="assets/home.js?v=<?= filemtime(__DIR__ . '/assets/home.js') ?>"></script>
</body>
</html>