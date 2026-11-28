<?php
require __DIR__ . '/config.php';

$user = require_login();
$uid = (int)$user['id'];
$role = $user['role'];

if (!in_array($role, ['employee', 'employer'], true)) {
    redirect('role.php');
}

$table = $role === 'employer' ? 'employer' : 'employee';
$p = profile_get($table, $uid) ?? [];

$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    csrf_verify();

    if ($role === 'employer') {

        $company = trim($_POST['company'] ?? '');
        $location = trim($_POST['location'] ?? '');
        $industry = $_POST['industry'] ?? '';
        $position = trim($_POST['position'] ?? '');
        $type = $_POST['employment_type'] ?? '';
        $salary = trim($_POST['salary'] ?? '');
        $currency = $_POST['salary_currency'] ?? 'INR';
        $detail = trim($_POST['job_detail'] ?? '');

        if (mb_strlen($company) < 2 || mb_strlen($company) > 150) {
            $errors['company'] = 'Enter a valid company name.';
        }

        if (mb_strlen($location) < 2 || mb_strlen($location) > 150) {
            $errors['location'] = 'Enter a valid location.';
        }

        if (!isset(INDUSTRIES[$industry])) {
            $errors['industry'] = 'Choose an industry.';
        }

        if (mb_strlen($position) < 2 || mb_strlen($position) > 150) {
            $errors['position'] = 'Enter a valid position.';
        }

        if (!isset(EMPLOYER_EMPLOYMENT_TYPES[$type])) {
            $errors['employment_type'] = 'Choose employment type.';
        }

        if (!valid_money($salary)) {
            $errors['salary'] = 'Enter a valid salary.';
        }

        if (!isset(CURRENCIES[$currency])) {
            $errors['salary'] = 'Choose a valid currency.';
        }

        if (mb_strlen($detail) < 30 || mb_strlen($detail) > 3000) {
            $errors['job_detail'] = 'Job details must be 30–3000 characters.';
        }

        if (!$errors) {

            $p = array_merge($p, [
                'company' => $company,
                'location' => $location,
                'industry' => $industry,
                'position' => $position,
                'employment_type' => $type,
                'salary' => $salary,
                'salary_currency' => $currency,
                'job_detail' => $detail
            ]);

            profile_save('employer', $uid, $p);

            $_SESSION['profile_flash'] = 'Profile updated successfully';

            redirect('profile.php');
        }

    } else {

        $name = trim($_POST['name'] ?? '');
        $dob = $_POST['dob'] ?? '';
        $location = trim($_POST['location'] ?? '');
        $nationality = trim($_POST['nationality'] ?? '');
        $qualification = trim($_POST['qualification'] ?? '');
        $experience = $_POST['experience_years'] ?? '';
        $salary = trim($_POST['expected_salary'] ?? '');
        $currency = $_POST['salary_currency'] ?? 'INR';
        $type = $_POST['employment_type'] ?? '';

        $industries = array_values(array_intersect(
            (array)($_POST['industries'] ?? []),
            array_keys(INDUSTRIES)
        ));

        if (!preg_match('/^[\p{L} .\'-]{2,100}$/u', $name)) {
            $errors['name'] = 'Enter a valid name.';
        }

        $date = DateTime::createFromFormat('!Y-m-d', $dob);

        if (!$date || $date->format('Y-m-d') !== $dob) {
            $errors['dob'] = 'Enter a valid date of birth.';
        } else {
            $age = $date->diff(new DateTime('today'))->y;

            if ($date > new DateTime('today') || $age < 16 || $age > 80) {
                $errors['dob'] = 'Age must be between 16 and 80.';
            }
        }

        if (mb_strlen($location) < 2 || mb_strlen($location) > 150) {
            $errors['location'] = 'Enter a valid location.';
        }

        if (!preg_match('/^[\p{L} .\'-]{2,80}$/u', $nationality)) {
            $errors['nationality'] = 'Enter a valid nationality.';
        }

        if (mb_strlen($qualification) < 2 || mb_strlen($qualification) > 150) {
            $errors['qualification'] = 'Enter a valid qualification.';
        }

        if (!ctype_digit((string)$experience) || (int)$experience > 60) {
            $errors['experience_years'] = 'Enter valid experience.';
        } elseif (isset($age) && (int)$experience >= $age) {
            $errors['experience_years'] = 'Experience must be less than age.';
        }

        if (!valid_money($salary)) {
            $errors['expected_salary'] = 'Enter a valid salary.';
        }

        if (!isset(CURRENCIES[$currency])) {
            $errors['expected_salary'] = 'Choose a valid currency.';
        }

        if (!isset(SEEKER_EMPLOYMENT_TYPES[$type])) {
            $errors['employment_type'] = 'Choose employment type.';
        }

        if (!$industries) {
            $errors['industries'] = 'Select at least one industry.';
        }

        [$cvError, $cvMime] = check_upload(
            'cv',
            CV_TYPES,
            5 * 1048576,
            false
        );

        if ($cvError) {
            $errors['cv'] = $cvError;
        }

        if (!$errors) {

            $p = array_merge($p, [
                'name' => $name,
                'dob' => $dob,
                'location' => $location,
                'nationality' => $nationality,
                'qualification' => $qualification,
                'experience_years' => $experience,
                'expected_salary' => $salary,
                'salary_currency' => $currency,
                'employment_type' => $type,
                'industries' => json_encode($industries)
            ]);

            $cvUpdated = false;

            try {

                if ($cvMime) {

                    $newCv = store_upload(
                        'cv',
                        $cvMime,
                        CV_TYPES,
                        'cv'
                    );

                    $oldCv = $p['cv_path'] ?? null;

                    $p['cv_path'] = $newCv;
                    $p['cv_original_name'] = mb_substr(
                        basename($_FILES['cv']['name']),
                        0,
                        255
                    );

                    $cvUpdated = true;
                }

                profile_save('employee', $uid, $p);

                if (
                    $cvUpdated &&
                    !empty($oldCv) &&
                    is_file(UPLOAD_DIR . '/' . $oldCv)
                ) {
                    @unlink(UPLOAD_DIR . '/' . $oldCv);
                }

                $_SESSION['profile_flash'] = $cvUpdated
                    ? 'CV updated successfully'
                    : 'Profile updated successfully';

                redirect('profile.php');

            } catch (Throwable $ex) {
                $errors['form'] = $ex instanceof RuntimeException
                    ? $ex->getMessage()
                    : 'Unable to save profile.';
            }
        }
    }
}

