<?php

declare(strict_types=1);

/**
 * Invitations, applications and interviews.
 * Prototype storage: data/store.json.
 * Needs config.php and jobs_store.php to be loaded first.
 */
require_once __DIR__ . '/notification_store.php';
const PAGE_SIZE = 10;
const INVITE_STATUS = [
    'pending' => 'Pending',
    'accepted' => 'Accepted',
    'declined' => 'Declined'
];

/** Slice a list into one page. */
function paginate(array $rows, int $page): array
{
    $total = count($rows);
    $pages = max(1, (int)ceil($total / PAGE_SIZE));
    $page = min(max(1, $page), $pages);

    return [
        array_slice(array_values($rows), ($page - 1) * PAGE_SIZE, PAGE_SIZE),
        $total,
        $pages,
        $page
    ];
}

function hire_initials(string $name): string
{
    $s = '';

    foreach (array_slice(preg_split('/\s+/', trim($name)) ?: [], 0, 2) as $w) {
        $s .= mb_strtoupper(mb_substr($w, 0, 1));
    }

    return $s !== '' ? $s : '?';
}

function hire_color(string $seed): string
{
    $colors = [
        '#2F5BFF', '#7A3FF2', '#12805C', '#C62839',
        '#0E7490', '#9A5B00', '#2246D6'
    ];

    return $colors[crc32($seed) % count($colors)];
}

/** A live user with a completed profile of the requested role. */
function hire_user_ok(array $s, int $uid, string $role): bool
{
    $u = $s['users'][$uid] ?? null;

    return $u
        && $u['status'] === 'active'
        && $u['role'] === $role
        && $u['onboarding_status'] === 'completed'
        && isset($s[$role === 'employee' ? 'employee' : 'employer'][$uid]);
}

/** One job seeker as a row for employer lists. */
function person_row(array $s, int $uid): array
{
    $p = $s['employee'][$uid] ?? [];
    $inds = json_decode($p['industries'] ?? '[]', true) ?: [];

    try {
        $age = (new DateTime((string)$p['dob']))
            ->diff(new DateTime('today'))->y;
    } catch (Throwable) {
        $age = null;
    }

    return [
        'uid' => $uid,
        'name' => (string)($p['name'] ?? ''),
        'age' => $age,
        'location' => (string)($p['location'] ?? ''),
        'industry' => INDUSTRIES[$inds[0] ?? ''] ?? '',
        'experience' => (int)($p['experience_years'] ?? 0),
        'type' => SEEKER_EMPLOYMENT_TYPES[$p['employment_type'] ?? ''] ?? '',
        'salary' => job_money(
            (string)($p['salary_currency'] ?? 'INR'),
            $p['expected_salary'] ?? 0
        ),
        'photo' => !empty($p['picture_path'])
            ? 'uploads/' . $p['picture_path']
            : null,
    ];
}

/** Job seekers, filtered by name and sorted by name. */
function people_search(string $q): array
{
    $s = store_load();
    $rows = [];

    foreach ($s['employee'] ?? [] as $uid => $p) {
        if (!hire_user_ok($s, (int)$uid, 'employee')) {
            continue;
        }

        if ($q !== '' && mb_stripos((string)$p['name'], $q) === false) {
            continue;
        }

        $rows[] = person_row($s, (int)$uid);
    }

    usort($rows, fn($a, $b) => strcasecmp($a['name'], $b['name']));

    return $rows;
}

/** Job data a job seeker is allowed to see. */
function job_public(array $s, int $jobId): ?array
{
    $j = $s['jobs'][$jobId] ?? null;

    if (
        !$j ||
        !empty($j['deleted_at']) ||
        !hire_user_ok($s, (int)$j['employer_uid'], 'employer')
    ) {
        return null;
    }

    $co = $s['employer'][$j['employer_uid']];

    return [
        'job_id' => (int)$j['id'],
        'employer_uid' => (int)$j['employer_uid'],
        'company' => (string)$co['company'],
        'title' => (string)$j['title'],
        'type' => EMPLOYER_EMPLOYMENT_TYPES[$j['employment_type']] ?? '',
        'location' => (string)$j['location'],
        'salary' => job_money($j['salary_currency'], $j['salary']),
        'photo' => !empty($co['logo_path'])
            ? 'uploads/' . $co['logo_path']
            : null,
    ];
}

/* =========================================================
   INTERVIEWS
   ========================================================= */

