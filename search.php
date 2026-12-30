<?php
require __DIR__ . '/config.php';
require __DIR__ . '/jobs_store.php';
require __DIR__ . '/hire_store.php';
require __DIR__ . '/nav.php';

$user = require_login();
if ($user['onboarding_status'] !== 'completed') redirect(next_screen($user));
if ($user['role'] !== 'employer') redirect('home.php');   // Search / invite is an employer screen

$uid  = (int)$user['id'];
$jobs = jobs_of($uid);
$jobIds = array_map(fn($j) => (int)$j['id'], $jobs);

/* ---------- actions ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';

    if ($action === 'invite') {                                            // H3 (+ H7: choose the job)
        $res = invite_create($uid, (int)($_POST['uid'] ?? 0), (int)($_POST['job'] ?? 0));
        $_SESSION['job_flash'] = match ($res) {
            'ok'        => ['ok', 'Invitation sent.'],
            'duplicate' => ['bad', 'You have already invited this person for this job.'],
            default     => ['bad', 'Something went wrong please try again later.'],
        };
        $back = ['tab' => 'people', 'q' => trim((string)($_POST['q'] ?? '')), 'job' => (int)($_POST['job'] ?? 0), 'page' => max(1, (int)($_POST['page'] ?? 1))];
        redirect('search.php?' . http_build_query(array_filter($back, fn($v) => $v !== '' && $v !== 0)));
    }
    if ($action === 'interest') {                                          // H6
        $_SESSION['job_flash'] = applicant_interest((int)($_POST['id'] ?? 0), $uid)
            ? ['ok', 'Interest recorded.'] : ['bad', 'Something went wrong please try again later.'];
        redirect('search.php?tab=applied&page=' . max(1, (int)($_POST['page'] ?? 1)));
    }
    redirect('search.php');
}

/* ---------- data for the four category buttons (H1) ---------- */
$tab = $_GET['tab'] ?? 'people';
if (!in_array($tab, ['people', 'job', 'invited', 'applied'], true)) $tab = 'people';
$page = max(1, (int)($_GET['page'] ?? 1));

$q       = trim((string)($_GET['q'] ?? ''));
$people  = people_search($q);
$invited = invitations_sent($uid);
$applied = applicants_of($uid);
$counts  = ['people' => count(people_search('')), 'job' => count($jobs), 'invited' => count($invited), 'applied' => count($applied)];
$labels  = ['people' => 'People', 'job' => 'Job', 'invited' => 'Invited', 'applied' => 'Applied'];

$selJob = (int)($_GET['job'] ?? 0);
if (!in_array($selJob, $jobIds, true)) $selJob = $jobIds[0] ?? 0;          // newest job by default
$alreadyInvited = $selJob ? invited_ids($uid, $selJob) : [];

app_page_start('Search', 'search', 'employer');
echo flash_html();
?>
    <section class="jcard">
      <h1>Search</h1>
      <nav class="cats" aria-label="Search categories">
        <?php foreach ($labels as $k => $l): ?>
          <a class="cat<?= $k === $tab ? ' on' : '' ?>" href="search.php?tab=<?= $k ?>"<?= $k === $tab ? ' aria-current="page"' : '' ?>><?= $l ?><span class="n"><?= $counts[$k] ?></span></a>
        <?php endforeach; ?>
      </nav>

<?php if ($tab === 'people'):                                             // H2
        [$rows, $total, $pages, $page] = paginate($people, $page); ?>
      <form method="get" action="search.php" class="pfilters">
        <input type="hidden" name="tab" value="people">
        <label class="grow">Search by name
          <input type="search" name="q" value="<?= e($q) ?>" placeholder="Type a name…" autocomplete="off" data-debounce>
        </label>
        <label>Invite for job
          <select name="job" id="jobsel" <?= $jobs ? '' : 'disabled' ?>>
            <?php foreach ($jobs as $j): ?><option value="<?= (int)$j['id'] ?>" <?= (int)$j['id'] === $selJob ? 'selected' : '' ?>><?= e($j['title']) ?></option><?php endforeach; ?>
            <?php if (!$jobs): ?><option>No jobs yet</option><?php endif; ?>
          </select>
        </label>
        <button class="find" type="submit">Search</button>
      </form>
      <?php if (!$jobs): ?>
        <div class="alert bad">Post a job first, then you can invite people to it. <a href="jobs.php">Post a job</a></div>
      <?php endif; ?>
      <p class="count"><?= $total ?> <?= $total === 1 ? 'person' : 'people' ?></p>
      <?php if (!$rows): ?>
        <div class="empty"><b>No data found</b><p>No candidates match your search.</p></div>
      <?php else: foreach ($rows as $r): $done = isset($alreadyInvited[$r['uid']]); ?>
        <article class="jrow">
          <div class="who2">
            <?= avatar($r['name'], $r['photo'], (string)$r['uid']) ?>
            <div class="jinfo">
              <b><?= e($r['name']) ?><?= $r['age'] !== null ? ', ' . (int)$r['age'] : '' ?></b>
              <small><?= e(implode(' · ', array_filter([$r['location'], $r['industry']]))) ?></small>
              <small><?= (int)$r['experience'] ?> yr exp · <?= e($r['type']) ?> · <?= e($r['salary']) ?> / year</small>
            </div>
          </div>
          <div class="jacts">
            <a class="mini" href="cv_download.php?uid=<?= (int)$r['uid'] ?>">CV</a>
            <?php if ($done): ?>
              <span class="st accepted">Invited</span>
            <?php else: ?>
              <form method="post" action="search.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="invite"><input type="hidden" name="uid" value="<?= (int)$r['uid'] ?>">
                <input type="hidden" name="job" value="<?= $selJob ?>"><input type="hidden" name="q" value="<?= e($q) ?>"><input type="hidden" name="page" value="<?= $page ?>">
                <button type="submit" class="mini primary" <?= $selJob ? '' : 'disabled' ?>>Invite</button>
              </form>
            <?php endif; ?>
          </div>
        </article>
      <?php endforeach; endif; ?>
      <?= pager($page, $pages, ['tab' => 'people', 'q' => $q, 'job' => $selJob]) ?>

