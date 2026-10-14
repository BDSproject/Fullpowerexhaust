{* FPE Paiement — configuration (BO minimal, deux processeurs) *}
<div class="panel">
  <div class="panel-heading">
    <i class="icon-credit-card"></i> Paiement par carte ou PayPal
  </div>
  <div class="panel-body">

    {if $fpe.connected_stripe || $fpe.connected_paypal}
      <div class="well">
        <div class="row">
          <div class="col-lg-8">
            <p class="help-block" style="margin:0;">
              <i class="icon-info-circle"></i>
              Les moyens de paiement connectés ci-dessous sont actifs au checkout.
              Si l'un des deux processeurs est bloqué, l'autre continue de fonctionner.
            </p>
          </div>
          <div class="col-lg-4 text-right">
            <form method="post">
              <button type="submit" name="submitFpeDisconnect" class="btn btn-danger">
                <i class="icon-unlink"></i> Tout déconnecter
              </button>
            </form>
          </div>
        </div>
      </div>
    {/if}

    {* ── Stripe (CB) ── *}
    <div class="well">
      <div class="row">
        <div class="col-lg-7">
          <h4 style="margin-top:0;"><i class="icon-credit-card"></i> Carte bancaire (Stripe)</h4>
          {if $fpe.connected_stripe}
            <p>
              <span class="label label-success"><i class="icon-check"></i> Connecté</span>
              &nbsp; Compte : <code>{$fpe.stripe_account|escape:'html':'UTF-8'}</code>
            </p>
            <p class="help-block" style="margin:0;">Le paiement par carte bancaire est actif au checkout.</p>
          {else}
            <p>Connectez Stripe pour accepter la carte bancaire (CB).</p>
            {if $fpe.connect_stripe_url}
              <a href="{$fpe.connect_stripe_url|escape:'html':'UTF-8'}" class="btn btn-primary">
                <i class="icon-external-link"></i> Se connecter à Stripe
              </a>
            {/if}
          {/if}
        </div>
      </div>
    </div>

    {* ── PayPal ── *}
    <div class="well">
      <div class="row">
        <div class="col-lg-7">
          <h4 style="margin-top:0;"><i class="icon-paypal"></i> PayPal</h4>
          {if $fpe.connected_paypal}
            <p>
              <span class="label label-success"><i class="icon-check"></i> Connecté</span>
              &nbsp; Compte : <code>{$fpe.paypal_account|escape:'html':'UTF-8'}</code>
            </p>
            <p class="help-block" style="margin:0;">Les fonds sont versés directement sur votre compte PayPal.</p>
          {else}
            <p>Connectez PayPal pour recevoir les fonds directement sur votre compte PayPal.</p>
            {if $fpe.connect_paypal_url}
              <a href="{$fpe.connect_paypal_url|escape:'html':'UTF-8'}" class="btn btn-primary">
                <i class="icon-external-link"></i> Se connecter à PayPal
              </a>
            {/if}
          {/if}
        </div>
      </div>
    </div>

    <form method="post" class="form-horizontal">
      <div class="form-group">
        <label class="control-label col-lg-3">Backend Beassisted</label>
        <div class="col-lg-9">
          <input type="text" name="FPE_PAY_BACKEND_URL" value="{$fpe.backend_url|escape:'html':'UTF-8'}" class="form-control fixed-width-xxl" placeholder="https://pay.beassistednow.com">
          <p class="help-block">Adresse du service de paiement Beassisted (pré-remplie — ne modifiez que si Beassisted vous le demande).</p>
        </div>
      </div>

      <div class="form-group">
        <label class="control-label col-lg-3">État « en attente de paiement »</label>
        <div class="col-lg-9">
          <select name="FPE_PAY_AWAITING_STATE" class="form-control fixed-width-xl">
            {foreach from=$fpe.order_states item=state}
              <option value="{$state.id_order_state}" {if $fpe.awaiting_state == $state.id_order_state}selected{/if}>{$state.name|escape:'html':'UTF-8'}</option>
            {/foreach}
          </select>
        </div>
      </div>

      <div class="panel-footer">
        <button type="submit" name="submitFpeConfig" class="btn btn-primary pull-right">
          <i class="process-icon-save"></i> Enregistrer
        </button>
      </div>
    </form>
  </div>
</div>
