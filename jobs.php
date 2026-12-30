<?php
require __DIR__ . '/config.php';
require __DIR__ . '/jobs_store.php';

$user = require_login();
if ($user['onboarding_status'] !== 'completed') redirect(next_screen($user));
if ($user['role'] !== 'employer') redirect('home.php');   // Post Job is an employer screen

$uid     = (int)$user['id'];
$profile = profile_get('employer', $uid) ?? [];
$company = (string)($profile['company'] ?? '');           // G2: shown on the form, never taken from the form
$flash   = $_SESSION['job_flash'] ?? null; unset($_SESSION['job_flash']);

$editing = null;
if (isset($_GET['edit'])) {
    $editing = job_find((int)$_GET['edit'], $uid);
    if (!$editing) { $_SESSION['job_flash'] = ['bad', 'Job not found.']; redirect('jobs.php'); }
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';

    if ($action === 'delete') {                                           // G7
        $ok = job_delete((int)($_POST['id'] ?? 0), $uid);
        $_SESSION['job_flash'] = $ok ? ['ok', 'Job deleted successfully.'] : ['bad', 'Job not found.'];
        redirect(($_POST['back'] ?? '') === 'search' ? 'search.php?tab=job' : 'jobs.php');   // delete can be done from Search -> Job too
    }

    if ($action === 'save') {                                             // G1, G5, G6
        $id = (int)($_POST['id'] ?? 0);
        if ($id) {
            $editing = job_find($id, $uid);
            if (!$editing) { $_SESSION['job_flash'] = ['bad', 'Job not found.']; redirect('jobs.php'); }
        }
        [$clean, $errors] = job_validate($_POST);
        if (!$errors) {
            try {
                job_save($uid, $clean, $editing ? (int)$editing['id'] : null);
                $_SESSION['job_flash'] = ['ok', $editing ? 'Job updated successfully!' : 'Job created successfully!'];
                redirect('jobs.php');                                       // redirect = the form comes back empty
            } catch (Throwable $ex) {
                $errors['form'] = $ex instanceof RuntimeException ? $ex->getMessage() : 'Something went wrong please try again later.';
            }
        }
    }
}

/* Form values: what was just posted, else the job being edited, else defaults. */
$val  = fn(string $k, string $d = '') => (string)($_POST[$k] ?? $editing[$k] ?? $d);
$f    = fn(string $k, string $d = '') => e($val($k, $d));
$sel  = fn(string $k, string $v, string $d = '') => $val($k, $d) === $v ? 'selected' : '';
$salaryShown = isset($_POST['salary']) ? e((string)$_POST['salary']) : (isset($editing['salary']) ? number_format((float)$editing['salary']) : '');
$myJobs = jobs_of($uid);
$ic = fn(string $d) => '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';
$title = $editing ? 'Edit Job Details' : 'Post a job';
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($title) ?> · HireSwipe</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,600;12..96,700&family=DM+Sans:wght@400;500;600&display=swap">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.css">
  <link rel="stylesheet" href="assets/style.css">
  <link rel="stylesheet" href="assets/home.css?v=<?= filemtime(__DIR__ . '/assets/home.css') ?>">
  <link rel="stylesheet" href="assets/jobs.css?v=<?= filemtime(__DIR__ . '/assets/jobs.css') ?>">
