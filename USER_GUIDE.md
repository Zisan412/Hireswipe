# HireSwipe — Short User Guide (Phase 1)

## 1. Account Creation, Sign In & OTP
- Open **Create account** (`signup.php`), enter your full name, valid email, phone number with country code, password, and confirm password.
- Verify your phone number on **Verify phone** (`otp.php`) using the Phase 1 test OTP shown on screen (or skip to continue).
- Already registered? Sign in on `signin.php` or click one of the quick demo buttons.

## 2. Role Selection & Setup Wizards
- New accounts choose **Looking for an Employee** (Employer) or **Looking for Work** (Job Seeker) on `role.php`.
- **Employer Setup (`employer_setup.php`):** Company name, address + map pin coordinates, industry (18 options), your role/position, employment type, offered annual salary, job detail, contact email/phone, and company logo (JPG/PNG, max 1 MB).
- **Job Seeker Setup (`employee_setup.php`):** Full name, date of birth/age, address + map pin coordinates, nationality, qualification, **Tickets & Licences** (1–5 required, optional PDF each), experience (must be less than age), expected salary, employment type, preferred industries, profile picture (JPG/PNG, max 1 MB), and CV (PDF, max 5 MB with filename & size display).

## 3. Swiping & Matching (`home.php`)
- Drag cards left/right or click the **Reject / Accept** buttons.
- Tap a card to expand full job details (description, address, workplace type, job type) or candidate profile details (tickets & CV download link).
- Rejected items are saved persistently and never return.
- When both sides express interest in the same job, an interview with a Jitsi Meet video link is created automatically.

## 4. Job Seeker Apply Tab (`apply.php`)
- **Invited:** Accept (`Congratulations! Job accepted!` + auto-creates interview) or Decline (`Application rejected`).
- **Applied:** View submitted applications.
- **More jobs for you:** Search with debounced keyword input, paginate 10 jobs per page, and click **Apply**.

## 5. Employer Post Job & Search (`jobs.php`, `search.php`)
- **Post Job:** Company name is pre-filled (read-only). Add title, employment type, experience, salary (with thousand separators), location + map pin, job type, workplace type, and description.
- **Edit / Delete:** Click **Edit** (`Edit Job Details` → `Update Job`) or **Delete** (confirms `Are you sure you want to delete this job?`; soft-deleted to keep history).
- **Search:** Four categories — **People** (search + industry/location/experience filters + choose job + Invite), **Job**, **Invited** (status tracking), and **Applied** (Show interest).

## 6. Interviews, Profile, Notifications & Plans
- **Interview (`interviews.php`):** Lists all scheduled video calls under **Schedule** with a **Join / Open** link.
- **Profile (`profile.php`, `profile_edit.php`):** Update profile picture/logo, edit all basic details + tickets + optional extras (`About you`, `Work type`, `What I look for in a company`), replace CV, manage **Notification Center** (with master switch), **Switch user** between Employer and Job Seeker, or **Sign out**.
- **Plans (`plans.php`):** Every new user receives a 14-day free trial. Choose **Monthly**, **Quarterly**, or **Yearly** with `Get Started` (no payment taken in Phase 1).