$industriesSelected = json_decode(
    $p['industries'] ?? '[]',
    true
) ?: [];

?>
<!doctype html>
<html lang="en">
<head>

<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">

<title>Edit Profile · HireSwipe</title>

<link rel="stylesheet" href="assets/style.css">
<link rel="stylesheet" href="assets/profile.css">

</head>

<body>

<div class="profile-container">

    <a href="profile.php">← Back to Profile</a>

    <h1>Edit Profile</h1>

    <?php if (isset($errors['form'])): ?>
        <div class="error-message">
            <?= e($errors['form']) ?>
        </div>
    <?php endif; ?>

    <form method="post" enctype="multipart/form-data" class="edit-form">

        <?= csrf_field() ?>

        <?php if ($role === 'employer'): ?>

            <label>Company Name</label>
            <input type="text" name="company"
                value="<?= e($p['company'] ?? '') ?>" required>
            <?= err($errors, 'company') ?>

            <label>Industry</label>
            <select name="industry" required>
                <option value="">Select Industry</option>
                <?php foreach (INDUSTRIES as $key => $label): ?>
                    <option value="<?= e($key) ?>"
                        <?= ($p['industry'] ?? '') === $key ? 'selected' : '' ?>>
                        <?= e($label) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?= err($errors, 'industry') ?>

            <label>Company Location</label>
            <input type="text" name="location"
                value="<?= e($p['location'] ?? '') ?>" required>
            <?= err($errors, 'location') ?>

            <label>Position Hiring For</label>
            <input type="text" name="position"
                value="<?= e($p['position'] ?? '') ?>" required>
            <?= err($errors, 'position') ?>

            <label>Employment Type</label>
            <select name="employment_type" required>
                <?php foreach (EMPLOYER_EMPLOYMENT_TYPES as $key => $label): ?>
                    <option value="<?= e($key) ?>"
                        <?= ($p['employment_type'] ?? '') === $key ? 'selected' : '' ?>>
                        <?= e($label) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?= err($errors, 'employment_type') ?>

            <label>Salary</label>
            <div class="edit-row">
                <select name="salary_currency">
                    <?php foreach (CURRENCIES as $key => $label): ?>
                        <option value="<?= e($key) ?>"
                            <?= ($p['salary_currency'] ?? 'INR') === $key ? 'selected' : '' ?>>
                            <?= e($label) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <input type="number" name="salary"
                    value="<?= e((string)($p['salary'] ?? '')) ?>"
                    min="1" step="any" required>
            </div>
            <?= err($errors, 'salary') ?>

            <label>Job Details</label>
            <textarea name="job_detail" rows="6" required><?= e($p['job_detail'] ?? '') ?></textarea>
            <?= err($errors, 'job_detail') ?>

        <?php else: ?>

            <label>Full Name</label>
            <input type="text" name="name"
                value="<?= e($p['name'] ?? '') ?>" required>
            <?= err($errors, 'name') ?>

            <label>Date of Birth</label>
            <input type="date" name="dob"
                value="<?= e($p['dob'] ?? '') ?>" required>
            <?= err($errors, 'dob') ?>

            <label>Location</label>
            <input type="text" name="location"
                value="<?= e($p['location'] ?? '') ?>" required>
            <?= err($errors, 'location') ?>

            <label>Nationality</label>
            <input type="text" name="nationality"
                value="<?= e($p['nationality'] ?? '') ?>" required>
            <?= err($errors, 'nationality') ?>

            <label>Qualification</label>
            <input type="text" name="qualification"
                value="<?= e($p['qualification'] ?? '') ?>" required>
            <?= err($errors, 'qualification') ?>

            <label>Experience (Years)</label>
            <input type="number" name="experience_years"
                value="<?= e((string)($p['experience_years'] ?? '0')) ?>"
                min="0" max="60" required>
            <?= err($errors, 'experience_years') ?>

            <label>Expected Salary</label>

            <div class="edit-row">
                <select name="salary_currency">
                    <?php foreach (CURRENCIES as $key => $label): ?>
                        <option value="<?= e($key) ?>"
                            <?= ($p['salary_currency'] ?? 'INR') === $key ? 'selected' : '' ?>>
                            <?= e($label) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <input type="number" name="expected_salary"
                    value="<?= e((string)($p['expected_salary'] ?? '')) ?>"
                    min="1" step="any" required>
            </div>
            <?= err($errors, 'expected_salary') ?>

            <label>Employment Type</label>
            <select name="employment_type" required>
                <?php foreach (SEEKER_EMPLOYMENT_TYPES as $key => $label): ?>
                    <option value="<?= e($key) ?>"
                        <?= ($p['employment_type'] ?? '') === $key ? 'selected' : '' ?>>
                        <?= e($label) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?= err($errors, 'employment_type') ?>

            <fieldset>
                <legend>Preferred Industries</legend>

                <?php foreach (INDUSTRIES as $key => $label): ?>
                    <label class="industry-option">
                        <input type="checkbox"
                            name="industries[]"
                            value="<?= e($key) ?>"
                            <?= in_array($key, $industriesSelected, true) ? 'checked' : '' ?>>
                        <?= e($label) ?>
                    </label>
                <?php endforeach; ?>

            </fieldset>

            <?= err($errors, 'industries') ?>

            <label>Upload New CV (PDF, max 5 MB)</label>
            <input type="file" name="cv" accept=".pdf,application/pdf">

            <?= err($errors, 'cv') ?>

            <?php if (!empty($p['cv_original_name'])): ?>
                <p>Current CV: <?= e($p['cv_original_name']) ?></p>
            <?php endif; ?>

        <?php endif; ?>

        <button type="submit" class="profile-btn">
            Save Profile
        </button>

    </form>

</div>

</body>
</html>