/**
 * Create one interview for an employee/employer/job combination.
 * Existing interviews are not duplicated.
 *
 * A unique Jitsi Meet room is generated and stored with the interview.
 */
function interview_create(array &$s, int $employeeUid, int $employerUid, int $jobId): void
{
    $s['interviews'] = $s['interviews'] ?? [];

    // Prevent duplicate interview entries for the same people and job.
    foreach ($s['interviews'] as $existing) {
        if (
            (int)$existing['employee_uid'] === $employeeUid &&
            (int)$existing['employer_uid'] === $employerUid &&
            (int)$existing['job_id'] === $jobId
        ) {
            return;
        }
    }

    $job = $s['jobs'][$jobId] ?? null;

    if (!$job || !empty($job['deleted_at'])) {
        return;
    }

    $room = 'HireSwipe-' . bin2hex(random_bytes(12));

    $id = $s['next_id']++;
    $now = date('Y-m-d H:i:s');

    $s['interviews'][$id] = [
        'id' => $id,
        'employee_uid' => $employeeUid,
        'employer_uid' => $employerUid,
        'job_id' => $jobId,
        'meeting_url' => 'https://meet.jit.si/' . $room,
        'created_at' => $now
    ];
}

/**
 * Return interviews belonging to the logged-in user.
 * Used by interviews.php for both employee and employer roles.
 */
function interviews_for_user(int $uid, string $role): array
{
    if (!in_array($role, ['employee', 'employer'], true)) {
        return [];
    }

    $s = store_load();
    $rows = [];

    foreach ($s['interviews'] ?? [] as $interview) {
        $employeeUid = (int)$interview['employee_uid'];
        $employerUid = (int)$interview['employer_uid'];

        if (
            ($role === 'employee' && $employeeUid !== $uid) ||
            ($role === 'employer' && $employerUid !== $uid)
        ) {
            continue;
        }

        $job = $s['jobs'][$interview['job_id']] ?? null;

        if (!$job) {
            continue;
        }

        if ($role === 'employee') {
            $profile = $s['employer'][$employerUid] ?? [];

            $otherName = (string)($profile['company'] ?? 'Company');
            $otherPhoto = !empty($profile['logo_path'])
                ? 'uploads/' . $profile['logo_path']
                : null;
        } else {
            $profile = $s['employee'][$employeeUid] ?? [];

            $otherName = (string)($profile['name'] ?? 'Candidate');
            $otherPhoto = !empty($profile['picture_path'])
                ? 'uploads/' . $profile['picture_path']
                : null;
        }

        $rows[] = [
            'id' => (int)$interview['id'],
            'other_name' => $otherName,
            'other_photo' => $otherPhoto,
            'job' => (string)($job['title'] ?? 'Job'),
            'meeting_url' => (string)$interview['meeting_url'],
            'when' => (string)$interview['created_at']
        ];
    }

    usort(
        $rows,
        fn($a, $b) => strcmp($b['when'], $a['when'])
    );

    return $rows;
}

/* =========================================================
   INVITATIONS
   ========================================================= */

/** Create an invitation. Returns ok | duplicate | invalid. */
function invite_create(int $employerUid, int $employeeUid, int $jobId): string
{
    $s = store_load();

    if (
        !job_find($jobId, $employerUid) ||
        !hire_user_ok($s, $employeeUid, 'employee')
    ) {
        return 'invalid';
    }

    foreach ($s['invitations'] ?? [] as $i) {
        if (
            (int)$i['employer_uid'] === $employerUid &&
            (int)$i['employee_uid'] === $employeeUid &&
            (int)$i['job_id'] === $jobId
        ) {
            return 'duplicate';
        }
    }

    $id = $s['next_id']++;
    $now = date('Y-m-d H:i:s');

    $s['invitations'][$id] = [
        'id' => $id,
        'employer_uid' => $employerUid,
        'employee_uid' => $employeeUid,
        'job_id' => $jobId,
        'status' => 'pending',
        'created_at' => $now,
        'updated_at' => $now
    ];

    store_save($s);

    $job = $s['jobs'][$jobId] ?? [];
    $company = $s['employer'][$employerUid]['company'] ?? 'An employer';

    notification_add(
    $employeeUid,
    'invitation',
    'New job invitation',
    $company . ' invited you to ' . ($job['title'] ?? 'a job') . '.',
    '✉️'
);

return 'ok';
}

