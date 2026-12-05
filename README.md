# Orbit - Personal Productivity Web App

Orbit is a personal productivity web application built with **PHP OOP, MySQL, Bootstrap 5, and JavaScript**, featuring a modular **glassmorphism** interface with Light/Dark and Cosmic Nebula themes.

---

## ✨ Features

- **Authentication & Security**:
  - Email/username and password registration and login (`password_hash()`, `password_verify()`, session fixation prevention).
  - **Google OAuth 2.0** sign-in flow (`google_login.php`, `google_callback.php`) with automatic account linking and stream-context fallback.
  - **CSRF Protection**: Token validation across forms and JSON API requests.
- **Task Management & Organization**:
  - Full Task CRUD with descriptions, categories, priorities (`Low`, `Medium`, `High`), due dates, and optional due times.
  - **Quick-Add Inline Bar**: Press `Enter` directly below the task list to create tasks in place.
  - **Subtasks Checklists**: Add, toggle, and delete checklist steps inside any task.
  - **Custom Categories**: Create and delete user-scoped color-tagged categories (protecting global defaults).
  - **Pin / Star Important Tasks**: Pin tasks to the top of any view regardless of active sort.
  - **Recurring Tasks**: Schedule tasks `Daily`, `Weekly`, or `Monthly`—completing a recurring task automatically creates the next occurrence.
- **Views, Search & Sorting**:
  - Dedicated sidebar views: **All Tasks**, **Today**, **Overdue**, **In Progress**, and **Completed**.
  - Search by title or description, filter by category or priority, and sort by **Smart**, **Due Date**, **Priority**, or **Newest**.
  - **10-Item Pagination** preserving active filters and search parameters.
- **Live Countdowns, Focus Timer & Smart Alarms**:
  - **Live Countdowns**: Real-time remaining time / overdue indicators on scheduled tasks.
  - **25m / 5m Focus (Pomodoro) Timer**: Launch a floating glass Focus/Break timer per task with chime playback on completion.
  - **Smart Reminders & Alarm Ring Mode**: Timezone-aware UTC scheduling (`5 min`, `15 min`, `30 min`, `1 hour before`, or `At due time`), continuous rhythmic **Alarm Ring Mode**, **Service Worker (`sw.js`)** OS notifications with `+5 min` / `+10 min` / `Dismiss` actions, and **5 synthesized Web Audio chime presets**.
- **Profile & Settings Hub**:
  - Edit display username, choose an avatar gradient, auto-detect or set local timezone, change or set a backup password, view **7-Day Activity & Streak**, and switch themes.
- **Glassmorphism UI & Export**:
  - **Default** (Light/Dark) and **Cosmic Nebula** theme presets, custom frosted Date/Time/Select pickers, responsive mobile slide-out drawer, GPU-aware mobile blur profile, and **UTF-8 CSV Export**.

---

## 🛠️ Tech Stack

- **Backend**: PHP 8+ (OOP, PDO Singleton, Prepared Statements)
- **Database**: MySQL (`users`, `categories`, `tasks`, `subtasks`)
- **Frontend**: HTML5, Bootstrap 5.3, Bootstrap Icons, Vanilla JavaScript (Fetch API, Web Audio API, Service Worker)
- **Local Server**: XAMPP (Apache + MySQL)

---

## 🚀 Getting Started

### 1. Prerequisites
- [XAMPP](https://www.apachefriends.org/) (Apache & MySQL)
- PHP 8.0 or higher

### 2. Database Setup
1. Open **XAMPP Control Panel** and start **Apache** and **MySQL**.
2. Open phpMyAdmin (`http://localhost/phpmyadmin`) or MySQL CLI.
3. Import the base schema:
   ```
   database/schema.sql
   ```
   This creates the `orbit_db` database, all 4 tables (`users`, `categories`, `tasks`, `subtasks`), foreign keys, and default categories. *(Incremental migration scripts are also included in `database/migration_*.sql`.)*

### 3. Installation & Optional Google OAuth
1. Place the project folder where Apache serves `/Orbit` (or in `C:\xampp\htdocs\Orbit`).
2. Verify database credentials in `config/config.php` (default XAMPP `root` with empty password).
3. *(Optional)* To enable **Google OAuth 2.0**, create an untracked `config/secrets.php` file (gitignored) defining your credentials:
   ```php
   <?php
   define('GOOGLE_CLIENT_ID', 'your-client-id.apps.googleusercontent.com');
   define('GOOGLE_CLIENT_SECRET', 'your-client-secret');
   ```
   Set the authorized redirect URI in Google Cloud Console to `http://localhost/Orbit/google_callback.php`.
4. Open your browser and navigate to:
   ```
   http://localhost/Orbit/
   ```

---

## 📂 Project Structure

```text
Orbit/
├── api/
│   └── tasks.php                      # CSRF-protected REST/AJAX endpoints
├── assets/
│   ├── css/
│   │   ├── auth-theme.css             # Shared Light/Dark glassmorphism auth styles
│   │   ├── dashboard.css              # Modular dashboard glassmorphism & picker styles
│   │   └── lumen.css                  # Cursor spotlight styles
│   └── js/
│       ├── dashboard.js               # Dashboard AJAX, custom pickers, focus timer, countdowns
│       ├── lumen.js                   # Idle-sleeping cursor spotlight engine
│       └── reminder.js                # Reminder poller, Web Audio chimes, alarm ring & SW bridge
├── classes/
│   ├── Category.php                   # Category CRUD & ownership checks
│   ├── Database.php                   # PDO Singleton connection handler
│   ├── Task.php                       # Task CRUD, recurrence, pinning, subtasks, activity stats
│   └── User.php                       # Auth, Google OAuth provisioning, profile & password updates
├── config/
│   └── config.php                     # App, DB, and OAuth config loader (loads gitignored secrets.php)
├── database/
│   ├── schema.sql                     # Full database schema & default categories
│   ├── migration_reminders.sql        # Reminder & timezone migration
│   ├── migration_google_oauth.sql     # Google OAuth column migration
│   ├── migration_subtasks.sql         # Subtasks table migration
│   └── migration_productivity.sql     # Pinning & recurrence columns migration
├── helpers/
│   └── auth.php                       # Session guards, CSRF & timezone helpers
├── export.php                         # CSV export handler
├── google_login.php                   # Google OAuth redirect initiator
├── google_callback.php                # Google OAuth callback & token/profile handler
├── index.php                          # Main dashboard view
├── login.php                          # Sign-in view
├── logout.php                         # Logout handler
├── register.php                       # Sign-up view
├── sw.js                              # Service Worker for OS notifications & snooze actions
└── README.md
```
