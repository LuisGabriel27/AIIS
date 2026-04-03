<?php

if (!isset($adminUser) || !is_array($adminUser)) {
    throw new RuntimeException('Admin user data is required.');
}

$adminActivePage = $adminActivePage ?? 'dashboard';
$adminPageTitle = $adminPageTitle ?? 'Admin Portal';
$schoolName = admin_setting('school_name', 'AGAPE Academy');
$adminNavItems = [
    'dashboard' => ['label' => 'Dashboard', 'path' => 'index.php', 'icon' => 'D'],
    'students' => ['label' => 'Students', 'path' => 'students.php', 'icon' => 'S'],
    'teachers' => ['label' => 'Teachers', 'path' => 'teachers.php', 'icon' => 'T'],
    'attendance' => ['label' => 'Attendance', 'path' => 'attendance.php', 'icon' => 'A'],
    'financials' => ['label' => 'Financials', 'path' => 'financials.php', 'icon' => 'F'],
    'enrollment' => ['label' => 'Enrollment', 'path' => 'enrollment.php', 'icon' => 'E'],
    'calendar' => ['label' => 'Calendar', 'path' => 'calendar.php', 'icon' => 'C'],
    'settings' => ['label' => 'System Settings', 'path' => 'settings.php', 'icon' => 'G'],
];
?>
<div class="admin-layout">
    <aside class="admin-sidebar">
        <div class="admin-sidebar-brand">
            <span class="admin-logo">A</span>
            <div>
                <strong><?= h($schoolName); ?></strong>
                <span>Admin Portal</span>
            </div>
        </div>

        <nav class="admin-nav">
            <?php foreach ($adminNavItems as $navKey => $navItem): ?>
                <a class="admin-nav-link <?= $adminActivePage === $navKey ? 'is-active' : ''; ?>" href="<?= h(admin_url($navItem['path'])); ?>">
                    <span class="admin-nav-icon"><?= h($navItem['icon']); ?></span>
                    <span><?= h($navItem['label']); ?></span>
                </a>
            <?php endforeach; ?>
        </nav>
    </aside>

    <div class="admin-panel">
        <header class="admin-topbar">
            <div class="admin-topbar-brand">
                <span class="admin-logo">A</span>
                <div>
                    <strong>AGAPE</strong>
                    <span>Admin Portal</span>
                </div>
            </div>

            <div class="admin-topbar-actions">
                <div class="online-indicator">
                    <span class="online-dot"></span>
                    <span>Online</span>
                </div>

                <div class="admin-user-meta">
                    <div class="admin-user-text">
                        <strong><?= h(admin_greeting() . ', Admin ' . ($adminUser['first_name'] ?? '')); ?></strong>
                        <span><?= h(admin_today_label()); ?></span>
                    </div>
                    <span class="admin-avatar"><?= h(initials($adminUser['first_name'] ?? '', $adminUser['last_name'] ?? '')); ?></span>
                </div>

                <a class="admin-logout-button" href="<?= h(admin_url('login.php?action=logout')); ?>">Logout</a>
            </div>
        </header>

        <main class="admin-main">