/** IDs of people already invited by this employer for one job. */
function invited_ids(int $employerUid, int $jobId): array
{
    $ids = [];

    foreach (store_load()['invitations'] ?? [] as $i) {
        if (
            (int)$i['employer_uid'] === $employerUid &&
            (int)$i['job_id'] === $jobId
        ) {
            $ids[(int)$i['employee_uid']] = true;
        }
    }

    return $ids;
}

/** Candidates this employer invited, with status. */
function invitations_sent(int $employerUid): array
{
    $s = store_load();
    $rows = [];

    foreach ($s['invitations'] ?? [] as $i) {
        if ((int)$i['employer_uid'] !== $employerUid) {
            continue;
        }

        $j = $s['jobs'][$i['job_id']] ?? null;

        if (
            !$j ||
            !empty($j['deleted_at']) ||
            !isset($s['employee'][$i['employee_uid']])
        ) {
            continue;
        }

        $rows[] = person_row($s, (int)$i['employee_uid']) + [
            'id' => (int)$i['id'],
            'job' => (string)$j['title'],
            'status' => (string)$i['status'],
            'when' => (string)$i['created_at']
        ];
    }

    usort(
        $rows,
        fn($a, $b) => strcmp($b['when'], $a['when']) ?: $b['id'] <=> $a['id']
    );

    return $rows;
}

/** Job seeker side: invitations received. */
function invitations_for(int $employeeUid): array
{
    $s = store_load();
    $rows = [];

    foreach ($s['invitations'] ?? [] as $i) {
        if ((int)$i['employee_uid'] !== $employeeUid) {
            continue;
        }

        $pub = job_public($s, (int)$i['job_id']);

        if (!$pub) {
            continue;
        }

        $rows[] = $pub + [
            'id' => (int)$i['id'],
            'status' => (string)$i['status'],
            'when' => (string)$i['created_at']
        ];
    }

    usort(
        $rows,
        fn($a, $b) => strcmp($b['when'], $a['when']) ?: $b['id'] <=> $a['id']
    );

    return $rows;
}

/**
 * Accept or decline an invitation.
 * Accepting automatically creates an interview for both users.
 */
function invite_respond(int $inviteId, int $employeeUid, string $answer): bool
{
    if (!in_array($answer, ['accepted', 'declined'], true)) {
        return false;
    }

    $s = store_load();
    $i = $s['invitations'][$inviteId] ?? null;

    if (
        !$i ||
        (int)$i['employee_uid'] !== $employeeUid ||
        $i['status'] !== 'pending' ||
        !job_public($s, (int)$i['job_id'])
    ) {
        return false;
    }

    $s['invitations'][$inviteId]['status'] = $answer;
    $s['invitations'][$inviteId]['updated_at'] = date('Y-m-d H:i:s');

    if ($answer === 'accepted') {
        interview_create(
            $s,
            $employeeUid,
            (int)$i['employer_uid'],
            (int)$i['job_id']
        );
    }

    store_save($s);

if ($answer === 'accepted') {
    $job = $s['jobs'][$i['job_id']] ?? [];
    $company = $s['employer'][$i['employer_uid']]['company'] ?? 'Employer';
    $candidate = $s['employee'][$employeeUid]['name'] ?? 'Candidate';

    notification_add(
        $employeeUid,
        'meeting',
        'Interview created',
        'Your interview with ' . $company . ' for ' . ($job['title'] ?? 'the job') . ' is ready.',
        '📹'
    );

    notification_add(
        (int)$i['employer_uid'],
        'meeting',
        'Interview created',
        $candidate . ' accepted your invitation for ' . ($job['title'] ?? 'the job') . '.',
        '📹'
    );
}

return true;
}

/* =========================================================
   APPLICATIONS
   ========================================================= */

/** Job seeker applies to a live job. Returns ok | duplicate | invalid. */
function apply_to_job(int $employeeUid, int $jobId): string
{
    $s = store_load();

    if (
        !hire_user_ok($s, $employeeUid, 'employee') ||
        !job_public($s, $jobId)
    ) {
        return 'invalid';
    }

    foreach ($s['applications'] ?? [] as $a) {
        if (
            (int)$a['employee_uid'] === $employeeUid &&
            (int)$a['job_id'] === $jobId
        ) {
            return 'duplicate';
        }
    }

    $id = $s['next_id']++;

    $s['applications'][$id] = [
        'id' => $id,
        'employee_uid' => $employeeUid,
        'job_id' => $jobId,
        'employer_interested' => false,
        'created_at' => date('Y-m-d H:i:s')
    ];

    store_save($s);

$job = $s['jobs'][$jobId] ?? [];
$employee = $s['employee'][$employeeUid] ?? [];
$employeeName = $employee['name'] ?? 'A candidate';

notification_add(
    (int)$job['employer_uid'],
    'application',
    'New job application',
    $employeeName . ' applied for ' . ($job['title'] ?? 'your job') . '.',
    '👤'
);

return 'ok';
}

