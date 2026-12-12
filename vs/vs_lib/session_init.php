<?php
/*
 *      session_init.php
 *
 *      Zentraler, gehaerteter Session-Start fuer alle Einstiegspunkte.
 *      Vorher rief jede Seite @session_start() mit PHP-Defaults auf: Cookie
 *      ohne HttpOnly/SameSite/Secure, keine Strict-Mode-Pruefung.
 *
 *      vs_session_start() ist idempotent (mehrfacher Aufruf schadet nicht)
 *      und muss VOR jeder Ausgabe aufgerufen werden, wie session_start().
 *
 *      Cookie-Eigenschaften:
 *        - HttpOnly      JavaScript kommt nicht an die Session-ID (XSS-Schaden begrenzen)
 *        - SameSite=Lax  Cookie wird bei Cross-Site-POSTs nicht mitgesendet (CSRF)
 *        - Secure        nur wenn die Anfrage per HTTPS kam (direkt oder per
 *                        Reverse-Proxy mit X-Forwarded-Proto: https)
 *        - Strict Mode   vom Client vorgegebene, nie vergebene Session-IDs
 *                        werden abgelehnt (Session Fixation)
 */

if (!function_exists('vs_request_is_https')) {

function vs_request_is_https()
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    return strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

function vs_session_start()
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return true;
    }
    if (!headers_sent()) {
        @ini_set('session.use_strict_mode', '1');
        @ini_set('session.use_only_cookies', '1');
        @ini_set('session.cookie_httponly', '1');
        @ini_set('session.cookie_samesite', 'Lax');
        @ini_set('session.cookie_secure', vs_request_is_https() ? '1' : '0');
    }
    // Wie das alte @session_start(): bei bereits gesendeten Headern still scheitern.
    return @session_start();
}

// Nach erfolgreichem Login aufrufen: neue Session-ID, alte verwerfen.
function vs_session_regenerate()
{
    if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
        @session_regenerate_id(true);
    }
}

}
