{* Web hosting: details, login credentials, nameservers, resource usage, control-panel links. *}
<link rel="stylesheet" href="{$rhAssets|escape}rhsr.css?v=2">
<div class="rhsr-wrap">

    <section class="rhsr-card">
        <div class="rhsr-spechead"><h3 style="margin:0">{$serviceName|escape}</h3>
            <span class="rhsr-badge {if $accountActive}rhsr-ok{else}rhsr-warn{/if}">{$accountStatus|escape}</span></div>
        <dl class="rhsr-dl">
            <div><dt>Domain</dt><dd>{$serviceDomain}</dd></div>
            <div><dt>Billing cycle</dt><dd>{$serviceBillingCycle|escape}</dd></div>
            <div><dt>Registered</dt><dd>{$serviceRegDate|escape}</dd></div>
            <div><dt>Next due</dt><dd>{$serviceNextDueDate|escape}</dd></div>
        </dl>
        {if $serviceNotes}<p class="rhsr-muted">{$serviceNotes|escape|nl2br}</p>{/if}
    </section>

    <section class="rhsr-card">
        <h3>Account login</h3>
        <div class="rhsr-grid">
            <div class="rhsr-field"><label>Username</label>
                <div class="rhsr-copy"><input type="text" id="rhsr-user" readonly value="{$serviceUsername}"><button type="button" class="rhsr-btn rhsr-small" data-rhsr-copy="#rhsr-user">Copy</button></div></div>
            <div class="rhsr-field"><label>Password</label>
                <div class="rhsr-copy"><input type="password" id="rhsr-pass" readonly autocomplete="off" value="{$servicePassword}">
                    <button type="button" class="rhsr-btn rhsr-small" data-rhsr-toggle="#rhsr-pass">Show</button>
                    <button type="button" class="rhsr-btn rhsr-small" data-rhsr-copy="#rhsr-pass">Copy</button></div></div>
            {if $serverIp}<div class="rhsr-field"><label>Server IP</label>
                <div class="rhsr-copy"><input type="text" id="rhsr-ip" readonly value="{$serverIp}"><button type="button" class="rhsr-btn rhsr-small" data-rhsr-copy="#rhsr-ip">Copy</button></div></div>{/if}
            {if $serverHostname}<div class="rhsr-field"><label>Server hostname</label>
                <div class="rhsr-copy"><input type="text" id="rhsr-host" readonly value="{$serverHostname}"><button type="button" class="rhsr-btn rhsr-small" data-rhsr-copy="#rhsr-host">Copy</button></div></div>{/if}
        </div>
        {if $cpanelUrl || $whmUrl}
            <div class="rhsr-row" style="margin-top:14px">
                {if $cpanelUrl}<a class="rhsr-btn rhsr-primary" href="{$cpanelUrl|escape}" target="_blank" rel="noopener">Open cPanel</a>{/if}
                {if $isReseller && $whmUrl}<a class="rhsr-btn" href="{$whmUrl|escape}" target="_blank" rel="noopener">Open WHM</a>{/if}
            </div>
        {/if}
    </section>

    {if $ns1 || $ns2}
    <section class="rhsr-card">
        <h3>Nameservers</h3>
        <p class="rhsr-muted">Point your domain to these nameservers.</p>
        <div class="rhsr-grid">
            {if $ns1}<div class="rhsr-field"><label>Nameserver 1</label><div class="rhsr-copy"><input type="text" id="rhsr-ns1" readonly value="{$ns1|escape}"><button type="button" class="rhsr-btn rhsr-small" data-rhsr-copy="#rhsr-ns1">Copy</button></div></div>{/if}
            {if $ns2}<div class="rhsr-field"><label>Nameserver 2</label><div class="rhsr-copy"><input type="text" id="rhsr-ns2" readonly value="{$ns2|escape}"><button type="button" class="rhsr-btn rhsr-small" data-rhsr-copy="#rhsr-ns2">Copy</button></div></div>{/if}
        </div>
    </section>
    {/if}

    {if $diskPercent !== null || $bwPercent !== null}
    <section class="rhsr-card">
        <h3>Resource usage</h3>
        {if $diskPercent !== null}
            <div class="rhsr-usage"><div class="rhsr-usage-top"><span>Disk</span><span>{$diskusage|escape} / {$disklimit|escape} MB ({$diskPercent|escape}%)</span></div>
            <div class="rhsr-bar"><span style="width:{$diskPercent|escape}%" class="{if $diskPercent >= 90}rhsr-hot{/if}"></span></div></div>
        {/if}
        {if $bwPercent !== null}
            <div class="rhsr-usage"><div class="rhsr-usage-top"><span>Bandwidth</span><span>{$bwusage|escape} / {$bwlimit|escape} MB ({$bwPercent|escape}%)</span></div>
            <div class="rhsr-bar"><span style="width:{$bwPercent|escape}%" class="{if $bwPercent >= 90}rhsr-hot{/if}"></span></div></div>
        {/if}
    </section>
    {/if}
</div>
<script src="{$rhAssets|escape}rhsr.js?v=2"></script>
