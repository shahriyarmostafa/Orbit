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
$taskData = $taskModel->getPaginated($userId, $page, 10, $search, $categoryId, $status, $sort, $userTz);
$tasks = $taskData['tasks'];
$totalTasks = $taskData['total'];
$totalPages = $taskData['totalPages'];

// Filter by priority if set in query
if (!empty($priority)) {
    $tasks = array_values(array_filter($tasks, fn($t) => $t['priority'] === $priority));
}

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
    
    <!-- Fonts & Icons -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="assets/css/lumen.css">
    
    <style>
        :root {
            --primary-gradient: linear-gradient(135deg, #6366f1 0%, #8b5cf6 50%, #06b6d4 100%);
            --primary-solid: #6366f1;
            --primary-glow: rgba(99, 102, 241, 0.42);
            --ease-spring: cubic-bezier(0.34, 1.56, 0.64, 1);
            --ease-out: cubic-bezier(0.16, 1, 0.3, 1);
            --sidebar-width: 276px;
        }

        [data-bs-theme="dark"] {
            --bg-body: #050814;
            --sidebar-bg: rgba(18, 25, 48, 0.48);
            --surface-card: linear-gradient(145deg, rgba(30, 41, 76, 0.52) 0%, rgba(16, 22, 44, 0.44) 100%);
            --surface-hover: linear-gradient(145deg, rgba(44, 58, 102, 0.62) 0%, rgba(26, 36, 68, 0.56) 100%);
            --surface-border: rgba(255, 255, 255, 0.14);
            --surface-border-subtle: rgba(255, 255, 255, 0.08);
            --specular-highlight: inset 0 1px 0 0 rgba(255, 255, 255, 0.30), inset 0 -1px 0 0 rgba(0, 0, 0, 0.25);
            --glass-shadow: 0 20px 50px rgba(0, 0, 0, 0.42);
            --glass-filter: blur(36px) saturate(210%) brightness(1.06) contrast(1.02);
            --text-main: #f8fafc;
            --text-muted: #a5b4cf;
            --text-faint: #6e7fa0;
            --input-bg: rgba(15, 21, 42, 0.55);
            --active-nav: rgba(99, 102, 241, 0.22);
            --active-nav-border: rgba(165, 180, 252, 0.45);
        }

        [data-bs-theme="light"] {
            --bg-body: #eaf0fa;
            --sidebar-bg: rgba(255, 255, 255, 0.58);
            --surface-card: linear-gradient(145deg, rgba(255, 255, 255, 0.78) 0%, rgba(244, 248, 255, 0.58) 100%);
            --surface-hover: linear-gradient(145deg, rgba(255, 255, 255, 0.92) 0%, rgba(248, 250, 255, 0.82) 100%);
            --surface-border: rgba(255, 255, 255, 0.82);
            --surface-border-subtle: rgba(148, 163, 184, 0.2);
            --specular-highlight: inset 0 1.5px 0 0 rgba(255, 255, 255, 0.98), inset 0 -1px 0 0 rgba(15, 23, 42, 0.06);
            --glass-shadow: 0 16px 40px rgba(15, 23, 42, 0.07);
            --glass-filter: blur(36px) saturate(195%) brightness(1.03) contrast(1.01);
            --text-main: #0f172a;
            --text-muted: #475569;
            --text-faint: #64748b;
            --input-bg: rgba(255, 255, 255, 0.68);
            --active-nav: rgba(99, 102, 241, 0.14);
            --active-nav-border: rgba(99, 102, 241, 0.35);
        }

        * {
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            background-color: var(--bg-body);
            color: var(--text-main);
            min-height: 100vh;
            margin: 0;
            overflow-x: hidden;
            letter-spacing: -0.015em;
        }

        /* Liquid Ambient Mesh Backdrop (GPU-friendly smooth radial gradients, zero blur-filter overhead) */
        .ambient-glow {
            position: fixed;
            border-radius: 50%;
            opacity: 0.55;
            z-index: 0;
            pointer-events: none;
        }

        [data-bs-theme="light"] .ambient-glow {
            opacity: 0.45;
        }

        .glow-1 {
            width: 780px;
            height: 780px;
            background: radial-gradient(circle, rgba(99, 102, 241, 0.72) 0%, rgba(99, 102, 241, 0.25) 38%, transparent 70%);
            top: -260px;
            left: 5%;
        }

        .glow-2 {
            width: 840px;
            height: 840px;
            background: radial-gradient(circle, rgba(168, 85, 247, 0.68) 0%, rgba(168, 85, 247, 0.22) 38%, transparent 70%);
            bottom: -300px;
            right: -180px;
        }

        .glow-3 {
            width: 660px;
            height: 660px;
            background: radial-gradient(circle, rgba(6, 182, 212, 0.55) 0%, rgba(6, 182, 212, 0.16) 40%, transparent 70%);
            top: 42%;
            left: 55%;
            transform: translate(-50%, -50%);
            opacity: 0.42;
        }

        .glow-4 {
            width: 600px;
            height: 600px;
            background: radial-gradient(circle, rgba(236, 72, 153, 0.45) 0%, rgba(236, 72, 153, 0.14) 40%, transparent 70%);
            top: 8%;
            right: 4%;
            opacity: 0.34;
        }

        /* Minimal Frosted Scrollbar */
        ::-webkit-scrollbar {
            width: 6px;
            height: 6px;
        }
        ::-webkit-scrollbar-track {
            background: transparent;
        }
        ::-webkit-scrollbar-thumb {
            background: rgba(148, 163, 184, 0.28);
            border-radius: 999px;
        }
        ::-webkit-scrollbar-thumb:hover {
            background: rgba(148, 163, 184, 0.48);
        }

        @keyframes floatOrb {
            0% { transform: translateY(0) scale(1); }
            50% { transform: translateY(45px) translateX(35px) scale(1.1); }
            100% { transform: translateY(-35px) translateX(-25px) scale(0.94); }
        }

        @keyframes pulseGlow {
            0% { transform: translate(-50%, -50%) scale(0.92); opacity: 0.22; }
            100% { transform: translate(-50%, -50%) scale(1.22); opacity: 0.38; }
        }

        .grid-overlay {
            display: none;
        }

        /* Layout Structure — Detached Floating Glass Shell */
        .app-shell {
            display: flex;
            min-height: 100vh;
            position: relative;
            z-index: 2;
            padding: 1.25rem;
            gap: 1.5rem;
            max-width: 1560px;
            margin: 0 auto;
        }

        .app-sidebar::after,
        .workspace-header::after,
        .modal-content.glass-card::after {
            content: '';
            position: absolute;
            inset: 0;
            border-radius: inherit;
            pointer-events: none;
            opacity: 0.035;
            mix-blend-mode: overlay;
            background-image: url("data:image/svg+xml,%3Csvg viewBox='0 0 200 200' xmlns='http://www.w3.org/2000/svg'%3E%3Cfilter id='n'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='0.85' numOctaves='3' stitchTiles='stitch'/%3E%3C/filter%3E%3Crect width='100%25' height='100%25' filter='url(%23n)'/%3E%3C/svg%3E");
            z-index: 0;
        }
        [data-bs-theme="light"] .app-sidebar::after,
        [data-bs-theme="light"] .workspace-header::after,
        [data-bs-theme="light"] .modal-content.glass-card::after {
            opacity: 0.022;
        }
        .app-sidebar > *,
        .workspace-header > *,
        .modal-content.glass-card > * {
            position: relative;
            z-index: 1;
        }

        /* Floating Liquid Glass Sidebar (macOS Sequoia / iPadOS Craft Feel) */
        .app-sidebar {
            width: var(--sidebar-width);
            background: linear-gradient(165deg, rgba(255, 255, 255, 0.09) 0%, rgba(18, 25, 48, 0.54) 42%, rgba(10, 14, 30, 0.68) 100%);
            backdrop-filter: var(--glass-filter);
            -webkit-backdrop-filter: var(--glass-filter);
            border: 1px solid rgba(255, 255, 255, 0.11);
            border-radius: 26px;
            box-shadow: inset 0 1px 0 0 rgba(255, 255, 255, 0.28), 0 24px 60px rgba(0, 0, 0, 0.45);
            display: flex;
            flex-direction: column;
            position: sticky;
            top: 1.25rem;
            height: calc(100vh - 2.5rem);
            flex-shrink: 0;
            padding: 1.25rem 1rem 1rem 1rem;
            z-index: 10;
        }

        [data-bs-theme="light"] .app-sidebar {
            background: linear-gradient(165deg, rgba(255, 255, 255, 0.85) 0%, rgba(255, 255, 255, 0.58) 55%, rgba(244, 247, 254, 0.68) 100%);
            border-color: rgba(255, 255, 255, 0.85);
            box-shadow: inset 0 1.5px 0 0 rgba(255, 255, 255, 0.98), 0 20px 50px rgba(15, 23, 42, 0.08);
        }

        /* Orbit Brand Pill */
        .brand-section {
            display: flex;
            align-items: center;
            gap: 0.8rem;
            padding: 0.15rem 0.45rem 1rem 0.45rem;
            margin-bottom: 0.9rem;
            border-bottom: 1px solid var(--surface-border-subtle);
            text-decoration: none;
            color: inherit;
        }

        .brand-badge {
            width: 42px;
            height: 42px;
            background: var(--primary-gradient);
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.3rem;
            color: #ffffff;
            box-shadow: inset 0 1px 0 rgba(255,255,255,0.4), 0 8px 22px var(--primary-glow);
            position: relative;
            transition: transform 0.4s var(--ease-spring);
            flex-shrink: 0;
        }

        .brand-badge:hover {
            transform: scale(1.08) rotate(-8deg);
        }

        .brand-title {
            font-weight: 800;
            font-size: 1.25rem;
            letter-spacing: -0.03em;
            background: linear-gradient(135deg, #ffffff 30%, #a5b4fc 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        [data-bs-theme="light"] .brand-title {
            background: linear-gradient(135deg, #0f172a 30%, #4338ca 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        /* Tactile Pill Action Button */
        .btn-new-task {
            width: 100%;
            background: var(--primary-gradient);
            border: none;
            color: #ffffff;
            font-weight: 600;
            font-size: 0.925rem;
            border-radius: 999px;
            padding: 0.72rem 1.15rem;
            box-shadow: inset 0 1px 0 rgba(255,255,255,0.38), 0 10px 24px var(--primary-glow);
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            cursor: pointer;
            position: relative;
            overflow: hidden;
            transition: all 0.3s var(--ease-spring);
            margin-bottom: 1.35rem;
        }

        .btn-new-task:hover {
            transform: translateY(-2px) scale(1.015);
            box-shadow: inset 0 1px 0 rgba(255,255,255,0.45), 0 14px 30px rgba(99, 102, 241, 0.55);
            color: #ffffff;
        }

        .btn-new-task:active {
            transform: scale(0.97);
        }

        /* Sidebar Navigation Pills */
        .sidebar-scroll {
            flex: 1;
            min-height: 0;
            overflow-y: auto;
            overflow-x: hidden;
            padding-right: 0.15rem;
            margin-right: -0.15rem;
        }

        .sidebar-divider {
            height: 1px;
            background: linear-gradient(90deg, transparent, var(--surface-border-subtle) 15%, var(--surface-border-subtle) 85%, transparent);
            margin: 0.9rem 0.35rem;
        }

        .sidebar-section-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 0.6rem;
            margin-bottom: 0.45rem;
        }

        .sidebar-section-title {
            font-size: 0.67rem;
            text-transform: uppercase;
            font-weight: 700;
            letter-spacing: 0.1em;
            color: var(--text-faint);
            opacity: 0.85;
            margin: 0;
        }

        .sidebar-group {
            display: flex;
            flex-direction: column;
            gap: 0.14rem;
        }

        .btn-add-category {
            background: transparent;
            border: none;
            color: var(--text-faint);
            width: 24px;
            height: 24px;
            border-radius: 999px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
            cursor: pointer;
            transition: all 0.2s var(--ease-spring);
            padding: 0;
        }

        .btn-add-category:hover {
            color: var(--text-main);
            background: var(--surface-hover);
            transform: scale(1.12);
        }

        .btn-clear-cat {
            font-size: 0.68rem;
            font-weight: 600;
            color: var(--text-muted);
            text-decoration: none;
            padding: 0.12rem 0.5rem;
            border-radius: 999px;
            background: rgba(148, 163, 184, 0.1);
            border: 1px solid var(--surface-border-subtle);
            transition: all 0.2s ease;
        }

        .btn-clear-cat:hover {
            color: var(--text-main);
            background: var(--surface-hover);
            border-color: var(--active-nav-border);
        }

        .nav-link-custom {
            position: relative;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0.48rem 0.65rem;
            border-radius: 12px;
            color: var(--text-muted);
            text-decoration: none;
            font-size: 0.86rem;
            font-weight: 500;
            letter-spacing: -0.01em;
            transition: all 0.22s var(--ease-out);
            border: 1px solid transparent;
        }

        .nav-link-custom:hover {
            color: var(--text-main);
            background: rgba(255, 255, 255, 0.055);
        }

        [data-bs-theme="light"] .nav-link-custom:hover {
            background: rgba(15, 23, 42, 0.045);
        }

        .nav-link-custom.active {
            color: var(--text-main);
            background: linear-gradient(90deg, rgba(99, 102, 241, 0.2) 0%, rgba(139, 92, 246, 0.08) 100%);
            border-color: rgba(165, 180, 252, 0.24);
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.2), 0 4px 14px rgba(99, 102, 241, 0.12);
            font-weight: 600;
            overflow: hidden;
            animation: active-pill-enter 0.45s var(--ease-spring) both;
        }

        .nav-link-custom.active::after {
            content: '';
            position: absolute;
            inset: 0;
            background: linear-gradient(105deg, transparent 20%, rgba(255, 255, 255, 0.16) 50%, transparent 80%);
            transform: translateX(-100%);
            animation: active-shimmer 0.85s var(--ease-out) 0.1s forwards;
            pointer-events: none;
        }

        [data-bs-theme="light"] .nav-link-custom.active {
            background: linear-gradient(90deg, rgba(99, 102, 241, 0.14) 0%, rgba(139, 92, 246, 0.06) 100%);
            border-color: rgba(99, 102, 241, 0.22);
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.9), 0 4px 12px rgba(99, 102, 241, 0.08);
        }

        .nav-link-custom.active::before {
            content: '';
            position: absolute;
            left: 0;
            top: 50%;
            transform: translateY(-50%);
            width: 3px;
            height: 18px;
            border-radius: 999px;
            background: linear-gradient(180deg, #818cf8, #06b6d4);
            box-shadow: 0 0 10px rgba(129, 140, 248, 0.8);
        }

        /* Tinted Icon Plates (macOS / Apple Reminders Craft) */
        .nav-icon-plate {
            width: 26px;
            height: 26px;
            border-radius: 8px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.84rem;
            flex-shrink: 0;
            transition: transform 0.25s var(--ease-spring), box-shadow 0.25s ease;
        }

        .nav-icon-plate i {
            display: inline-block;
            will-change: transform;
        }

        .nav-link-custom:hover .nav-icon-plate {
            transform: scale(1.08);
        }

        /* Selected State: Clean Static Glow + Entrance Pop (zero idle GPU repaint) */
        .nav-link-custom.active .nav-icon-plate {
            box-shadow: 0 0 10px 1px rgba(129, 140, 248, 0.3);
        }

        .nav-link-custom.active .nav-icon-plate i {
            animation: active-icon-pop 0.55s var(--ease-spring) both;
        }

        /* Continuous Hover Icon Animations (play until cursor leaves) */
        .nav-link-custom:hover .bi-inbox {
            animation: nav-inbox-float 1.15s ease-in-out infinite !important;
        }
        .nav-link-custom:hover .bi-calendar-event {
            animation: nav-cal-wiggle 0.95s ease-in-out infinite !important;
        }
        .nav-link-custom:hover .bi-exclamation-circle {
            animation: nav-alert-pulse 0.9s ease-in-out infinite !important;
        }
        .nav-link-custom:hover .bi-hourglass-split {
            animation: nav-hourglass-spin 1.6s cubic-bezier(0.45, 0.05, 0.55, 0.95) infinite !important;
        }
        .nav-link-custom:hover .bi-check2-circle {
            animation: nav-check-bounce 1.05s ease-in-out infinite !important;
        }
        .nav-link-custom:hover .color-dot {
            animation: nav-dot-pulse 1.1s ease-in-out infinite !important;
        }
        .nav-link-custom.active .color-dot {
            animation: nav-dot-active 2.6s ease-in-out infinite;
        }

        @keyframes active-pill-enter {
            0%   { opacity: 0.7; transform: scale(0.96); }
            100% { opacity: 1; transform: scale(1); }
        }
        @keyframes active-shimmer {
            0%   { transform: translateX(-100%); }
            100% { transform: translateX(120%); }
        }
        @keyframes active-bar-pulse {
            0%, 100% { height: 16px; box-shadow: 0 0 8px rgba(129, 140, 248, 0.65); }
            50%      { height: 20px; box-shadow: 0 0 14px rgba(6, 182, 212, 0.95); }
        }
        @keyframes active-plate-breathe {
            0%, 100% { box-shadow: 0 0 0 0 rgba(129, 140, 248, 0.25); }
            50%      { box-shadow: 0 0 12px 1px rgba(129, 140, 248, 0.35); }
        }
        @keyframes active-icon-pop {
            0%   { transform: scale(0.7) rotate(-10deg); }
            60%  { transform: scale(1.18) rotate(4deg); }
            100% { transform: scale(1) rotate(0deg); }
        }
        @keyframes nav-inbox-float {
            0%, 100% { transform: translateY(0); }
            50%      { transform: translateY(-2.5px) scale(1.06); }
        }
        @keyframes nav-cal-wiggle {
            0%, 100% { transform: rotate(0deg) scale(1.05); }
            25%      { transform: rotate(-10deg) scale(1.1); }
            75%      { transform: rotate(10deg) scale(1.1); }
        }
        @keyframes nav-alert-pulse {
            0%, 100% { transform: scale(1); }
            50%      { transform: scale(1.2); }
        }
        @keyframes nav-hourglass-spin {
            0%   { transform: rotate(0deg); }
            45%  { transform: rotate(180deg); }
            55%  { transform: rotate(180deg); }
            100% { transform: rotate(360deg); }
        }
        @keyframes nav-check-bounce {
            0%, 100% { transform: scale(1) rotate(0deg); }
            40%      { transform: scale(1.22) rotate(-6deg); }
            70%      { transform: scale(0.95) rotate(3deg); }
        }
        @keyframes nav-dot-pulse {
            0%, 100% { transform: scale(1); }
            50%      { transform: scale(1.38); }
        }
        @keyframes nav-dot-active {
            0%, 100% { transform: scale(1.05); filter: brightness(1); }
            50%      { transform: scale(1.22); filter: brightness(1.25); }
        }

        .plate-indigo { background: rgba(99, 102, 241, 0.15); color: #818cf8; }
        .plate-sky    { background: rgba(56, 189, 248, 0.14); color: #38bdf8; }
        .plate-rose   { background: rgba(244, 63, 94, 0.14);  color: #fb7185; }
        .plate-amber  { background: rgba(245, 158, 11, 0.14); color: #fbbf24; }
        .plate-emerald{ background: rgba(16, 185, 129, 0.14); color: #34d399; }

        [data-bs-theme="light"] .plate-indigo  { background: rgba(99, 102, 241, 0.12); color: #4f46e5; }
        [data-bs-theme="light"] .plate-sky     { background: rgba(14, 165, 233, 0.12); color: #0284c7; }
        [data-bs-theme="light"] .plate-rose    { background: rgba(244, 63, 94, 0.12);  color: #e11d48; }
        [data-bs-theme="light"] .plate-amber   { background: rgba(245, 158, 11, 0.12); color: #d97706; }
        [data-bs-theme="light"] .plate-emerald { background: rgba(16, 185, 129, 0.12); color: #059669; }

        .nav-link-custom .cat-delete-btn {
            opacity: 0;
            transition: opacity 0.18s ease, transform 0.2s var(--ease-spring), color 0.18s ease;
        }

        .nav-link-custom:hover .cat-delete-btn {
            opacity: 0.7;
        }

        .nav-link-custom .cat-delete-btn:hover {
            opacity: 1;
            color: #fb7185;
        }

        .nav-badge {
            font-family: 'JetBrains Mono', monospace;
            font-variant-numeric: tabular-nums;
            font-size: 0.71rem;
            font-weight: 500;
            padding: 0.1rem 0.45rem;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.05);
            color: var(--text-faint);
            transition: all 0.2s ease;
        }

        [data-bs-theme="light"] .nav-badge {
            background: rgba(15, 23, 42, 0.05);
        }

        .nav-badge.badge-overdue {
            background: rgba(244, 63, 94, 0.16);
            color: #fda4af;
        }

        [data-bs-theme="light"] .nav-badge.badge-overdue {
            color: #e11d48;
        }

        .nav-link-custom.active .nav-badge {
            background: rgba(129, 140, 248, 0.22);
            color: #e0e7ff;
        }

        [data-bs-theme="light"] .nav-link-custom.active .nav-badge {
            background: rgba(99, 102, 241, 0.16);
            color: #4338ca;
        }

        .color-dot-wrap {
            width: 26px;
            height: 20px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .color-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            display: inline-block;
            flex-shrink: 0;
            box-shadow: 0 0 0 3px rgba(255, 255, 255, 0.06), 0 0 10px currentColor;
        }

        [data-bs-theme="light"] .color-dot {
            box-shadow: 0 0 0 3px rgba(15, 23, 42, 0.06);
        }

        /* Sidebar Bottom Widget */
        .sidebar-footer {
            margin-top: auto;
            padding-top: 0.85rem;
            border-top: 1px solid var(--surface-border-subtle);
        }

        .sidebar-progress-card {
            padding: 0.35rem 0.45rem 0.75rem 0.45rem;
            margin-bottom: 0.45rem;
        }

        .sidebar-profile-pill {
            width: 100%;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.65rem;
            padding: 0.5rem 0.65rem;
            border-radius: 16px;
            background: rgba(255, 255, 255, 0.04);
            border: 1px solid var(--surface-border-subtle);
            color: var(--text-main);
            cursor: pointer;
            text-align: left;
            transition: all 0.25s var(--ease-spring);
        }

        .sidebar-profile-pill:hover {
            background: var(--surface-hover);
            border-color: var(--active-nav-border);
            transform: translateY(-1px);
            box-shadow: var(--specular-highlight);
        }

        .sidebar-profile-pill:active {
            transform: scale(0.97) !important;
        }

        .sidebar-profile-pill:hover .profile-sliders-icon {
            transform: rotate(90deg);
            color: var(--text-main);
        }

        .profile-sliders-icon {
            color: var(--text-faint);
            font-size: 0.95rem;
            transition: transform 0.35s var(--ease-spring), color 0.2s ease;
        }

        [data-bs-theme="light"] .sidebar-profile-pill {
            background: rgba(255, 255, 255, 0.55);
        }

        /* Theme Segmented Pill inside Settings */
        .theme-segmented {
            position: relative;
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0.35rem;
            padding: 0.3rem;
            border-radius: 16px;
            background: var(--input-bg);
            border: 1px solid var(--surface-border);
        }

        .theme-seg-btn {
            position: relative;
            z-index: 1;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.45rem;
            padding: 0.5rem 0.75rem;
            border-radius: 12px;
            border: 1px solid transparent;
            background: transparent;
            color: var(--text-muted);
            font-size: 0.84rem;
            font-weight: 600;
            cursor: pointer;
            transition: color 0.22s ease;
        }

        .theme-seg-btn:hover {
            color: var(--text-main);
        }

        .theme-seg-btn.active {
            color: var(--text-main);
        }

        /* Settings Hub Tabs & Swatches */
        .settings-tabs {
            position: relative;
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 0.3rem;
            padding: 0.28rem;
            border-radius: 14px;
            background: var(--input-bg);
            border: 1px solid var(--surface-border-subtle);
            margin-bottom: 1rem;
        }
        .settings-tab-btn {
            position: relative;
            z-index: 1;
            padding: 0.42rem 0.6rem;
            border-radius: 10px;
            border: 1px solid transparent;
            background: transparent;
            color: var(--text-muted);
            font-size: 0.8rem;
            font-weight: 600;
            cursor: pointer;
            transition: color 0.22s ease;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.35rem;
        }
        .settings-tab-btn:hover { color: var(--text-main); }
        .settings-tab-btn.active {
            color: var(--text-main);
        }
        .avatar-swatch {
            width: 22px;
            height: 22px;
            padding: 0;
            border: 0;
            border-radius: 50%;
            background-origin: border-box;
            background-clip: border-box;
            cursor: pointer;
            transition: transform 0.2s var(--ease-spring), box-shadow 0.2s ease;
        }
        .avatar-swatch:hover { transform: scale(1.15); }
        .avatar-swatch.active {
            box-shadow: 0 0 0 2px #ffffff, 0 0 0 4.5px rgba(99, 102, 241, 0.75);
            transform: scale(1.1);
        }
        .chime-options-grid {
            position: relative;
            display: flex;
            flex-wrap: wrap;
            gap: 0.4rem;
            margin-top: 0.75rem;
            padding-top: 0.75rem;
            border-top: 1px solid var(--surface-border-subtle);
        }
        .chime-chip {
            position: relative;
            z-index: 1;
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            padding: 0.34rem 0.72rem;
            border-radius: 999px;
            border: 1px solid var(--surface-border-subtle);
            background: rgba(255, 255, 255, 0.04);
            color: var(--text-muted);
            font-size: 0.76rem;
            font-weight: 600;
            cursor: pointer;
            transition: color 0.2s ease, transform 0.22s var(--ease-spring);
        }
        .chime-chip:hover {
            color: var(--text-main);
            transform: translateY(-1px);
        }
        .chime-chip.active {
            color: var(--text-main);
            border-color: transparent;
            background: transparent;
        }
        [data-bs-theme="light"] .chime-chip.active {
            background: transparent;
            border-color: transparent;
            color: #4338ca;
        }

        /* Shared Fluid Sliding Pill Indicator */
        .slide-pill-indicator {
            position: absolute;
            top: 0;
            left: 0;
            z-index: 0;
            pointer-events: none;
            background: var(--active-nav);
            border: 1px solid var(--active-nav-border);
            box-shadow: var(--specular-highlight);
            transition: transform 0.38s cubic-bezier(0.32, 1.24, 0.45, 1),
                        width 0.38s cubic-bezier(0.32, 1.24, 0.45, 1),
                        height 0.38s cubic-bezier(0.32, 1.24, 0.45, 1),
                        opacity 0.2s ease;
        }
        [data-bs-theme="light"] .slide-pill-indicator {
            background: rgba(99, 102, 241, 0.14);
            border-color: rgba(99, 102, 241, 0.34);
        }

        /* Cross-Page Sidebar Sliding Ghost */
        .sidebar-scroll {
            position: relative;
        }
        .sidebar-slide-ghost {
            position: absolute;
            left: 0;
            right: 0;
            border-radius: 12px;
            background: linear-gradient(90deg, rgba(99, 102, 241, 0.24) 0%, rgba(139, 92, 246, 0.10) 100%);
            border: 1px solid rgba(165, 180, 252, 0.32);
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.22), 0 6px 18px rgba(99, 102, 241, 0.18);
            pointer-events: none;
            z-index: 0;
            transition: transform 0.44s cubic-bezier(0.22, 1.18, 0.36, 1),
                        height 0.44s cubic-bezier(0.22, 1.18, 0.36, 1),
                        opacity 0.22s ease;
        }

        /* Main Workspace Canvas */
        .app-main {
            flex-grow: 1;
            display: flex;
            flex-direction: column;
            min-width: 0;
            padding: 0.5rem 0.5rem 2rem 0.5rem;
        }

        /* Header Bar — Floating Sticky Frosted Glass Bar */
        .workspace-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1.25rem;
            margin-bottom: 1.5rem;
            flex-wrap: wrap;
            background: var(--sidebar-bg);
            backdrop-filter: blur(44px) saturate(210%);
            -webkit-backdrop-filter: blur(44px) saturate(210%);
            border: 1px solid var(--surface-border);
            box-shadow: var(--specular-highlight), var(--glass-shadow);
            border-radius: 24px;
            padding: 1rem 1.35rem;
            position: sticky;
            top: 1.25rem;
            z-index: 9;
        }

        .greeting-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            font-size: 0.78rem;
            font-weight: 600;
            color: var(--text-muted);
            background: rgba(148, 163, 184, 0.1);
            border: 1px solid var(--surface-border-subtle);
            padding: 0.22rem 0.65rem;
            border-radius: 999px;
            margin-top: 0.35rem;
        }

        .view-title-wrap h1 {
            font-size: 1.85rem;
            font-weight: 800;
            letter-spacing: -0.035em;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 0.65rem;
        }

        /* Floating Pill Toolbar & Search Controls */
        .toolbar-group {
            display: flex;
            align-items: center;
            gap: 0.55rem;
            flex-wrap: wrap;
        }

        .search-box-wrap {
            position: relative;
            min-width: 240px;
        }

        .search-box-wrap i {
            position: absolute;
            left: 1rem;
            top: 50%;
            transform: translateY(-50%);
            color: var(--text-muted);
            font-size: 0.9rem;
            pointer-events: none;
            z-index: 2;
            transition: color 0.2s ease, transform 0.25s var(--ease-spring);
        }

        .search-box-wrap:focus-within i {
            color: #6366f1;
            transform: translateY(-50%) scale(1.1);
        }

        .search-input-custom {
            width: 100%;
            padding: 0.56rem 1.1rem 0.56rem 2.5rem;
            background: var(--input-bg);
            border: 1px solid var(--surface-border);
            box-shadow: var(--specular-highlight);
            border-radius: 999px;
            font-size: 0.87rem;
            color: var(--text-main);
            transition: all 0.25s var(--ease-out);
        }

        [data-bs-theme="light"] .search-input-custom {
            background: rgba(255, 255, 255, 0.86);
            border-color: rgba(15, 23, 42, 0.15);
            box-shadow: inset 0 1px 2px rgba(15, 23, 42, 0.05), 0 1px 0 rgba(255, 255, 255, 0.8);
        }

        [data-bs-theme="light"] .search-input-custom::placeholder {
            color: #64748b;
        }

        /* Smooth Text Materialize on Typing & Deleting */
        .fluid-text-wrap {
            position: relative;
            display: block;
            width: 100%;
        }
        .input-group > .fluid-text-wrap {
            flex: 1 1 auto;
            width: 1%;
            min-width: 0;
        }
        .fluid-text-wrap > input.is-fluid-mirrored {
            color: transparent !important;
            caret-color: var(--text-main);
        }
        .fluid-text-wrap > input.is-fluid-mirrored::selection {
            background: rgba(99, 102, 241, 0.28);
            color: var(--text-main);
        }
        .fluid-text-mirror {
            position: absolute;
            inset: 0;
            pointer-events: none;
            overflow: hidden;
            white-space: pre;
            display: flex;
            align-items: center;
            color: var(--text-main);
            z-index: 1;
        }
        .fluid-text-mirror .f-char {
            display: inline-block;
            white-space: pre;
        }
        .fluid-text-mirror .f-char.char-enter {
            animation: smooth-char-in 0.2s cubic-bezier(0.22, 1, 0.36, 1) both;
        }
        .fluid-text-mirror .f-char.char-exit {
            animation: smooth-char-out 0.14s ease-out forwards;
        }
        @keyframes smooth-char-in {
            0%   { opacity: 0; transform: translateY(3px) scale(0.92); filter: blur(1.5px); }
            100% { opacity: 1; transform: translateY(0) scale(1); filter: blur(0); }
        }
        @keyframes smooth-char-out {
            0%   { opacity: 1; transform: scale(1); filter: blur(0); }
            100% { opacity: 0; transform: translateY(-2px) scale(0.85); filter: blur(1.5px); width: 0; }
        }

        .modal .search-input-custom,
        textarea.search-input-custom {
            border-radius: 14px;
            padding: 0.62rem 0.95rem;
        }

        .search-input-custom:focus {
            outline: none;
            border-color: rgba(99, 102, 241, 0.7);
            box-shadow: var(--specular-highlight), 0 0 0 4px rgba(99, 102, 241, 0.22);
            background: var(--surface-hover);
            color: var(--text-main);
        }

        /* Filter Pills & Select */
        .filter-select {
            padding: 0.56rem 1rem;
            background: var(--surface-card);
            backdrop-filter: blur(24px) saturate(180%);
            -webkit-backdrop-filter: blur(24px) saturate(180%);
            border: 1px solid var(--surface-border);
            box-shadow: var(--specular-highlight);
            border-radius: 999px;
            font-size: 0.85rem;
            color: var(--text-main);
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .modal .filter-select {
            border-radius: 14px;
        }

        .filter-select option {
            background: #12182b;
            color: #f8fafc;
        }

        [data-bs-theme="light"] .filter-select option {
            background: #ffffff;
            color: #0f172a;
        }

        .filter-select:focus {
            outline: none;
            border-color: #6366f1;
            box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.22);
        }

        /* Liquid Glass Fluid Dropdown (Apple / Oppo ColorOS Spring Popover) */
        .liquid-select-wrap {
            position: relative;
            display: inline-block;
        }

        .modal .liquid-select-wrap,
        .w-100-wrap {
            display: block;
            width: 100%;
        }

        .liquid-select-trigger {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.65rem;
            width: 100%;
            padding: 0.45rem 0.95rem;
            background: var(--surface-card);
            backdrop-filter: blur(28px) saturate(190%);
            -webkit-backdrop-filter: blur(28px) saturate(190%);
            border: 1px solid var(--surface-border);
            box-shadow: var(--specular-highlight);
            border-radius: 999px;
            font-size: 0.85rem;
            font-weight: 500;
            color: var(--text-main);
            cursor: pointer;
            transition: all 0.25s var(--ease-spring);
            user-select: none;
            text-align: left;
        }

        .modal .liquid-select-trigger {
            border-radius: 14px;
            padding: 0.58rem 0.95rem;
        }

        .liquid-select-trigger:hover {
            background: var(--surface-hover);
            transform: translateY(-1px);
        }

        .liquid-select-wrap.open .liquid-select-trigger {
            border-color: rgba(99, 102, 241, 0.65);
            box-shadow: var(--specular-highlight), 0 0 0 3px rgba(99, 102, 241, 0.2);
        }

        .liquid-chevron {
            font-size: 0.72rem;
            color: var(--text-muted);
            transition: transform 0.35s cubic-bezier(0.32, 1.35, 0.45, 1);
        }

        .liquid-select-wrap.open .liquid-chevron {
            transform: rotate(180deg);
            color: var(--text-main);
        }

        .liquid-select-menu {
            position: absolute;
            top: calc(100% + 8px);
            right: 0;
            min-width: 190px;
            width: max-content;
            max-width: 280px;
            max-height: 250px;
            overflow-y: auto;
            background: var(--sidebar-bg);
            backdrop-filter: blur(50px) saturate(220%);
            -webkit-backdrop-filter: blur(50px) saturate(220%);
            border: 1px solid var(--surface-border);
            border-radius: 20px;
            padding: 6px;
            box-shadow: var(--specular-highlight), 0 24px 55px rgba(0, 0, 0, 0.42);
            z-index: 1095;
            opacity: 0;
            visibility: hidden;
            pointer-events: none;
            transform: translateY(-10px) scale(0.92);
            transform-origin: top right;
            transition:
                opacity 0.2s ease,
                transform 0.38s cubic-bezier(0.32, 1.35, 0.45, 1),
                visibility 0.24s;
        }

        .modal .liquid-select-menu {
            left: 0;
            right: 0;
            width: 100%;
            max-width: none;
            transform-origin: top center;
        }

        .liquid-select-wrap.open .liquid-select-menu {
            opacity: 1;
            visibility: visible;
            pointer-events: auto;
            transform: translateY(0) scale(1);
        }

        .liquid-select-option {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            padding: 0.52rem 0.85rem;
            border-radius: 13px;
            font-size: 0.85rem;
            color: var(--text-muted);
            cursor: pointer;
            transition: background 0.16s ease, color 0.16s ease, transform 0.18s var(--ease-spring);
        }

        .liquid-select-option:hover {
            background: var(--surface-hover);
            color: var(--text-main);
            transform: scale(1.015);
        }

        .liquid-select-option.is-selected {
            background: var(--active-nav);
            color: var(--text-main);
            font-weight: 600;
        }

        .btn-ghost-pill {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.4rem;
            border-radius: 999px;
            border: 1px solid var(--surface-border);
            background: var(--surface-card);
            box-shadow: var(--specular-highlight);
            color: var(--text-muted);
            font-size: 0.85rem;
            font-weight: 600;
            padding: 0.5rem 1.05rem;
            transition: all 0.25s var(--ease-spring);
            cursor: pointer;
        }

        .btn-ghost-pill:hover {
            color: var(--text-main);
            background: var(--surface-hover);
            border-color: var(--active-nav-border);
            transform: translateY(-2px) scale(1.03);
            box-shadow: var(--specular-highlight), 0 8px 20px rgba(0, 0, 0, 0.22);
        }

        .btn-ghost-pill:active {
            transform: scale(0.92) !important;
        }

        .btn-icon-action {
            width: 38px;
            height: 38px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 999px;
            border: 1px solid var(--surface-border);
            background: var(--surface-card);
            box-shadow: var(--specular-highlight);
            color: var(--text-muted);
            transition: all 0.25s var(--ease-spring);
            text-decoration: none;
            cursor: pointer;
        }

        .btn-icon-action:hover {
            color: var(--text-main);
            background: var(--surface-hover);
            transform: translateY(-2px) scale(1.06);
        }

        /* Crisp Close Buttons & Vibrant Light Mode Contrast */
        .modal .btn-close {
            border-radius: 999px;
            padding: 0.55rem;
            opacity: 0.8;
            transition: transform 0.25s var(--ease-spring), opacity 0.2s ease, background-color 0.2s ease;
        }
        .modal .btn-close:hover {
            opacity: 1;
            transform: scale(1.1) rotate(90deg);
            background-color: rgba(255, 255, 255, 0.12);
        }
        [data-bs-theme="light"] .modal .btn-close-white {
            filter: none !important;
            opacity: 0.78;
        }
        [data-bs-theme="light"] .modal .btn-close:hover {
            background-color: rgba(15, 23, 42, 0.08);
            opacity: 1;
        }
        [data-bs-theme="light"] .btn-ghost-pill {
            color: #1e293b;
            background: rgba(255, 255, 255, 0.82);
            border-color: rgba(15, 23, 42, 0.14);
            box-shadow: 0 2px 8px rgba(15, 23, 42, 0.06);
        }
        [data-bs-theme="light"] .btn-ghost-pill:hover {
            color: #0f172a;
            background: #ffffff;
            border-color: rgba(99, 102, 241, 0.35);
        }
        [data-bs-theme="light"] .btn-icon-action {
            color: #334155;
            border-color: rgba(15, 23, 42, 0.14);
            box-shadow: 0 2px 8px rgba(15, 23, 42, 0.06);
        }
        [data-bs-theme="light"] .btn-signout-glass.btn-ghost-pill {
            color: #e11d48 !important;
            background: rgba(244, 63, 94, 0.08);
            border-color: rgba(244, 63, 94, 0.24);
        }
        [data-bs-theme="light"] .chime-chip {
            background: rgba(255, 255, 255, 0.78);
            border-color: rgba(15, 23, 42, 0.12);
            color: #334155;
        }
        [data-bs-theme="light"] .chime-chip.active {
            background: rgba(99, 102, 241, 0.15);
            border-color: rgba(99, 102, 241, 0.38);
            color: #4338ca;
        }
        [data-bs-theme="light"] .row-action-btn {
            color: #475569;
        }
        [data-bs-theme="light"] .text-secondary {
            color: #475569 !important;
        }

        /* Mobile / iOS Widget-Style Metric Squircles */
        .metric-ribbon {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
            gap: 1rem;
            margin-bottom: 1.75rem;
        }

        .metric-tile {
            background: var(--surface-card);
            backdrop-filter: blur(44px) saturate(210%);
            -webkit-backdrop-filter: blur(44px) saturate(210%);
            border: 1px solid var(--surface-border);
            box-shadow: var(--specular-highlight), var(--glass-shadow);
            border-radius: 22px;
            padding: 1.15rem 1.3rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            transition: transform 0.3s var(--ease-spring), background 0.25s ease;
            position: relative;
            overflow: hidden;
            animation: fadeSlideUp 0.45s var(--ease-out) backwards;
        }

        .metric-tile::after {
            content: '';
            position: absolute;
            inset: 0;
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.1) 0%, transparent 45%);
            pointer-events: none;
        }

        .metric-icon-badge {
            width: 42px;
            height: 42px;
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.15rem;
            border: 1px solid var(--surface-border-subtle);
            box-shadow: var(--specular-highlight);
            flex-shrink: 0;
        }

        @keyframes fadeSlideUp {
            from {
                opacity: 0;
                transform: translateY(12px) scale(0.985);
            }
            to {
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }

        .metric-tile:hover {
            transform: translateY(-3px) scale(1.015);
            background: var(--surface-hover);
        }

        .metric-tile .label {
            font-size: 0.72rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: var(--text-faint);
        }

        .metric-tile .value {
            font-size: 1.6rem;
            font-weight: 800;
            letter-spacing: -0.03em;
            margin-top: 0.15rem;
        }

        /* Liquid Glass Task Capsules */
        .task-list-wrap {
            display: flex;
            flex-direction: column;
            gap: 0.7rem;
        }

        .task-row {
            background: var(--surface-card);
            backdrop-filter: blur(32px) saturate(185%);
            -webkit-backdrop-filter: blur(32px) saturate(185%);
            border: 1px solid var(--surface-border);
            box-shadow: var(--specular-highlight), 0 10px 30px rgba(0, 0, 0, 0.12);
            border-radius: 20px;
            padding: 0.95rem 1.35rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            transition: all 0.28s var(--ease-spring);
            position: relative;
            overflow: hidden;
        }

        .task-row::before {
            content: '';
            position: absolute;
            left: 0;
            top: 18%;
            bottom: 18%;
            width: 4px;
            border-radius: 0 4px 4px 0;
            background: transparent;
            transition: all 0.25s ease;
        }

        .task-row.priority-high::before { background: #ef4444; box-shadow: 0 0 12px rgba(239, 68, 68, 0.65); }
        .task-row.priority-medium::before { background: #f59e0b; box-shadow: 0 0 12px rgba(245, 158, 11, 0.55); }
        .task-row.priority-low::before { background: #38bdf8; box-shadow: 0 0 12px rgba(56, 189, 248, 0.55); }

        .task-row:hover {
            background: var(--surface-hover);
            transform: translateY(-2px) scale(1.004);
            box-shadow: var(--specular-highlight), 0 16px 36px rgba(0, 0, 0, 0.18);
        }

        .task-row.is-done {
            opacity: 0.58;
        }

        .task-row.is-done::before {
            background: #10b981;
            box-shadow: none;
        }

        .task-row.is-done .task-title-text {
            text-decoration: line-through;
            color: var(--text-faint);
        }

        /* iOS Reminders-Style Circular Checkbox */
        .task-checkbox {
            appearance: none;
            -webkit-appearance: none;
            width: 1.45rem;
            height: 1.45rem;
            border: 2px solid rgba(148, 163, 184, 0.45);
            border-radius: 50%;
            background: var(--input-bg);
            cursor: pointer;
            display: grid;
            place-content: center;
            transition: all 0.25s var(--ease-spring);
            flex-shrink: 0;
            margin: 0;
        }

        .task-checkbox::before {
            content: "\F26E";
            font-family: "bootstrap-icons";
            font-size: 0.9rem;
            color: #ffffff;
            transform: scale(0);
            transition: transform 0.2s var(--ease-spring);
            font-weight: 800;
        }

        .task-checkbox:checked {
            background: linear-gradient(135deg, #10b981, #059669);
            border-color: transparent;
            box-shadow: 0 4px 12px rgba(16, 185, 129, 0.45);
            transform: scale(1.08);
        }

        .task-checkbox:checked::before {
            transform: scale(1);
        }

        .task-checkbox:hover {
            border-color: #818cf8;
            box-shadow: 0 0 0 4px rgba(99, 102, 241, 0.2);
        }

        .task-title-text {
            font-size: 0.97rem;
            font-weight: 600;
            color: var(--text-main);
            transition: color 0.2s ease;
        }

        .task-desc-sub {
            font-size: 0.825rem;
            color: var(--text-muted);
            margin-top: 0.15rem;
        }

        /* Micro Pill Badges */
        .pill-badge {
            font-size: 0.73rem;
            font-weight: 600;
            padding: 0.24rem 0.65rem;
            border-radius: 999px;
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            border: 1px solid transparent;
            backdrop-filter: blur(12px);
        }

        .pill-cat {
            background: rgba(148, 163, 184, 0.12);
            border-color: var(--surface-border-subtle);
            color: var(--text-muted);
        }

        .pill-priority-high {
            background: rgba(239, 68, 68, 0.15);
            border-color: rgba(239, 68, 68, 0.32);
            color: #f87171;
        }

        .pill-priority-medium {
            background: rgba(245, 158, 11, 0.15);
            border-color: rgba(245, 158, 11, 0.32);
            color: #fbbf24;
        }

        .pill-priority-low {
            background: rgba(56, 189, 248, 0.15);
            border-color: rgba(56, 189, 248, 0.32);
            color: #38bdf8;
        }

        .pill-urgency-overdue {
            background: rgba(239, 68, 68, 0.22);
            border-color: rgba(239, 68, 68, 0.48);
            color: #fca5a5;
        }

        .pill-urgency-imminent {
            background: rgba(249, 115, 22, 0.22);
            border-color: rgba(249, 115, 22, 0.48);
            color: #fdba74;
            animation: pulseUrgent 2s infinite;
        }

        .pill-urgency-today {
            background: rgba(234, 179, 8, 0.18);
            border-color: rgba(234, 179, 8, 0.38);
            color: #fde047;
        }

        [data-bs-theme="light"] .pill-urgency-overdue { color: #b91c1c; }
        [data-bs-theme="light"] .pill-urgency-imminent { color: #c2410c; }
        [data-bs-theme="light"] .pill-urgency-today { color: #a16207; }

        @keyframes pulseUrgent {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.65; }
        }

        /* Action Buttons */
        .row-action-btn {
            width: 34px;
            height: 34px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 999px;
            border: 1px solid transparent;
            background: transparent;
            color: var(--text-faint);
            transition: all 0.22s var(--ease-spring);
            cursor: pointer;
        }

        .row-action-btn:hover {
            color: var(--text-main);
            background: rgba(99, 102, 241, 0.16);
            border-color: rgba(99, 102, 241, 0.25);
            transform: scale(1.1);
        }

        .row-action-btn.btn-delete:hover {
            color: #ef4444;
            background: rgba(239, 68, 68, 0.15);
            border-color: rgba(239, 68, 68, 0.25);
        }

        /* Empty State */
        .empty-canvas {
            background: var(--surface-card);
            backdrop-filter: blur(32px) saturate(180%);
            -webkit-backdrop-filter: blur(32px) saturate(180%);
            border: 1px solid var(--surface-border);
            box-shadow: var(--specular-highlight), var(--glass-shadow);
            border-radius: 26px;
            padding: 4.5rem 2rem;
            text-align: center;
            margin: 1.5rem 0;
        }

        /* Liquid Glass Modals + Blurred Backdrop */
        .modal-backdrop.show {
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            background-color: rgba(4, 7, 18, 0.48);
        }

        .modal-content.glass-modal,
        .modal-content.glass-card {
            position: relative;
            background: var(--surface-card) !important;
            backdrop-filter: var(--glass-filter) !important;
            -webkit-backdrop-filter: var(--glass-filter) !important;
            border: 1px solid var(--surface-border) !important;
            border-radius: 26px !important;
            box-shadow: var(--specular-highlight), 0 30px 70px rgba(0, 0, 0, 0.45) !important;
            color: var(--text-main);
        }

        /* Floating Liquid Glass Toast Stack */
        .orbit-toast-stack {
            position: fixed;
            bottom: 1.5rem;
            right: 1.5rem;
            z-index: 1090;
            display: flex;
            flex-direction: column;
            gap: 0.55rem;
            pointer-events: none;
            max-width: 340px;
        }
        .orbit-toast {
            pointer-events: auto;
            display: flex;
            align-items: center;
            gap: 0.65rem;
            padding: 0.72rem 1rem;
            border-radius: 16px;
            background: var(--surface-card);
            backdrop-filter: var(--glass-filter);
            -webkit-backdrop-filter: var(--glass-filter);
            border: 1px solid var(--surface-border);
            box-shadow: var(--specular-highlight), 0 18px 40px rgba(0, 0, 0, 0.32);
            color: var(--text-main);
            font-size: 0.84rem;
            font-weight: 600;
            animation: toast-slide-in 0.38s cubic-bezier(0.32, 1.28, 0.45, 1) forwards;
        }
        .orbit-toast.is-hiding {
            animation: toast-slide-out 0.24s ease forwards;
        }
        @keyframes toast-slide-in {
            0%   { opacity: 0; transform: translateY(16px) scale(0.94); }
            100% { opacity: 1; transform: translateY(0) scale(1); }
        }
        @keyframes toast-slide-out {
            0%   { opacity: 1; transform: translateY(0) scale(1); }
            100% { opacity: 0; transform: translateY(10px) scale(0.95); }
        }

        /* Fluid Modal Spring Entrance (iOS / ColorOS style) */
        .modal.fade .modal-dialog {
            transform: scale(0.92) translateY(18px);
            opacity: 0;
            transition: transform 0.36s cubic-bezier(0.32, 1.28, 0.45, 1), opacity 0.24s ease;
        }
        .modal.show .modal-dialog {
            transform: scale(1) translateY(0);
            opacity: 1;
        }

        /* Smooth Global Theme Crossfade */
        body, .app-sidebar, .workspace-header, .stat-card, .task-item,
        .search-input-custom, .liquid-select-trigger, .liquid-select-menu,
        .modal-content, .btn-ghost-pill {
            transition: background-color 0.4s cubic-bezier(0.22, 1, 0.36, 1),
                        border-color 0.35s ease,
                        color 0.3s ease,
                        box-shadow 0.35s ease,
                        transform 0.3s var(--ease-spring);
        }

        /* Universal Tactile Button & Control Press System */
        button, .btn, .row-action-btn, .btn-new-task, .btn-ghost-pill,
        .btn-add-category, .btn-clear-cat, .page-link, .stat-card,
        .task-checkbox, .liquid-select-trigger, .nav-link-custom {
            position: relative;
            -webkit-tap-highlight-color: transparent;
        }

        .row-action-btn:active,
        .btn-add-category:active,
        .btn-close:active,
        .task-checkbox:active {
            transform: scale(0.84) !important;
        }

        .btn-new-task:active,
        .btn-ghost-pill:active,
        .btn-clear-cat:active,
        .btn:active,
        .page-link:active,
        .liquid-select-trigger:active {
            transform: scale(0.94) !important;
        }

        .stat-card:active,
        .nav-link-custom:active {
            transform: scale(0.97) !important;
        }

        /* Tactile Click Halo Burst (JS-triggered .is-pressed) */
        .is-pressed {
            animation: tactile-spring-pop 0.42s var(--ease-spring) !important;
        }
        .row-action-btn.is-pressed::after,
        .btn-add-category.is-pressed::after,
        .btn-new-task.is-pressed::after,
        .btn-ghost-pill.is-pressed::after,
        .task-checkbox.is-pressed::after {
            content: '';
            position: absolute;
            inset: -2px;
            border-radius: inherit;
            border: 2px solid rgba(129, 140, 248, 0.65);
            animation: tactile-halo 0.48s cubic-bezier(0.16, 1, 0.3, 1) forwards;
            pointer-events: none;
        }

        /* Signature Icon Animations for Sidebar & Row Actions */
        .row-action-btn i,
        .btn-add-category i,
        .btn-new-task i,
        .btn-ghost-pill i {
            display: inline-block;
            transition: transform 0.32s var(--ease-spring);
        }

        #themeToggleBtn:hover i {
            transform: rotate(20deg) scale(1.14);
        }
        #themeToggleBtn.is-pressed i,
        .theme-icon-pop {
            animation: theme-spin-pop 0.55s var(--ease-spring) !important;
        }

        [data-bs-target="#settingsModal"]:hover i {
            transform: rotate(90deg) scale(1.1);
        }
        [data-bs-target="#settingsModal"].is-pressed i {
            animation: gear-click-spin 0.6s var(--ease-spring) !important;
        }

        #logoutTriggerBtn:hover i,
        .btn-signout-glass:hover i {
            transform: translateX(4px) scale(1.12);
        }
        #logoutTriggerBtn.is-pressed i,
        .btn-signout-glass.is-pressed i {
            animation: logout-nudge 0.42s var(--ease-spring) !important;
        }
        .btn-signout-glass {
            transition: all 0.28s var(--ease-spring) !important;
        }
        .btn-signout-glass i {
            display: inline-block;
            transition: transform 0.32s var(--ease-spring);
        }
        .btn-signout-glass:hover {
            background: rgba(244, 63, 94, 0.18) !important;
            border-color: rgba(244, 63, 94, 0.48) !important;
            color: #fda4af !important;
            transform: translateY(-2px);
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.2), 0 8px 20px rgba(244, 63, 94, 0.24) !important;
        }
        [data-bs-theme="light"] .btn-signout-glass:hover {
            color: #e11d48 !important;
        }
        .btn-signout-glass:active {
            transform: scale(0.92) !important;
        }
        .btn-signout-glass.is-pressed::after {
            border-color: rgba(244, 63, 94, 0.75) !important;
        }

        .btn-add-category:hover i {
            transform: rotate(90deg);
        }
        .btn-new-task:hover i.bi-plus-lg {
            transform: rotate(90deg) scale(1.12);
        }
        .row-action-btn[title="Edit task"]:hover i {
            transform: rotate(-14deg) scale(1.12);
        }
        .row-action-btn.btn-delete:hover i.bi-trash3 {
            animation: trash-wiggle 0.45s ease-in-out;
        }

        @keyframes tactile-spring-pop {
            0%   { transform: scale(0.9); }
            55%  { transform: scale(1.06); }
            100% { transform: scale(1); }
        }
        @keyframes tactile-halo {
            0%   { opacity: 0.75; transform: scale(0.92); }
            100% { opacity: 0; transform: scale(1.42); }
        }
        @keyframes theme-spin-pop {
            0%   { transform: rotate(-90deg) scale(0.5); opacity: 0.5; }
            65%  { transform: rotate(15deg) scale(1.25); opacity: 1; }
            100% { transform: rotate(0deg) scale(1); opacity: 1; }
        }
        @keyframes gear-click-spin {
            0%   { transform: rotate(0deg) scale(0.85); }
            60%  { transform: rotate(195deg) scale(1.18); }
            100% { transform: rotate(180deg) scale(1); }
        }
        @keyframes logout-nudge {
            0%   { transform: translateX(0); }
            50%  { transform: translateX(6px) scale(1.15); }
            100% { transform: translateX(0); }
        }
        @keyframes trash-wiggle {
            0%, 100% { transform: rotate(0deg); }
            25%      { transform: rotate(-12deg) scale(1.1); }
            75%      { transform: rotate(12deg) scale(1.1); }
        }

        /* Responsive Mobile Drawer */
        .sidebar-drawer-backdrop {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(4, 7, 18, 0.45);
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            z-index: 1045;
            opacity: 0;
            transition: opacity 0.28s ease;
        }
        .sidebar-drawer-backdrop.show {
            display: block;
            opacity: 1;
        }

        @media (max-width: 991.98px) {
            .app-shell {
                padding: 0.85rem;
            }
            .app-sidebar {
                position: fixed;
                top: 0.85rem;
                left: 0.85rem;
                height: calc(100vh - 1.7rem);
                z-index: 1050;
                transform: translateX(calc(-100% - 2rem));
                transition: transform 0.38s cubic-bezier(0.32, 1.18, 0.45, 1);
            }
            .app-sidebar.is-open {
                transform: translateX(0);
            }
            .app-main {
                padding: 0.5rem 0.25rem;
            }
        }
    </style>
</head>
<body>

    <!-- Ambient Glowing Background Orbs -->
    <div class="ambient-glow glow-1"></div>
    <div class="glow-2 ambient-glow"></div>
    <div class="glow-3 ambient-glow"></div>
    <div class="glow-4 ambient-glow"></div>
    <div class="grid-overlay"></div>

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
                
                <!-- Minimal Progress Meter -->
                <div class="sidebar-progress-card">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="text-secondary small fw-semibold">Workspace Focus</span>
                        <span class="fw-bold text-primary small" id="stat-rate-badge"><?= $stats['completion_rate'] ?>%</span>
                    </div>
                    <div class="progress" style="height: 6px; background: rgba(255,255,255,0.08); border-radius: 999px;">
                        <div class="progress-bar rounded-pill" id="stat-progress-bar" style="width: <?= $stats['completion_rate'] ?>%; background: var(--primary-gradient);"></div>
                    </div>
                    <div class="text-muted small mt-2 d-flex justify-content-between" style="font-size: 0.72rem;">
                        <span><?= $stats['completed'] ?> finished</span>
                        <span><?= $stats['pending'] ?> left</span>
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
                </a>

                <a href="<?= filterUrl(['status' => 'pending', 'page' => 1]) ?>" class="metric-tile text-decoration-none text-reset" style="animation-delay: 0.06s;">
                    <div>
                        <div class="label">Pending Action</div>
                        <div class="value text-warning" id="stat-pending"><?= $stats['pending'] ?></div>
                    </div>
                    <div class="metric-icon-badge text-warning" style="background: rgba(245, 158, 11, 0.16);">
                        <i class="bi bi-hourglass-split"></i>
                    </div>
                </a>

                <a href="<?= filterUrl(['status' => 'completed', 'page' => 1]) ?>" class="metric-tile text-decoration-none text-reset" style="animation-delay: 0.10s;">
                    <div>
                        <div class="label">Completed</div>
                        <div class="value text-success" id="stat-completed"><?= $stats['completed'] ?></div>
                    </div>
                    <div class="metric-icon-badge text-success" style="background: rgba(16, 185, 129, 0.16);">
                        <i class="bi bi-check2-all"></i>
                    </div>
                </a>

                <div class="metric-tile" style="animation-delay: 0.14s;">
                    <div>
                        <div class="label">Efficiency</div>
                        <div class="value text-info" id="stat-rate"><?= $stats['completion_rate'] ?>%</div>
                    </div>
                    <div class="metric-icon-badge text-info" style="background: rgba(6, 182, 212, 0.16);">
                        <i class="bi bi-lightning-charge-fill"></i>
                    </div>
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
                    <div class="empty-canvas">
                        <div class="brand-badge mx-auto mb-3" style="width: 52px; height: 52px; font-size: 1.6rem;">
                            <i class="bi bi-check2-all"></i>
                        </div>
                        <h4 class="fw-bold mb-1">Clear Horizon</h4>
                        <p class="text-secondary small mx-auto" style="max-width: 400px;">
                            <?php if (!empty($search) || !empty($categoryId) || $status !== 'all' || !empty($priority)): ?>
                                No tasks match your current filter settings. Try clearing the filter or search query.
                            <?php else: ?>
                                You have zero pending tasks! Time to relax or create a new milestone.
                            <?php endif; ?>
                        </p>
                        <button type="button" class="btn-new-task d-inline-flex w-auto px-4 mt-2" data-bs-toggle="modal" data-bs-target="#taskModal" onclick="prepareCreateTask()">
                            <i class="bi bi-plus-lg"></i>
                            <span>Create a Task</span>
                        </button>
                    </div>
                <?php else: ?>
                    <?php foreach ($tasks as $task): ?>
                        <div class="task-row priority-<?= htmlspecialchars($task['priority']) ?> <?= $task['is_completed'] ? 'is-done' : '' ?>" id="task-card-<?= $task['id'] ?>">
                            
                            <!-- Left: Checkbox & Title -->
                            <div class="d-flex align-items-center gap-3 flex-grow-1 overflow-hidden">
                                <input 
                                    class="task-checkbox" 
                                    type="checkbox" 
                                    id="check-<?= $task['id'] ?>"
                                    data-task-id="<?= $task['id'] ?>"
                                    <?= $task['is_completed'] ? 'checked' : '' ?>
                                    onchange="toggleTaskComplete(<?= $task['id'] ?>, this)"
                                >

                                <div class="flex-grow-1 text-truncate">
                                    <div class="d-flex align-items-center gap-2 flex-wrap">
                                        <span class="task-title-text text-truncate" id="title-<?= $task['id'] ?>">
                                            <?= htmlspecialchars($task['title']) ?>
                                        </span>

                                        <!-- Category Tag -->
                                        <?php if (!empty($task['category_name'])): ?>
                                            <span class="pill-badge pill-cat">
                                                <span class="color-dot bg-<?= htmlspecialchars($task['category_color'] ?: 'secondary') ?>"></span>
                                                <span><?= htmlspecialchars($task['category_name']) ?></span>
                                            </span>
                                        <?php endif; ?>

                                        <!-- Priority Tag -->
                                        <?php
                                            $priClass = match($task['priority']) {
                                                'high' => 'pill-priority-high',
                                                'medium' => 'pill-priority-medium',
                                                default => 'pill-priority-low'
                                            };

                                            // Urgency computation for uncompleted tasks
                                            $urgencyBadge = null;
                                            if (!$task['is_completed'] && !empty($task['due_date'])) {
                                                if (!empty($task['due_time'])) {
                                                    $taskDueDT = DateTime::createFromFormat('Y-m-d H:i:s', $task['due_date'] . ' ' . $task['due_time'], new DateTimeZone($userTz));
                                                    if (!$taskDueDT) {
                                                        $taskDueDT = DateTime::createFromFormat('Y-m-d H:i', $task['due_date'] . ' ' . substr($task['due_time'], 0, 5), new DateTimeZone($userTz));
                                                    }
                                                } else {
                                                    $taskDueDT = DateTime::createFromFormat('Y-m-d H:i:s', $task['due_date'] . ' 23:59:59', new DateTimeZone($userTz));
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
                                        <span class="pill-badge <?= $priClass ?>">
                                            <?= ucfirst(htmlspecialchars($task['priority'])) ?>
                                        </span>

                                        <?php if ($urgencyBadge): ?>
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
                                    </div>

                                    <?php if (!empty($task['description'])): ?>
                                        <div class="task-desc-sub text-truncate">
                                            <?= htmlspecialchars($task['description']) ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <!-- Right: Due Date & Actions -->
                            <div class="d-flex align-items-center gap-2 flex-shrink-0">
                                <?php if (!empty($task['due_date'])): ?>
                                    <span class="pill-badge pill-cat d-none d-sm-inline-flex" style="font-family: 'JetBrains Mono', monospace; font-size: 0.725rem;">
                                        <i class="bi bi-calendar3"></i>
                                        <span><?= htmlspecialchars(date('M d', strtotime($task['due_date']))) ?><?= !empty($task['due_time']) ? ' ' . htmlspecialchars(substr($task['due_time'], 0, 5)) : '' ?></span>
                                    </span>
                                <?php endif; ?>

                                <button class="row-action-btn" title="Edit task" onclick="openEditTask(<?= $task['id'] ?>)">
                                    <i class="bi bi-pencil"></i>
                                </button>

                                <button class="row-action-btn btn-delete" title="Delete task" onclick="deleteTask(<?= $task['id'] ?>)">
                                    <i class="bi bi-trash3"></i>
                                </button>
                            </div>

                        </div>
                    <?php endforeach; ?>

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

                        <div class="mb-2">
                            <label for="taskDueDate" class="form-label small fw-semibold text-secondary mb-1">Due Date</label>
                            <input type="date" class="form-control search-input-custom px-3" id="taskDueDate" name="due_date">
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
                                    <option value="15">15 min before</option>
                                    <option value="30">30 min before</option>
                                    <option value="60">1 hour before</option>
                                </select>
                            </div>
                        </div>

                        <!-- Subtasks Checklist (Available when editing an existing task) -->
                        <div id="subtasksSection" class="mt-3 pt-3 border-top border-secondary border-opacity-25 d-none">
                            <label class="form-label small fw-semibold text-secondary mb-2">
                                <i class="bi bi-list-check me-1"></i>Subtasks Checklist
                            </label>
                            <div class="input-group input-group-sm mb-2">
                                <input type="text" class="form-control search-input-custom px-3" id="newSubtaskInput" placeholder="Add a step..." onkeydown="if(event.key==='Enter'){event.preventDefault();addSubtask();}">
                                <button type="button" class="btn btn-primary px-3" onclick="addSubtask()">Add</button>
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
                                <input type="password" class="search-input-custom" id="currentPassword" required autocomplete="current-password">
                            </div>
                        <?php else: ?>
                            <div class="p-2 px-3 rounded-3 mb-3 small text-info" style="background: rgba(56, 189, 248, 0.1); border: 1px solid rgba(56, 189, 248, 0.25);">
                                <i class="bi bi-google me-1"></i> Signed in via Google. You can set a backup password below.
                            </div>
                        <?php endif; ?>
                        <div class="mb-3">
                            <label for="newPassword" class="form-label small fw-semibold text-secondary mb-1">New Password</label>
                            <input type="password" class="search-input-custom" id="newPassword" minlength="6" required autocomplete="new-password">
                        </div>
                        <div class="mb-3">
                            <label for="confirmPassword" class="form-label small fw-semibold text-secondary mb-1">Confirm New Password</label>
                            <input type="password" class="search-input-custom" id="confirmPassword" minlength="6" required autocomplete="new-password">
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

    <!-- Bootstrap 5 Bundle JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <!-- Interactive Lumen Cursor Engine -->
    <script src="assets/js/lumen.js?v=<?= filemtime(__DIR__ . '/assets/js/lumen.js') ?>"></script>
    <!-- Smart Reminder & Alarm Engine -->
    <script src="assets/js/reminder.js?v=<?= filemtime(__DIR__ . '/assets/js/reminder.js') ?>"></script>

    <!-- Client-Side Dashboard Logic -->
    <script>
        function getCsrfHeaders() {
            const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
            return {
                'Content-Type': 'application/json',
                'X-CSRF-Token': token
            };
        }

        function showToast(message, type = 'info') {
            const stack = document.getElementById('orbitToastStack');
            if (!stack) return;
            const icons = {
                success: '<i class="bi bi-check-circle-fill text-success fs-6"></i>',
                error:   '<i class="bi bi-exclamation-circle-fill text-danger fs-6"></i>',
                info:    '<i class="bi bi-info-circle-fill text-info fs-6"></i>'
            };
            const toast = document.createElement('div');
            toast.className = 'orbit-toast';
            toast.innerHTML = `${icons[type] || icons.info}<span></span>`;
            toast.querySelector('span').textContent = message;
            stack.appendChild(toast);

            setTimeout(() => {
                toast.classList.add('is-hiding');
                setTimeout(() => toast.remove(), 240);
            }, 3100);
        }

        function orbitConfirm({ title = 'Are you sure?', message = '', confirmText = 'Delete', icon = 'bi-trash3' }) {
            return new Promise((resolve) => {
                const modalEl = document.getElementById('confirmActionModal');
                const modal = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
                document.getElementById('confirmActionTitle').textContent = title;
                document.getElementById('confirmActionMessage').textContent = message;
                document.getElementById('confirmActionIcon').className = `bi ${icon}`;
                const okBtn = document.getElementById('confirmActionOkBtn');
                okBtn.textContent = confirmText;

                let settled = false;
                const onConfirm = () => {
                    settled = true;
                    modal.hide();
                    resolve(true);
                };
                const onHide = () => {
                    okBtn.removeEventListener('click', onConfirm);
                    modalEl.removeEventListener('hidden.bs.modal', onHide);
                    if (!settled) resolve(false);
                };

                okBtn.addEventListener('click', onConfirm, { once: true });
                modalEl.addEventListener('hidden.bs.modal', onHide, { once: true });
                modal.show();
            });
        }

        const taskModalEl = document.getElementById('taskModal');
        const taskModal = new bootstrap.Modal(taskModalEl);

        // Fluid Sliding Pill Indicator Engine
        function moveSlideIndicator(containerSelector, activeSelector, radius = '12px', instant = false) {
            const container = document.querySelector(containerSelector);
            const active = container?.querySelector(activeSelector);
            if (!container || !active || container.offsetParent === null) return;

            let indicator = container.querySelector(':scope > .slide-pill-indicator');
            if (!indicator) {
                indicator = document.createElement('div');
                indicator.className = 'slide-pill-indicator';
                indicator.style.borderRadius = radius;
                container.insertBefore(indicator, container.firstChild);
                instant = true;
            }

            if (instant) indicator.style.transition = 'none';
            indicator.style.width = active.offsetWidth + 'px';
            indicator.style.height = active.offsetHeight + 'px';
            indicator.style.transform = `translate3d(${active.offsetLeft}px, ${active.offsetTop}px, 0)`;
            if (instant) {
                void indicator.offsetWidth;
                indicator.style.transition = '';
            }
        }

        function syncAllSlideIndicators(instant = false) {
            moveSlideIndicator('.settings-tabs', '.settings-tab-btn.active', '10px', instant);
            moveSlideIndicator('.theme-segmented', '.theme-seg-btn.active', '12px', instant);
            moveSlideIndicator('#chimeOptionsGrid', '.chime-chip.active', '999px', instant);
        }

        document.getElementById('settingsModal')?.addEventListener('shown.bs.modal', () => {
            syncAllSlideIndicators(true);
        });

        // Cross-Page Sidebar Sliding Pill Effect
        (function initSidebarSlide() {
            const scrollWrap = document.querySelector('.sidebar-scroll');
            if (!scrollWrap) return;

            scrollWrap.querySelectorAll('a.nav-link-custom').forEach(link => {
                link.addEventListener('click', () => {
                    const prevActive = scrollWrap.querySelector('.nav-link-custom.active');
                    if (prevActive) {
                        const wrapRect = scrollWrap.getBoundingClientRect();
                        const prevRect = prevActive.getBoundingClientRect();
                        sessionStorage.setItem('orbit_sidebar_prev', JSON.stringify({
                            top: prevRect.top - wrapRect.top + scrollWrap.scrollTop,
                            height: prevRect.height
                        }));
                    }
                });
            });

            const saved = sessionStorage.getItem('orbit_sidebar_prev');
            const newActive = scrollWrap.querySelector('.nav-link-custom.active');
            if (saved && newActive) {
                sessionStorage.removeItem('orbit_sidebar_prev');
                try {
                    const prev = JSON.parse(saved);
                    const wrapRect = scrollWrap.getBoundingClientRect();
                    const newRect = newActive.getBoundingClientRect();
                    const targetTop = newRect.top - wrapRect.top + scrollWrap.scrollTop;

                    if (Math.abs(prev.top - targetTop) > 2) {
                        const ghost = document.createElement('div');
                        ghost.className = 'sidebar-slide-ghost';
                        ghost.style.top = '0px';
                        ghost.style.height = prev.height + 'px';
                        ghost.style.transform = `translateY(${prev.top}px)`;
                        newActive.style.transition = 'none';
                        newActive.style.background = 'transparent';
                        newActive.style.borderColor = 'transparent';
                        newActive.style.boxShadow = 'none';
                        scrollWrap.appendChild(ghost);

                        requestAnimationFrame(() => {
                            requestAnimationFrame(() => {
                                ghost.style.height = newRect.height + 'px';
                                ghost.style.transform = `translateY(${targetTop}px)`;
                                setTimeout(() => {
                                    newActive.style.transition = '';
                                    newActive.style.background = '';
                                    newActive.style.borderColor = '';
                                    newActive.style.boxShadow = '';
                                    ghost.style.opacity = '0';
                                    setTimeout(() => ghost.remove(), 220);
                                }, 430);
                            });
                        });
                    }
                } catch (e) {}
            }
        })();

        // Appearance Theme Switch (from Settings Hub)
        async function setAppTheme(isDark) {
            document.documentElement.setAttribute('data-bs-theme', isDark ? 'dark' : 'light');
            const darkBtn = document.getElementById('themeDarkBtn');
            const lightBtn = document.getElementById('themeLightBtn');
            if (darkBtn && lightBtn) {
                darkBtn.classList.toggle('active', isDark);
                lightBtn.classList.toggle('active', !isDark);
                moveSlideIndicator('.theme-segmented', '.theme-seg-btn.active', '12px');
            }

            try {
                await fetch('api/tasks.php', {
                    method: 'POST',
                    headers: getCsrfHeaders(),
                    body: JSON.stringify({ action: 'dark_mode', dark_mode: isDark ? 1 : 0 })
                });
            } catch (err) {
                console.error('Failed to save dark mode preference:', err);
            }
        }

        function updateAvatarPreview(name) {
            const trimmed = (name || '').trim();
            const initialEl = document.getElementById('settingsAvatarInitial');
            const previewEl = document.getElementById('settingsPreviewName');
            if (initialEl) initialEl.textContent = (trimmed[0] || 'O').toUpperCase();
            if (previewEl) previewEl.textContent = trimmed || 'Orbit User';
        }

        function openLogoutConfirm() {
            const settingsEl = document.getElementById('settingsModal');
            const settingsInstance = bootstrap.Modal.getInstance(settingsEl);
            if (settingsInstance) settingsInstance.hide();
            setTimeout(() => {
                const logoutModal = new bootstrap.Modal(document.getElementById('logoutModal'));
                logoutModal.show();
            }, 180);
        }

        const AVATAR_GRADIENTS = {
            indigo:  'linear-gradient(135deg, #6366f1 0%, #06b6d4 100%)',
            rose:    'linear-gradient(135deg, #f43f5e 0%, #fb923c 100%)',
            emerald: 'linear-gradient(135deg, #10b981 0%, #06b6d4 100%)',
            amber:   'linear-gradient(135deg, #f59e0b 0%, #ef4444 100%)',
            violet:  'linear-gradient(135deg, #8b5cf6 0%, #ec4899 100%)'
        };

        function setAvatarGradient(key, save = true) {
            const grad = AVATAR_GRADIENTS[key] || AVATAR_GRADIENTS.indigo;
            ['sidebarAvatarBadge', 'settingsAvatarInitial'].forEach(id => {
                const el = document.getElementById(id);
                if (el) el.style.background = grad;
            });
            document.querySelectorAll('.avatar-swatch').forEach(btn => {
                btn.classList.toggle('active', btn.dataset.grad === key);
            });
            if (save) {
                localStorage.setItem('orbit_avatar_grad_<?= (int)$userId ?>', key);
            }
        }

        function switchSettingsTab(tab) {
            document.querySelectorAll('.settings-tab-btn').forEach(b => {
                b.classList.toggle('active', b.dataset.settingsTab === tab);
            });
            moveSlideIndicator('.settings-tabs', '.settings-tab-btn.active', '10px');
            ['profile', 'preferences', 'security'].forEach(p => {
                const pane = document.getElementById('settingsPane-' + p);
                if (pane) pane.classList.toggle('d-none', p !== tab);
            });
            if (tab === 'preferences') {
                requestAnimationFrame(() => {
                    moveSlideIndicator('.theme-segmented', '.theme-seg-btn.active', '12px', true);
                    moveSlideIndicator('#chimeOptionsGrid', '.chime-chip.active', '999px', true);
                });
            }
            const secForm = document.getElementById('passwordForm');
            const profFooter = document.getElementById('profileSettingsFooter');
            if (secForm) secForm.classList.toggle('d-none', tab !== 'security');
            if (profFooter) profFooter.classList.toggle('d-none', tab === 'security');
            document.getElementById('settingsModalAlert')?.classList.add('d-none');
        }

        function toggleSoundPreference(enabled) {
            localStorage.setItem('orbit_sound_enabled', enabled ? 'true' : 'false');
        }

        function selectChimeTone(tone, preview = true) {
            localStorage.setItem('orbit_sound_tone', tone);
            document.querySelectorAll('#chimeOptionsGrid .chime-chip').forEach(chip => {
                chip.classList.toggle('active', chip.dataset.tone === tone);
            });
            moveSlideIndicator('#chimeOptionsGrid', '.chime-chip.active', '999px', !preview);
            if (preview && typeof window.orbitTestChime === 'function') {
                window.orbitTestChime(tone);
            }
        }

        async function testReminderChime(btn) {
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="bi bi-volume-up-fill text-info"></i> Playing...';
            }
            try {
                if (typeof window.orbitTestChime === 'function') {
                    await window.orbitTestChime();
                }
            } finally {
                setTimeout(() => {
                    if (btn) {
                        btn.disabled = false;
                        btn.innerHTML = '<i class="bi bi-volume-up"></i> Test';
                    }
                }, 850);
            }
        }

        // Restore saved avatar gradient & sound preference on load
        (function initProfilePrefs() {
            const savedGrad = localStorage.getItem('orbit_avatar_grad_<?= (int)$userId ?>');
            if (savedGrad && AVATAR_GRADIENTS[savedGrad]) {
                setAvatarGradient(savedGrad, false);
            }
            const soundSwitch = document.getElementById('soundAlertSwitch');
            if (soundSwitch) {
                soundSwitch.checked = localStorage.getItem('orbit_sound_enabled') !== 'false';
            }
            const savedTone = localStorage.getItem('orbit_sound_tone') || 'orbit';
            selectChimeTone(savedTone, false);
        })();

        async function handlePasswordSubmit(event) {
            event.preventDefault();
            const alertEl = document.getElementById('settingsModalAlert');
            const curEl = document.getElementById('currentPassword');
            const newPw = document.getElementById('newPassword').value;
            const confPw = document.getElementById('confirmPassword').value;
            const saveBtn = document.getElementById('savePasswordBtn');

            alertEl.classList.add('d-none');
            alertEl.classList.remove('alert-success', 'alert-danger');

            if (newPw !== confPw) {
                alertEl.textContent = 'New passwords do not match.';
                alertEl.classList.add('alert-danger');
                alertEl.classList.remove('d-none');
                return;
            }

            saveBtn.disabled = true;
            try {
                const res = await fetch('api/tasks.php', {
                    method: 'POST',
                    headers: getCsrfHeaders(),
                    body: JSON.stringify({
                        action: 'change_password',
                        current_password: curEl ? curEl.value : '',
                        new_password: newPw
                    })
                });
                const result = await res.json();
                if (result.success) {
                    alertEl.textContent = result.message || 'Password updated!';
                    alertEl.classList.add('alert-success');
                    alertEl.classList.remove('d-none');
                    document.getElementById('passwordForm').reset();
                } else {
                    alertEl.textContent = result.message || 'Could not update password.';
                    alertEl.classList.add('alert-danger');
                    alertEl.classList.remove('d-none');
                }
            } catch (err) {
                alertEl.textContent = 'Server connection error.';
                alertEl.classList.add('alert-danger');
                alertEl.classList.remove('d-none');
            } finally {
                saveBtn.disabled = false;
            }
        }

        // Instant Toggle Task Complete via Fetch
        async function toggleTaskComplete(taskId, checkbox) {
            const row = document.getElementById(`task-card-${taskId}`);
            
            try {
                const response = await fetch('api/tasks.php', {
                    method: 'POST',
                    headers: getCsrfHeaders(),
                    body: JSON.stringify({ action: 'toggle', task_id: taskId })
                });
                const result = await response.json();

                if (result.success) {
                    if (result.is_completed) {
                        row.classList.add('is-done');
                    } else {
                        row.classList.remove('is-done');
                    }

                    if (result.stats) {
                        updateStatsUI(result.stats);
                    }
                    showToast(result.is_completed ? 'Task completed!' : 'Task reopened.', 'success');
                } else {
                    showToast(result.message || 'Error updating task.', 'error');
                    checkbox.checked = !checkbox.checked;
                }
            } catch (err) {
                console.error(err);
                showToast('Connection error occurred.', 'error');
                checkbox.checked = !checkbox.checked;
            }
        }

        // Live Statistics Updater
        function updateStatsUI(stats) {
            document.getElementById('stat-total').textContent = stats.total;
            document.getElementById('stat-completed').textContent = stats.completed;
            document.getElementById('stat-pending').textContent = stats.pending;
            document.getElementById('stat-rate').textContent = `${stats.completion_rate}%`;
            document.getElementById('stat-rate-badge').textContent = `${stats.completion_rate}%`;
            document.getElementById('stat-progress-bar').style.width = `${stats.completion_rate}%`;
        }

        /* Prepare Modal for Creating Task */
        function prepareCreateTask() {
            document.getElementById('taskForm').reset();
            document.getElementById('modalTaskId').value = '';
            document.getElementById('taskModalLabel').textContent = 'Create Task';
            document.getElementById('modalAlert').classList.add('d-none');
            document.getElementById('subtasksSection').classList.add('d-none');
            document.getElementById('subtasksList').innerHTML = '';
            if (window.syncLiquidSelects) window.syncLiquidSelects();
        }

        // Open Modal and Populate for Editing
        async function openEditTask(taskId) {
            prepareCreateTask();
            document.getElementById('taskModalLabel').textContent = 'Edit Task';
            
            try {
                const response = await fetch(`api/tasks.php?action=get&task_id=${taskId}`);
                const data = await response.json();

                if (data.success && data.task) {
                    const t = data.task;
                    document.getElementById('modalTaskId').value = t.id;
                    document.getElementById('taskTitle').value = t.title;
                    document.getElementById('taskDescription').value = t.description || '';
                    document.getElementById('taskCategory').value = t.category_id || '';
                    document.getElementById('taskPriority').value = t.priority || 'medium';
                    document.getElementById('taskDueDate').value = t.due_date || '';
                    document.getElementById('taskDueTime').value = t.due_time || '';
                    document.getElementById('taskReminderOffset').value = (t.reminder_time !== null && t.reminder_time !== '') ? '' : '';
                    // Reminder offset can't be reverse-computed easily — just leave blank on edit
                    document.getElementById('subtasksSection').classList.remove('d-none');
                    renderSubtasks(t.subtasks || []);
                    if (window.syncLiquidSelects) window.syncLiquidSelects();
                    taskModal.show();
                } else {
                    showToast(data.message || 'Task could not be loaded.', 'error');
                }
            } catch (err) {
                showToast('Could not retrieve task.', 'error');
            }
        }

        // Submit Task Form (Add / Edit) via Fetch
        async function handleTaskSubmit(event) {
            event.preventDefault();
            const form = event.target;
            const taskId = document.getElementById('modalTaskId').value;
            const isEdit = !!taskId;

            const payload = {
                action: isEdit ? 'update' : 'create',
                task_id: taskId,
                title: form.title.value,
                description: form.description.value,
                category_id: form.category_id.value,
                priority: form.priority.value,
                due_date: form.due_date.value,
                due_time: form.due_time.value,
                reminder_offset: form.reminder_offset.value
            };

            const alertEl = document.getElementById('modalAlert');
            alertEl.classList.add('d-none');

            try {
                const res = await fetch('api/tasks.php', {
                    method: 'POST',
                    headers: getCsrfHeaders(),
                    body: JSON.stringify(payload)
                });
                const result = await res.json();

                if (result.success) {
                    taskModal.hide();
                    window.location.reload();
                } else {
                    alertEl.textContent = result.message || 'Error saving task.';
                    alertEl.classList.remove('d-none');
                }
            } catch (err) {
                alertEl.textContent = 'Server connection error.';
                alertEl.classList.remove('d-none');
            }
        }

        // Delete Task with Smooth Exit Animation
        async function deleteTask(taskId) {
            const ok = await orbitConfirm({
                title: 'Delete this task?',
                message: 'This task and its subtasks will be permanently removed.',
                confirmText: 'Delete'
            });
            if (!ok) return;

            try {
                const res = await fetch('api/tasks.php', {
                    method: 'POST',
                    headers: getCsrfHeaders(),
                    body: JSON.stringify({ action: 'delete', task_id: taskId })
                });
                const result = await res.json();

                if (result.success) {
                    const row = document.getElementById(`task-card-${taskId}`);
                    if (row) {
                        row.style.opacity = '0';
                        row.style.transform = 'scale(0.96) translateY(-4px)';
                        setTimeout(() => {
                            row.remove();
                            if (result.stats) updateStatsUI(result.stats);
                        }, 220);
                    }
                    showToast('Task deleted.', 'success');
                } else {
                    showToast(result.message || 'Could not delete task.', 'error');
                }
            } catch (err) {
                showToast('Connection error occurred.', 'error');
            }
        }

        // Handle Category Creation via AJAX
        async function handleCategorySubmit(event) {
            event.preventDefault();
            const form = event.target;
            const name = form.name.value.trim();
            const color = form.color.value;
            const alertEl = document.getElementById('categoryModalAlert');
            const submitBtn = document.getElementById('saveCategoryBtn');

            if (!name) return;

            alertEl.classList.add('d-none');
            submitBtn.disabled = true;
            submitBtn.textContent = 'Creating...';

            try {
                const res = await fetch('api/tasks.php', {
                    method: 'POST',
                    headers: getCsrfHeaders(),
                    body: JSON.stringify({
                        action: 'create_category',
                        name: name,
                        color: color
                    })
                });
                const result = await res.json();

                if (result.success) {
                    const catModalEl = document.getElementById('categoryModal');
                    const catModal = bootstrap.Modal.getInstance(catModalEl) || new bootstrap.Modal(catModalEl);
                    catModal.hide();
                    form.reset();
                    window.location.reload();
                } else {
                    alertEl.textContent = result.message || 'Error creating category.';
                    alertEl.classList.remove('d-none');
                }
            } catch (err) {
                alertEl.textContent = 'Server connection error.';
                alertEl.classList.remove('d-none');
            } finally {
                submitBtn.disabled = false;
                submitBtn.textContent = 'Create';
            }
        }

        // Auto-detect Browser Timezone into Settings Dropdown
        function detectBrowserTimezone() {
            try {
                const tz = Intl.DateTimeFormat().resolvedOptions().timeZone;
                const select = document.getElementById('userTimezone');
                if (tz && select.querySelector(`option[value="${tz}"]`)) {
                    select.value = tz;
                    if (window.syncLiquidSelects) window.syncLiquidSelects();
                }
            } catch (e) {
                console.warn('Could not detect browser timezone:', e);
            }
        }

        // Save Profile & Workspace Settings (Username + Timezone)
        async function handleSettingsSubmit(event) {
            event.preventDefault();
            const username = document.getElementById('settingsUsername').value.trim();
            const timezone = document.getElementById('userTimezone').value;
            const alertEl = document.getElementById('settingsModalAlert');
            const saveBtn = document.getElementById('saveSettingsBtn');

            alertEl.classList.add('d-none');
            alertEl.classList.remove('alert-success', 'alert-danger');
            saveBtn.disabled = true;
            saveBtn.textContent = 'Saving...';

            try {
                const res = await fetch('api/tasks.php', {
                    method: 'POST',
                    headers: getCsrfHeaders(),
                    body: JSON.stringify({
                        action: 'update_profile',
                        username: username,
                        timezone: timezone
                    })
                });
                const result = await res.json();

                if (result.success) {
                    const modalEl = document.getElementById('settingsModal');
                    const modal = bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl);
                    modal.hide();
                    window.location.reload();
                } else {
                    alertEl.textContent = result.message || 'Failed to update profile.';
                    alertEl.classList.add('alert-danger');
                    alertEl.classList.remove('d-none');
                }
            } catch (err) {
                alertEl.textContent = 'Server connection error.';
                alertEl.classList.add('alert-danger');
                alertEl.classList.remove('d-none');
            } finally {
                saveBtn.disabled = false;
                saveBtn.textContent = 'Save Changes';
            }
        }

        // Delete Custom Category
        async function deleteCategory(categoryId, name) {
            const ok = await orbitConfirm({
                title: `Delete "${name}"?`,
                message: 'Tasks in this category will remain unassigned.',
                confirmText: 'Delete',
                icon: 'bi-folder-x'
            });
            if (!ok) return;
            try {
                const res = await fetch('api/tasks.php', {
                    method: 'POST',
                    headers: getCsrfHeaders(),
                    body: JSON.stringify({ action: 'delete_category', category_id: categoryId })
                });
                const result = await res.json();
                if (result.success) {
                    window.location.href = 'index.php';
                } else {
                    showToast(result.message || 'Could not delete category.', 'error');
                }
            } catch (err) {
                showToast('Connection error occurred.', 'error');
            }
        }

        // Clear All Completed Tasks
        async function clearCompletedTasks() {
            const ok = await orbitConfirm({
                title: 'Clear completed tasks?',
                message: 'All finished tasks will be permanently deleted.',
                confirmText: 'Clear All',
                icon: 'bi-check2-all'
            });
            if (!ok) return;
            try {
                const res = await fetch('api/tasks.php', {
                    method: 'POST',
                    headers: getCsrfHeaders(),
                    body: JSON.stringify({ action: 'clear_completed' })
                });
                const result = await res.json();
                if (result.success) {
                    window.location.reload();
                } else {
                    showToast(result.message || 'Failed to clear completed tasks.', 'error');
                }
            } catch (err) {
                showToast('Connection error occurred.', 'error');
            }
        }

        // Subtasks Checklist Rendering & Actions
        function renderSubtasks(subtasks) {
            const list = document.getElementById('subtasksList');
            list.innerHTML = '';
            if (!subtasks || subtasks.length === 0) {
                list.innerHTML = '<div class="text-muted small fst-italic">No steps added yet.</div>';
                return;
            }
            subtasks.forEach(s => {
                const item = document.createElement('div');
                item.className = 'd-flex align-items-center justify-content-between gap-2 px-2 py-1 rounded';
                item.style.background = 'var(--input-bg)';
                item.innerHTML = `
                    <label class="d-flex align-items-center gap-2 flex-grow-1 mb-0 small" style="cursor:pointer;">
                        <input type="checkbox" class="form-check-input mt-0" ${s.is_completed == 1 ? 'checked' : ''} onchange="toggleSubtask(${s.id}, this)">
                        <span class="${s.is_completed == 1 ? 'text-decoration-line-through text-secondary' : ''}"></span>
                    </label>
                    <button type="button" class="btn btn-link btn-sm text-danger p-0" title="Remove step" onclick="deleteSubtask(${s.id}, this)">
                        <i class="bi bi-x-lg" style="font-size: 0.75rem;"></i>
                    </button>
                `;
                item.querySelector('span').textContent = s.title;
                list.appendChild(item);
            });
        }

        async function addSubtask() {
            const taskId = document.getElementById('modalTaskId').value;
            const input = document.getElementById('newSubtaskInput');
            const title = input.value.trim();
            if (!taskId || !title) return;

            try {
                const res = await fetch('api/tasks.php', {
                    method: 'POST',
                    headers: getCsrfHeaders(),
                    body: JSON.stringify({ action: 'add_subtask', task_id: taskId, title: title })
                });
                const result = await res.json();
                if (result.success && result.subtask) {
                    input.value = '';
                    const refreshed = await fetch(`api/tasks.php?action=get&task_id=${taskId}`);
                    const data = await refreshed.json();
                    if (data.success && data.task) {
                        renderSubtasks(data.task.subtasks || []);
                    }
                } else {
                    showToast(result.message || 'Could not add subtask.', 'error');
                }
            } catch (err) {
                showToast('Connection error occurred.', 'error');
            }
        }

        async function toggleSubtask(subtaskId, checkbox) {
            try {
                const res = await fetch('api/tasks.php', {
                    method: 'POST',
                    headers: getCsrfHeaders(),
                    body: JSON.stringify({ action: 'toggle_subtask', subtask_id: subtaskId })
                });
                const result = await res.json();
                const labelSpan = checkbox.closest('label').querySelector('span');
                if (result.success) {
                    labelSpan.className = result.is_completed ? 'text-decoration-line-through text-secondary' : '';
                } else {
                    checkbox.checked = !checkbox.checked;
                }
            } catch (err) {
                checkbox.checked = !checkbox.checked;
            }
        }

        async function deleteSubtask(subtaskId, btn) {
            const taskId = document.getElementById('modalTaskId').value;
            try {
                const res = await fetch('api/tasks.php', {
                    method: 'POST',
                    headers: getCsrfHeaders(),
                    body: JSON.stringify({ action: 'delete_subtask', subtask_id: subtaskId })
                });
                const result = await res.json();
                if (result.success && taskId) {
                    const refreshed = await fetch(`api/tasks.php?action=get&task_id=${taskId}`);
                    const data = await refreshed.json();
                    if (data.success && data.task) {
                        renderSubtasks(data.task.subtasks || []);
                    }
                }
            } catch (err) {
                showToast('Connection error occurred.', 'error');
            }
        }
        // Category & Settings modals: allow dropdowns to overflow cleanly
        document.querySelectorAll('.modal-content.glass-card').forEach(el => {
            el.style.overflow = 'visible';
        });

        // Liquid Glass Fluid Dropdown Enhancer (Apple / Oppo ColorOS style)
        (function initLiquidSelects() {
            const enhanced = [];

            document.querySelectorAll('select.filter-select').forEach(select => {
                if (select.dataset.liquidDone) return;
                select.dataset.liquidDone = '1';

                const wrap = document.createElement('div');
                wrap.className = 'liquid-select-wrap' + (select.classList.contains('w-100') ? ' w-100-wrap' : '');

                const trigger = document.createElement('button');
                trigger.type = 'button';
                trigger.className = 'liquid-select-trigger';

                const labelSpan = document.createElement('span');
                labelSpan.className = 'text-truncate';

                const chevron = document.createElement('i');
                chevron.className = 'bi bi-chevron-down liquid-chevron';

                trigger.appendChild(labelSpan);
                trigger.appendChild(chevron);

                const menu = document.createElement('div');
                menu.className = 'liquid-select-menu';

                const renderOptions = () => {
                    menu.innerHTML = '';
                    const selectedOpt = select.options[select.selectedIndex];
                    labelSpan.textContent = selectedOpt ? selectedOpt.textContent : '';

                    Array.from(select.options).forEach((opt, idx) => {
                        const item = document.createElement('div');
                        item.className = 'liquid-select-option' + (idx === select.selectedIndex ? ' is-selected' : '');

                        const text = document.createElement('span');
                        text.textContent = opt.textContent;
                        item.appendChild(text);

                        if (idx === select.selectedIndex) {
                            const check = document.createElement('i');
                            check.className = 'bi bi-check2 text-primary';
                            item.appendChild(check);
                        }

                        item.addEventListener('click', (e) => {
                            e.stopPropagation();
                            select.selectedIndex = idx;
                            wrap.classList.remove('open');
                            renderOptions();
                            select.dispatchEvent(new Event('change', { bubbles: true }));
                        });

                        menu.appendChild(item);
                    });
                };

                renderOptions();

                trigger.addEventListener('click', (e) => {
                    e.stopPropagation();
                    const wasOpen = wrap.classList.contains('open');
                    document.querySelectorAll('.liquid-select-wrap.open').forEach(w => w.classList.remove('open'));
                    if (!wasOpen) {
                        wrap.classList.add('open');
                        const activeItem = menu.querySelector('.is-selected');
                        if (activeItem) activeItem.scrollIntoView({ block: 'nearest' });
                    }
                });

                select.style.display = 'none';
                select.parentNode.insertBefore(wrap, select);
                wrap.appendChild(select);
                wrap.appendChild(trigger);
                wrap.appendChild(menu);

                enhanced.push(renderOptions);
            });

            document.addEventListener('click', () => {
                document.querySelectorAll('.liquid-select-wrap.open').forEach(w => w.classList.remove('open'));
            });

            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape') {
                    document.querySelectorAll('.liquid-select-wrap.open').forEach(w => w.classList.remove('open'));
                }
            });

            window.syncLiquidSelects = () => enhanced.forEach(fn => fn());
        })();

        function toggleMobileSidebar(force) {
            const sidebar = document.querySelector('.app-sidebar');
            const backdrop = document.getElementById('sidebarBackdrop');
            if (!sidebar || !backdrop) return;
            const open = typeof force === 'boolean' ? force : !sidebar.classList.contains('is-open');
            sidebar.classList.toggle('is-open', open);
            backdrop.classList.toggle('show', open);
        }

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') toggleMobileSidebar(false);
        });

        document.querySelectorAll('.app-sidebar [data-bs-toggle="modal"]').forEach(el => {
            el.addEventListener('click', () => toggleMobileSidebar(false));
        });

        // Smooth Text Materialize Engine (characters fade/glide in & out inside text inputs)
        (function initSmoothTyping() {
            const inputs = document.querySelectorAll('input.search-input-custom[type="text"], input.search-input-custom:not([type])');

            inputs.forEach(input => {
                // Skip if already inside .search-box-wrap? Keep .search-box-wrap icon on top (z-index: 2)
                const wrap = document.createElement('div');
                wrap.className = 'fluid-text-wrap';
                input.parentNode.insertBefore(wrap, input);
                wrap.appendChild(input);

                const mirror = document.createElement('div');
                mirror.className = 'fluid-text-mirror';
                wrap.appendChild(mirror);

                let prevText = input.value || '';

                function syncMirrorStyle() {
                    const cs = getComputedStyle(input);
                    mirror.style.paddingLeft = cs.paddingLeft;
                    mirror.style.paddingRight = cs.paddingRight;
                    mirror.style.font = cs.font;
                    mirror.style.letterSpacing = cs.letterSpacing;
                }

                function renderText(nextText, animate = true) {
                    syncMirrorStyle();
                    const hasSelection = (input.selectionStart !== input.selectionEnd);
                    const overflows = input.scrollWidth > input.clientWidth + 2;

                    if (!nextText || hasSelection || overflows) {
                        input.classList.remove('is-fluid-mirrored');
                        mirror.style.display = 'none';
                        prevText = nextText;
                        return;
                    }

                    input.classList.add('is-fluid-mirrored');
                    mirror.style.display = 'flex';
                    mirror.scrollLeft = input.scrollLeft;

                    if (!animate) {
                        mirror.innerHTML = '';
                        for (const ch of nextText) {
                            const s = document.createElement('span');
                            s.className = 'f-char';
                            s.textContent = ch;
                            mirror.appendChild(s);
                        }
                        prevText = nextText;
                        return;
                    }

                    // Find common prefix length
                    let prefix = 0;
                    const minLen = Math.min(prevText.length, nextText.length);
                    while (prefix < minLen && prevText[prefix] === nextText[prefix]) prefix++;

                    const isDeleting = nextText.length < prevText.length;
                    mirror.innerHTML = '';

                    for (let i = 0; i < nextText.length; i++) {
                        const s = document.createElement('span');
                        s.className = 'f-char' + (!isDeleting && i >= prefix ? ' char-enter' : '');
                        s.textContent = nextText[i];
                        mirror.appendChild(s);
                    }

                    if (isDeleting && prevText.length - nextText.length <= 3) {
                        const deleted = prevText.slice(prefix, prefix + (prevText.length - nextText.length));
                        const refNode = mirror.children[prefix] || null;
                        for (const ch of deleted) {
                            const ex = document.createElement('span');
                            ex.className = 'f-char char-exit';
                            ex.textContent = ch;
                            mirror.insertBefore(ex, refNode);
                            setTimeout(() => ex.remove(), 145);
                        }
                    }

                    prevText = nextText;
                }

                renderText(input.value || '', false);

                input.addEventListener('input', () => renderText(input.value, true));
                input.addEventListener('scroll', () => { mirror.scrollLeft = input.scrollLeft; });
                document.addEventListener('selectionchange', () => {
                    if (document.activeElement === input) renderText(input.value, false);
                });

                // Keep mirror synced when JS sets input.value (e.g. openEditTask / prepareCreateTask)
                const desc = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');
                Object.defineProperty(input, 'value', {
                    get() { return desc.get.call(this); },
                    set(v) {
                        desc.set.call(this, v);
                        renderText(String(v ?? ''), false);
                    }
                });
            });
        })();

        // Global Tactile Press Feedback for Every Button & Interactive Control
        document.addEventListener('click', (e) => {
            const target = e.target.closest(
                'button, .btn, .row-action-btn, .btn-new-task, .btn-ghost-pill, ' +
                '.btn-add-category, .btn-clear-cat, .page-link, .task-checkbox, .liquid-select-trigger'
            );
            if (!target) return;
            target.classList.remove('is-pressed');
            void target.offsetWidth; // restart animation cleanly
            target.classList.add('is-pressed');
            setTimeout(() => target.classList.remove('is-pressed'), 480);
        });
    </script>
</body>
</html>
