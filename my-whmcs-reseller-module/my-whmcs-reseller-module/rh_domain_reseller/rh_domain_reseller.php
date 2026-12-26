<?php
/**
 * RH Domain Reseller — WHMCS Registrar Module (v2.0.0)
 * ─────────────────────────────────────────────
 * Install on CHILD WHMCS
 * Path: /modules/registrars/rh_domain_reseller/rh_domain_reseller.php
 *
 * Domains are registered, renewed and managed at the parent reseller panel through its API and paid from your prepaid
 * wallet there. Requires parent module rh_reseller_parent 2.3.1 or newer (domain-name lookups and registrar lock).
 */

if (!defined('WHMCS')) die('Direct access not permitted');
require_once __DIR__ . '/helpers.php';

use WHMCS\Domain\TopLevel\ImportItem;
use WHMCS\Results\ResultsList;

// ── Module config (shown in Setup > Domain Registrars) ────────
function rh_domain_reseller_getConfigArray(): array
{
    return [
        'FriendlyName' => ['Type' => 'System', 'Value' => 'RH Domain Reseller'],
        'api_url' => [
            'FriendlyName' => 'Parent API URL', 'Type' => 'text', 'Size' => 100,
            'Default'      => 'https://realhostpro.com/modules/addons/rh_reseller_parent/api.php',
            'Description'  => 'Full URL to the parent panel API endpoint (shown in your Reseller Dashboard).',
        ],
        'api_key' => [
            'FriendlyName' => 'Child API Key', 'Type' => 'password', 'Size' => 64,
            'Description'  => 'Your API key from the Reseller Dashboard.',
        ],
        'admin_email' => [
            'FriendlyName' => 'Reseller Account Email', 'Type' => 'text', 'Size' => 100,
            'Description'  => 'The email of your reseller account on the parent panel.',
        ],
        'admin_password' => [
            'FriendlyName' => 'Reseller Account Password (optional)', 'Type' => 'password', 'Size' => 100,
            'Description'  => 'Not needed for approved resellers - the email and API key are enough. Leave empty.',
        ],
        'default_ns1' => ['FriendlyName' => 'Default Nameserver 1', 'Type' => 'text', 'Size' => 100, 'Default' => 'ns1.realhostpro.com'],
        'default_ns2' => ['FriendlyName' => 'Default Nameserver 2', 'Type' => 'text', 'Size' => 100, 'Default' => 'ns2.realhostpro.com'],
        'low_balance' => [
            'FriendlyName' => 'Low Balance Warning', 'Type' => 'text', 'Size' => 10, 'Default' => '10',
            'Description'  => 'The admin home widget turns red when your parent wallet falls below this amount.',
        ],
    ];
}

// ══════════════════════════════════════════════════════════════
// REGISTRAR MODULE FUNCTIONS
// ══════════════════════════════════════════════════════════════

function rh_domain_reseller_RegisterDomain(array $params): array
{
    try {
        $conf = _rh_domain_conf();
        $ns = implode(',', array_filter([
            $params['ns1'] ?? '' ?: ($conf['default_ns1'] ?? ''),
            $params['ns2'] ?? '' ?: ($conf['default_ns2'] ?? ''),
            $params['ns3'] ?? '', $params['ns4'] ?? '', $params['ns5'] ?? '',
        ]));

        // The registrant is your reseller account profile at the parent, so customer details are not sent.
        $resp = _rh_domain_authed('createDomain', [
            'domain'      => _rh_domain_name($params),
            'years'       => (int) $params['regperiod'],
            'nameservers' => $ns,
            'noemail'     => 1,
        ]);
        return ($resp['status'] ?? '') === 'success' ? ['success' => true] : _rh_domain_error($resp['message'] ?? 'Registration failed');
    } catch (\Exception $e) {
        logModuleCall('rh_domain_reseller', 'RegisterDomain_Error', $params, $e->getMessage());
        return _rh_domain_error($e->getMessage());
    }
}

function rh_domain_reseller_TransferDomain(array $params): array
{
    try {
        $resp = _rh_domain_authed('transferDomain', [
            'domain' => _rh_domain_name($params),
            'epp'    => $params['eppcode'] ?? '',
            'years'  => (int) ($params['regperiod'] ?? 1),
            'noemail' => 1,
        ]);
        return ($resp['status'] ?? '') === 'success' ? ['success' => true] : _rh_domain_error($resp['message'] ?? 'Transfer failed');
    } catch (\Exception $e) {
        return _rh_domain_error($e->getMessage());
    }
}

function rh_domain_reseller_RenewDomain(array $params): array
{
    try {
        // The parent looks the domain up by name - no need to download and search the whole domain list.
        $resp = _rh_domain_authed('renewDomain', ['domain' => _rh_domain_name($params), 'years' => (int) $params['regperiod']]);
        return ($resp['status'] ?? '') === 'success' ? ['success' => true] : _rh_domain_error($resp['message'] ?? 'Renewal failed');
    } catch (\Exception $e) {
        return _rh_domain_error($e->getMessage());
    }
}

