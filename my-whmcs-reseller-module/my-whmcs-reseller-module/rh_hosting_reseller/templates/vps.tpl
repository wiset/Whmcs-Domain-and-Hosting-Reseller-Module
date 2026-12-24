{* VPS: billing summary rendered here, live server controls drawn by assets/rhsr.js through this module's AJAX. *}
<link rel="stylesheet" href="{$rhAssets|escape}rhsr.css?v=2">
<div class="rhsr-wrap">
    <section class="rhsr-card">
        <h3 style="margin-top:0">{$serviceName|escape}</h3>
        <dl class="rhsr-dl">
            {if $serviceDomain}<div><dt>Hostname</dt><dd>{$serviceDomain}</dd></div>{/if}
            <div><dt>Status</dt><dd><span class="rhsr-badge {if $accountActive}rhsr-ok{else}rhsr-warn{/if}">{$accountStatus|escape}</span></dd></div>
            <div><dt>Billing cycle</dt><dd>{$serviceBillingCycle|escape}</dd></div>
            <div><dt>Registered</dt><dd>{$serviceRegDate|escape}</dd></div>
            <div><dt>Next due</dt><dd>{$serviceNextDueDate|escape}</dd></div>
        </dl>
        {if $serviceNotes}<p class="rhsr-muted">{$serviceNotes|escape|nl2br}</p>{/if}
    </section>
    <div class="rhsr" data-type="vps" data-ajax="{$rhAjaxUrl|escape}" data-token="{$rhCsrf|escape}" data-caps="{$capsCsv|escape}"><div class="rhsr-loading">Loading server…</div></div>
</div>
<script src="{$rhAssets|escape}rhsr.js?v=2"></script>
