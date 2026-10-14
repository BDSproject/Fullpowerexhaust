{* fastCheckout — configuration (zéro friction : deux boutons, réglages cachés) *}
<div class="panel">
  <div class="panel-heading">
    <i class="icon-credit-card"></i> fastCheckout
  </div>
  <div class="panel-body">

    <div class="alert alert-info" style="margin-top:0;">
      <p style="margin:0;">
        <strong>Activez le paiement en un clic.</strong>
        Connectez au moins un compte pour commencer. Connectez les deux pour les
        meilleurs tarifs et une bascule automatique si l'un est indisponible.
      </p>
    </div>

    {if $fastcheckout.connected_stripe || $fastcheckout.connected_paypal}
      <div class="well">
        <div class="row">
          <div class="col-lg-8">
            {if $fastcheckout.webhook_ok}
              <span class="label label-success"><i class="icon-check"></i> Webhook enregistré</span>
              <span class="help-block" style="display:inline-block; margin-left:8px; margin-bottom:0;">
                Vos commandes sont confirmées automatiquement après paiement.
              </span>
            {else}
              <span class="label label-warning"><i class="icon-warning-sign"></i> Webhook à vérifier</span>
              <span class="help-block" style="display:inline-block; margin-left:8px; margin-bottom:0;">
                Cliquez sur « Vérifier la connexion » pour finaliser.
              </span>
            {/if}
          </div>
          <div class="col-lg-4 text-right">
            <form method="post" style="display:inline;">
              <button type="submit" name="submitFpeVerify" class="btn btn-default btn-sm">
                <i class="icon-refresh"></i> Vérifier la connexion
              </button>
            </form>
          </div>
        </div>
      </div>
    {/if}

    {* ── Carte bancaire (Stripe) ── *}
    <div class="well">
      <div class="row">
        <div class="col-lg-8">
          <h4 style="margin-top:0;"><i class="icon-credit-card"></i> Carte bancaire</h4>
          {if $fastcheckout.connected_stripe}
            <span class="label label-success"><i class="icon-check"></i> Actif</span>
            &nbsp; <code>{$fastcheckout.stripe_account|escape:'html':'UTF-8'}</code>
            <p class="help-block" style="margin:0;">Vos clients peuvent payer par carte bancaire.</p>
          {else}
            <p class="help-block">Acceptez les cartes (CB) au meilleur tarif.</p>
          {/if}
        </div>
        <div class="col-lg-4 text-right">
          {if $fastcheckout.connected_stripe}
            <form method="post" style="display:inline;">
              <button type="submit" name="submitFpeDisconnectStripe" class="btn btn-default btn-sm">
                <i class="icon-unlink"></i> Déconnecter
              </button>
            </form>
          {else}
            <a href="{$fastcheckout.connect_stripe_url|escape:'html':'UTF-8'}" class="btn btn-primary">
              <i class="icon-external-link"></i> Connecter
            </a>
          {/if}
        </div>
      </div>
    </div>

    {* ── PayPal ── *}
    <div class="well">
      <div class="row">
        <div class="col-lg-8">
          <h4 style="margin-top:0;"><i class="icon-paypal"></i> PayPal</h4>
          {if $fastcheckout.connected_paypal}
            <span class="label label-success"><i class="icon-check"></i> Actif</span>
            &nbsp; <code>{$fastcheckout.paypal_account|escape:'html':'UTF-8'}</code>
            <p class="help-block" style="margin:0;">Les fonds sont versés directement sur votre compte PayPal.</p>
          {else}
            <p class="help-block">Recevez les paiements PayPal directement sur votre compte.</p>
          {/if}
        </div>
        <div class="col-lg-4 text-right">
          {if $fastcheckout.connected_paypal}
            <form method="post" style="display:inline;">
              <button type="submit" name="submitFpeDisconnectPaypal" class="btn btn-default btn-sm">
                <i class="icon-unlink"></i> Déconnecter
              </button>
            </form>
          {else}
            <a href="{$fastcheckout.connect_paypal_url|escape:'html':'UTF-8'}" class="btn btn-primary">
              <i class="icon-external-link"></i> Connecter
            </a>
          {/if}
        </div>
      </div>
    </div>

    {* ── Paramètres avancés (repliés, pour les cas particuliers uniquement) ── *}
    <details style="margin-top:15px;">
      <summary style="cursor:pointer; color:#666;"><i class="icon-cog"></i> Paramètres avancés</summary>
      <form method="post" class="form-horizontal" style="margin-top:10px;">
        <div class="form-group">
          <label class="control-label col-lg-3">Backend Beassisted</label>
          <div class="col-lg-9">
            <input type="text" name="FASTCHECKOUT_BACKEND_URL" value="{$fastcheckout.backend_url|escape:'html':'UTF-8'}" class="form-control fixed-width-xxl" placeholder="https://pay.beassistednow.com">
            <p class="help-block">Pré-rempli par Beassisted. Ne modifiez que sur demande.</p>
          </div>
        </div>

        <div class="form-group">
          <label class="control-label col-lg-3">État « en attente de paiement »</label>
          <div class="col-lg-9">
            <select name="FASTCHECKOUT_AWAITING_STATE" class="form-control fixed-width-xl">
              {foreach from=$fastcheckout.order_states item=state}
                <option value="{$state.id_order_state}" {if $fastcheckout.awaiting_state == $state.id_order_state}selected{/if}>{$state.name|escape:'html':'UTF-8'}</option>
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
    </details>

  </div>
</div>