/** People who applied to this employer's jobs. */
function applicants_of(int $employerUid): array
{
    $s = store_load();
    $rows = [];

    foreach ($s['applications'] ?? [] as $a) {
        $j = $s['jobs'][$a['job_id']] ?? null;

        if (
            !$j ||
            (int)$j['employer_uid'] !== $employerUid ||
            !empty($j['deleted_at']) ||
            !isset($s['employee'][$a['employee_uid']])
        ) {
            continue;
        }

        $rows[] = person_row($s, (int)$a['employee_uid']) + [
            'id' => (int)$a['id'],
            'job' => (string)$j['title'],
            'interested' => !empty($a['employer_interested']),
            'when' => (string)$a['created_at']
        ];
    }

    usort(
        $rows,
        fn($a, $b) => strcmp($b['when'], $a['when']) ?: $b['id'] <=> $a['id']
    );

    return $rows;
}

/**
 * Employer shows interest in an applicant.
 * Since the candidate has already applied, both parties have shown interest.
 * Automatically creates an interview.
 */
function applicant_interest(int $applicationId, int $employerUid): bool
{
    $s = store_load();

    $a = $s['applications'][$applicationId] ?? null;
    $j = $a ? ($s['jobs'][$a['job_id']] ?? null) : null;

    if (
        !$j ||
        (int)$j['employer_uid'] !== $employerUid ||
        !empty($j['deleted_at'])
    ) {
        return false;
    }

    $s['applications'][$applicationId]['employer_interested'] = true;

    interview_create(
        $s,
        (int)$a['employee_uid'],
        $employerUid,
        (int)$a['job_id']
    );

    store_save($s);

$job = $s['jobs'][$a['job_id']] ?? [];
$company = $s['employer'][$employerUid]['company'] ?? 'Employer';
$candidate = $s['employee'][$a['employee_uid']]['name'] ?? 'Candidate';

notification_add(
    (int)$a['employee_uid'],
    'match_found',
    'You have a match!',
    $company . ' is interested in your application for ' . ($job['title'] ?? 'a job') . '.',
    '💙'
);

notification_add(
    (int)$a['employee_uid'],
    'meeting',
    'Interview created',
    'Your interview with ' . $company . ' is ready.',
    '📹'
);

notification_add(
    $employerUid,
    'meeting',
    'Interview created',
    'An interview has been created with ' . $candidate . '.',
    '📹'
);

return true;
}

/** Job seeker side: jobs they applied to. */
function applied_by(int $employeeUid): array
{
    $s = store_load();
    $rows = [];

    foreach ($s['applications'] ?? [] as $a) {
        if ((int)$a['employee_uid'] !== $employeeUid) {
            continue;
        }

        $pub = job_public($s, (int)$a['job_id']);

        if ($pub) {
            $rows[] = $pub + [
                'id' => (int)$a['id'],
                'when' => (string)$a['created_at']
            ];
        }
    }

    usort(
        $rows,
        fn($a, $b) => strcmp($b['when'], $a['when']) ?: $b['id'] <=> $a['id']
    );

    return $rows;
}

/** More jobs for you: jobs not yet applied to and not rejected. */
function jobs_to_apply(int $employeeUid, string $q, array $rejectedJobIds): array
{
    $s = store_load();
    $applied = [];

    foreach ($s['applications'] ?? [] as $a) {
        if ((int)$a['employee_uid'] === $employeeUid) {
            $applied[(int)$a['job_id']] = true;
        }
    }

    $rows = [];

    foreach (array_reverse($s['jobs'] ?? [], true) as $jid => $j) {
        if (
            isset($applied[(int)$jid]) ||
            in_array((int)$jid, $rejectedJobIds, true)
        ) {
            continue;
        }

        $pub = job_public($s, (int)$jid);

        if (!$pub) {
            continue;
        }

        if (
            $q !== '' &&
            mb_stripos(
                implode(' ', [
                    $pub['title'],
                    $pub['company'],
                    $pub['location']
                ]),
                $q
            ) === false
        ) {
            continue;
        }

        $rows[] = $pub;
    }

    return $rows;
}