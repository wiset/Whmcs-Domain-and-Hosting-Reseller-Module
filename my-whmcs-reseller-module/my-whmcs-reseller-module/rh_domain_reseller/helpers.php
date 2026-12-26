<?php
/**
 * RH Domain Reseller - shared helpers (v2.0.0)
 * Same connection behaviour as the RH Hosting Reseller module: IPv4-first with a fallback, timeouts, a per-server
 * token cache that is never world-readable, one automatic re-login when a token expires, and email-only login
 * for approved resellers.
 */

if (!defined('WHMCS')) die('Direct access not permitted');

// ── Module settings (decrypted by WHMCS itself) ───────────────
function _rh_domain_conf(): array
{
    static $conf = null;
    if ($conf !== null) {
        return $conf;
    }
    $conf = [];
    if (function_exists('getRegistrarConfigOptions')) {
        $conf = (array) getRegistrarConfigOptions('rh_domain_reseller');
    } elseif (function_exists('get_query_val') && function_exists('decrypt')) {      // very old WHMCS
        foreach (['api_url', 'api_key', 'admin_email', 'admin_password', 'default_ns1', 'default_ns2', 'low_balance'] as $k) {
            $raw = get_query_val('tblregistrars', 'value', "registrar = 'rh_domain_reseller' AND setting = '" . $k . "'");
            $conf[$k] = $raw ? (@decrypt($raw) ?: $raw) : '';
        }
    }
    foreach (['api_url', 'api_key', 'admin_email', 'admin_password'] as $k) {
        $conf[$k] = trim((string) ($conf[$k] ?? ''));
    }
    return $conf;
}

// ── Internal: call parent API ─────────────────────────────────
function _rh_domain_call(string $action, array $params = [], string $token = ''): array
{
    $conf   = _rh_domain_conf();
    $apiUrl = rtrim($conf['api_url'], '/');
    if ($apiUrl === '' || $conf['api_key'] === '') {
        return ['status' => 'error', 'message' => 'The RH Domain Reseller module is not configured (API URL / API key).'];
    }

    $headers = ['X-RH-API-Key: ' . $conf['api_key'], 'Accept: application/json'];
    if ($token) {
        $headers[] = 'X-RH-User-Token: ' . $token;
    }
    $postfields = http_build_query(array_merge($params, ['action' => $action]));

    $response = false;
    $err = '';
    // IPv4 first (a half-configured IPv6 route otherwise hangs until the timeout), then the system default.
    foreach ([true, false] as $v4) {
        $ch = curl_init();
        $opts = [
            CURLOPT_URL            => $apiUrl . '?action=' . urlencode($action),
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $postfields,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => 60,
        ];
        if ($v4 && defined('CURL_IPRESOLVE_V4')) {
            $opts[CURLOPT_IPRESOLVE] = CURL_IPRESOLVE_V4;
        }
        curl_setopt_array($ch, $opts);
        $response = curl_exec($ch);
        $err = curl_error($ch);
        $errno = curl_errno($ch);
        curl_close($ch);
        if ($response !== false || !in_array($errno, [6, 7, 28], true)) {
            break;
        }
    }

    if ($response === false) {
        return ['status' => 'error', 'message' => 'cURL: ' . ($err ?: 'no response')];
    }
    $data = json_decode((string) $response, true);
    return $data ?: ['status' => 'error', 'message' => 'Bad JSON response: ' . substr(trim(strip_tags((string) $response)), 0, 100)];
}

// ── Internal: session token (cached ~28 min, per server + account) ──
function _rh_domain_tokenFile(array $conf): string
{
    return sys_get_temp_dir() . '/rh_domain_token_' . md5($conf['api_url'] . $conf['api_key'] . $conf['admin_email']) . '.json';
}

function _rh_domain_getToken(bool $force = false): string
{
    $conf = _rh_domain_conf();
    $cacheFile = _rh_domain_tokenFile($conf);

    if (!$force && file_exists($cacheFile)) {
        $c = json_decode((string) @file_get_contents($cacheFile), true);
        if ($c && isset($c['token'], $c['expires']) && time() < $c['expires']) {
            return $c['token'];
        }
    }
    if ($conf['admin_email'] === '') {
        return '';
    }

    // Approved resellers log in with email + API key; the password is only sent when one is configured.
    $payload = ['email' => $conf['admin_email']];
    if ($conf['admin_password'] !== '') {
        $payload['password'] = $conf['admin_password'];
    }
    $resp  = _rh_domain_call('auth', $payload);
    $token = (string) ($resp['token'] ?? '');

    if ($token) {
        @file_put_contents($cacheFile, json_encode(['token' => $token, 'expires' => time() + 1700]));
        @chmod($cacheFile, 0600);          // the token is a credential - never world-readable
    } else {
        @unlink($cacheFile);
    }
    return $token;
}

/** Authenticated call; logs in again once if the cached token has expired. */
function _rh_domain_authed(string $action, array $params = []): array
{
    $token = _rh_domain_getToken();
    if (!$token) {
        return ['status' => 'error', 'message' => 'Could not authenticate with the parent panel. Check the reseller email and API key in Setup > Domain Registrars.'];
    }
    $resp = _rh_domain_call($action, $params, $token);
    if (($resp['status'] ?? '') === 'error' && stripos((string) ($resp['message'] ?? ''), 'token') !== false) {
        $token = _rh_domain_getToken(true);
        if ($token) {
            $resp = _rh_domain_call($action, $params, $token);
        }
    }
    return $resp;
}

// ── Internal: the domain NAME of a WHMCS registrar call ───────
function _rh_domain_name(array $params): string
{
    return strtolower(trim(($params['sld'] ?? '') . '.' . ($params['tld'] ?? ''), '.'));
}

// ── Internal: build error result ──────────────────────────────
function _rh_domain_error(string $msg): array
{
    return ['error' => $msg];
}
