<?php
/**
 * RH Hosting Reseller - hooks
 * Path: /modules/servers/rh_hosting_reseller/hooks.php
 *
 * When a customer pays a renewal invoice for one of these services on THIS WHMCS, the service is renewed at the parent
 * (wallet charged at your tier price). If the parent cannot renew it - most often an empty wallet - the admins are
 * e-mailed, because the customer has already paid.
 */

if (!defined('WHMCS')) {
    die('Direct access not permitted');
}

use WHMCS\Database\Capsule;

add_hook('ServiceRecurringCompleted', 1, function ($vars) {
    $serviceId = (int) ($vars['serviceid'] ?? 0);
    if (!$serviceId) {
        return;
    }
    try {
        $svc = Capsule::table('tblhosting as h')->join('tblproducts as p', 'p.id', '=', 'h.packageid')
            ->where('h.id', $serviceId)->where('p.servertype', 'rh_hosting_reseller')->first(['h.id', 'h.userid', 'h.domain']);
        if (!$svc) {
            return;                                           // not one of ours
        }
        $module = new \WHMCS\Module\Server();
        if (!$module->loadByServiceID($serviceId)) {
            return;
        }
        $result = $module->call('Renew');
        if ($result === 'success') {
            logActivity('RH Hosting Reseller: service #' . $serviceId . ' renewed at the parent.', (int) $svc->userid);
            return;
        }
        $why = is_scalar($result) ? (string) $result : json_encode($result);
        logActivity('RH Hosting Reseller: renewal at the parent FAILED for service #' . $serviceId . ' - ' . $why, (int) $svc->userid);
        localAPI('SendAdminEmail', [
            'customsubject' => 'Renewal failed at parent: service #' . $serviceId,
            'custommessage' => '<p>Service #' . $serviceId . ' (' . htmlspecialchars((string) $svc->domain) . ') was paid by the customer but could not be renewed at the parent panel.</p><p>' . htmlspecialchars($why) . '</p><p>Top up your parent wallet if the balance is low, then use <strong>Renew At Parent</strong> on the service page.</p>',
            'type'          => 'system',
        ]);
    } catch (\Throwable $e) {
        logActivity('RH Hosting Reseller: renewal hook error for service #' . $serviceId . ' - ' . $e->getMessage());
    }
});
