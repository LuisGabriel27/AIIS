<?php
declare(strict_types=1);

if (!isset($guardian) || !is_array($guardian)) {
    throw new RuntimeException('Guardian data is required for the shared header.');
}
?>
<header class="portal-topbar">
    <div class="portal-brand">
        <span class="portal-logo">A</span>
        <div class="portal-brand-copy">
            <p class="portal-name">AGAPE | Guardian Portal</p>
            <span class="portal-subtitle">School Guardian Portal Information System</span>
        </div>
    </div>

    <div class="portal-user-actions">
        <div class="portal-user-chip">
            <span class="avatar-circle avatar-circle-sm"><?= h(initials($guardian['first_name'] ?? '', $guardian['last_name'] ?? '')); ?></span>
            <div>
                <p class="portal-user-name"><?= h(guardian_full_name($guardian)); ?></p>
                <span class="portal-user-role">Guardian</span>
            </div>
        </div>
        <a class="button button-outline button-sm" href="<?= h(app_url('auth/logout.php')); ?>">Logout</a>
    </div>
</header>
