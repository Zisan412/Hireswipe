# HireSwipe — Phase 1 Web Application

**Tagline:** *Efficient recruitment processes*

A responsive, mobile-first swipe-style job matching platform connecting employers and job seekers built with PHP 8.1+ and MySQL (with zero-setup JSON file storage fallback in `data/store.json` for quick local testing).

---

## Quick Start

### Option A — PHP Built-in Server (Fastest)
```bash
cd hireswipe-php
php -S localhost:8000
```
Open `http://localhost:8000` in your browser. Ensure `data/` and `uploads/` are writable.

### Option B — XAMPP / Apache + MySQL
1. Copy `hireswipe-php/` into XAMPP `htdocs/hireswipe`.
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Import `schema.sql` into phpMyAdmin (`http://localhost/phpmyadmin`). It creates the `hireswipe` database, all 16 tables, all 18 industries, all 19 company perk options, and sample test accounts.
4. Open `http://localhost/hireswipe`.

---

## Sample Demo Logins
All demo accounts use password: **`Demo@1234`**

| Role | Email | Notes |
| --- | --- | --- |
| Job Seeker | `employee@hireswipe.com` | Priya Shah — complete profile with tickets & CV |
| Employer | `employer@hireswipe.com` | BrightPath Technologies — posted jobs & applicant |
| Fresh Onboarding | `demo@hireswipe.com` | Restarts at Role Selection so you can walk through setup |

---

## Security Practices Included
- Passwords hashed with `password_hash()` / `password_verify()` (never stored in plain text)
- CSRF token verification (`csrf_field()` / `csrf_verify()`) on every POST form
- Output escaping via `e()` (`htmlspecialchars` with `ENT_QUOTES | ENT_SUBSTITUTE`) against XSS
- Server-side MIME type verification (`finfo`), image max **1 MB**, PDF max **5 MB**, random generated filenames
- Secure download endpoint `cv_download.php` checking ownership/employer role and preventing path traversal
- Soft deletes (`deleted_at`) on jobs so historical applications and interviews stay intact

---

## Working Assumptions (Open Questions — Requirements Section 14)
1. **OTP / SMS:** Phase 1 uses a hashed test OTP displayed cleanly on screen (`otp.php`). Ready to swap with an SMS provider later.
2. **Subscription Prices:** Monthly, Quarterly, and Yearly plans record start/end dates after a 14-day free trial with prices marked TBC (no real payment gateway in Phase 1).
3. **Interview Creation:** Created automatically on both (a) mutual interest (both sides swipe right / show interest) and (b) accepted invitation.
4. **Video Links:** Auto-generated Jitsi Meet room URLs (`https://meet.jit.si/...`).
5. **Tickets:** Supports up to 5 work licences/certificates (at least 1 required), each with an optional PDF attachment.
6. **Rejected Cards:** Persisted per user/role so rejected jobs or candidates do not reappear.
7. **Invitations:** Employers select a specific live job when inviting a candidate.

---

## Acceptance Checklist (Requirements Section 15)
1. New user signs up, signs in, and chooses a role (`signup.php`, `signin.php`, `otp.php`, `role.php`)
2. Employer completes setup wizard, uploads logo (≤1 MB), pins location, reaches Home (`employer_setup.php`)
3. Job seeker completes setup wizard, adds tickets (1–5), uploads picture (≤1 MB) and PDF CV (≤5 MB); experience ≥ age is rejected (`employee_setup.php`)
4. Employer posts, edits, and soft-deletes jobs with confirmation (`jobs.php`)
5. Job seeker views job cards, swipes/clicks right, and rejected jobs do not return (`home.php`)
6. Employer views candidate cards and accepts; mutual interest creates an interview with Jitsi Meet link (`home.php`, `interviews.php`)
7. Employer invites candidate; candidate accepts (`Congratulations! Job accepted!`) or declines (`Application rejected`) under Apply → Invited (`search.php`, `apply.php`)
8. Job seeker applies under More jobs for you; employer sees applicant under Applied (`apply.php`, `search.php`)
9. Debounced keyword search works for jobs and people, plus industry/location/experience filters (`apply.php`, `search.php`)
10. Dual-role user switches between Employer and Job Seeker; missing profile guides to setup with prompt (`switch_user.php`)
11. Profile picture, basic details, tickets, optional extras, and CV can be updated with exact success messages (`profile.php`, `profile_edit.php`)
12. Notification settings (including master switch) persist across sign out/sign in (`notification_store.php`, `profile.php`)
13. Responsive mobile-first layout works cleanly from 360px phone width to desktop (`assets/*.css`)
