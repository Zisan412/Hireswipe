<?php
declare(strict_types=1);

/**
 * HireSwipe notification storage.
 * Uses the existing JSON store in config.php (mirrors schema.sql notifications tables).
 */

function notification_types(string $role): array
{
    $common = [
        'meeting'          => 'Meeting notifications',
        'meeting_reminder' => 'Meeting reminders',
        'promotion'        => 'Promotional notifications',
        'plan_renewal'     => 'Plan renewal reminders',
    ];

    if ($role === 'employee') {
        return [
            'relevant_jobs'      => 'Relevant job notifications',
            'match_found'        => 'Match found',
            'invitation'         => 'Invitation notifications',
            'meeting'            => 'Meeting notifications',
            'meeting_reminder'   => 'Meeting reminders',
            'pending_invitation' => 'Pending invitation reminders',
            'promotion'          => 'Promotional notifications',
            'plan_renewal'       => 'Plan renewal reminders',
        ];
    }

    if ($role === 'employer') {
        return [
            'application'        => 'Someone applied to my job',
            'match_found'        => 'Match found',
            'meeting'            => 'Meeting notifications',
            'meeting_reminder'   => 'Meeting reminders',
            'pending_applicants' => 'Pending applicants reminders',
            'promotion'          => 'Promotional notifications',
            'plan_renewal'       => 'Plan renewal reminders',
        ];
    }

    return $common;
}

/** Master push notification toggle stored per user (J4). */
function notification_master_enabled(int $uid): bool
{
    $s = store_load();
    return array_key_exists($uid, $s['master_notifications'] ?? [])
        ? (bool)$s['master_notifications'][$uid]
        : true;
}

function notification_save_master(int $uid, bool $enabled): void
{
    $s = store_load();
    $s['master_notifications'][$uid] = $enabled;
    store_save($s);
}

/** Get notification preferences, creating defaults on first use. */
function notification_settings(int $uid, string $role): array
{
    $s = store_load();
    $types = notification_types($role);
    $saved = $s['notification_settings'][$uid] ?? [];
    $settings = [];
    foreach ($types as $key => $label) {
        $settings[$key] = array_key_exists($key, $saved) ? (bool)$saved[$key] : true;
    }
    if (!isset($s['notification_settings'][$uid])) {
        $s['notification_settings'][$uid] = $settings;
        store_save($s);
    }
    return $settings;
}

/** Save notification preferences for the logged-in user's role. */
function notification_save_settings(int $uid, string $role, array $input): void
{
    $types = notification_types($role);
    $settings = [];
    foreach ($types as $key => $label) {
        $settings[$key] = isset($input[$key]) && $input[$key] === '1';
    }
    $s = store_load();
    $s['notification_settings'][$uid] = $settings;
    store_save($s);
}

/**
 * Create a notification.
 * Returns false when master switch or notification type is disabled.
 */
function notification_add(
    int $uid,
    string $type,
    string $title,
    string $message,
    string $icon = '🔔',
    ?string $image = null
): bool {
    if (!notification_master_enabled($uid)) {
        return false;
    }
    $s = store_load();
    $user = $s['users'][$uid] ?? null;
    if (!$user || !in_array($user['role'], ['employee', 'employer'], true)) {
        return false;
    }
    $role = $user['role'];
    $allowed = notification_types($role);
    if (!isset($allowed[$type])) {
        return false;
    }
    $settings = $s['notification_settings'][$uid] ?? [];
    if (array_key_exists($type, $settings) && !$settings[$type]) {
        return false;
    }

    $id = $s['next_id']++;
    $s['notifications'][$id] = [
        'id'         => $id,
        'user_id'    => $uid,
        'role'       => $role,
        'type'       => $type,
        'title'      => $title,
        'message'    => $message,
        'icon'       => $icon,
        'image'      => $image,
        'is_read'    => false,
        'created_at' => date('Y-m-d H:i:s'),
    ];
    store_save($s);
    return true;
}

/** Get the current user's notifications, newest first. */
function notification_list(int $uid): array
{
    $s = store_load();
    $rows = [];
    foreach ($s['notifications'] ?? [] as $n) {
        if ((int)$n['user_id'] !== $uid) continue;
        $n['time'] = notification_time((string)$n['created_at']);
        $rows[] = $n;
    }
    usort($rows, fn($a, $b) => strcmp((string)$b['created_at'], (string)$a['created_at']));
    return $rows;
}

function notification_unread_count(int $uid): int
{
    $count = 0;
    foreach (notification_list($uid) as $n) {
        if (empty($n['is_read'])) $count++;
    }
    return $count;
}

function notification_mark_read(int $uid): void
{
    $s = store_load();
    foreach ($s['notifications'] ?? [] as $id => $n) {
        if ((int)$n['user_id'] === $uid) {
            $s['notifications'][$id]['is_read'] = true;
        }
    }
    store_save($s);
}

function notification_time(string $date): string
{
    $timestamp = strtotime($date);
    if (!$timestamp) return $date;
    $seconds = max(0, time() - $timestamp);
    if ($seconds < 60) return 'Just now';
    if ($seconds < 3600) return floor($seconds / 60) . ' min ago';
    if ($seconds < 86400) return floor($seconds / 3600) . ' hours ago';
    if ($seconds < 604800) return floor($seconds / 86400) . ' days ago';
    return date('d M Y', $timestamp);
}