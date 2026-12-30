<?php
/**
 * RH Hosting Reseller - WHMCS Server Module (v2.1.0)
 * ─────────────────────────────────────────────
 * Install on CHILD WHMCS
 * Path: /modules/servers/rh_hosting_reseller/rh_hosting_reseller.php
 *
 * One module for every service type you resell: hosting, VPS and licences.
 * The client area / admin service page switches automatically (templates/hosting.tpl, vps.tpl, license.tpl, default.tpl)
 * based on the service_type the parent reports. VPS and licence screens talk to the parent API through this module,
 * so your customers never see the provider (Contabo, ResellerCenter, ...) or any provider credentials.
 */

if (!defined('WHMCS')) die('Direct access not permitted');

use WHMCS\Database\Capsule;

function rh_hosting_reseller_MetaData(): array
{
    return [
        'DisplayName'              => 'RH Hosting Reseller',
        'APIVersion'               => '1.2',
        'RequiresServer'           => true,
        'DefaultNonSSLPort'        => '80',
        'DefaultSSLPort'           => '443',
        'ServiceSingleSignOnLabel' => 'Login to Realhost Panel',
    ];
}

// ── Product list cache (filled by "Test Connection") ──────────
function _rh_hosting_cacheProducts(array $server): array
{
    $resp = _rh_hosting_call($server, 'getCatalogue', [], false);
    $options = [];
    foreach (($resp['products'] ?? []) as $prod) {
        if (!empty($prod['hidden']) || (isset($prod['retired']) && $prod['retired'])) {
            continue;
        }
        $pid  = $prod['id'] ?? $prod['pid'] ?? '';
        $name = $prod['name'] ?? 'Product #' . $pid;
        if ($pid) {
            $options[$pid] = $name . ' (PID: ' . $pid . ')';
        }
    }
    @file_put_contents(__DIR__ . '/products_cache.json', json_encode($options, JSON_PRETTY_PRINT));
    return $options;
}

function _rh_hosting_getCachedProducts(): array
{
    $cacheFile = __DIR__ . '/products_cache.json';
    if (file_exists($cacheFile)) {
        $data = json_decode(file_get_contents($cacheFile), true);
        if (is_array($data) && !empty($data)) {
            return $data;
        }
    }
    return [];
}

function rh_hosting_reseller_ConfigOptions(array $params = []): array
{
    $productOptions = _rh_hosting_getCachedProducts();
    $productOptions = empty($productOptions)
        ? ['' => '— Please Test Server Connection first to load products —']
        : ['' => '— Select Parent Product —'] + $productOptions;

    return [
        1 => ['FriendlyName' => 'Parent Product PID', 'Type' => 'dropdown', 'Options' => $productOptions,
              'Description' => 'Select the corresponding product from the parent panel catalogue.'],
        2 => ['FriendlyName' => 'Billing Cycle Override', 'Type' => 'dropdown', 'Options' => 'monthly,quarterly,semiannually,annually,biennially,triennially',
              'Description' => 'Force a specific billing cycle. Leave empty to inherit from order.'],
    ];
}

// ── Server record -> API connection ───────────────────────────
function _rh_hosting_getServer(array $params): array
{
    $hostname = preg_replace('#^https?://#', '', trim($params['serverhostname'], '/'));
    return [
        'api_url'     => 'https://' . $hostname . '/modules/addons/rh_reseller_parent/api.php',
        'api_key'     => trim($params['serveraccesshash'] ?? ''),   // API key stored in "Access Hash"
        'admin_email' => trim($params['serverusername'] ?? ''),     // reseller account email stored in "Username"
        'admin_pass'  => trim($params['serverpassword'] ?? ''),     // optional: approved resellers log in with email + API key only
    ];
}

function _rh_hosting_tokenFile(array $server): string
{
    return sys_get_temp_dir() . '/rh_hosting_token_' . md5($server['api_url'] . $server['api_key'] . $server['admin_email']) . '.json';
}

