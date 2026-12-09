<?php
require_once __DIR__ . '/helpers/auth.php';
require_once __DIR__ . '/classes/Task.php';
require_once __DIR__ . '/classes/Category.php';
require_once __DIR__ . '/classes/User.php';

requireAuth();

$userId = getCurrentUserId();
$username = getCurrentUsername();
$isDark = isDarkMode();
$userTz = getUserTimezone();
$hasPassword = (new User())->hasPassword($userId);

try {
    $nowUser = new DateTime('now', new DateTimeZone($userTz));
} catch (\Exception $e) {
    $userTz = 'UTC';
    $nowUser = new DateTime('now', new DateTimeZone('UTC'));
}
$todayStr = $nowUser->format('Y-m-d');

$taskModel = new Task();
$categoryModel = new Category();

// Fetch statistics
$stats = $taskModel->getStats($userId, $userTz);
$activity = $taskModel->getActivityStats($userId, $userTz);

// Fetch available categories
$categories = $categoryModel->getAllForUser($userId);

// Query parameters for search, filter, sort & pagination
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$search = trim($_GET['search'] ?? '');
$categoryId = !empty($_GET['category']) ? (int)$_GET['category'] : null;
$status = in_array($_GET['status'] ?? '', ['all', 'pending', 'completed', 'today', 'overdue']) ? $_GET['status'] : 'all';
$priority = in_array($_GET['priority'] ?? '', ['low', 'medium', 'high']) ? $_GET['priority'] : '';
$sort = in_array($_GET['sort'] ?? '', ['default', 'due_asc', 'priority', 'newest']) ? $_GET['sort'] : 'default';

// Fetch paginated tasks (10 items per page)
$taskData = $taskModel->getPaginated($userId, $page, 10, $search, $categoryId, $status, $sort, $userTz, $priority);
$tasks = $taskData['tasks'];
$totalTasks = $taskData['total'];
$totalPages = $taskData['totalPages'];

// Find active category name for header
$activeCategoryName = 'All Categories';
if ($categoryId) {
    foreach ($categories as $cat) {
        if ($cat['id'] == $categoryId) {
            $activeCategoryName = $cat['name'];
            break;
        }
    }
}

// Helper to build URLs preserving parameters
function filterUrl(array $overrides = []): string {
    $params = array_merge($_GET, $overrides);
    foreach ($params as $k => $v) {
        if ($v === null || $v === '' || ($k === 'status' && $v === 'all') || ($k === 'page' && $v == 1)) {
            unset($params[$k]);
        }
    }
    return empty($params) ? 'index.php' : 'index.php?' . http_build_query($params);
}
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="<?= $isDark ? 'dark' : 'light' ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= htmlspecialchars(generateCsrfToken()) ?>">
    <title>Orbit &bull; Professional Workspace</title>
    <meta name="description" content="Orbit — Personal task manager with smart reminders, focus timer, recurring tasks, and glassmorphism themes.">
    <meta name="theme-color" content="#050814">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="Orbit">
    <link rel="manifest" href="manifest.json">
    <link rel="icon" type="image/svg+xml" href="assets/icons/orbit.svg">
    <link rel="apple-touch-icon" href="assets/icons/icon-192.png">
    
    <!-- Fonts & Icons -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="assets/css/lumen.css?v=<?= filemtime(__DIR__ . '/assets/css/lumen.css') ?>">
    
    <link rel="stylesheet" href="assets/css/dashboard.css?v=<?= filemtime(__DIR__ . '/assets/css/dashboard.css') ?>">
    <script>
        (function(){
            var t = localStorage.getItem('orbit_theme_style_<?= (int)$userId ?>');
            if (t === 'nebula') document.documentElement.setAttribute('data-orbit-theme', 'nebula');
        })();
    </script>
