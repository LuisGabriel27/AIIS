<?php
declare(strict_types=1);

require_once __DIR__ . '/../db/config.php';

logout_guardian();
set_flash('success', 'You have been logged out successfully.');

redirect(app_url('auth/login.php'));