function rh_domain_reseller_GetNameservers(array $params): array
{
    try {
        $resp = _rh_domain_authed('getNameservers', ['domain' => _rh_domain_name($params)]);
        if (($resp['status'] ?? '') !== 'success') {
            return _rh_domain_error($resp['message'] ?? 'Could not fetch nameservers.');
        }
        $out = [];
        for ($i = 1; $i <= 5; $i++) {
            $out['ns' . $i] = $resp['ns' . $i] ?? '';
        }
        return $out;
    } catch (\Exception $e) {
        return _rh_domain_error($e->getMessage());
    }
}

function rh_domain_reseller_SaveNameservers(array $params): array
{
    try {
        $call = ['domain' => _rh_domain_name($params)];
        for ($i = 1; $i <= 5; $i++) {
            if (!empty($params['ns' . $i])) {
                $call['ns' . $i] = $params['ns' . $i];
            }
        }
        $resp = _rh_domain_authed('changeNSDomain', $call);
        return ($resp['status'] ?? '') === 'success' ? ['success' => true] : _rh_domain_error($resp['message'] ?? 'Nameserver update failed');
    } catch (\Exception $e) {
        return _rh_domain_error($e->getMessage());
    }
}

function rh_domain_reseller_GetRegistrarLock(array $params): string
{
    try {
        $resp = _rh_domain_authed('getDomainLock', ['domain' => _rh_domain_name($params)]);
        return (($resp['status'] ?? '') === 'success' && !empty($resp['locked'])) ? 'locked' : 'unlocked';
    } catch (\Exception $e) {
        return 'unlocked';
    }
}

function rh_domain_reseller_SaveRegistrarLock(array $params): array
{
    try {
        $resp = _rh_domain_authed('setDomainLock', ['domain' => _rh_domain_name($params), 'lock' => !empty($params['lockenabled']) && $params['lockenabled'] !== 'unlocked' ? 'on' : 'off']);
        return ($resp['status'] ?? '') === 'success' ? ['success' => true] : _rh_domain_error($resp['message'] ?? 'Lock update failed');
    } catch (\Exception $e) {
        return _rh_domain_error($e->getMessage());
    }
}

function rh_domain_reseller_GetDNS(array $params): array
{
    try {
        $resp = _rh_domain_authed('getDNSRecords', ['domain' => _rh_domain_name($params)]);
        if (($resp['status'] ?? '') !== 'success') {
            return _rh_domain_error($resp['message'] ?? 'Could not load DNS records.');
        }
        $dns = [];
        foreach (($resp['records'] ?? []) as $rec) {
            $dns[] = [
                'hostname' => $rec['hostname'] ?? '',
                'type'     => $rec['type'] ?? 'A',
                'address'  => $rec['address'] ?? ($rec['value'] ?? ''),
                'priority' => $rec['priority'] ?? '',
            ];
        }
        return $dns;
    } catch (\Exception $e) {
        return _rh_domain_error($e->getMessage());
    }
}

function rh_domain_reseller_SaveDNS(array $params): array
{
    try {
        $records = [];
        foreach (($params['dnsrecords'] ?? []) as $rec) {
            if (($rec['hostname'] ?? '') === '' && ($rec['address'] ?? '') === '') {
                continue;                                  // WHMCS sends empty spare rows
            }
            $records[] = [
                'hostname' => $rec['hostname'] ?? '',
                'type'     => $rec['type'] ?? 'A',
                'value'    => $rec['address'] ?? '',
                'priority' => $rec['priority'] ?? '',
            ];
        }
        $resp = _rh_domain_authed('saveDNSRecords', ['domain' => _rh_domain_name($params), 'records' => json_encode($records)]);
        return ($resp['status'] ?? '') === 'success' ? ['success' => true] : _rh_domain_error($resp['message'] ?? 'DNS save failed');
    } catch (\Exception $e) {
        return _rh_domain_error($e->getMessage());
    }
}

function rh_domain_reseller_GetEPPCode(array $params): array
{
    try {
        $resp = _rh_domain_authed('getDomainEPP', ['domain' => _rh_domain_name($params)]);
        return ($resp['status'] ?? '') === 'success' ? ['eppcode' => $resp['eppcode'] ?? ''] : _rh_domain_error($resp['message'] ?? 'EPP fetch failed');
    } catch (\Exception $e) {
        return _rh_domain_error($e->getMessage());
    }
}

// ── Domain synchronisation (cron) ─────────────────────────────
/** Finds one domain at the parent by exact name (the parent filters by name, so this is one small call). */
function _rh_domain_find(string $domain): ?array
{
    $resp = _rh_domain_authed('getMyDomains', ['domain' => $domain, 'limit' => 5]);
    foreach (($resp['domains'] ?? []) as $d) {
        if (strtolower($d['domainname'] ?? '') === strtolower($domain)) {
            return $d;
        }
    }
    return null;
}

