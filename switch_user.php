<?php
require __DIR__ . '/config.php';

$user = require_login();

$uid = (int)$user['id'];
$currentRole = $user['role'];

if (!in_array($currentRole, ['employee', 'employer'], true)) {
    redirect('role.php');
}

$newRole = $currentRole === 'employee'
    ? 'employer'
    : 'employee';

$existingProfile = profile_get($newRole, $uid);

if ($existingProfile) {

    user_update($uid, [
        'role' => $newRole,
        'onboarding_status' => 'completed'
    ]);

    redirect('home.php');

} else {

    user_update($uid, [
        'role' => $newRole,
        'onboarding_status' => 'pending_profile'
    ]);

    $_SESSION['profile_flash'] = $newRole === 'employer'
        ? 'Please create employer profile.'
        : 'Please create employee profile.';

    redirect(
        $newRole === 'employer'
            ? 'employer_setup.php'
            : 'employee_setup.php'
    );
}