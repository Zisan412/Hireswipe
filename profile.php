<?php
require __DIR__ . '/config.php';
require __DIR__ . '/notification_store.php';

$user = require_login();
$uid  = (int)$user['id'];
$role = $user['role'];

if (!in_array($role, ['employee', 'employer'], true)) {
    redirect('role.php');
}

$table = $role === 'employer' ? 'employer' : 'employee';
$p = profile_get($table, $uid) ?? [];
$message = $_SESSION['profile_flash'] ?? '';
unset($_SESSION['profile_flash']);
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = (string)($_POST['action'] ?? 'picture');

    if ($action === 'notifications') {
        $master = isset($_POST['master_notifications']) && $_POST['master_notifications'] === '1';
        notification_save_master($uid, $master);
        notification_save_settings($uid, $role, (array)($_POST['notifications'] ?? []));
        $_SESSION['profile_flash'] = 'Notification settings saved.';
        redirect('profile.php#notifications');
    }

    [$uploadError, $mime] = check_upload(
        'picture',
        IMAGE_TYPES,
        MAX_IMAGE_BYTES,
        true,
        $role === 'employer' ? 'Upload your logo.' : 'Upload your picture.'
    );

    if ($uploadError) {
        $error = $uploadError;
    } elseif ($mime) {
        try {
            $folder = $role === 'employer' ? 'logos' : 'pictures';
            $newPicture = store_upload('picture', $mime, IMAGE_TYPES, $folder);
            $pictureField = $role === 'employer' ? 'logo_path' : 'picture_path';
            $oldPicture = $p[$pictureField] ?? null;
            $p[$pictureField] = $newPicture;
            profile_save($table, $uid, $p);

            if ($oldPicture && is_file(UPLOAD_DIR . '/' . $oldPicture)) {
                @unlink(UPLOAD_DIR . '/' . $oldPicture);
            }

            $_SESSION['profile_flash'] = 'Profile picture updated successfully';
            redirect('profile.php');
        } catch (Throwable $ex) {
            $error = $ex instanceof RuntimeException ? $ex->getMessage() : 'Something went wrong please try again later.';
        }
    }
}

$masterOn = notification_master_enabled($uid);
$settings = notification_settings($uid, $role);
$types    = notification_types($role);
$sub      = subscription_get($uid);
$daysLeft = max(0, (int)ceil((strtotime((string)$sub['end_date']) - time()) / 86400));

$name = $role === 'employer' ? ($p['company'] ?? 'Company') : ($p['name'] ?? $user['name']);
$picture = $role === 'employer' ? ($p['logo_path'] ?? '') : ($p['picture_path'] ?? '');
$pictureUrl = $picture ? 'uploads/' . $picture : '';
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>My Profile · HireSwipe</title>
  <link rel="stylesheet" href="assets/style.css">
  <link rel="stylesheet" href="assets/profile.css">
</head>
<body>
<div class="profile-container">
  <header class="profile-header">
    <a href="home.php">← Back to Home</a>
    <h1>My Profile</h1>
  </header>

  <?php if ($message): ?>
    <div class="success-message" role="status"><?= e($message) ?></div>
  <?php endif; ?>
  <?php if ($error): ?>
    <div class="error-message" role="alert"><?= e($error) ?></div>
  <?php endif; ?>

  <section class="profile-card">
    <div class="profile-picture">
      <?php if ($pictureUrl): ?>
        <img src="<?= e($pictureUrl) ?>" alt="<?= e($name) ?>">
      <?php else: ?>
        <div class="profile-placeholder"><?= e(strtoupper(substr((string)$name, 0, 1))) ?></div>
      <?php endif; ?>
    </div>
    <h2><?= e($name) ?></h2>
    <p><?= $role === 'employer' ? 'Employer Account' : 'Job Seeker Account' ?></p>
    <form method="post" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="picture">
      <label>
        <?= $role === 'employer' ? 'Change Company Logo (max 1 MB)' : 'Change Profile Picture (max 1 MB)' ?>
        <input type="file" name="picture" accept="image/jpeg,image/png" required>
      </label>
      <button type="submit" class="profile-btn">Update Picture</button>
    </form>
  </section>

  <section class="profile-menu">
    <a href="profile_edit.php" class="profile-menu-item">Edit profile</a>
    <a href="#notifications" class="profile-menu-item">Push notification</a>
    <a href="plans.php" class="profile-menu-item">Update plan</a>
    <a href="switch_user.php" class="profile-menu-item">Switch user</a>
    <form method="post" action="logout.php">
      <?= csrf_field() ?>
      <button type="submit" class="profile-menu-item logout">Sign out</button>
    </form>
  </section>

  <section class="notification-card" id="notifications">
    <h2>Notification Center</h2>
    <p>Changes are remembered after sign out and sign in.</p>
    <form method="post" action="profile.php">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="notifications">
      <label class="notification-setting" style="font-weight:600;border-bottom:1px solid #e5e7eb;padding-bottom:10px;margin-bottom:8px;">
        <span>All push notifications (master switch)</span>
        <input type="checkbox" name="master_notifications" value="1" <?= $masterOn ? 'checked' : '' ?>>
      </label>
      <?php foreach ($types as $key => $label): ?>
        <label class="notification-setting">
          <span><?= e($label) ?></span>
          <input type="checkbox" name="notifications[<?= e($key) ?>]" value="1" <?= !empty($settings[$key]) ? 'checked' : '' ?>>
        </label>
      <?php endforeach; ?>
      <button type="submit" class="profile-btn">Save Notification Settings</button>
    </form>
  </section>

  <section class="plan-card" id="plan">
    <h2>My Plan</h2>
    <p>
      Current plan: <b><?= e(ucfirst((string)$sub['plan'])) ?></b>
      · <?= $daysLeft > 0 ? $daysLeft . ' days remaining' : 'Expired' ?>.
    </p>
    <a href="plans.php" class="profile-btn" style="display:inline-block;margin-top:8px;text-decoration:none;text-align:center;">
      Manage Subscription Plan
    </a>
  </section>
</div>
</body>
</html>