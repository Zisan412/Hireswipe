<?php
require __DIR__ . '/config.php';
require __DIR__ . '/layout.php';

$user = require_login();
if ($user['onboarding_status'] === 'completed') redirect('home.php');
if ($user['role'] !== 'employee') redirect(next_screen($user));

$flash = $_SESSION['profile_flash'] ?? '';
unset($_SESSION['profile_flash']);

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $name   = trim($_POST['name'] ?? '');
    $dob    = $_POST['dob'] ?? '';
    $loc    = trim($_POST['location'] ?? '');
    $lat    = trim($_POST['lat'] ?? '');
    $lng    = trim($_POST['lng'] ?? '');
    $nat    = trim($_POST['nationality'] ?? '');
    $qual   = trim($_POST['qualification'] ?? '');
    $exp    = trim((string)($_POST['experience_years'] ?? ''));
    $salary = trim($_POST['expected_salary'] ?? '');
    $cur    = $_POST['salary_currency'] ?? 'INR';
    $type   = $_POST['employment_type'] ?? '';
    $age    = null;
    $inds   = array_values(array_intersect((array)($_POST['industries'] ?? []), array_keys(INDUSTRIES)));

    // Tickets (C4: up to 5, at least 1 required, optional PDF per ticket)
    $rawTickets = (array)($_POST['tickets'] ?? []);
    $ticketNames = [];
    foreach (array_slice($rawTickets, 0, 5) as $idx => $tName) {
        $cleanName = trim((string)$tName);
        if ($cleanName !== '') {
            $ticketNames[$idx] = mb_substr($cleanName, 0, 150);
        }
    }

    if (!preg_match('/^[\p{L} .\'-]{2,100}$/u', $name)) $errors['name'] = 'Enter a valid name.';

    $d = DateTime::createFromFormat('!Y-m-d', $dob);
    if (!$d || $d->format('Y-m-d') !== $dob) {
        $errors['dob'] = 'Enter a valid date of birth.';
    } else {
        $age = $d->diff(new DateTime('today'))->y;
        if ($d > new DateTime('today') || $age < 16) {
            $errors['dob'] = 'You must be at least 16 years old.';
            $age = null;
        } elseif ($age > 85) {
            $errors['dob'] = 'Enter a valid date of birth.';
            $age = null;
        }
    }

    if (mb_strlen($loc) < 2 || mb_strlen($loc) > 255) $errors['location'] = 'Enter a valid location.';
    if (!preg_match('/^[\p{L} .\'-]{2,80}$/u', $nat))  $errors['nationality'] = 'Enter a valid nationality.';
    if (mb_strlen($qual) < 2 || mb_strlen($qual) > 150) $errors['qualification'] = 'Enter a valid qualification.';
    if (count($ticketNames) < 1) $errors['tickets'] = 'Please enter at least one ticket value.';

    if (!ctype_digit($exp) || (int)$exp > 60) {
        $errors['experience_years'] = 'Enter a valid experience.';
    } elseif ($age !== null && (int)$exp >= $age) {
        $errors['experience_years'] = 'Experience should be less than age.';
    }

    if (!valid_money($salary)) $errors['expected_salary'] = 'Enter a valid salary.';
    if (!isset(CURRENCIES[$cur])) $errors['expected_salary'] = 'Choose a currency.';
    if (!isset(SEEKER_EMPLOYMENT_TYPES[$type])) $errors['employment_type'] = 'Choose an employment type.';
    if (count($inds) < 1) $errors['industries'] = 'Select at least one industry.';

    [$picErr, $picMime] = check_upload('picture', IMAGE_TYPES, MAX_IMAGE_BYTES, true, 'Upload your picture.');
    [$cvErr,  $cvMime]  = check_upload('cv', CV_TYPES, MAX_CV_BYTES, true, 'Upload your CV.');
    if ($picErr) $errors['picture'] = $picErr;
    if ($cvErr)  $errors['cv'] = $cvErr;

    if (!$errors) {
        $saved = [];
        try {
            $pic = $saved[] = store_upload('picture', $picMime, IMAGE_TYPES, 'pictures');
            $cv  = $saved[] = store_upload('cv', $cvMime, CV_TYPES, 'cv');
            $cvName = mb_substr(basename((string)$_FILES['cv']['name']), 0, 255);

            // Store optional ticket PDFs
            $storedTickets = [];
            foreach ($ticketNames as $idx => $tLabel) {
                $tEntry = ['name' => $tLabel, 'file_path' => null, 'file_name' => null];
                $fileBag = $_FILES['ticket_files'] ?? null;
                if ($fileBag && isset($fileBag['error'][$idx]) && $fileBag['error'][$idx] === UPLOAD_ERR_OK) {
                    $tmp = (string)$fileBag['tmp_name'][$idx];
                    $size = (int)$fileBag['size'][$idx];
                    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
                    if ($size <= MAX_CV_BYTES && isset(CV_TYPES[$mime])) {
                        $dir = UPLOAD_DIR . '/tickets';
                        if (!is_dir($dir)) @mkdir($dir, 0775, true);
                        $gen = bin2hex(random_bytes(16)) . '.pdf';
                        if (@move_uploaded_file($tmp, "$dir/$gen")) {
                            $saved[] = 'tickets/' . $gen;
                            $tEntry['file_path'] = 'tickets/' . $gen;
                            $tEntry['file_name'] = mb_substr(basename((string)$fileBag['name'][$idx]), 0, 255);
                        }
                    }
                }
                $storedTickets[] = $tEntry;
            }

            profile_save('employee', (int)$user['id'], [
                'name'             => $name,
                'dob'              => $dob,
                'age'              => $age,
                'location'         => $loc,
                'latitude'         => is_numeric($lat) ? round((float)$lat, 7) : null,
                'longitude'        => is_numeric($lng) ? round((float)$lng, 7) : null,
                'nationality'      => $nat,
                'qualification'    => $qual,
                'tickets'          => json_encode($storedTickets),
                'experience_years' => (int)$exp,
                'expected_salary'  => $salary,
                'salary_currency'  => $cur,
                'employment_type'  => $type,
                'work_type'        => 'hybrid',
                'industries'       => json_encode($inds),
                'look_for'         => json_encode([]),
                'about'            => '',
                'picture_path'     => $pic,
                'cv_path'          => $cv,
                'cv_original_name' => $cvName,
            ]);
            user_update((int)$user['id'], ['onboarding_status' => 'completed']);
            redirect('home.php');
        } catch (Throwable $ex) {
            foreach ($saved as $f) @unlink(UPLOAD_DIR . '/' . $f);
            $errors['form'] = $ex instanceof RuntimeException ? $ex->getMessage() : 'Something went wrong please try again later.';
        }
    }
}

