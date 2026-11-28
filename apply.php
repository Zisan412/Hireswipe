<?php
require __DIR__ . '/config.php';
require __DIR__ . '/jobs_store.php';
require __DIR__ . '/hire_store.php';
require __DIR__ . '/nav.php';

/* Job seeker "Apply" tab (requirements 6.5, kept small): Invited / Applied / More jobs for you.
   It is here so the employer's invitations (H3, H5) and applicants (H6) can be tried end to end. */
$user = require_login();
if ($user['onboarding_status'] !== 'completed') redirect(next_screen($user));
if ($user['role'] !== 'employee') redirect('home.php');

$uid = (int)$user['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';
    $tab = 'invited';

    if ($action === 'respond') {                                            // E2
        $answer = ($_POST['answer'] ?? '') === 'accept' ? 'accepted' : 'declined';
        if (invite_respond((int)($_POST['id'] ?? 0), $uid, $answer)) {
            $_SESSION['job_flash'] = $answer === 'accepted' ? ['ok', 'Congratulations! Job accepted!'] : ['ok', 'Application rejected'];
        } else {
            $_SESSION['job_flash'] = ['bad', 'Something went wrong please try again later.'];
        }
    } elseif ($action === 'apply') {                                        // E4
        $tab = 'more';
        $_SESSION['job_flash'] = match (apply_to_job($uid, (int)($_POST['job'] ?? 0))) {
            'ok'        => ['ok', 'Applied successfully!'],
            'duplicate' => ['bad', 'You have already applied for this job.'],
            default     => ['bad', 'Something went wrong please try again later.'],
        };
    }
    $back = ['tab' => $tab, 'q' => trim((string)($_POST['q'] ?? '')), 'page' => max(1, (int)($_POST['page'] ?? 1))];
    redirect('apply.php?' . http_build_query(array_filter($back, fn($v) => $v !== '' && $v !== 1)));
}

$tab  = $_GET['tab'] ?? 'invited';
if (!in_array($tab, ['invited', 'applied', 'more'], true)) $tab = 'invited';
$page = max(1, (int)($_GET['page'] ?? 1));
$q    = trim((string)($_GET['q'] ?? ''));

/* jobs rejected on Home are never offered again (swipes live in the session for now; card id = "pj" + job id) */
$rejected = [];
foreach ($_SESSION['swipes'][$uid] ?? [] as $cardId => $dir)
    if ($dir === 'reject' && preg_match('/^pj(\d+)$/', (string)$cardId, $m)) $rejected[] = (int)$m[1];

$invited = invitations_for($uid);
$applied = applied_by($uid);
$more    = jobs_to_apply($uid, $q, $rejected);
$counts  = ['invited' => count($invited), 'applied' => count($applied), 'more' => count(jobs_to_apply($uid, '', $rejected))];
$labels  = ['invited' => 'Invited', 'applied' => 'Applied', 'more' => 'More jobs for you'];

app_page_start('Apply', 'apply', 'employee');
echo flash_html();
?>
    <section class="jcard">
      <h1>Apply</h1>
      <nav class="cats" aria-label="Apply categories">
        <?php foreach ($labels as $k => $l): ?>
          <a class="cat<?= $k === $tab ? ' on' : '' ?>" href="apply.php?tab=<?= $k ?>"<?= $k === $tab ? ' aria-current="page"' : '' ?>><?= $l ?><span class="n"><?= $counts[$k] ?></span></a>
        <?php endforeach; ?>
      </nav>

<?php if ($tab === 'invited'): [$rows, $total, $pages, $page] = paginate($invited, $page); ?>
      <?php if (!$rows): ?>
        <div class="empty"><b>No data found</b><p>No invitations yet.</p></div>
      <?php else: foreach ($rows as $r): ?>
        <article class="jrow">
          <div class="who2">
            <?= avatar($r['company'], $r['photo'], (string)$r['employer_uid']) ?>
            <div class="jinfo">
              <b><?= e($r['company']) ?></b>
              <small><?= e($r['title']) ?> · <?= e($r['type']) ?></small>
              <small><?= e(mb_strimwidth($r['location'], 0, 70, '…')) ?></small>
            </div>
          </div>
          <div class="jacts">
            <?php if ($r['status'] === 'pending'): ?>
              <?php foreach (['accept' => ['Accept', 'mini primary'], 'decline' => ['Decline', 'mini danger']] as $ans => [$lbl, $cls]): ?>
                <form method="post" action="apply.php">
                  <?= csrf_field() ?><input type="hidden" name="action" value="respond"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="answer" value="<?= $ans ?>">
                  <button type="submit" class="<?= $cls ?>"><?= $lbl ?></button>
                </form>
              <?php endforeach; ?>
            <?php else: ?>
              <span class="st <?= e($r['status']) ?>"><?= e(INVITE_STATUS[$r['status']] ?? $r['status']) ?></span>
            <?php endif; ?>
          </div>
        </article>
      <?php endforeach; endif; ?>
      <?= pager($page, $pages, ['tab' => 'invited']) ?>

<?php elseif ($tab === 'applied'): [$rows, $total, $pages, $page] = paginate($applied, $page); ?>
      <?php if (!$rows): ?>
        <div class="empty"><b>No data found</b><p>You have not applied to any job yet.</p></div>
      <?php else: foreach ($rows as $r): ?>
        <article class="jrow">
          <div class="who2">
            <?= avatar($r['company'], $r['photo'], (string)$r['employer_uid']) ?>
            <div class="jinfo"><b><?= e($r['company']) ?></b><small><?= e($r['title']) ?></small><small>Applied <?= e(date('j M Y', strtotime($r['when']))) ?></small></div>
          </div>
          <div class="jacts"><span class="st pending">Applied</span></div>
        </article>
      <?php endforeach; endif; ?>
      <?= pager($page, $pages, ['tab' => 'applied']) ?>

<?php else: [$rows, $total, $pages, $page] = paginate($more, $page); ?>
      <form method="get" action="apply.php" class="pfilters">
        <input type="hidden" name="tab" value="more">
        <label class="grow">Search jobs
          <input type="search" name="q" value="<?= e($q) ?>" placeholder="Job title, company or location…" autocomplete="off" data-debounce>
        </label>
        <button class="find" type="submit">Search</button>
      </form>
      <?php if (!$rows): ?>
        <div class="empty"><b>No data found</b><p>No jobs to show right now.</p></div>
      <?php else: foreach ($rows as $r): ?>
        <article class="jrow">
          <div class="who2">
            <?= avatar($r['company'], $r['photo'], (string)$r['employer_uid']) ?>
            <div class="jinfo">
              <b><?= e($r['title']) ?></b>
              <small><?= e($r['company']) ?> · <?= e($r['type']) ?></small>
              <small><?= e(mb_strimwidth($r['location'], 0, 70, '…')) ?> · <?= e($r['salary']) ?> / year</small>
            </div>
          </div>
          <div class="jacts">
            <form method="post" action="apply.php">
              <?= csrf_field() ?><input type="hidden" name="action" value="apply"><input type="hidden" name="job" value="<?= (int)$r['job_id'] ?>">
              <input type="hidden" name="q" value="<?= e($q) ?>"><input type="hidden" name="page" value="<?= $page ?>">
              <button type="submit" class="mini primary">Apply</button>
            </form>
          </div>
        </article>
      <?php endforeach; endif; ?>
      <?= pager($page, $pages, ['tab' => 'more', 'q' => $q]) ?>
<?php endif; ?>
    </section>
<?php app_page_end();