<?php elseif ($tab === 'job'):                                            // H4
        [$rows, $total, $pages, $page] = paginate($jobs, $page); ?>
      <p class="count"><?= $total ?> <?= $total === 1 ? 'job' : 'jobs' ?> · <a href="jobs.php">Post a new job</a></p>
      <?php if (!$rows): ?>
        <div class="empty"><b>No data found</b><p>You have not posted any jobs yet.</p></div>
      <?php else: foreach ($rows as $j): ?>
        <article class="jrow">
          <div class="jinfo">
            <b><?= e($j['title']) ?></b>
            <small><?= e(implode(' · ', [EMPLOYER_EMPLOYMENT_TYPES[$j['employment_type']] ?? '', JOB_TYPES[$j['job_type']] ?? '', WORKPLACE_TYPES[$j['workplace_type']] ?? ''])) ?></small>
            <small><?= e(job_money($j['salary_currency'], $j['salary'])) ?> / year · <?= e(mb_strimwidth($j['location'], 0, 70, '…')) ?></small>
          </div>
          <div class="jacts">
            <a class="mini" href="jobs.php?edit=<?= (int)$j['id'] ?>">Edit</a>
            <form method="post" action="jobs.php" data-confirm="Are you sure you want to delete this job?">
              <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="back" value="search"><input type="hidden" name="id" value="<?= (int)$j['id'] ?>">
              <button type="submit" class="mini danger">Delete</button>
            </form>
          </div>
        </article>
      <?php endforeach; endif; ?>
      <?= pager($page, $pages, ['tab' => 'job']) ?>

<?php elseif ($tab === 'invited'):                                        // H5
        [$rows, $total, $pages, $page] = paginate($invited, $page); ?>
      <p class="count"><?= $total ?> invited</p>
      <?php if (!$rows): ?>
        <div class="empty"><b>No data found</b><p>You have not invited anyone yet. Use the People tab to invite candidates.</p></div>
      <?php else: foreach ($rows as $r): ?>
        <article class="jrow">
          <div class="who2">
            <?= avatar($r['name'], $r['photo'], (string)$r['uid']) ?>
            <div class="jinfo">
              <b><?= e($r['name']) ?></b>
              <small>Invited for <?= e($r['job']) ?></small>
              <small><?= e(date('j M Y', strtotime($r['when']))) ?></small>
            </div>
          </div>
          <div class="jacts"><span class="st <?= e($r['status']) ?>"><?= e(INVITE_STATUS[$r['status']] ?? $r['status']) ?></span></div>
        </article>
      <?php endforeach; endif; ?>
      <?= pager($page, $pages, ['tab' => 'invited']) ?>

<?php else:                                                               // H6
        [$rows, $total, $pages, $page] = paginate($applied, $page); ?>
      <p class="count"><?= $total ?> <?= $total === 1 ? 'applicant' : 'applicants' ?></p>
      <?php if (!$rows): ?>
        <div class="empty"><b>No data found</b><p>Nobody has applied to your jobs yet.</p></div>
      <?php else: foreach ($rows as $r): ?>
        <article class="jrow">
          <div class="who2">
            <?= avatar($r['name'], $r['photo'], (string)$r['uid']) ?>
            <div class="jinfo">
              <b><?= e($r['name']) ?><?= $r['age'] !== null ? ', ' . (int)$r['age'] : '' ?></b>
              <small>Applied for <?= e($r['job']) ?></small>
              <small><?= (int)$r['experience'] ?> yr exp · <?= e($r['salary']) ?> / year · <?= e(date('j M Y', strtotime($r['when']))) ?></small>
            </div>
          </div>
          <div class="jacts">
            <?php if ($r['interested']): ?>
              <span class="st accepted">Interested ✓</span>
            <?php else: ?>
              <form method="post" action="search.php">
                <?= csrf_field() ?><input type="hidden" name="action" value="interest"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="page" value="<?= $page ?>">
                <button type="submit" class="mini primary">Show interest</button>
              </form>
            <?php endif; ?>
          </div>
        </article>
      <?php endforeach; endif; ?>
      <?= pager($page, $pages, ['tab' => 'applied']) ?>
<?php endif; ?>
    </section>
<?php app_page_end();