function rh_domain_reseller_Sync(array $params): array
{
    try {
        $d = _rh_domain_find((string) $params['domain']);
        if (!$d) {
            return ['error' => 'Domain not found on parent panel'];
        }
        $status = strtolower($d['status'] ?? '');
        return [
            'active'          => $status === 'active',
            'cancelled'       => in_array($status, ['cancelled', 'terminated'], true),
            'transferredAway' => $status === 'transferred away',
            'expirydate'      => !empty($d['expirydate']) && $d['expirydate'] !== '0000-00-00' ? $d['expirydate'] : null,
        ];
    } catch (\Exception $e) {
        return ['error' => $e->getMessage()];
    }
}

function rh_domain_reseller_TransferSync(array $params): array
{
    try {
        $d = _rh_domain_find((string) $params['domain']);
        if ($d && strtolower($d['status'] ?? '') === 'active') {
            return ['completed' => true, 'expirydate' => $d['expirydate'] ?? null];
        }
        if ($d && in_array(strtolower($d['status'] ?? ''), ['cancelled', 'terminated', 'fraud'], true)) {
            return ['failed' => true, 'reason' => 'The transfer was cancelled at the parent panel.'];
        }
        return ['completed' => false];
    } catch (\Exception $e) {
        return ['error' => $e->getMessage()];
    }
}

// ── WHOIS contact details ─────────────────────────────────────
// Registrations use the profile of your reseller account at the parent, so that is what is shown. Saving is refused:
// the parent's updateContactDetails changes the reseller's OWN profile, and customer edits must never overwrite it.
function rh_domain_reseller_GetContactDetails(array $params): array
{
    try {
        $resp = _rh_domain_authed('getClientSummary');
        $c = $resp['client'] ?? [];
        return ['Registrant' => [
            'First Name' => $c['firstname'] ?? '', 'Last Name' => $c['lastname'] ?? '', 'Company Name' => $c['companyname'] ?? '',
            'Email Address' => $c['email'] ?? '', 'Address 1' => $c['address1'] ?? '', 'Address 2' => $c['address2'] ?? '',
            'City' => $c['city'] ?? '', 'State' => $c['state'] ?? '', 'Postcode' => $c['postcode'] ?? '', 'Country' => $c['country'] ?? '',
            'Phone Number' => $c['phonenumber'] ?? '',
        ]];
    } catch (\Exception $e) {
        return [];
    }
}

function rh_domain_reseller_SaveContactDetails(array $params): array
{
    return _rh_domain_error('Contact details of this domain are managed by your reseller account at the parent panel and cannot be edited here. Update your reseller profile in the Reseller Dashboard instead.');
}

// ── Domain lookup + TLD price import ──────────────────────────
function rh_domain_reseller_CheckAvailability(array $params): ResultsList
{
    $results = new ResultsList();
    try {
        foreach ($params['domains'] ?? [] as $domainObj) {
            $sld = $domainObj->getSld();
            $tld = $domainObj->getTld();
            $resp = _rh_domain_authed('searchDomain', ['domain' => $sld . '.' . $tld]);

            $result = new \WHMCS\Domain\Registrar\SearchResult($sld, $tld);
            if (($resp['status'] ?? '') === 'error') {
                $result->setStatus(\WHMCS\Domain\Registrar\SearchResult::STATUS_UNKNOWN);
            } else {
                $result->setStatus(($resp['available'] ?? false)
                    ? \WHMCS\Domain\Registrar\SearchResult::STATUS_NOT_REGISTERED
                    : \WHMCS\Domain\Registrar\SearchResult::STATUS_REGISTERED);
            }
            $results->append($result);
        }
    } catch (\Exception $e) {
        // return what we have
    }
    return $results;
}

function rh_domain_reseller_GetTLDPricing(array $params): ResultsList
{
    $results = new ResultsList();
    try {
        $resp    = _rh_domain_authed('domainPricing', ['currencyid' => $params['currencyId'] ?? 1]);
        $pricing = $resp['pricing'] ?? $resp['tlds'] ?? [];
        $currencyCode = $resp['currency']['code'] ?? 'USD';

        foreach ($pricing as $tld => $d) {
            $item = (new ImportItem())
                ->setExtension('.' . ltrim($tld, '.'))
                ->setMinYears(1)->setMaxYears(10)
                ->setRegisterPrice((float) ($d['register']['1'] ?? $d['register'][1] ?? 0))
                ->setRenewPrice((float) ($d['renew']['1'] ?? $d['renew'][1] ?? 0))
                ->setTransferPrice((float) ($d['transfer']['1'] ?? $d['transfer'][1] ?? 0))
                ->setCurrency($currencyCode);
            $results->append($item);
        }
    } catch (\Exception $e) {
        logModuleCall('rh_domain_reseller', 'GetTLDPricing_Error', $params, $e->getMessage());
    }
    return $results;
}
