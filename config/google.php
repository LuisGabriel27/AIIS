<?php
/**
 * Google OAuth 2.0 Client Factory
 * Returns a configured Google_Client instance.
 */

require_once __DIR__ . '/config.php';

$googleAutoload = __DIR__ . '/../vendor/autoload.php';
if (is_readable($googleAutoload)) {
    require_once $googleAutoload;
}

function isGoogleOAuthAvailable(): bool
{
    return class_exists('Google_Client');
}

function getGoogleClient()
{
    if (!isGoogleOAuthAvailable()) {
        return null;
    }

    $client = new Google_Client();
    $client->setClientId(GOOGLE_CLIENT_ID);
    $client->setClientSecret(GOOGLE_CLIENT_SECRET);
    $client->setRedirectUri(GOOGLE_REDIRECT_URI);
    $client->addScope('email');
    $client->addScope('profile');
    $client->setAccessType('online');
    $client->setPrompt('select_account');
    return $client;
}