</head>
<body class="home">
<div class="app">
  <header class="top">
    <a class="brand" href="home.php">Hire<b>Swipe</b></a>
    <nav class="topnav" aria-label="Main">
      <a class="nl" href="home.php"><?= $ic('<path d="M3 11l9-8 9 8"/><path d="M5 10v10h14V10"/>') ?>Home</a>
      <a class="nl" href="search.php"><?= $ic('<circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/>') ?>Search</a>
      <a class="nl on" href="jobs.php" aria-current="page"><?= $ic('<rect x="3" y="3" width="18" height="18" rx="3"/><path d="M12 8v8M8 12h8"/>') ?>Post Job</a>
      <a class="nl" href="interviews.php"><?= $ic('<rect x="3" y="6" width="13" height="12" rx="2"/><path d="M16 10l5-3v10l-5-3z"/>') ?>Interview</a>
      <a class="nl" href="profile.php"><?= $ic('<circle cx="12" cy="8" r="4"/><path d="M4 21c1-4 4-6 8-6s7 2 8 6"/>') ?>Profile</a>
    </nav>
  </header>

  <main class="jobs">
    <?php if ($flash): ?><div class="alert <?= e($flash[0]) ?>" role="status"><?= e($flash[1]) ?></div><?php endif; ?>

    <section class="jcard">
      <h1><?= e($title) ?></h1>
      <p class="sub"><?= $editing ? 'Change anything below and press Update Job.' : 'Describe the role. Job seekers will see it as a card on their Home screen.' ?></p>
      <?php if (isset($errors['form'])): ?><div class="alert bad"><?= e($errors['form']) ?></div><?php endif; ?>

      <form method="post" action="jobs.php<?= $editing ? '?edit=' . (int)$editing['id'] : '' ?>" novalidate class="grid" id="job-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <?php if ($editing): ?><input type="hidden" name="id" value="<?= (int)$editing['id'] ?>"><?php endif; ?>

        <label class="full">Company name
          <input type="text" value="<?= e($company) ?>" readonly tabindex="-1" aria-readonly="true" class="ro">
        </label>
        <label class="full">Job title
          <input type="text" name="title" value="<?= $f('title') ?>" maxlength="150" placeholder="e.g. Senior PHP Developer" required>
          <?= err($errors, 'title') ?>
        </label>
        <label>Employment type
          <select name="employment_type" required>
            <option value="">Select…</option>
            <?php foreach (EMPLOYER_EMPLOYMENT_TYPES as $k => $l): ?><option value="<?= $k ?>" <?= $sel('employment_type', $k) ?>><?= e($l) ?></option><?php endforeach; ?>
          </select>
          <?= err($errors, 'employment_type') ?>
        </label>
        <label>Experience required <small>(years)</small>
          <input type="number" name="experience_years" value="<?= $f('experience_years') ?>" min="0" max="60" step="1" inputmode="numeric" required>
          <?= err($errors, 'experience_years') ?>
        </label>
        <label>Job type
          <select name="job_type" required>
            <option value="">Select…</option>
            <?php foreach (JOB_TYPES as $k => $l): ?><option value="<?= $k ?>" <?= $sel('job_type', $k) ?>><?= e($l) ?></option><?php endforeach; ?>
          </select>
          <?= err($errors, 'job_type') ?>
        </label>
        <label>Workplace type
          <select name="workplace_type" required>
            <option value="">Select…</option>
            <?php foreach (WORKPLACE_TYPES as $k => $l): ?><option value="<?= $k ?>" <?= $sel('workplace_type', $k) ?>><?= e($l) ?></option><?php endforeach; ?>
          </select>
          <?= err($errors, 'workplace_type') ?>
        </label>
        <label class="full">Expected salary <small>(per year, numbers only)</small>
          <div class="row">
            <select name="salary_currency" class="cc" aria-label="Currency">
              <?php foreach (CURRENCIES as $c => $l): ?><option value="<?= $c ?>" <?= $sel('salary_currency', $c, (string)($profile['salary_currency'] ?? 'INR')) ?>><?= e($l) ?></option><?php endforeach; ?>
            </select>
            <input type="text" name="salary" value="<?= $salaryShown ?>" inputmode="numeric" autocomplete="off" placeholder="30,000" data-money required>
          </div>
          <?= err($errors, 'salary') ?>
        </label>

        <div class="full locbox">
          <label for="location">Job location <small>(type an address, then pin it on the map)</small></label>
          <div class="row">
            <input type="text" id="location" name="location" value="<?= $f('location') ?>" maxlength="255" placeholder="Street, area, city" required>
            <button type="button" class="find" id="find">Find on map</button>
          </div>
          <?= err($errors, 'location') ?>
          <div id="map" class="map" role="application" aria-label="Map: click to pin the job location"></div>
          <p class="hint-s">Click the map or drag the pin to set the exact spot.</p>
          <input type="hidden" name="lat" id="lat" value="<?= $f('lat') ?>">
          <input type="hidden" name="lng" id="lng" value="<?= $f('lng') ?>">
          <?= err($errors, 'lat') ?>
        </div>

        <label class="full">Description <small>(optional)</small>
          <textarea name="description" rows="6" maxlength="3000" placeholder="Responsibilities, requirements, perks…"><?= $f('description') ?></textarea>
          <span class="chars" id="dcount"></span>
          <?= err($errors, 'description') ?>
        </label>

        <button class="btn full" type="submit"><?= $editing ? 'Update Job' : 'Post Job' ?></button>
        <?php if ($editing): ?><a class="btn ghost full cancel" href="jobs.php">Cancel</a><?php endif; ?>
      </form>
    </section>

    <section class="jlist">
      <h2>Your posted jobs <small>(<?= count($myJobs) ?>)</small></h2>
      <?php if (!$myJobs): ?>
        <div class="empty"><b>No data found</b><p>You have not posted any jobs yet.</p></div>
      <?php else: foreach ($myJobs as $j): ?>
        <article class="jrow<?= $editing && (int)$editing['id'] === (int)$j['id'] ? ' cur' : '' ?>">
          <div class="jinfo">
            <b><?= e($j['title']) ?></b>
            <small><?= e(implode(' · ', [EMPLOYER_EMPLOYMENT_TYPES[$j['employment_type']] ?? '', JOB_TYPES[$j['job_type']] ?? '', WORKPLACE_TYPES[$j['workplace_type']] ?? ''])) ?></small>
            <small><?= e(job_money($j['salary_currency'], $j['salary'])) ?> / year · <?= (int)$j['experience_years'] ?> yr exp</small>
            <small><?= e(mb_strimwidth($j['location'], 0, 70, '…')) ?> · Posted <?= e(date('j M Y', strtotime($j['created_at']))) ?></small>
          </div>
          <div class="jacts">
            <a class="mini" href="jobs.php?edit=<?= (int)$j['id'] ?>">Edit</a>
            <form method="post" action="jobs.php" data-confirm="Are you sure you want to delete this job?">
              <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$j['id'] ?>">
              <button type="submit" class="mini danger">Delete</button>
            </form>
          </div>
        </article>
      <?php endforeach; endif; ?>
    </section>
  </main>
</div>
<script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.js"></script>
<script src="assets/jobs.js?v=<?= filemtime(__DIR__ . '/assets/jobs.js') ?>"></script>
</body>
</html>