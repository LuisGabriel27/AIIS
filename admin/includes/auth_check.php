<?php

require_once __DIR__ . '/bootstrap.php';

$adminUser = admin_current_user();

if ($adminUser === null) {
    admin_redirect(admin_url('login.php'));
}