function _rh_hosting_getToken(array $server): string
{
    $cacheFile = _rh_hosting_tokenFile($server);
    if (file_exists($cacheFile)) {
        $c = json_decode(file_get_contents($cacheFile), true);
        if ($c && isset($c['token'], $c['expires']) && time() < $c['expires']) {
            return $c['token'];
        }
    }
    if (empty($server['admin_email'])) {
        return '';
    }
    $payload = ['email' => $server['admin_email']];
    if (!empty($server['admin_pass'])) {
        $payload['password'] = $server['admin_pass'];
    }
    $resp = _rh_hosting_call($server, 'auth', $payload, false);
    if (($resp['status'] ?? '') !== 'success') {
        return '';
    }
    $token = $resp['token'] ?? '';
    if ($token) {
        @file_put_contents($cacheFile, json_encode(['token' => $token, 'expires' => time() + 1700]));
        @chmod($cacheFile, 0600);   // the token is a credential - never world-readable
    }
    return $token;
}

function _rh_hosting_forgetToken(array $server): void
{
    @unlink(_rh_hosting_tokenFile($server));
}

function _rh_hosting_call(array $server, string $action, array $params = [], bool $withToken = true, string $token = ''): array
{
    $headers = ['X-RH-API-Key: ' . $server['api_key'], 'Accept: application/json'];
    if ($withToken) {
        $token = $token ?: _rh_hosting_getToken($server);
        if ($token) {
            $headers[] = 'X-RH-User-Token: ' . $token;
        }
    }
    $postfields = http_build_query(array_merge($params, ['action' => $action]));
    $response = false;
    $err = '';

    // IPv4 first (a half-configured IPv6 route otherwise hangs until the timeout), then the system default.
    foreach ([true, false] as $v4) {
        $ch = curl_init();
        $opts = [
            CURLOPT_URL => $server['api_url'] . '?action=' . urlencode($action), CURLOPT_POST => true, CURLOPT_POSTFIELDS => $postfields,
            CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $headers, CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 120,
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
    if ($err && $response === false) {
        return ['status' => 'error', 'message' => 'cURL: ' . $err];
    }
    $data = json_decode((string) $response, true);
    return $data ?: ['status' => 'error', 'message' => 'Invalid JSON: ' . substr((string) $response, 0, 100)];
}

/** Authenticated call that logs in again once when the cached token has expired. */
function _rh_hosting_authedCall(array $server, string $action, array $params = []): array
{
    $resp = _rh_hosting_call($server, $action, $params, true);
    if (($resp['status'] ?? '') === 'error' && stripos((string) ($resp['message'] ?? ''), 'token') !== false) {
        _rh_hosting_forgetToken($server);
        $resp = _rh_hosting_call($server, $action, $params, true);
    }
    return $resp;
}

// ── The parent service id lives in the "parent_service_id" custom field of THIS service ──
function _rh_hosting_customFieldId(int $packageId): ?int
{
    $id = Capsule::table('tblcustomfields')->where('type', 'product')->where('relid', $packageId)->where('fieldname', 'LIKE', '%parent_service_id%')->value('id');
    return $id ? (int) $id : null;
}

function _rh_hosting_parentServiceId(array $params): ?string
{
    $serviceId = (int) ($params['serviceid'] ?? 0);
    $value = null;
    if ($serviceId) {
        $fieldId = _rh_hosting_customFieldId((int) ($params['packageid'] ?? 0));
        if ($fieldId) {
            $value = Capsule::table('tblcustomfieldsvalues')->where('fieldid', $fieldId)->where('relid', $serviceId)->value('value');
        }
    }
    if (empty($value)) {
        $value = $params['customfields']['parent_service_id'] ?? null;
    }
    $value = trim((string) $value);
    return $value !== '' ? $value : null;
}

function _rh_hosting_saveParentServiceId(array $params, $parentServiceId): bool
{
    $fieldId = _rh_hosting_customFieldId((int) ($params['packageid'] ?? 0));
    if (!$fieldId) {
        return false;
    }
    Capsule::table('tblcustomfieldsvalues')->updateOrInsert(['fieldid' => $fieldId, 'relid' => (int) $params['serviceid']], ['value' => (string) $parentServiceId]);
    return true;
}

// ══════════════════════════════════════════════════════════════
// SERVER MODULE FUNCTIONS
// ══════════════════════════════════════════════════════════════
function rh_hosting_reseller_CreateAccount(array $params): string
{
    try {
        if (!isset($params['customfields']) || !array_key_exists('parent_service_id', $params['customfields'])) {
            return 'error|Setup Error: The "parent_service_id" custom field has not been created or assigned to this product in WHMCS setup.';
        }
        $server = _rh_hosting_getServer($params);
        $token  = _rh_hosting_getToken($server);
        $pid    = $params['configoption1'];
        $cycle  = $params['configoption2'] ?: ($params['billingcycle'] ?? 'monthly');

        if (!$pid)   return 'error|Parent Product PID not configured on server record.';
        if (!$token) return 'error|Could not authenticate reseller account with parent panel.';

        $resp = _rh_hosting_call($server, 'createService', ['serviceid' => $pid, 'domain' => $params['domain'], 'billingcycle' => $cycle], true, $token);

        if (($resp['status'] ?? '') === 'success') {
            $newId = $resp['serviceid'] ?? $resp['orderid'] ?? null;
            // UpdateClientProduct needs custom field IDs (not names), so the value is written directly.
            if ($newId && !_rh_hosting_saveParentServiceId($params, $newId)) {
                return 'error|Order placed at the parent (#' . $newId . ') but the "parent_service_id" custom field is not assigned to this product.';
            }
            return 'success';
        }
        if (($resp['status'] ?? '') === 'pending') {
            return 'error|Payment pending on parent panel. Order ID: ' . ($resp['orderid'] ?? '');
        }
        return 'error|' . ($resp['message'] ?? 'Unknown error from parent');
    } catch (\Exception $e) {
        return 'error|Exception: ' . $e->getMessage();
    }
}

function _rh_hosting_lifecycle(array $params, string $action): string
{
    try {
        $server    = _rh_hosting_getServer($params);
        $token     = _rh_hosting_getToken($server);
        $serviceid = _rh_hosting_parentServiceId($params);
        if (!$serviceid) return 'error|parent_service_id custom field not set on this service.';
        if (!$token)     return 'error|Could not authenticate with parent panel.';
        $resp = _rh_hosting_call($server, $action, ['service_id' => $serviceid], true, $token);
        return ($resp['status'] ?? '') === 'success' ? 'success' : 'error|' . ($resp['message'] ?? 'Failed');
    } catch (\Exception $e) {
        return 'error|' . $e->getMessage();
    }
}

function rh_hosting_reseller_SuspendAccount(array $params): string   { return _rh_hosting_lifecycle($params, 'suspendService'); }
function rh_hosting_reseller_UnsuspendAccount(array $params): string { return _rh_hosting_lifecycle($params, 'unsuspendService'); }
function rh_hosting_reseller_TerminateAccount(array $params): string { return _rh_hosting_lifecycle($params, 'terminateService'); }

function rh_hosting_reseller_ChangePackage(array $params): string
{
    try {
        $server    = _rh_hosting_getServer($params);
        $token     = _rh_hosting_getToken($server);
        $serviceid = _rh_hosting_parentServiceId($params);
        $newPid    = $params['configoption1'];
        if (!$serviceid || !$newPid) return 'error|parent_service_id or Parent PID missing.';
        if (!$token) return 'error|Could not authenticate.';
        $resp = _rh_hosting_call($server, 'upgradeService', ['serviceid' => $serviceid, 'newpid' => $newPid], true, $token);
        return ($resp['status'] ?? '') === 'success' ? 'success' : 'error|' . ($resp['message'] ?? 'Failed');
    } catch (\Exception $e) {
        return 'error|' . $e->getMessage();
    }
}

/** Hosting: control-panel password. VPS: root password. The parent decides which. */
function rh_hosting_reseller_ChangePassword(array $params): string
{
    try {
        $server    = _rh_hosting_getServer($params);
        $token     = _rh_hosting_getToken($server);
        $serviceid = _rh_hosting_parentServiceId($params);
        if (!$serviceid) return 'error|parent_service_id custom field not set.';
        if (!$token) return 'error|Could not authenticate.';

        $cap  = _rh_hosting_call($server, 'serviceCapabilities', ['service_id' => $serviceid], true, $token);
        $type = $cap['service_type'] ?? 'hosting';
        if ($type === 'license') {
            return 'error|Licences have no password.';
        }
        $resp = $type === 'vps'
            ? _rh_hosting_call($server, 'vpsPassword', ['service_id' => $serviceid, 'password' => $params['password']], true, $token)
            : _rh_hosting_call($server, 'changeServicePW', ['serviceid' => $serviceid, 'servicepassword' => $params['password']], true, $token);
        return ($resp['status'] ?? '') === 'success' ? 'success' : 'error|' . ($resp['message'] ?? 'Failed');
    } catch (\Exception $e) {
        return 'error|' . $e->getMessage();
    }
}

/**
 * Renew - called when the customer pays a renewal invoice on THIS WHMCS (see hooks.php) and by the admin button
 * "Renew" on the service page. The parent charges your wallet at your tier price and extends the service.
 * Safe to run twice: a service that is not due yet is not charged again.
 */
function rh_hosting_reseller_Renew(array $params): string
{
    try {
        $server    = _rh_hosting_getServer($params);
        $token     = _rh_hosting_getToken($server);
        $serviceid = _rh_hosting_parentServiceId($params);

        if (!$serviceid) return 'error|parent_service_id custom field not set on this service.';
        if (!$token)     return 'error|Could not authenticate with parent panel.';

        $resp = _rh_hosting_call($server, 'renewService', ['service_id' => $serviceid], true, $token);
        if (($resp['status'] ?? '') === 'success') {
            return 'success';                      // renewed, or already renewed (nothing charged)
        }
        return 'error|' . ($resp['message'] ?? 'Renewal failed at the parent panel.');
    } catch (\Exception $e) {
        return 'error|' . $e->getMessage();
    }
}

function rh_hosting_reseller_ServiceSingleSignOn(array $params): array
{
    try {
        $server = _rh_hosting_getServer($params);
        $token  = _rh_hosting_getToken($server);
        if (!$token) return ['success' => false, 'errorMessage' => 'Could not authenticate with parent panel.'];
        $resp = _rh_hosting_call($server, 'loginRealhost', [], true, $token);
        if (($resp['status'] ?? '') === 'success' && !empty($resp['url'])) {
            return ['success' => true, 'redirectTo' => $resp['url']];
        }
        return ['success' => false, 'errorMessage' => $resp['message'] ?? 'SSO failed'];
    } catch (\Exception $e) {
        return ['success' => false, 'errorMessage' => $e->getMessage()];
    }
}

function rh_hosting_reseller_TestConnection(array $params): array
{
    try {
        $server  = _rh_hosting_getServer($params);
        $payload = ['email' => $server['admin_email']];
        if (!empty($server['admin_pass'])) {
            $payload['password'] = $server['admin_pass'];
        }
        $resp = _rh_hosting_call($server, 'auth', $payload, false);
        if (($resp['status'] ?? '') === 'success') {
            _rh_hosting_cacheProducts($server);
            return ['success' => true, 'error' => ''];
        }
        return ['success' => false, 'error' => $resp['message'] ?? 'Ping failed'];
    } catch (\Exception $e) {
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

// ══════════════════════════════════════════════════════════════
// VPS / LICENCE AJAX (assets/rhsr.js -> client area AND admin service page)
// ══════════════════════════════════════════════════════════════
/** op sent by the browser => [parent API action, allowed parameters, capability that must be enabled] */
function _rh_hosting_opMap(): array
{
    return [
        'vps' => [
            'info' => ['vpsInfo', [], 'info'], 'power' => ['vpsPower', ['op'], 'power'], 'snapshots' => ['vpsSnapshots', [], 'snapshots'],
            'snapshot_create' => ['vpsSnapshotCreate', ['name', 'description'], 'snapshots'], 'snapshot_delete' => ['vpsSnapshotDelete', ['snapshotId'], 'snapshots'],
            'snapshot_rollback' => ['vpsSnapshotRollback', ['snapshotId'], 'snapshots'], 'rename' => ['vpsRename', ['name'], 'rename'],
            'images' => ['vpsImages', [], 'rebuild'], 'rebuild' => ['vpsRebuild', ['imageId'], 'rebuild'], 'rescue' => ['vpsRescue', [], 'rescue'],
            'password' => ['vpsPassword', ['password'], 'password'],
        ],
        'license' => [
            'info' => ['licenseInfo', [], 'info'], 'help' => ['licenseHelp', [], 'help'], 'changeip' => ['licenseChangeIp', ['ip'], 'changeip'],
        ],
    ];
}

function _rh_hosting_json(array $data, int $code = 200): void
{
    while (ob_get_level()) {
        ob_end_clean();
    }
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

/** Handles one AJAX operation for the current service, then exits. The parent service id is NEVER taken from the request. */
function _rh_hosting_handleAjax(array $params): void
{
    $op = (string) ($_POST['rh_op'] ?? '');
    $parentServiceId = _rh_hosting_parentServiceId($params);
    if (!$parentServiceId) {
        _rh_hosting_json(['status' => 'error', 'message' => 'This service is not linked yet.'], 409);
    }
    $server = _rh_hosting_getServer($params);
    $cap  = _rh_hosting_authedCall($server, 'serviceCapabilities', ['service_id' => $parentServiceId]);
    $type = $cap['service_type'] ?? '';
    $map  = _rh_hosting_opMap();
    if (!isset($map[$type][$op])) {
        _rh_hosting_json(['status' => 'error', 'message' => 'This action is not available for this service.'], 403);
    }
    list($action, $allowed, $needCap) = $map[$type][$op];
    if (!in_array($needCap, (array) ($cap['capabilities'] ?? []), true)) {
        _rh_hosting_json(['status' => 'error', 'message' => 'This action is not available for this service.'], 403);
    }
    $args = ['service_id' => $parentServiceId];
    foreach ($allowed as $name) {
        if (isset($_POST[$name])) {
            $args[$name] = (string) $_POST[$name];
        }
    }
    _rh_hosting_json(_rh_hosting_authedCall($server, $action, $args) ?: ['status' => 'error', 'message' => 'No answer from the server.']);
}

function _rh_hosting_capsFor(array $params, ?string $parentServiceId): array
{
    $none = ['type' => 'hosting', 'caps' => []];
    if (!$parentServiceId) {
        return $none;
    }
    $cap = _rh_hosting_authedCall(_rh_hosting_getServer($params), 'serviceCapabilities', ['service_id' => $parentServiceId]);
    if (($cap['status'] ?? '') !== 'success') {
        return $none;
    }
    return ['type' => (string) ($cap['service_type'] ?? 'hosting'), 'caps' => array_fill_keys((array) ($cap['capabilities'] ?? []), true)];
}

// ══════════════════════════════════════════════════════════════
// ADMIN SERVICE PAGE
// ══════════════════════════════════════════════════════════════
function rh_hosting_reseller_AdminServicesTabFields(array $params): array
{
    $parentServiceId = _rh_hosting_parentServiceId($params);
    $server = _rh_hosting_getServer($params);
    $token  = _rh_hosting_getToken($server);

    if (!$token || !$parentServiceId) {
        return ['Parent Info' => 'parent_service_id custom field not set or auth failed. (Value found: ' . htmlspecialchars($parentServiceId ?: 'None') . ')'];
    }
    // The same function answers the admin page's AJAX calls (the admin is logged in, WHMCS has checked the token).
    if (!empty($_POST['rh_op'])) {
        _rh_hosting_handleAjax($params);
    }

    $resp = _rh_hosting_authedCall($server, 'getServiceDetails', ['serviceid' => $parentServiceId]);
    $svc  = $resp['service'] ?? null;
    if (!$svc) {
        return ['Parent Info' => 'Could not load service ID #' . htmlspecialchars($parentServiceId) . ' from parent panel.'];
    }

    $fields = array_map(function ($v) { return htmlspecialchars((string) $v); }, [
        'Parent Service ID' => $svc['id'] ?? $parentServiceId, 'Parent Type' => strtoupper($svc['service_type'] ?? 'HOSTING'),
        'Parent Group' => $svc['groupname'] ?? '—', 'Parent Domain' => $svc['domain'] ?? '—', 'Parent Username' => $svc['username'] ?? '—',
        'Parent Password' => $svc['password'] ?? '—', 'Parent Status' => $svc['status'] ?? '—', 'Parent Package' => $svc['name'] ?? '—',
        'Parent Next Due' => $svc['nextduedate'] ?? '—',
    ]);

    $type = strtolower((string) ($svc['service_type'] ?? 'hosting'));
    if (in_array($type, ['vps', 'license'], true)) {
        $caps = _rh_hosting_capsFor($params, $parentServiceId);
        $fields['Manage ' . ($type === 'vps' ? 'VPS' : 'Licence')] = _rh_hosting_adminPanel($type, array_keys($caps['caps']));
    }
    return $fields;
}

function _rh_hosting_adminPanel(string $type, array $caps): string
{
    $assets = '../modules/servers/rh_hosting_reseller/assets/';
    $token  = function_exists('generate_token') ? generate_token('plain') : '';
    return '<link rel="stylesheet" href="' . $assets . 'rhsr.css?v=2">'
        . '<div class="rhsr rhsr-admin" data-type="' . $type . '" data-ajax="' . htmlspecialchars($_SERVER['REQUEST_URI'] ?? '') . '" data-token="' . htmlspecialchars($token) . '" data-caps="' . htmlspecialchars(implode(',', $caps)) . '"><div class="rhsr-loading">Loading…</div></div>'
        . '<script src="' . $assets . 'rhsr.js?v=2"></script>';
}

function rh_hosting_reseller_AdminCustomButtonArray(): array
{
    return ['Sync From Parent' => 'SyncFromParent', 'Renew At Parent' => 'Renew'];
}

/** Pulls IP / username from the parent into this WHMCS service (fixes drift after changes at the parent). */
function rh_hosting_reseller_SyncFromParent(array $params): string
{
    try {
        $parentServiceId = _rh_hosting_parentServiceId($params);
        if (!$parentServiceId) return 'parent_service_id custom field not set.';
        $resp = _rh_hosting_authedCall(_rh_hosting_getServer($params), 'getServiceDetails', ['serviceid' => $parentServiceId]);
        $svc = $resp['service'] ?? null;
        if (!$svc) return $resp['message'] ?? 'Could not load the service from the parent.';
        $update = [];
        if (!empty($svc['serverip']) && ($svc['service_type'] ?? '') !== 'license') $update['dedicatedip'] = $svc['serverip'];
        if (!empty($svc['username'])) $update['username'] = $svc['username'];
        if ($update) {
            Capsule::table('tblhosting')->where('id', $params['serviceid'])->update($update);
        }
        return 'success';
    } catch (\Exception $e) {
        return $e->getMessage();
    }
}

// ══════════════════════════════════════════════════════════════
// CLIENT AREA
// ══════════════════════════════════════════════════════════════
function rh_hosting_reseller_ClientArea(array $params): array
{
    $err = function (string $message) {
        return ['templatefile' => 'templates/error', 'vars' => ['error' => $message, 'rhAssets' => rtrim((string) \WHMCS\Config\Setting::getValue('SystemURL'), '/') . '/modules/servers/rh_hosting_reseller/assets/']];
    };

    $parentServiceId = _rh_hosting_parentServiceId($params);
    $server = _rh_hosting_getServer($params);
    $token  = _rh_hosting_getToken($server);

    if (!$token) return $err('Could not authenticate with the master server. Please contact support.');
    if (!$parentServiceId) return $err('This service is not linked to a parent account. Please contact support.');

    // AJAX from the VPS / licence screens (WHMCS has verified the CSRF token and that the service belongs to the logged-in client)
    if (!empty($_POST['rh_op'])) {
        _rh_hosting_handleAjax($params);
    }

    $resp = _rh_hosting_authedCall($server, 'getServiceDetails', ['serviceid' => $parentServiceId]);
    $svc  = $resp['service'] ?? null;
    if (!$svc) return $err('Could not load service details from the server. Please try again shortly.');

    $serviceType = strtolower(trim($svc['service_type'] ?? ($resp['service_type'] ?? 'hosting')));
    $templates = ['hosting' => 'templates/hosting', 'vps' => 'templates/vps', 'license' => 'templates/license'];
    $typeLabels = ['hosting' => 'Hosting Account', 'vps' => 'Virtual Private Server', 'license' => 'License'];

    $accountStatus = (string) ($svc['status'] ?? 'Unknown');
    $diskUsage = (float) ($svc['diskusage'] ?? 0); $diskLimit = (float) ($svc['disklimit'] ?? 0);
    $bwUsage   = (float) ($svc['bwusage'] ?? 0);   $bwLimit   = (float) ($svc['bwlimit'] ?? 0);
    $hostname  = $svc['serverhostname'] ?? '';

    $vars = [
        'parentService' => $svc, 'service_type' => $serviceType, 'serviceTypeLabel' => $typeLabels[$serviceType] ?? 'Service',
        'serviceName' => $params['packagename'] ?? ($svc['name'] ?? ($typeLabels[$serviceType] ?? 'Service')),
        'serviceBillingCycle' => !empty($params['billingcycle']) ? ucfirst($params['billingcycle']) : 'N/A',
        'serviceRegDate' => $params['regdate'] ?? ($svc['regdate'] ?? 'N/A'), 'serviceNextDueDate' => $params['nextduedate'] ?? ($svc['nextduedate'] ?? 'N/A'),
        'serviceNotes' => $svc['notes'] ?? '',
        'serviceDomain' => htmlspecialchars($params['domain'] ?? '', ENT_QUOTES), 'serviceUsername' => htmlspecialchars($svc['username'] ?? '', ENT_QUOTES),
        'servicePassword' => htmlspecialchars($svc['password'] ?? '', ENT_QUOTES), 'serverIp' => htmlspecialchars($svc['serverip'] ?? '', ENT_QUOTES),
        'serverHostname' => htmlspecialchars($hostname, ENT_QUOTES),
        'accountStatus' => $accountStatus, 'accountActive' => strtolower($accountStatus) === 'active',
        'diskusage' => $diskUsage, 'disklimit' => $diskLimit, 'diskPercent' => $diskLimit > 0 ? (int) min(100, round(($diskUsage / $diskLimit) * 100)) : null,
        'bwusage' => $bwUsage, 'bwlimit' => $bwLimit, 'bwPercent' => $bwLimit > 0 ? (int) min(100, round(($bwUsage / $bwLimit) * 100)) : null,
        'ns1' => $svc['ns1'] ?? '', 'ns2' => $svc['ns2'] ?? '', 'licensekey' => $svc['licensekey'] ?? '',
        'cpanelUrl' => $hostname ? 'https://' . $hostname . ':2083/login/' : '', 'whmUrl' => $hostname ? 'https://' . $hostname . ':2087/login/' : '',
        'isReseller' => (strtolower($svc['hostingtype'] ?? '') === 'reseller') || (stripos($svc['groupname'] ?? '', 'reseller') !== false),
        'rhAssets' => rtrim((string) \WHMCS\Config\Setting::getValue('SystemURL'), '/') . '/modules/servers/rh_hosting_reseller/assets/',
        'rhAjaxUrl' => 'clientarea.php?action=productdetails&id=' . (int) $params['serviceid'],
        'rhCsrf' => function_exists('generate_token') ? generate_token('plain') : '',
    ];

    if (in_array($serviceType, ['vps', 'license'], true)) {
        $c = _rh_hosting_capsFor($params, $parentServiceId);
        $vars['caps'] = $c['caps'];
        $vars['capsCsv'] = implode(',', array_keys($c['caps']));
    }
    return ['templatefile' => $templates[$serviceType] ?? 'templates/default', 'vars' => $vars];
}
