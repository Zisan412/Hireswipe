<?php
require __DIR__ . '/config.php';
require __DIR__ . '/layout.php';

$user = require_login();
if ($user['onboarding_status'] === 'completed') redirect('home.php');
if ($user['role'] !== 'employer') redirect(next_screen($user));

$flash = $_SESSION['profile_flash'] ?? '';
unset($_SESSION['profile_flash']);

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $company = trim($_POST['company'] ?? '');
    $loc     = trim($_POST['location'] ?? '');
    $lat     = trim($_POST['lat'] ?? '');
    $lng     = trim($_POST['lng'] ?? '');
    $ind     = $_POST['industry'] ?? '';
    $pos     = trim($_POST['position'] ?? '');
    $type    = $_POST['employment_type'] ?? '';
    $salary  = trim($_POST['salary'] ?? '');
    $cur     = $_POST['salary_currency'] ?? 'INR';
    $detail  = trim($_POST['job_detail'] ?? '');
    $cEmail  = strtolower(trim($_POST['contact_email'] ?? (string)$user['email']));
    $cPhone  = trim($_POST['contact_phone'] ?? ((string)$user['country_code'] . ' ' . (string)$user['mobile']));

    if (mb_strlen($company) < 2 || mb_strlen($company) > 150) $errors['company'] = 'Enter a valid company name.';
    if (mb_strlen($loc) < 2 || mb_strlen($loc) > 255)         $errors['location'] = 'Enter a valid location.';
    if (!isset(INDUSTRIES[$ind]))                             $errors['industry'] = 'Choose an industry.';
    if (mb_strlen($pos) < 2 || mb_strlen($pos) > 150)         $errors['position'] = 'Enter a valid position.';
    if (!isset(EMPLOYER_EMPLOYMENT_TYPES[$type]))             $errors['employment_type'] = 'Choose an employment type.';
    if (!valid_money($salary))                                $errors['salary'] = 'Enter a valid salary.';
    if (!isset(CURRENCIES[$cur]))                             $errors['salary'] = 'Choose a currency.';
    if (!filter_var($cEmail, FILTER_VALIDATE_EMAIL))          $errors['contact_email'] = 'Enter a valid email.';
    if (mb_strlen($detail) < 30)                              $errors['job_detail'] = 'Please describe the job in at least 30 characters.';
    elseif (mb_strlen($detail) > 3000)                        $errors['job_detail'] = 'Character limit reached.';

    [$logoErr, $logoMime] = check_upload('logo', IMAGE_TYPES, MAX_IMAGE_BYTES, true, 'Upload your logo.');
    if ($logoErr) $errors['logo'] = $logoErr;

    if (!$errors) {
        $saved = [];
        try {
            $logo = $saved[] = store_upload('logo', $logoMime, IMAGE_TYPES, 'logos');
            profile_save('employer', (int)$user['id'], [
                'company'         => $company,
                'location'        => $loc,
                'latitude'        => is_numeric($lat) ? round((float)$lat, 7) : null,
                'longitude'       => is_numeric($lng) ? round((float)$lng, 7) : null,
                'industry'        => $ind,
                'position'        => $pos,
                'employment_type' => $type,
                'salary'          => $salary,
                'salary_currency' => $cur,
                'job_detail'      => $detail,
                'contact_email'   => $cEmail,
                'contact_phone'   => $cPhone,
                'logo_path'       => $logo,
            ]);
            user_update((int)$user['id'], ['onboarding_status' => 'completed']);
            redirect('home.php');
        } catch (Throwable $ex) {
            foreach ($saved as $f) @unlink(UPLOAD_DIR . '/' . $f);
            $errors['form'] = $ex instanceof RuntimeException ? $ex->getMessage() : 'Something went wrong please try again later.';
        }
    }
}

page_start('Company setup', 3, true);
?>
  <h1>Set up your company</h1>
  <p class="sub">Tell candidates who you are and who you're looking for. <a href="role.php">Not hiring?</a></p>
  <?php if ($flash): ?><div class="alert ok"><?= e($flash) ?></div><?php endif; ?>
  <?php if (isset($errors['form'])): ?><div class="alert bad"><?= e($errors['form']) ?></div><?php endif; ?>

  <form method="post" enctype="multipart/form-data" novalidate class="grid">
    <?= csrf_field() ?>
    <label>Company name
      <input type="text" name="company" value="<?= old('company') ?>" maxlength="150" required>
      <?= err($errors, 'company') ?>
    </label>
    <label>Location
      <input type="text" name="location" value="<?= old('location') ?>" maxlength="255" placeholder="City, Country" required>
      <?= err($errors, 'location') ?>
    </label>
    <label>Map coordinates <small>(optional lat / lng)</small>
      <div class="row">
        <input type="text" name="lat" value="<?= old('lat', '18.5204') ?>" placeholder="Latitude" inputmode="decimal">
        <input type="text" name="lng" value="<?= old('lng', '73.8567') ?>" placeholder="Longitude" inputmode="decimal">
      </div>
    </label>
    <label>Industry
      <select name="industry" required>
        <option value="">Select…</option>
        <?php foreach (INDUSTRIES as $k => $l): ?><option value="<?= $k ?>" <?= selected('industry', $k) ?>><?= e($l) ?></option><?php endforeach; ?>
      </select>
      <?= err($errors, 'industry') ?>
    </label>
    <label>Your role / position
      <input type="text" name="position" value="<?= old('position') ?>" maxlength="150" placeholder="e.g. HR Manager" required>
      <?= err($errors, 'position') ?>
    </label>
    <label>Employment type
      <select name="employment_type" required>
        <option value="">Select…</option>
        <?php foreach (EMPLOYER_EMPLOYMENT_TYPES as $k => $l): ?><option value="<?= $k ?>" <?= selected('employment_type', $k) ?>><?= e($l) ?></option><?php endforeach; ?>
      </select>
      <?= err($errors, 'employment_type') ?>
    </label>
    <label>Offered salary (per year)
      <div class="row">
        <select name="salary_currency" class="cc">
          <?php foreach (CURRENCIES as $c => $l): ?><option value="<?= $c ?>" <?= selected('salary_currency', $c, 'INR') ?>><?= e($l) ?></option><?php endforeach; ?>
        </select>
        <input type="number" name="salary" value="<?= old('salary') ?>" min="1" step="any" required>
      </div>
      <?= err($errors, 'salary') ?>
    </label>
    <label>Company email
      <input type="email" name="contact_email" value="<?= old('contact_email', (string)$user['email']) ?>" required>
      <?= err($errors, 'contact_email') ?>
    </label>
    <label>Contact number
      <input type="text" name="contact_phone" value="<?= old('contact_phone', (string)($user['country_code'] . ' ' . $user['mobile'])) ?>">
    </label>
    <label class="full">Job details
      <textarea name="job_detail" rows="6" minlength="30" maxlength="3000" placeholder="Responsibilities, requirements, perks…" required><?= old('job_detail') ?></textarea>
      <?= err($errors, 'job_detail') ?>
    </label>
    <label class="full">Company logo <small>(JPG or PNG · max 1 MB)</small>
      <input type="file" name="logo" accept="image/jpeg,image/png" required>
      <?= err($errors, 'logo') ?>
    </label>
    <button class="btn full" type="submit">Finish setup</button>
  </form>
<?php page_end(); ?>