$postedInds = (array)($_POST['industries'] ?? []);
$postedTickets = (array)($_POST['tickets'] ?? ['', '', '', '', '']);
page_start('Your profile', 3, true);
?>
  <h1>Tell us about yourself</h1>
  <p class="sub">This helps employers find you. <a href="role.php">Not a job seeker?</a></p>
  <?php if ($flash): ?><div class="alert ok"><?= e($flash) ?></div><?php endif; ?>
  <?php if (isset($errors['form'])): ?><div class="alert bad"><?= e($errors['form']) ?></div><?php endif; ?>

  <form method="post" enctype="multipart/form-data" novalidate class="grid" id="seeker-setup-form">
    <?= csrf_field() ?>
    <label>Full name
      <input type="text" name="name" value="<?= old('name', $user['name']) ?>" maxlength="100" required>
      <?= err($errors, 'name') ?>
    </label>
    <label>Date of birth
      <input type="date" name="dob" value="<?= old('dob') ?>" max="<?= date('Y-m-d', strtotime('-16 years')) ?>" required>
      <?= err($errors, 'dob') ?>
    </label>
    <label>Current location
      <input type="text" name="location" value="<?= old('location') ?>" maxlength="255" placeholder="City, Country" required>
      <?= err($errors, 'location') ?>
    </label>
    <label>Map coordinates <small>(optional lat / lng)</small>
      <div class="row">
        <input type="text" name="lat" value="<?= old('lat', '23.0225') ?>" placeholder="Latitude" inputmode="decimal">
        <input type="text" name="lng" value="<?= old('lng', '72.5714') ?>" placeholder="Longitude" inputmode="decimal">
      </div>
    </label>
    <label>Nationality
      <input type="text" name="nationality" value="<?= old('nationality') ?>" maxlength="80" required>
      <?= err($errors, 'nationality') ?>
    </label>
    <label>Highest qualification
      <input type="text" name="qualification" value="<?= old('qualification') ?>" maxlength="150" placeholder="e.g. B.Tech Computer Science" required>
      <?= err($errors, 'qualification') ?>
    </label>
    <fieldset class="full">
      <legend>Tickets &amp; licences <small>(up to 5, at least 1 required; optional PDF each)</small></legend>
      <?php for ($i = 0; $i < 5; $i++): ?>
        <div class="row" style="margin-bottom:8px;">
          <input type="text" name="tickets[<?= $i ?>]" value="<?= e((string)($postedTickets[$i] ?? '')) ?>" maxlength="150" placeholder="Ticket <?= $i + 1 ?> (e.g. Safety card, Forklift licence)">
          <input type="file" name="ticket_files[<?= $i ?>]" accept=".pdf,application/pdf" aria-label="Ticket <?= $i + 1 ?> PDF">
        </div>
      <?php endfor; ?>
      <?= err($errors, 'tickets') ?>
    </fieldset>
    <label>Experience (years)
      <input type="number" name="experience_years" value="<?= old('experience_years') ?>" min="0" max="60" step="1" required>
      <?= err($errors, 'experience_years') ?>
    </label>
    <label>Expected salary (per year)
      <div class="row">
        <select name="salary_currency" class="cc">
          <?php foreach (CURRENCIES as $c => $l): ?><option value="<?= $c ?>" <?= selected('salary_currency', $c, 'INR') ?>><?= e($l) ?></option><?php endforeach; ?>
        </select>
        <input type="number" name="expected_salary" value="<?= old('expected_salary') ?>" min="1" step="any" required>
      </div>
      <?= err($errors, 'expected_salary') ?>
    </label>
    <label>Employment type
      <select name="employment_type" required>
        <option value="">Select…</option>
        <?php foreach (SEEKER_EMPLOYMENT_TYPES as $k => $l): ?><option value="<?= $k ?>" <?= selected('employment_type', $k) ?>><?= e($l) ?></option><?php endforeach; ?>
      </select>
      <?= err($errors, 'employment_type') ?>
    </label>
    <fieldset class="full">
      <legend>Preferred industries <small>(choose one or more)</small></legend>
      <div class="chips">
        <?php foreach (INDUSTRIES as $k => $l): ?>
          <label class="chip"><input type="checkbox" name="industries[]" value="<?= $k ?>" <?= in_array($k, $postedInds, true) ? 'checked' : '' ?>><span><?= e($l) ?></span></label>
        <?php endforeach; ?>
      </div>
      <?= err($errors, 'industries') ?>
    </fieldset>
    <label>Profile picture <small>(JPG or PNG · max 1 MB)</small>
      <input type="file" name="picture" accept="image/jpeg,image/png" required>
      <?= err($errors, 'picture') ?>
    </label>
    <label>CV / Resume <small>(PDF only · max 5 MB)</small>
      <input type="file" name="cv" id="cv-input" accept=".pdf,application/pdf" required>
      <small id="cv-meta" style="color:#6b7280;"></small>
      <?= err($errors, 'cv') ?>
    </label>
    <button class="btn full" type="submit">Finish setup</button>
  </form>
  <script>
    const cvInput = document.getElementById('cv-input');
    const cvMeta = document.getElementById('cv-meta');
    if (cvInput && cvMeta) {
      cvInput.addEventListener('change', () => {
        const f = cvInput.files && cvInput.files[0];
        if (!f) { cvMeta.textContent = ''; return; }
        const size = f.size >= 1048576 ? (f.size / 1048576).toFixed(2) + ' MB' : Math.round(f.size / 1024) + ' KB';
        cvMeta.textContent = 'Selected: ' + f.name + ' (' + size + ')';
      });
    }
  </script>
<?php page_end(); ?>
