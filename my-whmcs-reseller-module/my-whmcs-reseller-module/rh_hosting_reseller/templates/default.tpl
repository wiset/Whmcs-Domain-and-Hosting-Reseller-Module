{* Fallback for service types without their own screen. *}
<link rel="stylesheet" href="{$rhAssets|escape}rhsr.css?v=2">
<div class="rhsr-wrap">
    <section class="rhsr-card">
        <h3>{$serviceName|escape}</h3>
        <dl class="rhsr-dl">
            <div><dt>Service</dt><dd>{$serviceTypeLabel|escape}</dd></div>
            {if $serviceDomain}<div><dt>Domain / identifier</dt><dd>{$serviceDomain}</dd></div>{/if}
            <div><dt>Status</dt><dd><span class="rhsr-badge {if $accountActive}rhsr-ok{else}rhsr-warn{/if}">{$accountStatus|escape}</span></dd></div>
            <div><dt>Billing cycle</dt><dd>{$serviceBillingCycle|escape}</dd></div>
            <div><dt>Registered</dt><dd>{$serviceRegDate|escape}</dd></div>
            <div><dt>Next due</dt><dd>{$serviceNextDueDate|escape}</dd></div>
        </dl>
        {if $serviceNotes}<p class="rhsr-muted">{$serviceNotes|escape|nl2br}</p>{/if}
    </section>
</div>