</head>
<body>

    <!-- Ambient Glowing Background Orbs -->
    <div class="ambient-glow glow-1"></div>
    <div class="glow-2 ambient-glow"></div>
    <div class="glow-3 ambient-glow"></div>
    <div class="glow-4 ambient-glow"></div>
    <div class="grid-overlay"></div>

    <!-- Cosmic Nebula Aurora Wave Layer (active in Nebula theme) -->
    <div class="nebula-aurora-bg" aria-hidden="true">
        <svg viewBox="0 0 1440 900" preserveAspectRatio="none">
            <defs>
                <linearGradient id="nebWave1" x1="0%" y1="0%" x2="100%" y2="100%">
                    <stop offset="0%" stop-color="#c084fc" stop-opacity="0.65" />
                    <stop offset="50%" stop-color="#818cf8" stop-opacity="0.45" />
                    <stop offset="100%" stop-color="#38bdf8" stop-opacity="0.15" />
                </linearGradient>
                <linearGradient id="nebWave2" x1="100%" y1="0%" x2="0%" y2="100%">
                    <stop offset="0%" stop-color="#e879f9" stop-opacity="0.45" />
                    <stop offset="55%" stop-color="#6366f1" stop-opacity="0.4" />
                    <stop offset="100%" stop-color="#06b6d4" stop-opacity="0.1" />
                </linearGradient>
            </defs>
            <path d="M-80,220 C240,40 420,380 760,180 C1080,-10 1280,260 1520,120 L1520,-60 L-80,-60 Z" fill="url(#nebWave1)" />
            <path d="M-100,760 C260,640 520,880 880,690 C1160,540 1320,760 1540,620 L1540,960 L-100,960 Z" fill="url(#nebWave2)" />
            <path d="M-60,690 C320,560 660,820 1060,640 C1280,540 1400,660 1520,600" fill="none" stroke="rgba(233,213,255,0.42)" stroke-width="3" />
            <path d="M-60,240 C260,80 480,350 820,170 C1120,20 1300,240 1520,140" fill="none" stroke="rgba(216,180,254,0.35)" stroke-width="2.5" />
        </svg>
    </div>

    <div class="app-shell">
        <div class="sidebar-drawer-backdrop" id="sidebarBackdrop" onclick="toggleMobileSidebar(false)"></div>
        
        <!-- Professional SaaS Left Sidebar -->
        <aside class="app-sidebar">
            
            <!-- Brand Header -->
            <a href="index.php" class="brand-section mb-3">
                <div class="brand-badge">
                    <i class="bi bi-disc"></i>
                </div>
                <div>
                    <div class="brand-title">Orbit</div>
                    <div class="text-secondary" style="font-size: 0.75rem; font-weight: 500;">Productivity OS</div>
                </div>
            </a>

            <!-- Navigation Sections -->
            <div class="sidebar-scroll">
                <div class="sidebar-section-header">
                    <div class="sidebar-section-title">Views</div>
                </div>
                <nav class="sidebar-group">
                    <a href="<?= filterUrl(['status' => 'all', 'category' => null, 'page' => 1]) ?>" class="nav-link-custom <?= ($status === 'all' || empty($status)) && empty($categoryId) ? 'active' : '' ?>">
                        <span class="d-flex align-items-center gap-2">
                            <span class="nav-icon-plate plate-indigo"><i class="bi bi-inbox"></i></span>
                            <span>All Tasks</span>
                        </span>
                        <span class="nav-badge"><?= $stats['total'] ?></span>
                    </a>
                    <a href="<?= filterUrl(['status' => 'today', 'category' => null, 'page' => 1]) ?>" class="nav-link-custom <?= $status === 'today' ? 'active' : '' ?>">
                        <span class="d-flex align-items-center gap-2">
                            <span class="nav-icon-plate plate-sky"><i class="bi bi-calendar-event"></i></span>
                            <span>Today</span>
                        </span>
                        <span class="nav-badge"><?= $stats['today'] ?></span>
                    </a>
                    <a href="<?= filterUrl(['status' => 'overdue', 'category' => null, 'page' => 1]) ?>" class="nav-link-custom <?= $status === 'overdue' ? 'active' : '' ?>">
                        <span class="d-flex align-items-center gap-2">
                            <span class="nav-icon-plate plate-rose"><i class="bi bi-exclamation-circle"></i></span>
                            <span>Overdue</span>
                        </span>
                        <span class="nav-badge <?= $stats['overdue'] > 0 ? 'badge-overdue' : '' ?>"><?= $stats['overdue'] ?></span>
                    </a>
                    <a href="<?= filterUrl(['status' => 'pending', 'page' => 1]) ?>" class="nav-link-custom <?= $status === 'pending' ? 'active' : '' ?>">
                        <span class="d-flex align-items-center gap-2">
                            <span class="nav-icon-plate plate-amber"><i class="bi bi-hourglass-split"></i></span>
                            <span>In Progress</span>
                        </span>
                        <span class="nav-badge"><?= $stats['pending'] ?></span>
                    </a>
                    <a href="<?= filterUrl(['status' => 'completed', 'page' => 1]) ?>" class="nav-link-custom <?= $status === 'completed' ? 'active' : '' ?>">
                        <span class="d-flex align-items-center gap-2">
                            <span class="nav-icon-plate plate-emerald"><i class="bi bi-check2-circle"></i></span>
                            <span>Completed</span>
                        </span>
                        <span class="nav-badge"><?= $stats['completed'] ?></span>
                    </a>
                </nav>

                <div class="sidebar-divider"></div>

                <!-- Categories Section -->
                <div class="sidebar-section-header">
                    <div class="sidebar-section-title">Categories</div>
                    <div class="d-flex align-items-center gap-1">
                        <?php if (!empty($categoryId)): ?>
                            <a href="<?= filterUrl(['category' => null, 'page' => 1]) ?>" class="btn-clear-cat" title="Show all categories">All</a>
                        <?php endif; ?>
                        <button type="button" class="btn-add-category" data-bs-toggle="modal" data-bs-target="#categoryModal" title="Add Category">
                            <i class="bi bi-plus-lg"></i>
                        </button>
                    </div>
                </div>
                <nav class="sidebar-group mb-2">
                    <?php foreach ($categories as $cat): ?>
                        <div class="nav-link-custom <?= $categoryId == $cat['id'] ? 'active' : '' ?>" style="padding: 0;">
                            <a href="<?= filterUrl(['category' => $cat['id'], 'page' => 1]) ?>" class="d-flex align-items-center gap-2 text-truncate flex-grow-1 text-decoration-none" style="color: inherit; padding: 0.48rem 0.65rem;">
                                <span class="color-dot-wrap"><span class="color-dot bg-<?= htmlspecialchars($cat['color'] ?: 'primary') ?>"></span></span>
                                <span class="text-truncate"><?= htmlspecialchars($cat['name']) ?></span>
                            </a>
                            <?php if (!empty($cat['user_id'])): ?>
                                <button type="button" class="btn-add-category cat-delete-btn me-2 flex-shrink-0" title="Delete Category" onclick="deleteCategory(<?= $cat['id'] ?>, <?= htmlspecialchars(json_encode($cat['name'])) ?>)">
                                    <i class="bi bi-x" style="font-size: 16px;"></i>
                                </button>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </nav>
            </div>

            <!-- Bottom Progress & Profile Widget -->
            <div class="sidebar-footer">
                
                <!-- Orbital Focus Progress Widget -->
                <div class="sidebar-progress-card" style="--orbit-pct: <?= (float)$stats['completion_rate'] ?>;">
                    <?php
                        $orbitCircumference = 113.1; // 2 * pi * 18
                        $orbitOffset = $orbitCircumference - (($orbitCircumference * (float)$stats['completion_rate']) / 100);
                    ?>
                    <div class="d-flex align-items-center gap-3">
                        <div class="orbit-ring-wrap">
                            <svg class="orbit-ring-svg" viewBox="0 0 44 44" aria-hidden="true">
                                <defs>
                                    <linearGradient id="orbitRingGrad" x1="0%" y1="0%" x2="100%" y2="100%">
                                        <stop offset="0%" stop-color="#6366f1" />
                                        <stop offset="50%" stop-color="#8b5cf6" />
                                        <stop offset="100%" stop-color="#06b6d4" />
                                    </linearGradient>
                                </defs>
                                <circle class="orbit-ring-track" cx="22" cy="22" r="18" />
                                <circle
                                    class="orbit-ring-fill"
                                    id="orbitRingFill"
                                    cx="22" cy="22" r="18"
                                    stroke="url(#orbitRingGrad)"
                                    stroke-dasharray="113.1"
                                    stroke-dashoffset="<?= number_format($orbitOffset, 2, '.', '') ?>"
                                />
                            </svg>
                            <div class="orbit-satellite-arm" id="orbitSatelliteArm">
                                <span class="orbit-satellite-dot"></span>
                            </div>
                            <span class="orbit-ring-pct" id="stat-rate-badge"><?= $stats['completion_rate'] ?>%</span>
                        </div>
                        <div class="flex-grow-1 min-w-0">
                            <div class="fw-semibold small" style="letter-spacing: -0.01em;">Orbit Progress</div>
                            <div class="text-muted small d-flex align-items-center gap-2 mt-1" style="font-size: 0.74rem;">
                                <span id="stat-finished-label"><?= $stats['completed'] ?> done</span>
                                <span class="opacity-50">&bull;</span>
                                <span id="stat-left-label"><?= $stats['pending'] ?> left</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- User Profile & Settings Pill -->
                <button type="button" class="sidebar-profile-pill" data-bs-toggle="modal" data-bs-target="#settingsModal" title="Profile & Workspace Settings">
                    <div class="d-flex align-items-center gap-2 min-w-0 flex-grow-1">
                        <div class="brand-badge" id="sidebarAvatarBadge" style="width: 34px; height: 34px; font-size: 0.95rem; border-radius: 11px; box-shadow: inset 0 1px 0 rgba(255,255,255,0.4), 0 3px 10px rgba(99, 102, 241, 0.22);">
                            <?= strtoupper(substr($username, 0, 1)) ?>
                        </div>
                        <div class="text-truncate min-w-0">
                            <div class="fw-semibold small text-truncate"><?= htmlspecialchars($username) ?></div>
                            <div class="text-secondary text-truncate" style="font-size: 0.7rem;">Profile &amp; Settings</div>
                        </div>
                    </div>
                    <i class="bi bi-gear profile-sliders-icon flex-shrink-0"></i>
                </button>

            </div>

        </aside>

        <!-- Main Workspace Canvas -->
        <main class="app-main">
            
            <!-- Workspace Top Bar -->
            <div class="workspace-header">
                <div class="view-title-wrap">
                    <h1>
                        <button type="button" class="btn-icon-action d-lg-none flex-shrink-0" onclick="toggleMobileSidebar(true)" title="Open Navigation" aria-label="Open Navigation">
                            <i class="bi bi-list fs-5"></i>
                        </button>
                        <span><?= htmlspecialchars($activeCategoryName) ?></span>
                        <?php if ($status !== 'all'): ?>
                            <span class="pill-badge pill-cat text-capitalize fs-6 px-2 py-0">
                                <?= htmlspecialchars($status) ?>
                            </span>
                        <?php endif; ?>
                    </h1>
                    <?php
                        $hour = (int)$nowUser->format('G');
                        $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
                    ?>
                    <div class="greeting-pill">
                        <i class="bi bi-calendar3 text-primary"></i>
                        <span><?= htmlspecialchars($nowUser->format('D, M j')) ?></span>
                        <span class="opacity-50">&bull;</span>
                        <span><?= $greeting ?>, <?= htmlspecialchars($username) ?></span>
                    </div>
                </div>

                <!-- Clean Top Action Bar: Search + Primary New Task -->
                <div class="toolbar-group">
                    <form method="GET" action="index.php" class="search-box-wrap">
                        <i class="bi bi-search"></i>
                        <input 
                            type="text" 
                            name="search" 
                            class="search-input-custom" 
                            placeholder="Search tasks..." 
                            value="<?= htmlspecialchars($search) ?>"
                            autocomplete="off"
                        >
                        <?php if ($categoryId): ?><input type="hidden" name="category" value="<?= $categoryId ?>"><?php endif; ?>
                        <?php if ($status !== 'all'): ?><input type="hidden" name="status" value="<?= htmlspecialchars($status) ?>"><?php endif; ?>
                        <?php if ($sort !== 'default'): ?><input type="hidden" name="sort" value="<?= htmlspecialchars($sort) ?>"><?php endif; ?>
                    </form>

                    <button type="button" class="btn-new-task w-auto mb-0 px-4" data-bs-toggle="modal" data-bs-target="#taskModal" onclick="prepareCreateTask()">
                        <i class="bi bi-plus-lg"></i>
                        <span>New Task</span>
                    </button>
                </div>
            </div>

            <!-- Interactive Metric Summary Widgets (Click to Filter) -->
            <div class="metric-ribbon">
                <a href="<?= filterUrl(['status' => 'all', 'page' => 1]) ?>" class="metric-tile text-decoration-none text-reset" style="animation-delay: 0.02s;">
                    <div>
                        <div class="label">Total Tasks</div>
                        <div class="value" id="stat-total"><?= $stats['total'] ?></div>
                    </div>
                    <div class="metric-icon-badge text-primary" style="background: rgba(99, 102, 241, 0.16);">
                        <i class="bi bi-layers-fill"></i>
                    </div>
                    <svg class="metric-spark" viewBox="0 0 120 40" preserveAspectRatio="none" aria-hidden="true">
                        <path d="M0,34 C25,30 40,12 65,20 C88,28 102,8 120,10 L120,40 L0,40 Z" fill="rgba(139,92,246,0.22)" />
                        <path d="M0,34 C25,30 40,12 65,20 C88,28 102,8 120,10" fill="none" stroke="rgba(167,139,250,0.65)" stroke-width="2" />
                    </svg>
                </a>

                <a href="<?= filterUrl(['status' => 'pending', 'page' => 1]) ?>" class="metric-tile text-decoration-none text-reset" style="animation-delay: 0.06s;">
                    <div>
                        <div class="label">Pending Action</div>
                        <div class="value text-warning" id="stat-pending"><?= $stats['pending'] ?></div>
                    </div>
                    <div class="metric-icon-badge text-warning" style="background: rgba(245, 158, 11, 0.16);">
                        <i class="bi bi-hourglass-split"></i>
                    </div>
                    <svg class="metric-spark" viewBox="0 0 120 40" preserveAspectRatio="none" aria-hidden="true">
                        <path d="M0,36 C28,28 45,32 72,18 C92,8 106,24 120,12 L120,40 L0,40 Z" fill="rgba(245,158,11,0.22)" />
                        <path d="M0,36 C28,28 45,32 72,18 C92,8 106,24 120,12" fill="none" stroke="rgba(251,191,36,0.65)" stroke-width="2" />
                    </svg>
                </a>

                <a href="<?= filterUrl(['status' => 'completed', 'page' => 1]) ?>" class="metric-tile text-decoration-none text-reset" style="animation-delay: 0.10s;">
                    <div>
                        <div class="label">Completed</div>
                        <div class="value text-success" id="stat-completed"><?= $stats['completed'] ?></div>
                    </div>
                    <div class="metric-icon-badge text-success" style="background: rgba(16, 185, 129, 0.16);">
                        <i class="bi bi-check2-all"></i>
                    </div>
                    <svg class="metric-spark" viewBox="0 0 120 40" preserveAspectRatio="none" aria-hidden="true">
                        <path d="M0,35 C30,32 48,16 74,22 C96,26 108,10 120,14 L120,40 L0,40 Z" fill="rgba(16,185,129,0.22)" />
                        <path d="M0,35 C30,32 48,16 74,22 C96,26 108,10 120,14" fill="none" stroke="rgba(52,211,153,0.65)" stroke-width="2" />
                    </svg>
                </a>

                <div class="metric-tile" style="animation-delay: 0.14s;">
                    <div>
                        <div class="label">Efficiency</div>
                        <div class="value text-info" id="stat-rate"><?= $stats['completion_rate'] ?>%</div>
                    </div>
                    <div class="metric-icon-badge text-info" style="background: rgba(6, 182, 212, 0.16);">
                        <i class="bi bi-lightning-charge-fill"></i>
                    </div>
                    <svg class="metric-spark" viewBox="0 0 120 40" preserveAspectRatio="none" aria-hidden="true">
                        <path d="M0,34 C26,24 50,30 76,14 C96,4 108,18 120,8 L120,40 L0,40 Z" fill="rgba(56,189,248,0.22)" />
                        <path d="M0,34 C26,24 50,30 76,14 C96,4 108,18 120,8" fill="none" stroke="rgba(99,102,241,0.65)" stroke-width="2" />
                    </svg>
                </div>
            </div>

            <!-- Task List Controls Strip (Right above the list) -->
            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3 px-1">
                <div class="d-flex align-items-center gap-2">
                    <span class="fw-bold small text-uppercase text-secondary" style="letter-spacing: 0.07em;">Tasks</span>
                    <span class="nav-badge"><?= $totalTasks ?></span>
                </div>

                <div class="d-flex align-items-center flex-wrap gap-2">
                    <select class="filter-select py-1 px-3" onchange="location.href=this.value" title="Filter by priority">
                        <option value="<?= filterUrl(['priority' => null, 'page' => 1]) ?>">All Priorities</option>
                        <option value="<?= filterUrl(['priority' => 'high', 'page' => 1]) ?>" <?= $priority === 'high' ? 'selected' : '' ?>>High Priority</option>
                        <option value="<?= filterUrl(['priority' => 'medium', 'page' => 1]) ?>" <?= $priority === 'medium' ? 'selected' : '' ?>>Medium Priority</option>
                        <option value="<?= filterUrl(['priority' => 'low', 'page' => 1]) ?>" <?= $priority === 'low' ? 'selected' : '' ?>>Low Priority</option>
                    </select>

                    <select class="filter-select py-1 px-3" onchange="location.href=this.value" title="Sort tasks">
                        <option value="<?= filterUrl(['sort' => 'default', 'page' => 1]) ?>" <?= $sort === 'default' ? 'selected' : '' ?>>Sort: Smart</option>
                        <option value="<?= filterUrl(['sort' => 'due_asc', 'page' => 1]) ?>" <?= $sort === 'due_asc' ? 'selected' : '' ?>>Due Date</option>
                        <option value="<?= filterUrl(['sort' => 'priority', 'page' => 1]) ?>" <?= $sort === 'priority' ? 'selected' : '' ?>>Priority</option>
                        <option value="<?= filterUrl(['sort' => 'newest', 'page' => 1]) ?>" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest</option>
                    </select>

                    <?php if (!empty($search) || !empty($categoryId) || $status !== 'all' || !empty($priority) || $sort !== 'default'): ?>
                        <a href="index.php" class="pill-badge pill-cat text-decoration-none py-1 px-3" title="Reset all filters">
                            <i class="bi bi-arrow-counterclockwise"></i>
                            <span>Reset</span>
                        </a>
                    <?php endif; ?>

                    <?php if ($stats['completed'] > 0): ?>
                        <button type="button" class="pill-badge pill-priority-high py-1 px-3" style="cursor: pointer;" onclick="clearCompletedTasks()" title="Remove all completed tasks">
                            <i class="bi bi-trash3"></i>
                            <span>Clear Done</span>
                        </button>
                    <?php endif; ?>

                    <a href="export.php" class="btn-icon-action" style="width: 32px; height: 32px;" title="Export Completed Tasks (CSV)">
                        <i class="bi bi-download" style="font-size: 0.85rem;"></i>
                    </a>
                </div>
            </div>

            <!-- Task Row List (Linear-Style) -->
            <div class="task-list-wrap">
                <?php if (empty($tasks)): ?>
                    <?php
                        $isFilteredEmpty = !empty($search) || !empty($categoryId) || $status !== 'all' || !empty($priority);
                        $emptyIcon = 'bi-check2-all';
                        $emptyTitle = 'Clear Horizon';
                        $emptySub = 'You have zero pending tasks! Time to relax or create a new milestone.';
                        if ($status === 'overdue' && empty($search) && empty($categoryId)) {
                            $emptyIcon = 'bi-shield-check';
                            $emptyTitle = 'All Caught Up';
                            $emptySub = 'Zero overdue tasks. Your schedule is completely on track.';
                        } elseif ($status === 'today' && empty($search) && empty($categoryId)) {
                            $emptyIcon = 'bi-brightness-high';
                            $emptyTitle = 'Clear Day Ahead';
                            $emptySub = 'Nothing scheduled for today yet. Add a task or enjoy the space.';
                        } elseif ($isFilteredEmpty) {
                            $emptyIcon = 'bi-funnel';
                            $emptyTitle = 'No Matching Tasks';
                            $emptySub = 'No tasks match your current filters. Try resetting them or creating a new task.';
                        }
                    ?>
                    <div class="empty-canvas">
                        <div class="empty-orbit-wrap">
                            <div class="empty-orbit-ring"></div>
                            <div class="brand-badge" style="width: 56px; height: 56px; font-size: 1.55rem; border-radius: 18px;">
                                <i class="bi <?= $emptyIcon ?>"></i>
                            </div>
                        </div>
                        <h4 class="fw-bold mb-1"><?= $emptyTitle ?></h4>
                        <p class="text-secondary small mx-auto mb-3" style="max-width: 400px;">
                            <?= $emptySub ?>
                        </p>
                        <div class="d-inline-flex align-items-center gap-2 flex-wrap justify-content-center">
                            <?php if ($isFilteredEmpty): ?>
                                <a href="index.php" class="btn btn-ghost-pill px-3 text-decoration-none">
                                    <i class="bi bi-arrow-counterclockwise"></i> Reset Filters
                                </a>
                            <?php endif; ?>
                            <button type="button" class="btn-new-task d-inline-flex w-auto px-4 mb-0" data-bs-toggle="modal" data-bs-target="#taskModal" onclick="prepareCreateTask()">
                                <i class="bi bi-plus-lg"></i>
                                <span>Create a Task</span>
                            </button>
                        </div>
                    </div>
                <?php else: ?>
                    <?php foreach ($tasks as $task): ?>
                        <div class="task-row priority-<?= htmlspecialchars($task['priority']) ?> <?= $task['is_completed'] ? 'is-done' : '' ?>" id="task-card-<?= $task['id'] ?>">
                            
                            <!-- Left: Checkbox & Stacked Content (Title, Description, Pills) -->
                            <div class="d-flex align-items-start gap-3 flex-grow-1 min-w-0">
                                <input 
                                    class="task-checkbox mt-1" 
                                    type="checkbox" 
                                    id="check-<?= $task['id'] ?>"
                                    data-task-id="<?= $task['id'] ?>"
                                    <?= $task['is_completed'] ? 'checked' : '' ?>
                                    onchange="toggleTaskComplete(<?= $task['id'] ?>, this)"
                                >

                                <div class="flex-grow-1 min-w-0">
                                    <div class="task-title-text text-truncate" id="title-<?= $task['id'] ?>">
                                        <?= htmlspecialchars($task['title']) ?>
                                    </div>
                                    <?php if (!empty($task['description'])): ?>
                                        <div class="task-desc-sub text-truncate">
                                            <?= htmlspecialchars($task['description']) ?>
                                        </div>
                                    <?php endif; ?>

                                    <?php
                                        $priClass = match($task['priority']) {
                                            'high' => 'pill-priority-high',
                                            'medium' => 'pill-priority-medium',
                                            default => 'pill-priority-low'
                                        };

                                        $effectiveDate = !empty($task['due_date']) ? $task['due_date'] : (!empty($task['due_time']) ? $todayStr : null);
                                        $urgencyBadge = null;
                                        $taskDueDT = null;
                                        if (!$task['is_completed'] && !empty($effectiveDate)) {
                                            if (!empty($task['due_time'])) {
                                                $taskDueDT = DateTime::createFromFormat('Y-m-d H:i:s', $effectiveDate . ' ' . $task['due_time'], new DateTimeZone($userTz));
                                                if (!$taskDueDT) {
                                                    $taskDueDT = DateTime::createFromFormat('Y-m-d H:i', $effectiveDate . ' ' . substr($task['due_time'], 0, 5), new DateTimeZone($userTz));
                                                }
                                            } else {
                                                $taskDueDT = DateTime::createFromFormat('Y-m-d H:i:s', $effectiveDate . ' 23:59:59', new DateTimeZone($userTz));
                                            }

                                            if ($taskDueDT) {
                                                $diffSeconds = $taskDueDT->getTimestamp() - $nowUser->getTimestamp();
                                                if ($diffSeconds < 0) {
                                                    $urgencyBadge = ['class' => 'pill-urgency-overdue', 'icon' => 'bi-exclamation-octagon-fill', 'text' => 'Overdue'];
                                                } elseif ($diffSeconds <= 900) {
                                                    $urgencyBadge = ['class' => 'pill-urgency-imminent', 'icon' => 'bi-alarm-fill', 'text' => 'Due <15m'];
                                                } elseif ($taskDueDT->format('Y-m-d') === $todayStr) {
                                                    $urgencyBadge = ['class' => 'pill-urgency-today', 'icon' => 'bi-clock-fill', 'text' => 'Due Today'];
                                                }
                                            }
                                        }
                                    ?>

                                    <div class="task-meta-cluster justify-content-start mt-2">
                                        <?php if (!empty($task['category_name'])): ?>
                                            <span class="pill-badge pill-cat">
                                                <span class="color-dot bg-<?= htmlspecialchars($task['category_color'] ?: 'secondary') ?>"></span>
                                                <span><?= htmlspecialchars($task['category_name']) ?></span>
                                            </span>
                                        <?php endif; ?>

                                        <span class="pill-badge <?= $priClass ?>">
                                            <?= ucfirst(htmlspecialchars($task['priority'])) ?>
                                        </span>

                                        <?php if ($urgencyBadge && empty($task['due_time'])): ?>
                                            <span class="pill-badge <?= $urgencyBadge['class'] ?>">
                                                <i class="bi <?= $urgencyBadge['icon'] ?>"></i>
                                                <span><?= $urgencyBadge['text'] ?></span>
                                            </span>
                                        <?php endif; ?>

                                        <?php if (!empty($task['subtask_total']) && (int)$task['subtask_total'] > 0): ?>
                                            <span class="pill-badge pill-cat" title="Subtasks">
                                                <i class="bi bi-check2-square"></i>
                                                <span><?= (int)$task['subtask_done'] ?>/<?= (int)$task['subtask_total'] ?></span>
                                            </span>
                                        <?php endif; ?>

                                        <?php if (!empty($task['recurrence']) && $task['recurrence'] !== 'none'): ?>
                                            <span class="pill-badge pill-cat" title="Recurring task">
                                                <i class="bi bi-arrow-repeat text-info"></i>
                                                <span><?= ucfirst(htmlspecialchars($task['recurrence'])) ?></span>
                                            </span>
                                        <?php endif; ?>

                                        <?php if (!empty($effectiveDate)): ?>
                                            <span class="pill-badge pill-cat pill-date-chip">
                                                <i class="bi bi-calendar3"></i>
                                                <span><?= htmlspecialchars(date('M j', strtotime($effectiveDate))) ?><?= !empty($task['due_time']) ? ', ' . htmlspecialchars(date('g:i A', strtotime($task['due_time']))) : '' ?></span>
                                            </span>
                                            <?php if (!$task['is_completed'] && !empty($taskDueDT)): ?>
                                                <span class="pill-badge pill-countdown" data-due-ts="<?= $taskDueDT->getTimestamp() ?>">
                                                    <i class="bi bi-clock-history"></i>
                                                    <span class="countdown-text">--</span>
                                                </span>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>

                            <!-- Right: Actions -->
                            <div class="task-actions-cluster flex-shrink-0">
                                <?php if (!$task['is_completed']): ?>
                                    <button class="row-action-btn btn-focus-task" title="Start 25m Focus Timer" onclick="startFocusTimer(<?= $task['id'] ?>, <?= htmlspecialchars(json_encode($task['title'])) ?>)">
                                        <i class="bi bi-play-circle"></i>
                                    </button>
                                <?php endif; ?>

                                <button class="row-action-btn <?= !empty($task['is_pinned']) ? 'is-pinned' : '' ?>" title="<?= !empty($task['is_pinned']) ? 'Unpin task' : 'Pin task' ?>" onclick="togglePinTask(<?= $task['id'] ?>, this)">
                                    <i class="bi <?= !empty($task['is_pinned']) ? 'bi-star-fill text-warning' : 'bi-star' ?>"></i>
                                </button>

                                <button class="row-action-btn" title="Edit task" onclick="openEditTask(<?= $task['id'] ?>)">
                                    <i class="bi bi-pencil"></i>
                                </button>

                                <button class="row-action-btn btn-delete" title="Delete task" onclick="deleteTask(<?= $task['id'] ?>)">
                                    <i class="bi bi-trash3"></i>
                                </button>
                            </div>

                        </div>
                    <?php endforeach; ?>

                    <!-- Quick-Add Inline Glass Bar -->
                    <form class="quick-add-row" id="quickAddForm" onsubmit="handleQuickAdd(event)">
                        <span class="quick-add-plus"><i class="bi bi-plus-lg"></i></span>
                        <input
                            type="text"
                            class="quick-add-input"
                            id="quickAddInput"
                            placeholder="Quick add a task..."
                            maxlength="255"
                            autocomplete="off"
                        >
                        <button type="submit" class="quick-add-hint">Enter &#8629;</button>
                    </form>

                    <!-- Pagination -->
                    <?php if ($totalPages > 1): ?>
                        <div class="d-flex justify-content-between align-items-center pt-3 mt-2 flex-wrap gap-2">
                            <span class="text-secondary small">
                                Showing <?= count($tasks) ?> of <?= $totalTasks ?> tasks (Page <?= $page ?> of <?= $totalPages ?>)
                            </span>

                            <div class="d-flex gap-1">
                                <?php if ($page > 1): ?>
                                    <a class="btn-icon-action" href="<?= filterUrl(['page' => $page - 1]) ?>" title="Previous Page">&laquo;</a>
                                <?php endif; ?>

                                <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                                    <a class="btn-icon-action <?= $page == $p ? 'bg-primary text-white border-primary' : '' ?>" href="<?= filterUrl(['page' => $p]) ?>">
                                        <?= $p ?>
                                    </a>
                                <?php endfor; ?>

                                <?php if ($page < $totalPages): ?>
                                    <a class="btn-icon-action" href="<?= filterUrl(['page' => $page + 1]) ?>" title="Next Page">&raquo;</a>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>

                <?php endif; ?>
            </div>

        </main>
    </div>

    <!-- Create / Edit Task Modal (Command Center Style) -->
    <div class="modal fade" id="taskModal" tabindex="-1" aria-labelledby="taskModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content glass-modal border-0 shadow">
                <form id="taskForm" onsubmit="handleTaskSubmit(event)">
                    <input type="hidden" id="modalTaskId" name="task_id" value="">
                    
                    <div class="modal-header border-bottom border-secondary border-opacity-25 pb-3">
                        <div class="d-flex align-items-center gap-2">
                            <div class="brand-badge" style="width: 28px; height: 28px; font-size: 0.85rem;">
                                <i class="bi bi-lightning-charge-fill"></i>
                            </div>
                            <h5 class="modal-title fw-bold mb-0" id="taskModalLabel">Create Task</h5>
                        </div>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>

                    <div class="modal-body py-3">
                        <div id="modalAlert" class="alert alert-danger d-none py-2 small"></div>

                        <div class="mb-3">
                            <label for="taskTitle" class="form-label small fw-semibold text-secondary mb-1">Task Title <span class="text-danger">*</span></label>
                            <input type="text" class="form-control search-input-custom px-3" id="taskTitle" name="title" required placeholder="What needs to be done?">
                        </div>

                        <div class="mb-3">
                            <label for="taskDescription" class="form-label small fw-semibold text-secondary mb-1">Description</label>
                            <textarea class="form-control search-input-custom px-3" id="taskDescription" name="description" rows="3" placeholder="Add extra context or sub-notes..."></textarea>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label for="taskCategory" class="form-label small fw-semibold text-secondary mb-1">Category</label>
                                <select class="filter-select w-100" id="taskCategory" name="category_id">
                                    <option value="">None</option>
                                    <?php foreach ($categories as $cat): ?>
                                        <option value="<?= $cat['id'] ?>"><?= htmlspecialchars($cat['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-6">
                                <label for="taskPriority" class="form-label small fw-semibold text-secondary mb-1">Priority</label>
                                <select class="filter-select w-100" id="taskPriority" name="priority">
                                    <option value="low">Low</option>
                                    <option value="medium" selected>Medium</option>
                                    <option value="high">High</option>
                                </select>
                            </div>
                        </div>

                        <div class="row g-2 mb-2">
                            <div class="col-6">
                                <label for="taskDueDate" class="form-label small fw-semibold text-secondary mb-1">Due Date</label>
                                <input type="date" class="form-control search-input-custom px-3" id="taskDueDate" name="due_date">
                            </div>
                            <div class="col-6">
                                <label for="taskRecurrence" class="form-label small fw-semibold text-secondary mb-1">Repeat</label>
                                <select class="filter-select w-100" id="taskRecurrence" name="recurrence">
                                    <option value="none" selected>Does not repeat</option>
                                    <option value="daily">Daily</option>
                                    <option value="weekly">Weekly</option>
                                    <option value="monthly">Monthly</option>
                                </select>
                            </div>
                        </div>

                        <div class="row g-2 mb-2">
                            <div class="col-6">
                                <label for="taskDueTime" class="form-label small fw-semibold text-secondary mb-1">Due Time <span class="text-muted fw-normal">(optional)</span></label>
                                <input type="time" class="form-control search-input-custom px-3" id="taskDueTime" name="due_time">
                            </div>
                            <div class="col-6">
                                <label for="taskReminderOffset" class="form-label small fw-semibold text-secondary mb-1">Remind Me</label>
                                <select class="filter-select w-100" id="taskReminderOffset" name="reminder_offset">
                                    <option value="">No reminder</option>
                                    <option value="0">At due time</option>
                                    <option value="5">5 min before</option>
                                    <option value="15">15 min before</option>
                                    <option value="30">30 min before</option>
                                    <option value="60">1 hour before</option>
                                </select>
                            </div>
                        </div>

                        <!-- Alarm Mode Toggle -->
                        <div class="p-2 px-3 rounded-4 mt-2 d-flex align-items-center justify-content-between gap-2" style="background: var(--input-bg); border: 1px solid var(--surface-border);">
                            <div class="d-flex align-items-center gap-2">
                                <i class="bi bi-alarm-fill text-warning"></i>
                                <div>
                                    <div class="fw-semibold" style="font-size: 0.82rem;">Alarm Ring Mode</div>
                                    <div class="text-secondary" style="font-size: 0.71rem;">Keep ringing your selected tone until dismissed</div>
                                </div>
                            </div>
                            <div class="form-check form-switch m-0">
                                <input class="form-check-input" type="checkbox" role="switch" id="taskAlarmMode" onchange="handleAlarmToggle(this.checked)" style="cursor: pointer;">
                            </div>
                        </div>

                        <!-- Subtasks Checklist (Available when editing an existing task) -->
                        <div id="subtasksSection" class="mt-3 pt-3 border-top border-secondary border-opacity-25 d-none">
                            <label class="form-label small fw-semibold text-secondary mb-2">
                                <i class="bi bi-list-check me-1"></i>Subtasks Checklist
                            </label>
                            <div class="d-flex align-items-center gap-2 mb-2">
                                <input type="text" class="form-control search-input-custom px-3" id="newSubtaskInput" placeholder="Add a step..." onkeydown="if(event.key==='Enter'){event.preventDefault();addSubtask();}">
                                <button type="button" class="btn-new-task w-auto px-3 py-2 mb-0 flex-shrink-0" style="font-size: 0.82rem;" onclick="addSubtask()">
                                    <i class="bi bi-plus-lg"></i> Add
                                </button>
                            </div>
                            <div id="subtasksList" class="d-flex flex-column gap-1" style="max-height: 150px; overflow-y: auto;"></div>
                        </div>
                    </div>

                    <div class="modal-footer border-top border-secondary border-opacity-25 pt-2">
                        <button type="button" class="btn btn-ghost-pill px-3" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn-new-task w-auto px-4 mb-0" id="saveTaskBtn">Save Task</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Create Category Modal -->
    <div class="modal fade" id="categoryModal" tabindex="-1" aria-labelledby="categoryModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content glass-card border border-secondary border-opacity-25" style="border-radius: 1rem; overflow: hidden;">
                <form id="categoryForm" onsubmit="handleCategorySubmit(event)">
                    <div class="modal-header border-bottom border-secondary border-opacity-25 pb-3">
                        <div class="d-flex align-items-center gap-2">
                            <span class="color-dot bg-primary"></span>
                            <h6 class="modal-title fw-bold mb-0" id="categoryModalLabel">New Category</h6>
                        </div>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>

                    <div class="modal-body py-3">
                        <div id="categoryModalAlert" class="alert alert-danger py-2 small d-none" role="alert"></div>

                        <div class="mb-3">
                            <label for="categoryName" class="form-label small fw-semibold text-secondary mb-1">Category Name</label>
                            <input 
                                type="text" 
                                class="form-control search-input-custom px-3" 
                                id="categoryName" 
                                name="name" 
                                placeholder="e.g. Finance, Design, Health"
                                required 
                                maxlength="50"
                            >
                        </div>

                        <div class="mb-2">
                            <label for="categoryColor" class="form-label small fw-semibold text-secondary mb-1">Color Tag</label>
                            <select class="filter-select w-100" id="categoryColor" name="color">
                                <option value="primary">Indigo / Blue</option>
                                <option value="success">Emerald / Green</option>
                                <option value="warning">Amber / Yellow</option>
                                <option value="danger">Rose / Red</option>
                                <option value="info">Cyan / Sky</option>
                                <option value="secondary">Slate / Gray</option>
                            </select>
                        </div>
                    </div>

                    <div class="modal-footer border-top border-secondary border-opacity-25 pt-2">
                        <button type="button" class="btn btn-ghost-pill px-3" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn-new-task w-auto px-3 mb-0" id="saveCategoryBtn">Create</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Profile & Workspace Settings Modal -->
    <div class="modal fade" id="settingsModal" tabindex="-1" aria-labelledby="settingsModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content glass-card border border-secondary border-opacity-25" style="border-radius: 1rem; overflow: hidden;">
                <div class="modal-header border-bottom border-secondary border-opacity-25 pb-3">
                    <div class="d-flex align-items-center gap-2">
                        <span class="color-dot bg-primary"></span>
                        <h5 class="modal-title fw-bold mb-0" id="settingsModalLabel">Profile &amp; Settings</h5>
                    </div>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>

                <div class="modal-body py-3">
                    <div id="settingsModalAlert" class="alert py-2 small d-none" role="alert"></div>

                    <!-- Navigation Tabs -->
                    <div class="settings-tabs">
                        <button type="button" class="settings-tab-btn active" data-settings-tab="profile" onclick="switchSettingsTab('profile')">
                            <i class="bi bi-person"></i> Profile
                        </button>
                        <button type="button" class="settings-tab-btn" data-settings-tab="preferences" onclick="switchSettingsTab('preferences')">
                            <i class="bi bi-sliders"></i> Preferences
                        </button>
                        <button type="button" class="settings-tab-btn" data-settings-tab="security" onclick="switchSettingsTab('security')">
                            <i class="bi bi-shield-lock"></i> Security
                        </button>
                    </div>

                    <!-- Tab 1: Profile & Timezone -->
                    <form id="settingsForm" onsubmit="handleSettingsSubmit(event)">
                        <div class="settings-pane" id="settingsPane-profile">
                            <!-- Account Card + Avatar Gradient Picker -->
                            <div class="p-3 rounded-4 mb-3" style="background: var(--input-bg); border: 1px solid var(--surface-border);">
                                <div class="d-flex align-items-center justify-content-between gap-3 flex-wrap">
                                    <div class="d-flex align-items-center gap-3 min-w-0 flex-grow-1">
                                        <div class="brand-badge" id="settingsAvatarInitial" style="width: 48px; height: 48px; font-size: 1.25rem; box-shadow: inset 0 1px 0 rgba(255,255,255,0.4), 0 4px 12px rgba(99, 102, 241, 0.22);">
                                            <?= strtoupper(substr($username, 0, 1)) ?>
                                        </div>
                                        <div class="overflow-hidden min-w-0">
                                            <div class="fw-bold text-truncate" id="settingsPreviewName"><?= htmlspecialchars($username) ?></div>
                                            <div class="text-secondary small text-truncate"><?= htmlspecialchars($_SESSION['email'] ?? '') ?></div>
                                        </div>
                                    </div>
                                    <div class="d-flex align-items-center gap-1" title="Avatar Gradient">
                                        <button type="button" class="avatar-swatch active" data-grad="indigo" style="background: linear-gradient(135deg,#6366f1,#06b6d4);" onclick="setAvatarGradient('indigo')"></button>
                                        <button type="button" class="avatar-swatch" data-grad="rose" style="background: linear-gradient(135deg,#f43f5e,#fb923c);" onclick="setAvatarGradient('rose')"></button>
                                        <button type="button" class="avatar-swatch" data-grad="emerald" style="background: linear-gradient(135deg,#10b981,#06b6d4);" onclick="setAvatarGradient('emerald')"></button>
                                        <button type="button" class="avatar-swatch" data-grad="amber" style="background: linear-gradient(135deg,#f59e0b,#ef4444);" onclick="setAvatarGradient('amber')"></button>
                                        <button type="button" class="avatar-swatch" data-grad="violet" style="background: linear-gradient(135deg,#8b5cf6,#ec4899);" onclick="setAvatarGradient('violet')"></button>
                                    </div>
                                </div>
                            </div>

                            <!-- Custom Username -->
                            <div class="mb-3">
                                <label for="settingsUsername" class="form-label small fw-semibold text-secondary mb-1">Display Username</label>
                                <input type="text" class="search-input-custom" id="settingsUsername" name="username" value="<?= htmlspecialchars($username) ?>" minlength="3" maxlength="50" required oninput="updateAvatarPreview(this.value)">
                            </div>

                            <!-- Local Timezone -->
                            <div class="mb-2">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <label for="userTimezone" class="form-label small fw-semibold text-secondary mb-0">Local Timezone</label>
                                    <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none text-info" onclick="detectBrowserTimezone()">
                                        <i class="bi bi-geo-alt me-1"></i>Auto-detect
                                    </button>
                                </div>
                                <select class="filter-select w-100" id="userTimezone" name="timezone">
                                    <?php foreach (DateTimeZone::listIdentifiers() as $tz): ?>
                                        <option value="<?= htmlspecialchars($tz) ?>" <?= $userTz === $tz ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($tz) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="form-text text-secondary" style="font-size: 0.75rem;">
                                    Used for Today/Overdue views and scheduling task reminder alarms.
                                </div>
                            </div>

                            <!-- Productivity Streak & 7-Day Activity -->
                            <div class="p-3 rounded-4 mt-3 activity-card" style="background: var(--input-bg); border: 1px solid var(--surface-border);">
                                <div class="d-flex align-items-center justify-content-between mb-2">
                                    <span class="fw-semibold small">7-Day Activity</span>
                                    <span class="pill-badge pill-urgency-today">
                                        <i class="bi bi-fire"></i>
                                        <span><?= (int)$activity['streak'] ?> day streak</span>
                                    </span>
                                </div>
                                <div class="activity-bars-grid">
                                    <?php foreach ($activity['days'] as $day): ?>
                                        <?php $pct = $activity['maxCount'] > 0 ? round(($day['count'] / $activity['maxCount']) * 100) : 0; ?>
                                        <div class="activity-bar-col" title="<?= htmlspecialchars($day['date']) ?>: <?= (int)$day['count'] ?> completed">
                                            <div class="activity-bar-track">
                                                <div class="activity-bar-fill" style="height: <?= max(8, $pct) ?>%; opacity: <?= $day['count'] > 0 ? '1' : '0.25' ?>;"></div>
                                            </div>
                                            <span class="activity-bar-day"><?= htmlspecialchars($day['label']) ?></span>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>

                        <!-- Tab 2: Appearance & Alerts -->
                        <div class="settings-pane d-none" id="settingsPane-preferences">
                            <div class="mb-3">
                                <label class="form-label small fw-semibold text-secondary mb-1">Appearance</label>
                                <div class="theme-segmented">
                                    <button type="button" class="theme-seg-btn <?= $isDark ? 'active' : '' ?>" id="themeDarkBtn" onclick="setAppTheme(true)">
                                        <i class="bi bi-moon-stars-fill text-warning"></i>
                                        <span>Dark</span>
                                    </button>
                                    <button type="button" class="theme-seg-btn <?= !$isDark ? 'active' : '' ?>" id="themeLightBtn" onclick="setAppTheme(false)">
                                        <i class="bi bi-sun-fill text-warning"></i>
                                        <span>Light</span>
                                    </button>
                                </div>
                            </div>

                            <!-- Theme Style Preset -->
                            <div class="mb-3">
                                <label class="form-label small fw-semibold text-secondary mb-1">Theme Style</label>
                                <div class="theme-style-grid" id="themeStyleGrid">
                                    <button type="button" class="theme-style-card active" data-theme-style="default" onclick="setThemeStyle('default')">
                                        <span class="theme-style-preview preview-default"></span>
                                        <span class="theme-style-meta">
                                            <span class="fw-semibold small">Default</span>
                                            <span class="text-secondary" style="font-size: 0.7rem;">Deep Slate Glass</span>
                                        </span>
                                        <i class="bi bi-check-circle-fill theme-style-check"></i>
                                    </button>
                                    <button type="button" class="theme-style-card" data-theme-style="nebula" onclick="setThemeStyle('nebula')">
                                        <span class="theme-style-preview preview-nebula"></span>
                                        <span class="theme-style-meta">
                                            <span class="fw-semibold small">Cosmic Nebula</span>
                                            <span class="text-secondary" style="font-size: 0.7rem;">Violet Aurora Glass</span>
                                        </span>
                                        <i class="bi bi-check-circle-fill theme-style-check"></i>
                                    </button>
                                </div>
                            </div>

                            <div class="p-3 rounded-4" style="background: var(--input-bg); border: 1px solid var(--surface-border);">
                                <div class="d-flex align-items-center justify-content-between gap-2">
                                    <div>
                                        <div class="fw-semibold small">Reminder Audio Chime</div>
                                        <div class="text-secondary" style="font-size: 0.74rem;">Choose a tone and preview it instantly.</div>
                                    </div>
                                    <div class="d-flex align-items-center gap-2">
                                        <button type="button" class="btn btn-ghost-pill px-2 py-1" id="testChimeBtn" style="font-size: 0.75rem;" onclick="testReminderChime(this)">
                                            <i class="bi bi-volume-up"></i> Test
                                        </button>
                                        <div class="form-check form-switch m-0">
                                            <input class="form-check-input" type="checkbox" role="switch" id="soundAlertSwitch" checked onchange="toggleSoundPreference(this.checked)" style="cursor: pointer;">
                                        </div>
                                    </div>
                                </div>
                                <div class="chime-options-grid" id="chimeOptionsGrid">
                                    <button type="button" class="chime-chip active" data-tone="orbit" onclick="selectChimeTone('orbit')"><i class="bi bi-music-note-beamed"></i> Orbit</button>
                                    <button type="button" class="chime-chip" data-tone="crystal" onclick="selectChimeTone('crystal')"><i class="bi bi-stars"></i> Crystal</button>
                                    <button type="button" class="chime-chip" data-tone="pulse" onclick="selectChimeTone('pulse')"><i class="bi bi-soundwave"></i> Soft Pulse</button>
                                    <button type="button" class="chime-chip" data-tone="zen" onclick="selectChimeTone('zen')"><i class="bi bi-water"></i> Zen Bowl</button>
                                    <button type="button" class="chime-chip" data-tone="ping" onclick="selectChimeTone('ping')"><i class="bi bi-bell"></i> Alert Ping</button>
                                </div>
                            </div>

                            <!-- Desktop / Device Push Notifications -->
                            <div class="p-3 rounded-4 mt-3 d-flex align-items-center justify-content-between gap-2" style="background: var(--input-bg); border: 1px solid var(--surface-border);">
                                <div>
                                    <div class="fw-semibold small d-flex align-items-center gap-2">
                                        <span>Desktop Notifications</span>
                                        <span class="badge rounded-pill" id="desktopNotifBadge" style="font-size: 0.68rem;">Checking...</span>
                                    </div>
                                    <div class="text-secondary" style="font-size: 0.74rem;">Send reminders to your OS / device notification center.</div>
                                </div>
                                <button type="button" class="btn btn-ghost-pill px-3 py-1 flex-shrink-0" style="font-size: 0.76rem;" onclick="handleTestDesktopNotif(this)">
                                    <i class="bi bi-bell-fill"></i> Enable &amp; Test
                                </button>
                            </div>
                        </div>

                        <div class="modal-footer border-top border-secondary border-opacity-25 pt-3 mt-3 px-0 pb-0 d-flex justify-content-between" id="profileSettingsFooter">
                            <button type="button" class="btn btn-ghost-pill btn-signout-glass text-danger px-3" onclick="openLogoutConfirm()">
                                <i class="bi bi-box-arrow-right"></i> Sign Out
                            </button>
                            <div class="d-flex gap-2">
                                <button type="button" class="btn btn-ghost-pill px-3" data-bs-dismiss="modal">Close</button>
                                <button type="submit" class="btn-new-task w-auto px-4 mb-0" id="saveSettingsBtn">Save Changes</button>
                            </div>
                        </div>
                    </form>

                    <!-- Tab 3: Security (Password) -->
                    <form id="passwordForm" class="settings-pane d-none" onsubmit="handlePasswordSubmit(event)">
                        <?php if ($hasPassword): ?>
                            <div class="mb-3">
                                <label for="currentPassword" class="form-label small fw-semibold text-secondary mb-1">Current Password</label>
                                <div class="pw-field-wrap">
                                    <input type="password" class="search-input-custom" id="currentPassword" required autocomplete="current-password">
                                    <button type="button" class="pw-eye-btn" onclick="toggleSecurityPassword('currentPassword', this)" title="Show/Hide Password" aria-label="Toggle password visibility">
                                        <svg class="pw-eye-svg" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                            <path class="pw-eye-outline" d="M2 12s3.5-6.5 10-6.5S22 12 22 12s-3.5 6.5-10 6.5S2 12 2 12z" />
                                            <circle class="pw-eye-pupil" cx="12" cy="12" r="2.7" fill="currentColor" stroke="none" />
                                            <line class="pw-eye-slash" x1="3" y1="3" x2="21" y2="21" />
                                        </svg>
                                    </button>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="p-2 px-3 rounded-3 mb-3 small text-info" style="background: rgba(56, 189, 248, 0.1); border: 1px solid rgba(56, 189, 248, 0.25);">
                                <i class="bi bi-google me-1"></i> Signed in via Google. You can set a backup password below.
                            </div>
                        <?php endif; ?>
                        <div class="mb-3">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label for="newPassword" class="form-label small fw-semibold text-secondary mb-0">New Password</label>
                                <span class="pw-strength-label d-none" id="pwStrengthLabel"></span>
                            </div>
                            <div class="pw-field-wrap">
                                <input type="password" class="search-input-custom" id="newPassword" minlength="6" required autocomplete="new-password" oninput="updatePasswordStrength()">
                                <button type="button" class="pw-eye-btn" onclick="toggleSecurityPassword('newPassword', this)" title="Show/Hide Password" aria-label="Toggle password visibility">
                                    <svg class="pw-eye-svg" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path class="pw-eye-outline" d="M2 12s3.5-6.5 10-6.5S22 12 22 12s-3.5 6.5-10 6.5S2 12 2 12z" />
                                        <circle class="pw-eye-pupil" cx="12" cy="12" r="2.7" fill="currentColor" stroke="none" />
                                        <line class="pw-eye-slash" x1="3" y1="3" x2="21" y2="21" />
                                    </svg>
                                </button>
                            </div>
                            <div class="pw-strength-bars mt-2 d-none" id="pwStrengthBars">
                                <span></span><span></span><span></span><span></span>
                            </div>
                        </div>
                        <div class="mb-3">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label for="confirmPassword" class="form-label small fw-semibold text-secondary mb-0">Confirm New Password</label>
                                <span class="pw-match-badge d-none" id="pwMatchBadge"></span>
                            </div>
                            <div class="pw-field-wrap">
                                <input type="password" class="search-input-custom" id="confirmPassword" minlength="6" required autocomplete="new-password" oninput="updatePasswordStrength()">
                                <button type="button" class="pw-eye-btn" onclick="toggleSecurityPassword('confirmPassword', this)" title="Show/Hide Password" aria-label="Toggle password visibility">
                                    <svg class="pw-eye-svg" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path class="pw-eye-outline" d="M2 12s3.5-6.5 10-6.5S22 12 22 12s-3.5 6.5-10 6.5S2 12 2 12z" />
                                        <circle class="pw-eye-pupil" cx="12" cy="12" r="2.7" fill="currentColor" stroke="none" />
                                        <line class="pw-eye-slash" x1="3" y1="3" x2="21" y2="21" />
                                    </svg>
                                </button>
                            </div>
                        </div>
                        <div class="modal-footer border-top border-secondary border-opacity-25 pt-3 mt-2 px-0 pb-0 d-flex justify-content-between">
                            <button type="button" class="btn btn-ghost-pill btn-signout-glass text-danger px-3" onclick="openLogoutConfirm()">
                                <i class="bi bi-box-arrow-right"></i> Sign Out
                            </button>
                            <button type="submit" class="btn-new-task w-auto px-4 mb-0" id="savePasswordBtn">
                                <?= $hasPassword ? 'Update Password' : 'Set Password' ?>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Sign Out Confirmation Modal -->
    <div class="modal fade" id="logoutModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content glass-card border-secondary border-opacity-25 shadow-lg">
                <div class="modal-body text-center p-4">
                    <div class="mx-auto mb-3 d-inline-flex align-items-center justify-content-center" style="width: 48px; height: 48px; border-radius: 16px; background: rgba(244, 63, 94, 0.14); color: #fb7185; font-size: 1.35rem;">
                        <i class="bi bi-box-arrow-right"></i>
                    </div>
                    <h6 class="fw-bold mb-1">Sign out of Orbit?</h6>
                    <p class="text-secondary small mb-4">You can sign back in anytime to access your tasks.</p>
                    <div class="d-flex gap-2 justify-content-center">
                        <button type="button" class="btn btn-ghost-pill px-3 flex-grow-1 justify-content-center" data-bs-dismiss="modal">Cancel</button>
                        <a href="logout.php" class="btn btn-danger btn-signout-glass rounded-pill px-3 fw-semibold flex-grow-1 d-inline-flex align-items-center justify-content-center gap-1" style="font-size: 0.85rem;">
                            <i class="bi bi-box-arrow-right"></i> Sign Out
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Reusable Liquid Glass Confirmation Modal -->
    <div class="modal fade" id="confirmActionModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content glass-card border-secondary border-opacity-25 shadow-lg">
                <div class="modal-body text-center p-4">
                    <div class="mx-auto mb-3 d-inline-flex align-items-center justify-content-center" style="width: 48px; height: 48px; border-radius: 16px; background: rgba(244, 63, 94, 0.14); color: #fb7185; font-size: 1.35rem;">
                        <i class="bi bi-trash3" id="confirmActionIcon"></i>
                    </div>
                    <h6 class="fw-bold mb-1" id="confirmActionTitle">Are you sure?</h6>
                    <p class="text-secondary small mb-4" id="confirmActionMessage">This action cannot be undone.</p>
                    <div class="d-flex gap-2 justify-content-center">
                        <button type="button" class="btn btn-ghost-pill px-3 flex-grow-1 justify-content-center" id="confirmActionCancelBtn" data-bs-dismiss="modal">Cancel</button>
                        <button type="button" class="btn btn-danger btn-signout-glass rounded-pill px-3 fw-semibold flex-grow-1 d-inline-flex align-items-center justify-content-center gap-1" id="confirmActionOkBtn" style="font-size: 0.85rem;">
                            Delete
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Floating Toast Container -->
    <div class="orbit-toast-stack" id="orbitToastStack" aria-live="polite"></div>

    <!-- Floating Focus Timer (Pomodoro) Widget -->
    <div class="focus-timer-pill d-none" id="focusTimerWidget">
        <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
            <div class="d-flex align-items-center gap-2 min-w-0">
                <span class="color-dot bg-primary"></span>
                <span class="fw-semibold small text-truncate" id="focusTaskTitle">Focus Session</span>
            </div>
            <button type="button" class="btn-add-category flex-shrink-0" onclick="closeFocusTimer()" title="Close Timer">
                <i class="bi bi-x" style="font-size: 16px;"></i>
            </button>
        </div>
        <div class="d-flex align-items-center justify-content-between gap-3">
            <div class="focus-timer-clock" id="focusTimerClock">25:00</div>
            <div class="d-flex align-items-center gap-1">
                <button type="button" class="btn btn-ghost-pill px-2 py-1 active" id="focusModeBtn" style="font-size: 0.72rem;" onclick="switchFocusMode('focus')">Focus</button>
                <button type="button" class="btn btn-ghost-pill px-2 py-1" id="breakModeBtn" style="font-size: 0.72rem;" onclick="switchFocusMode('break')">Break</button>
                <button type="button" class="row-action-btn" id="focusPlayPauseBtn" onclick="toggleFocusPause()" title="Pause/Resume">
                    <i class="bi bi-pause-fill"></i>
                </button>
                <button type="button" class="row-action-btn" onclick="resetFocusTimer()" title="Reset">
                    <i class="bi bi-arrow-counterclockwise"></i>
                </button>
            </div>
        </div>
    </div>

    <!-- Bootstrap 5 Bundle JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <!-- Interactive Lumen Cursor Engine -->
    <script src="assets/js/lumen.js?v=<?= filemtime(__DIR__ . '/assets/js/lumen.js') ?>"></script>
    <!-- Smart Reminder & Alarm Engine -->
    <script src="assets/js/reminder.js?v=<?= filemtime(__DIR__ . '/assets/js/reminder.js') ?>"></script>

    <!-- Client-Side Dashboard Logic -->
    <script>
        window.ORBIT_USER_ID = <?= (int)$userId ?>;
        window.ORBIT_USER_TZ = <?= json_encode($userTz) ?>;
        window.ORBIT_ACTIVE_CATEGORY = <?= $categoryId ? (int)$categoryId : 'null' ?>;
        window.ORBIT_ACTIVE_STATUS = <?= json_encode($status) ?>;
        window.ORBIT_TODAY_STR = <?= json_encode($todayStr) ?>;
    </script>
    <script src="assets/js/dashboard.js?v=<?= filemtime(__DIR__ . '/assets/js/dashboard.js') ?>"></script>
</body>
</html>
