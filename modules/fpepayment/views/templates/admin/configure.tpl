{* FPE Paiement — configuration (BO minimal) *}
<div class="panel">
  <div class="panel-heading">
    <i class="icon-credit-card"></i> Paiement par PayPal ou carte bancaire
  </div>
  <div class="panel-body">

    {* ── Connexion PayPal ── *}
    <div class="well">
      {if $fpe.connected}
        <div class="row">
          <div class="col-lg-7">
            <p>
              <span class="label label-success" style="font-size:0.9em;">
                <i class="icon-check"></i> Connecté à PayPal
              </span>
              &nbsp; Compte marchand : <code>{$fpe.account|escape:'html':'UTF-8'}</code>
            </p>
            <p class="help-block" style="margin-bottom:0;">
              <i class="icon-ok-circle"></i>
              Le moyen de paiement « Payer par PayPal ou carte bancaire » est actif au checkout.
              Les fonds sont versés directement sur votre compte PayPal ; les commandes sont
              confirmées automatiquement.
            </p>
          </div>
          <div class="col-lg-5 text-right">
            <form method="post">
              <button type="submit" name="submitFpeDisconnect" class="btn btn-danger">
                <i class="icon-unlink"></i> Déconnecter
              </button>
            </form>
          </div>
        </div>
      {else}
        <div class="row">
          <div class="col-lg-12">
            <h4 style="margin-top:0;"><i class="icon-paypal"></i> Activer le paiement PayPal / carte</h4>
            <p>Connectez la boutique à PayPal en un clic — aucune clé API à saisir.
               Vous recevrez vos fonds directement sur votre compte PayPal, et vos clients
               pourront payer par PayPal ou par carte bancaire.</p>
            {if $fpe.connect_url}
              <a href="{$fpe.connect_url|escape:'html':'UTF-8'}" class="btn btn-primary btn-lg">
                <i class="icon-external-link"></i> Se connecter à PayPal
              </a>
              <p class="help-block" style="margin-top:8px;">
                Vous serez redirigé vers PayPal pour autoriser l'accès, puis ramené ici automatiquement.
              </p>
            {else}
              <div class="alert alert-warning">
                Renseignez d'abord l'adresse du backend Beassisted ci-dessous, puis enregistrez.
              </div>
            {/if}
          </div>
        </div>
      {/if}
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
