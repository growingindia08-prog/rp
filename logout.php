<?php
/**
 * Logout — session completely destroy hota hai.
 * Back button se protected page dobara nahi khul sakta.
 */
require_once __DIR__ . '/includes/init.php';

if (is_post()) {
    audit_log('logout', '');
    logout_user();
    setcookie('rp_last_user', '', time() - 3600, base_url() . '/');
    redirect_to(login_url(['bye' => 1]));
}
redirect_to(login_url());
