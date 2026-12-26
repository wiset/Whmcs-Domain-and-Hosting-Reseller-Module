<?php
/**
 * RH Domain Reseller — Admin Homepage Balance Widget
 * Path: /modules/registrars/rh_domain_reseller/hooks.php
 */

if (!defined('WHMCS')) {
    die('Direct access not permitted');
}

use WHMCS\Module\AbstractWidget;

class RHResellerBalanceWidget extends AbstractWidget
{
    protected $title = 'RH Reseller Account Balance';
    protected $description = 'Live wallet balance of your reseller account at the parent panel.';
    protected $weight = 150;
    protected $columns = 1;
    protected $cache = true;          // one parent call every couple of minutes instead of every page view
    protected $cacheExpiry = 120;

    public function getData()
    {
        $helperPath = ROOTDIR . '/modules/registrars/rh_domain_reseller/helpers.php';
        if (file_exists($helperPath)) {
            require_once $helperPath;
        }
        if (!function_exists('_rh_domain_authed')) {
            return [];
        }

        try {
            $conf   = _rh_domain_conf();
            $resp   = _rh_domain_authed('getClientSummary');
            $client = $resp['client'] ?? null;
            if (!$client) {
                return ['error' => $resp['message'] ?? 'Could not reach the parent panel.'];
            }
            // the parent dashboard lives next to the API: .../modules/addons/rh_reseller_parent/api.php -> site root
            $root = preg_replace('#/modules/addons/.*$#', '', $conf['api_url']);

            return [
                'balance'      => (float) ($client['credit'] ?? 0.00),
                'currencyCode' => $client['currency_code'] ?? 'USD',
                'clientName'   => trim(($client['firstname'] ?? '') . ' ' . ($client['lastname'] ?? '')) ?: 'Reseller Account',
                'clientStatus' => ucfirst($client['status'] ?? 'Active'),
                'low'          => (float) (($conf['low_balance'] ?? '') !== '' ? $conf['low_balance'] : 10),
                'fundUrl'      => rtrim($root, '/') . '/clientarea.php?action=addfunds',
                'dashUrl'      => rtrim($root, '/') . '/index.php?m=rh_reseller_parent',
            ];
        } catch (\Exception $e) {
            return ['error' => $e->getMessage()];
        }
    }

    public function generateOutput($vars)
    {
        if (!empty($vars['error']) || !isset($vars['balance'])) {
            return '<div class="widget-content-padded" style="padding:15px;color:#a94442;">⚠ ' . htmlspecialchars($vars['error'] ?? 'Parent panel not configured.') . '</div>';
        }
        $balance = (float) $vars['balance'];
        $low = (float) $vars['low'];
        $state = $balance <= 0 ? 'danger' : ($balance < $low ? 'warning' : 'success');
        $color = ['danger' => '#c9302c', 'warning' => '#d97706', 'success' => '#16a34a'][$state];
        $note = $state === 'danger' ? 'Empty - new orders will be refused.' : ($state === 'warning' ? 'Running low - top up soon.' : 'Healthy.');

        return '
        <div class="widget-content-padded" style="padding:15px;">
            <div style="font-size:12px;font-weight:600;text-transform:uppercase;color:#666;margin-bottom:5px;">Parent Reseller Balance</div>
            <div style="font-size:24px;font-weight:bold;color:' . $color . ';margin-bottom:4px;">' . htmlspecialchars($vars['currencyCode']) . ' ' . number_format($balance, 2) . '</div>
            <div style="font-size:12px;color:#666;margin-bottom:10px;">' . htmlspecialchars($note) . '</div>
            <div style="font-size:11px;color:#888;margin-bottom:10px;"><span class="label label-' . $state . '">' . htmlspecialchars($vars['clientStatus']) . '</span> &bull; ' . htmlspecialchars($vars['clientName']) . '</div>
            <a class="btn btn-xs btn-success" href="' . htmlspecialchars($vars['fundUrl']) . '" target="_blank" rel="noopener">Fund wallet</a>
            <a class="btn btn-xs btn-default" href="' . htmlspecialchars($vars['dashUrl']) . '" target="_blank" rel="noopener">Reseller dashboard</a>
        </div>';
    }
}

add_hook('AdminHomeWidgets', 1, function () {
    return new RHResellerBalanceWidget();
});
