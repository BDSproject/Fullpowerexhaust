<?php
/**
 * Traductions manquantes pour la cohérence linguistique (règle SEO
 * "une seule langue visible par page") :
 * - Pages CMS 1, 4, 5, 8, 9, 10 en EN/ES/IT (et nettoyage doublon de titre FR)
 * - Bloc personnalisé d'accueil (ps_info_lang) en EN/ES/IT
 * - Libellé du bloc de liens footer "Notre entreprise" en ES/IT
 */
define('_PS_ADMIN_DIR_', '/var/www/html/admin123');
require_once '/var/www/html/config/config.inc.php';

$db = Db::getInstance();

function setCms($db, $idCms, $idLang, $html)
{
    $ok = $db->execute(
        'UPDATE `' . _DB_PREFIX_ . "cms_lang` SET content='" . pSQL($html, true) . "' WHERE id_cms=" . (int) $idCms . ' AND id_lang=' . (int) $idLang
    );
    echo "cms $idCms lang $idLang : " . ($ok ? 'ok' : 'ECHEC') . "\n";
}

/* ===================== CMS 1 - Livraison ===================== */
$cms1 = [
    1 => <<<'HTML'
Your exhaust parts are dispatched within 3 to 5 working days after payment is received, with careful packaging and a tracking number.

<h2>Customs and imports (outside the European Union)</h2>
<p>For deliveries to countries outside the European Union, customs duties, import duties, taxes (including VAT) and customs clearance fees are solely at the Customer's expense. The Seller is under no obligation to pay them. If a parcel is held, detained or seized by the customs authorities and the Customer or importer refuses to pay the required duties, fees and taxes, no refund will be granted: the sale price and delivery costs remain due to the Seller. Customs clearance times are outside the Seller's control and give rise to no compensation.</p>
HTML,
    2 => <<<'HTML'
Vos pièces d'échappement sont expédiées sous 3 à 5 jours ouvrés après réception du paiement, avec un emballage soigné et un numéro de suivi.

<h2>Douane et importation (hors Union européenne)</h2>
<p>Pour les livraisons à destination de pays situés hors de l'Union européenne, les frais de douane, droits d'importation, taxes (notamment TVA) et frais de dédouanement sont à la charge exclusive du Client. Le Vendeur n'a aucune obligation de les prendre en charge. Si un colis est bloqué, retenu ou saisi par les autorités douanières et que le Client ou l'importateur refuse de payer les frais, droits et taxes exigés, aucun remboursement ne sera accordé : le prix de vente et les frais de livraison restent acquis au Vendeur. Les délais de dédouanement ne sont pas sous le contrôle du Vendeur et n'ouvrent droit à aucune indemnité.</p>
HTML,
    3 => <<<'HTML'
Sus piezas de escape se envían en un plazo de 3 a 5 días hábiles tras la recepción del pago, con un embalaje cuidadoso y un número de seguimiento.

<h2>Aduana e importación (fuera de la Unión Europea)</h2>
<p>Para las entregas en países situados fuera de la Unión Europea, los derechos aduaneros, aranceles de importación, impuestos (incluido el IVA) y gastos de despacho aduanero corren a cargo exclusivo del Cliente. El Vendedor no tiene ninguna obligación de asumirlos. Si un paquete es bloqueado, retenido o incautado por las autoridades aduaneras y el Cliente o importador se niega a pagar los derechos, gastos e impuestos exigidos, no se concederá ningún reembolso: el precio de venta y los gastos de envío quedan adquiridos por el Vendedor. Los plazos de despacho aduanero no están bajo el control del Vendedor y no generan derecho a indemnización alguna.</p>
HTML,
    4 => <<<'HTML'
Le tue parti di scarico vengono spedite entro 3-5 giorni lavorativi dal ricevimento del pagamento, con imballaggio accurato e numero di tracciamento.

<h2>Dogana e importazione (fuori dall'Unione Europea)</h2>
<p>Per le consegne in paesi situati fuori dall'Unione Europea, i dazi doganali, i diritti di importazione, le imposte (inclusa l'IVA) e le spese di sdoganamento sono esclusivamente a carico del Cliente. Il Venditore non ha alcun obbligo di assumerli. Se un pacco viene bloccato, trattenuto o sequestrato dalle autorità doganali e il Cliente o l'importatore rifiuta di pagare i dazi, le spese e le imposte richiesti, non sarà concesso alcun rimborso: il prezzo di vendita e le spese di spedizione restano acquisiti al Venditore. I tempi di sdoganamento non sono sotto il controllo del Venditore e non danno diritto ad alcun indennizzo.</p>
HTML,
];
foreach ($cms1 as $lang => $html) {
    setCms($db, 1, $lang, $html);
}

/* ===================== CMS 4 - À propos ===================== */
$cms4 = [
    1 => 'FullPowerExhaust specialises in used performance exhaust systems for all brands.',
    2 => "FullPowerExhaust est spécialiste de l'échappement performance d'occasion, toutes marques confondues.",
    3 => 'FullPowerExhaust está especializado en escapes de alto rendimiento de ocasión, de todas las marcas.',
    4 => 'FullPowerExhaust è specializzata in scarichi sportivi usati di tutte le marche.',
];
foreach ($cms4 as $lang => $html) {
    setCms($db, 4, $lang, $html);
}

/* ===================== CMS 5 - Paiement sécurisé ===================== */
$cms5 = [
    1 => 'Pay securely by bank card, PayPal or bank transfer.',
    2 => 'Réglez en toute sécurité par carte bancaire, PayPal ou virement.',
    3 => 'Pague con total seguridad con tarjeta bancaria, PayPal o transferencia bancaria.',
    4 => 'Paga in tutta sicurezza con carta di credito/debito, PayPal o bonifico bancario.',
];
foreach ($cms5 as $lang => $html) {
    setCms($db, 5, $lang, $html);
}

/* ===================== CMS 8 - Politique de cookies ===================== */
$cms8 = [
    1 => <<<'HTML'
<p>By browsing fullpowerexhaust.com, you accept the use of cookies in accordance with this policy.</p>
<h2>What is a cookie?</h2>
<p>A cookie is a small file placed on your device when you visit a website. It allows your browser to be recognised on subsequent visits and improves your experience.</p>
<h2>Essential cookies - Always active</h2>
<p>These cookies are strictly necessary for the operation of the site: session management, shopping cart, authentication, security. They cannot be disabled.</p>
<ul><li><strong>Functional cookies</strong>: permanently active.</li></ul>
<h2>Analytical cookies - Optional</h2>
<p>These cookies allow us to measure the site's audience (page views, traffic sources) via Google Analytics. The data is anonymised.</p>
<ul><li><strong>Google Analytics</strong>: can be disabled at any time.</li></ul>
<h2>Marketing cookies - Optional</h2>
<p>These cookies are used to personalise advertising on other sites and to measure the effectiveness of our campaigns (Meta Pixel, Google Ads).</p>
<ul><li><strong>Targeted advertising</strong>: can be disabled at any time.</li></ul>
<h2>Managing your preferences</h2>
<p>You can change your preferences at any time via this panel or via your browser settings. Deleting cookies may affect certain site features.</p>
HTML,
    2 => <<<'HTML'
<p>En naviguant sur fullpowerexhaust.com, vous acceptez l'utilisation de cookies conformément à la présente politique.</p>
<h2>Qu'est-ce qu'un cookie ?</h2>
<p>Un cookie est un petit fichier déposé sur votre terminal lors de la visite d'un site web. Il permet de reconnaître votre navigateur lors de visites ultérieures et d'améliorer votre expérience.</p>
<h2>Cookies essentiels - Toujours actifs</h2>
<p>Ces cookies sont strictement nécessaires au fonctionnement du site : gestion de session, panier, authentification, sécurité. Ils ne peuvent pas être désactivés.</p>
<ul><li><strong>Cookies fonctionnels</strong> : actifs en permanence.</li></ul>
<h2>Cookies analytiques - Optionnels</h2>
<p>Ces cookies nous permettent de mesurer l'audience du site (pages vues, sources de trafic) via Google Analytics. Les données sont anonymisées.</p>
<ul><li><strong>Google Analytics</strong> : désactivable à tout moment.</li></ul>
<h2>Cookies marketing - Optionnels</h2>
<p>Ces cookies servent à personnaliser les publicités sur d'autres sites et à mesurer l'efficacité de nos campagnes (Meta Pixel, Google Ads).</p>
<ul><li><strong>Publicité ciblée</strong> : désactivable à tout moment.</li></ul>
<h2>Gestion de vos préférences</h2>
<p>Vous pouvez modifier vos préférences à tout moment via ce panneau ou via les paramètres de votre navigateur. La suppression des cookies peut affecter certaines fonctionnalités du site.</p>
HTML,
    3 => <<<'HTML'
<p>Al navegar por fullpowerexhaust.com, usted acepta el uso de cookies de conformidad con la presente política.</p>
<h2>¿Qué es una cookie?</h2>
<p>Una cookie es un pequeño archivo que se deposita en su terminal durante la visita a un sitio web. Permite reconocer su navegador en visitas posteriores y mejorar su experiencia.</p>
<h2>Cookies esenciales - Siempre activas</h2>
<p>Estas cookies son estrictamente necesarias para el funcionamiento del sitio: gestión de sesión, cesta, autenticación, seguridad. No pueden desactivarse.</p>
<ul><li><strong>Cookies funcionales</strong>: activas de forma permanente.</li></ul>
<h2>Cookies analíticas - Opcionales</h2>
<p>Estas cookies nos permiten medir la audiencia del sitio (páginas vistas, fuentes de tráfico) mediante Google Analytics. Los datos se anonimizan.</p>
<ul><li><strong>Google Analytics</strong>: se puede desactivar en cualquier momento.</li></ul>
<h2>Cookies de marketing - Opcionales</h2>
<p>Estas cookies sirven para personalizar la publicidad en otros sitios y medir la eficacia de nuestras campañas (Meta Pixel, Google Ads).</p>
<ul><li><strong>Publicidad segmentada</strong>: se puede desactivar en cualquier momento.</li></ul>
<h2>Gestión de sus preferencias</h2>
<p>Puede modificar sus preferencias en cualquier momento a través de este panel o de los ajustes de su navegador. La eliminación de las cookies puede afectar a algunas funcionalidades del sitio.</p>
HTML,
    4 => <<<'HTML'
<p>Navigando su fullpowerexhaust.com, accetti l'utilizzo dei cookie in conformità con la presente politica.</p>
<h2>Che cos'è un cookie?</h2>
<p>Un cookie è un piccolo file che viene depositato sul tuo dispositivo durante la visita a un sito web. Consente di riconoscere il tuo browser nelle visite successive e di migliorare la tua esperienza.</p>
<h2>Cookie essenziali - Sempre attivi</h2>
<p>Questi cookie sono strettamente necessari al funzionamento del sito: gestione della sessione, carrello, autenticazione, sicurezza. Non possono essere disattivati.</p>
<ul><li><strong>Cookie funzionali</strong>: attivi in modo permanente.</li></ul>
<h2>Cookie analitici - Facoltativi</h2>
<p>Questi cookie ci permettono di misurare l'audience del sito (pagine viste, fonti di traffico) tramite Google Analytics. I dati sono anonimizzati.</p>
<ul><li><strong>Google Analytics</strong>: disattivabile in qualsiasi momento.</li></ul>
<h2>Cookie di marketing - Facoltativi</h2>
<p>Questi cookie servono a personalizzare la pubblicità su altri siti e a misurare l'efficacia delle nostre campagne (Meta Pixel, Google Ads).</p>
<ul><li><strong>Pubblicità mirata</strong>: disattivabile in qualsiasi momento.</li></ul>
<h2>Gestione delle tue preferenze</h2>
<p>Puoi modificare le tue preferenze in qualsiasi momento tramite questo pannello o le impostazioni del tuo browser. La cancellazione dei cookie può influire su alcune funzionalità del sito.</p>
HTML,
];
foreach ($cms8 as $lang => $html) {
    setCms($db, 8, $lang, $html);
}

/* ===================== CMS 9 - Politique de remboursement ===================== */
$cms9 = [
    1 => <<<'HTML'
<p>Due to the nature of the parts sold (used), our refund policy is strict. Please read the conditions below carefully before any purchase.</p>
<h2>1. Legal right of withdrawal (14 days)</h2>
<p>In accordance with the law, you have 14 calendar days from receipt to withdraw, without giving a reason. This right is subject to the following strict conditions:</p>
<ul><li>The part has not been fitted or tried on the vehicle.</li><li>The part is returned in its original packaging, in perfect condition.</li><li>No modification or cutting has been made to the part.</li><li>The request is made in writing within 14 days (contact@power-exhaust.com).</li></ul>
<h2>2. Refund for hidden defect</h2>
<p>If the part has a hidden defect not visible upon receipt and not mentioned in the description (e.g. internal crack, concealed corrosion), a full refund is granted subject to conditions:</p>
<ul><li>Notification within 48 hours of receipt (photos required).</li><li>Report from a certified mechanic confirming the defect (optional but recommended).</li><li>Return of the part at our expense after validation of the file.</li></ul>
<h2>3. Cases excluded from refund</h2>
<p>No refund will be granted in the following cases:</p>
<ul><li>Part fitted, even partially.</li><li>Incompatibility with the vehicle not checked before purchase.</li><li>Damage caused during fitting or use.</li><li>Rust or additional wear observed after receipt.</li><li>Request made after the 14-day period.</li><li>Part returned without prior authorisation from our customer service.</li><li>Parcel held, detained or seized by customs (outside the European Union): if the Customer or importer refuses to pay the required customs duties, fees and taxes, no refund will be granted; the sale price and delivery costs remain due to the Seller.</li></ul>
<h2>4. Refund terms</h2>
<p>The refund is made within 14 working days after receipt and validation of the returned part, via the original payment method. Initial delivery costs are not refunded, except in the case of a proven hidden defect.</p>
<h2>5. Customs and imports (outside the European Union)</h2>
<p>For shipments outside the European Union, customs duties, import duties, taxes and customs clearance fees are solely at the Customer's expense. If a parcel is held, detained or seized by the customs authorities and the Customer or importer refuses to pay the required amounts, no refund will be granted: the sale price and delivery costs remain due to the Seller. Customs clearance times are outside the Seller's control and give rise to no compensation.</p>
<h2>6. Contact</h2>
<p>For any request: contact@power-exhaust.com - Subject: REFUND + order number.</p>
HTML,
    2 => <<<'HTML'
<p>En raison de la nature des pièces vendues (occasion), notre politique de remboursement est stricte. Lisez attentivement les conditions ci-dessous avant tout achat.</p>
<h2>1. Droit légal de rétractation (14 jours)</h2>
<p>Conformément à la loi, vous disposez de 14 jours calendaires à compter de la réception pour vous rétracter, sans motif. Ce droit est soumis aux conditions strictes suivantes :</p>
<ul><li>La pièce n'a pas été montée ni essayée sur le véhicule.</li><li>La pièce est retournée dans son emballage d'origine, en parfait état.</li><li>Aucune modification ou découpe n'a été effectuée sur la pièce.</li><li>La demande est formulée par écrit dans les 14 jours (contact@power-exhaust.com).</li></ul>
<h2>2. Remboursement pour défaut caché</h2>
<p>Si la pièce présente un défaut caché non visible lors de la réception et non mentionné dans la description (ex : fissure interne, corrosion masquée), un remboursement intégral est accordé sous conditions :</p>
<ul><li>Signalement sous 48h après réception (photos exigées).</li><li>Rapport d'un garagiste certifié attestant le défaut (facultatif mais recommandé).</li><li>Retour de la pièce à nos frais après validation du dossier.</li></ul>
<h2>3. Cas exclus du remboursement</h2>
<p>Aucun remboursement ne sera accordé dans les cas suivants :</p>
<ul><li>Pièce montée, même partiellement.</li><li>Incompatibilité avec le véhicule non vérifiée avant l'achat.</li><li>Dommages causés lors du montage ou de l'utilisation.</li><li>Rouille ou usure supplémentaire constatée après réception.</li><li>Demande formulée après le délai de 14 jours.</li><li>Pièce retournée sans autorisation préalable de notre service client.</li><li>Colis bloqué, retenu ou saisi en douane (hors Union européenne) : si le Client ou l'importateur refuse de payer les frais de douane, droits, taxes et frais de dédouanement exigés, aucun remboursement ne sera accordé ; le prix de vente et les frais de livraison restent acquis au Vendeur.</li></ul>
<h2>4. Modalités de remboursement</h2>
<p>Le remboursement est effectué sous 14 jours ouvrés après réception et validation de la pièce retournée, sur le moyen de paiement d'origine. Les frais de livraison initiaux ne sont pas remboursés, sauf en cas de défaut caché avéré.</p>
<h2>5. Douane et importation (hors Union européenne)</h2>
<p>Pour les envois hors Union européenne, les frais de douane, droits d'importation, taxes et frais de dédouanement sont à la charge exclusive du Client. Si un colis est bloqué, retenu ou saisi par les autorités douanières et que le Client ou l'importateur refuse de payer les sommes exigées, aucun remboursement ne sera accordé : le prix de vente et les frais de livraison restent acquis au Vendeur. Les délais de dédouanement ne sont pas sous le contrôle du Vendeur et n'ouvrent droit à aucune indemnité.</p>
<h2>6. Contact</h2>
<p>Pour toute demande : contact@power-exhaust.com - Objet : REMBOURSEMENT + numéro de commande.</p>
HTML,
    3 => <<<'HTML'
<p>Debido a la naturaleza de las piezas vendidas (de ocasión), nuestra política de reembolso es estricta. Lea atentamente las condiciones siguientes antes de cualquier compra.</p>
<h2>1. Derecho legal de desistimiento (14 días)</h2>
<p>De conformidad con la ley, usted dispone de 14 días naturales a partir de la recepción para desistir, sin motivo. Este derecho está sujeto a las siguientes condiciones estrictas:</p>
<ul><li>La pieza no ha sido montada ni probada en el vehículo.</li><li>La pieza se devuelve en su embalaje original, en perfecto estado.</li><li>No se ha realizado ninguna modificación ni corte en la pieza.</li><li>La solicitud se formula por escrito en un plazo de 14 días (contact@power-exhaust.com).</li></ul>
<h2>2. Reembolso por defecto oculto</h2>
<p>Si la pieza presenta un defecto oculto no visible en el momento de la recepción y no mencionado en la descripción (p. ej., fisura interna, corrosión oculta), se concederá un reembolso íntegro con las siguientes condiciones:</p>
<ul><li>Notificación en un plazo de 48 h tras la recepción (fotos obligatorias).</li><li>Informe de un mecánico certificado que acredite el defecto (facultativo pero recomendado).</li><li>Devolución de la pieza a nuestros gastos tras la validación del expediente.</li></ul>
<h2>3. Casos excluidos del reembolso</h2>
<p>No se concederá ningún reembolso en los siguientes casos:</p>
<ul><li>Pieza montada, aunque sea parcialmente.</li><li>Incompatibilidad con el vehículo no verificada antes de la compra.</li><li>Daños causados durante el montaje o el uso.</li><li>Óxido o desgaste adicional observado tras la recepción.</li><li>Solicitud formulada transcurrido el plazo de 14 días.</li><li>Pieza devuelta sin autorización previa de nuestro servicio de atención al cliente.</li><li>Paquete bloqueado, retenido o incautado en aduana (fuera de la Unión Europea): si el Cliente o el importador se niega a pagar los derechos, gastos e impuestos aduaneros exigidos, no se concederá ningún reembolso; el precio de venta y los gastos de envío quedan adquiridos por el Vendedor.</li></ul>
<h2>4. Modalidades de reembolso</h2>
<p>El reembolso se efectuará en un plazo de 14 días hábiles tras la recepción y validación de la pieza devuelta, en el medio de pago original. Los gastos de envío iniciales no son reembolsados, salvo en caso de defecto oculto acreditado.</p>
<h2>5. Aduana e importación (fuera de la Unión Europea)</h2>
<p>Para los envíos fuera de la Unión Europea, los derechos aduaneros, aranceles de importación, impuestos y gastos de despacho aduanero corren a cargo exclusivo del Cliente. Si un paquete es bloqueado, retenido o incautado por las autoridades aduaneras y el Cliente o el importador se niega a pagar las sumas exigidas, no se concederá ningún reembolso: el precio de venta y los gastos de envío quedan adquiridos por el Vendedor. Los plazos de despacho aduanero no están bajo el control del Vendedor y no generan derecho a indemnización alguna.</p>
<h2>6. Contacto</h2>
<p>Para cualquier solicitud: contact@power-exhaust.com - Asunto: REEMBOLSO + número de pedido.</p>
HTML,
    4 => <<<'HTML'
<p>A causa della natura dei prodotti venduti (usati), la nostra politica di rimborso è rigorosa. Leggi attentamente le condizioni di seguito riportate prima di ogni acquisto.</p>
<h2>1. Diritto legale di recesso (14 giorni)</h2>
<p>Conformemente alla legge, hai 14 giorni di calendario dalla ricezione per recedere, senza motivo. Questo diritto è soggetto alle seguenti condizioni rigorose:</p>
<ul><li>Il pezzo non è stato montato né provato sul veicolo.</li><li>Il pezzo viene restituito nel suo imballaggio originale, in perfette condizioni.</li><li>Non è stata effettuata alcuna modifica o taglio sul pezzo.</li><li>La richiesta viene formulata per iscritto entro 14 giorni (contact@power-exhaust.com).</li></ul>
<h2>2. Rimborso per vizio occulto</h2>
<p>Se il pezzo presenta un vizio occulto non visibile al momento della ricezione e non menzionato nella descrizione (es. crepa interna, corrosione nascosta), viene concesso un rimborso integrale a determinate condizioni:</p>
<ul><li>Segnalazione entro 48 ore dalla ricezione (foto obbligatorie).</li><li>Rapporto di un meccanico certificato che attesti il vizio (facoltativo ma consigliato).</li><li>Restituzione del pezzo a nostre spese dopo la convalida della pratica.</li></ul>
<h2>3. Casi esclusi dal rimborso</h2>
<p>Non sarà concesso alcun rimborso nei seguenti casi:</p>
<ul><li>Pezzo montato, anche parzialmente.</li><li>Incompatibilità con il veicolo non verificata prima dell'acquisto.</li><li>Danni causati durante il montaggio o l'utilizzo.</li><li>Ruggine o usura aggiuntiva rilevata dopo la ricezione.</li><li>Richiesta formulata dopo il termine di 14 giorni.</li><li>Pezzo restituito senza autorizzazione preventiva del nostro servizio clienti.</li><li>Pacco bloccato, trattenuto o sequestrato in dogana (fuori dall'Unione Europea): se il Cliente o l'importatore rifiuta di pagare i dazi, le spese e le imposte doganali richiesti, non sarà concesso alcun rimborso; il prezzo di vendita e le spese di spedizione restano acquisiti al Venditore.</li></ul>
<h2>4. Modalità di rimborso</h2>
<p>Il rimborso viene effettuato entro 14 giorni lavorativi dalla ricezione e convalida del pezzo restituito, con il metodo di pagamento originale. Le spese di spedizione iniziali non vengono rimborsate, salvo in caso di vizio occulto accertato.</p>
<h2>5. Dogana e importazione (fuori dall'Unione Europea)</h2>
<p>Per le spedizioni fuori dall'Unione Europea, i dazi doganali, i diritti di importazione, le imposte e le spese di sdoganamento sono esclusivamente a carico del Cliente. Se un pacco viene bloccato, trattenuto o sequestrato dalle autorità doganali e il Cliente o l'importatore rifiuta di pagare le somme richieste, non sarà concesso alcun rimborso: il prezzo di vendita e le spese di spedizione restano acquisiti al Venditore. I tempi di sdoganamento non sono sotto il controllo del Venditore e non danno diritto ad alcun indennizzo.</p>
<h2>6. Contatti</h2>
<p>Per qualsiasi richiesta: contact@power-exhaust.com - Oggetto: RIMBORSO + numero d'ordine.</p>
HTML,
];
foreach ($cms9 as $lang => $html) {
    setCms($db, 9, $lang, $html);
}

/* ===================== CMS 10 - Conditions de retour ===================== */
$cms10 = [
    1 => <<<'HTML'
<h2>1. Mandatory procedure</h2>
<p>Any return must first be authorised by our customer service. No unsolicited parcel will be accepted. To initiate a return:</p>
<ul><li><strong>01</strong> - Send an email to contact@power-exhaust.com with your order number and the reason for the return.</li><li><strong>02</strong> - Wait for our confirmation and the return number (RMA) within 48 working hours.</li><li><strong>03</strong> - Carefully pack the part and attach the provided return label.</li><li><strong>04</strong> - Drop off the parcel with the carrier indicated within 5 days of obtaining the RMA.</li></ul>
<h2>2. Condition of the returned part</h2>
<p>The part must be returned in the exact condition in which it was received:</p>
<ul><li>Unfitted, unmodified, uncut.</li><li>Clean - without additional grease or chemicals.</li><li>Packed so as to avoid any damage during transport (foam, reinforced cardboard).</li><li>Accompanied by a copy of the invoice and the RMA number.</li></ul>
<h2>3. Return costs</h2>
<p>Return costs are borne by the customer, except in the case of a proven hidden defect or an error on our part (wrong part shipped). In that case, we provide a prepaid label.</p>
<p>We recommend shipping with tracking and insurance for parts worth more than €100. FULLPOWEREXHAUST shall not be liable for parcels lost or damaged during the return.</p>
<p><strong>Customs and imports (outside the European Union):</strong> customs duties, import duties, taxes and customs clearance fees relating to a return or a shipment outside the European Union are solely at the Customer's expense. If a parcel is held, detained or seized by customs and the Customer or importer refuses to pay the amounts required, no refund will be granted and the parcel may be abandoned or destroyed by the customs authorities.</p>
<p>For any return from a country outside the European Union, customs duties, import duties, taxes and customs clearance fees are solely at the Customer's expense.</p>
<h2>4. Processing time</h2>
<p>Upon receipt of the part, our team carries out the inspection within 3 working days. If compliant, the refund or exchange is processed according to our refund policy. Any non-compliant return will be sent back to the sender at their expense.</p>
<h2>5. Exchanges</h2>
<p>Exchanges are possible only if the requested part is available in stock. Otherwise, a refund will be made. Contact us before returning the part to check the availability of the desired exchange.</p>
HTML,
    2 => <<<'HTML'
<h2>1. Procédure obligatoire</h2>
<p>Tout retour doit être préalablement autorisé par notre service client. Aucun colis non sollicité ne sera accepté. Pour initier un retour :</p>
<ul><li><strong>01</strong> - Envoyez un e-mail à contact@power-exhaust.com avec votre numéro de commande et le motif du retour.</li><li><strong>02</strong> - Attendez notre confirmation et le numéro de retour (RMA) sous 48h ouvrées.</li><li><strong>03</strong> - Emballez soigneusement la pièce et apposez l'étiquette de retour fournie.</li><li><strong>04</strong> - Déposez le colis chez le transporteur indiqué dans les 5 jours suivant l'obtention du RMA.</li></ul>
<h2>2. État de la pièce retournée</h2>
<p>La pièce doit être retournée dans l'état exact dans lequel elle a été reçue :</p>
<ul><li>Non montée, non modifiée, non découpée.</li><li>Propre - sans graisse supplémentaire ni produits chimiques.</li><li>Emballée de manière à éviter tout dommage lors du transport (mousse, carton renforcé).</li><li>Accompagnée d'une copie de la facture et du numéro RMA.</li></ul>
<h2>3. Frais de retour</h2>
<p>Les frais de retour sont à la charge du client, sauf en cas de défaut caché avéré ou d'erreur de notre part (mauvaise pièce expédiée). Dans ce cas, nous fournissons une étiquette prépayée.</p>
<p>Nous recommandons l'envoi avec suivi et assurance pour les pièces de valeur supérieure à 100 €. FULLPOWEREXHAUST ne sera pas responsable des colis perdus ou endommagés lors du retour.</p>
<p><strong>Douane et importation (hors Union européenne) :</strong> les frais de douane, droits d'importation, taxes et frais de dédouanement liés à un retour ou à un envoi hors Union européenne sont à la charge exclusive du Client. Si un colis est bloqué, retenu ou saisi en douane et que le Client ou l'importateur refuse de payer les sommes exigées, aucun remboursement ne sera accordé et le colis pourra être abandonné ou détruit par les autorités douanières.</p>
<p>Pour tout retour en provenance d'un pays situé hors de l'Union européenne, les frais de douane, droits d'importation, taxes et frais de dédouanement sont à la charge exclusive du Client.</p>
<h2>4. Délai de traitement</h2>
<p>À réception de la pièce, notre équipe procède au contrôle sous 3 jours ouvrés. En cas de conformité, le remboursement ou l'échange est traité selon notre politique de remboursement. Tout retour non conforme sera renvoyé à l'expéditeur à ses frais.</p>
<h2>5. Échanges</h2>
<p>Les échanges sont possibles uniquement si la pièce demandée est disponible en stock. Dans le cas contraire, un remboursement sera effectué. Contactez-nous avant de retourner la pièce pour vérifier la disponibilité de l'échange souhaité.</p>
HTML,
    3 => <<<'HTML'
<h2>1. Procedimiento obligatorio</h2>
<p>Toda devolución debe ser autorizada previamente por nuestro servicio de atención al cliente. No se aceptará ningún paquete no solicitado. Para iniciar una devolución:</p>
<ul><li><strong>01</strong> - Envíe un correo electrónico a contact@power-exhaust.com con su número de pedido y el motivo de la devolución.</li><li><strong>02</strong> - Espere nuestra confirmación y el número de devolución (RMA) en un plazo de 48 h hábiles.</li><li><strong>03</strong> - Embale cuidadosamente la pieza y coloque la etiqueta de devolución facilitada.</li><li><strong>04</strong> - Entregue el paquete en el transportista indicado en un plazo de 5 días desde la obtención del RMA.</li></ul>
<h2>2. Estado de la pieza devuelta</h2>
<p>La pieza debe devolverse en el estado exacto en que se recibió:</p>
<ul><li>No montada, no modificada, no cortada.</li><li>Limpia - sin grasa añadida ni productos químicos.</li><li>Embalada de forma que se evite cualquier daño durante el transporte (espuma, cartón reforzado).</li><li>Con una copia de la factura y el número RMA.</li></ul>
<h2>3. Gastos de devolución</h2>
<p>Los gastos de devolución corren a cargo del cliente, salvo en caso de defecto oculto acreditado o error por nuestra parte (pieza equivocada enviada). En tal caso, facilitamos una etiqueta prepagada.</p>
<p>Recomendamos el envío con seguimiento y seguro para piezas de valor superior a 100 €. FULLPOWEREXHAUST no se hará responsable de los paquetes perdidos o dañados durante la devolución.</p>
<p><strong>Aduana e importación (fuera de la Unión Europea):</strong> los derechos aduaneros, aranceles de importación, impuestos y gastos de despacho aduanero relacionados con una devolución o un envío fuera de la Unión Europea corren a cargo exclusivo del Cliente. Si un paquete es bloqueado, retenido o incautado en aduana y el Cliente o el importador se niega a pagar las sumas exigidas, no se concederá ningún reembolso y las autoridades aduaneras podrán abandonar o destruir el paquete.</p>
<p>Para cualquier devolución procedente de un país situado fuera de la Unión Europea, los derechos aduaneros, aranceles de importación, impuestos y gastos de despacho aduanero corren a cargo exclusivo del Cliente.</p>
<h2>4. Plazo de tramitación</h2>
<p>Tras la recepción de la pieza, nuestro equipo procede al control en un plazo de 3 días hábiles. Si es conforme, el reembolso o el cambio se tramita según nuestra política de reembolso. Cualquier devolución no conforme será reenviada al remitente a sus expensas.</p>
<h2>5. Cambios</h2>
<p>Los cambios solo son posibles si la pieza solicitada está disponible en stock. En caso contrario, se efectuará un reembolso. Póngase en contacto con nosotros antes de devolver la pieza para verificar la disponibilidad del cambio deseado.</p>
HTML,
    4 => <<<'HTML'
<h2>1. Procedura obbligatoria</h2>
<p>Qualsiasi reso deve essere preventivamente autorizzato dal nostro servizio clienti. Nessun pacco non richiesto sarà accettato. Per avviare un reso:</p>
<ul><li><strong>01</strong> - Invia un'e-mail a contact@power-exhaust.com con il numero d'ordine e il motivo del reso.</li><li><strong>02</strong> - Attendi la nostra conferma e il numero di reso (RMA) entro 48 ore lavorative.</li><li><strong>03</strong> - Imballa accuratamente il pezzo e applica l'etichetta di reso fornita.</li><li><strong>04</strong> - Consegna il pacco al corriere indicato entro 5 giorni dall'ottenimento dell'RMA.</li></ul>
<h2>2. Stato del pezzo restituito</h2>
<p>Il pezzo deve essere restituito nello stato esatto in cui è stato ricevuto:</p>
<ul><li>Non montato, non modificato, non tagliato.</li><li>Pulito - senza grasso aggiuntivo né prodotti chimici.</li><li>Imballato in modo da evitare qualsiasi danno durante il trasporto (schiuma, cartone rinforzato).</li><li>Accompagnato da una copia della fattura e dal numero RMA.</li></ul>
<h2>3. Spese di reso</h2>
<p>Le spese di reso sono a carico del cliente, salvo in caso di vizio occulto accertato o di errore da parte nostra (pezzo sbagliato spedito). In tal caso, forniamo un'etichetta prepagata.</p>
<p>Consigliamo l'invio con tracciamento e assicurazione per pezzi di valore superiore a 100 €. FULLPOWEREXHAUST non sarà responsabile dei pacchi persi o danneggiati durante il reso.</p>
<p><strong>Dogana e importazione (fuori dall'Unione Europea):</strong> i dazi doganali, i diritti di importazione, le imposte e le spese di sdoganamento relativi a un reso o a una spedizione fuori dall'Unione Europea sono esclusivamente a carico del Cliente. Se un pacco viene bloccato, trattenuto o sequestrato in dogana e il Cliente o l'importatore rifiuta di pagare le somme richieste, non sarà concesso alcun rimborso e le autorità doganali potranno abbandonare o distruggere il pacco.</p>
<p>Per qualsiasi reso proveniente da un paese situato fuori dall'Unione Europea, i dazi doganali, i diritti di importazione, le imposte e le spese di sdoganamento sono esclusivamente a carico del Cliente.</p>
<h2>4. Tempi di trattamento</h2>
<p>Al ricevimento del pezzo, il nostro team procede al controllo entro 3 giorni lavorativi. In caso di conformità, il rimborso o il cambio viene gestito secondo la nostra politica di rimborso. Qualsiasi reso non conforme sarà rispedito al mittente a sue spese.</p>
<h2>5. Cambi</h2>
<p>I cambi sono possibili solo se il pezzo richiesto è disponibile in magazzino. In caso contrario, verrà effettuato un rimborso. Contattaci prima di restituire il pezzo per verificare la disponibilità del cambio desiderato.</p>
HTML,
];
foreach ($cms10 as $lang => $html) {
    setCms($db, 10, $lang, $html);
}

/* ===================== Bloc personnalisé accueil (ps_info_lang) ===================== */
$info = [
    1 => '<h2>Do you want to sell your motorcycle exhaust line?</h2><p>We buy back used exhaust lines. Get a quick estimate on our dedicated website.</p><p><a class="btn btn-primary" href="https://power-exhaust.com" target="_blank" rel="noopener nofollow">Sell my line</a></p>',
    2 => "<h2>Vous souhaitez vendre votre ligne d'échappement moto ?</h2><p>Nous rachetons vos lignes d'échappement d'occasion. Obtenez une estimation rapide sur notre site dédié.</p><p><a class=\"btn btn-primary\" href=\"https://power-exhaust.com\" target=\"_blank\" rel=\"noopener nofollow\">Vendre ma ligne</a></p>",
    3 => '<h2>¿Quiere vender su línea de escape de moto?</h2><p>Compramos líneas de escape de ocasión. Obtenga un presupuesto rápido en nuestro sitio web dedicado.</p><p><a class="btn btn-primary" href="https://power-exhaust.com" target="_blank" rel="noopener nofollow">Vender mi línea</a></p>',
    4 => '<h2>Vuoi vendere la tua linea di scarico per moto?</h2><p>Acquistiamo linee di scarico usate. Ottieni una valutazione rapida sul nostro sito dedicato.</p><p><a class="btn btn-primary" href="https://power-exhaust.com" target="_blank" rel="noopener nofollow">Vendi la mia linea</a></p>',
];
foreach ($info as $lang => $html) {
    $ok = $db->execute(
        'UPDATE `' . _DB_PREFIX_ . 'info_lang` SET text=\'' . pSQL($html, true) . '\' WHERE id_info=1 AND id_shop=1 AND id_lang=' . (int) $lang
    );
    echo "info lang $lang : " . ($ok ? 'ok' : 'ECHEC') . "\n";
}

/* ===================== Libellé bloc footer (ps_link_block_lang id 2) ===================== */
$linkLabels = [3 => 'Nuestra empresa', 4 => 'La nostra azienda'];
foreach ($linkLabels as $lang => $label) {
    $ok = $db->execute(
        'UPDATE `' . _DB_PREFIX_ . 'link_block_lang` SET name=\'' . pSQL($label) . '\' WHERE id_link_block=2 AND id_lang=' . (int) $lang
    );
    echo "link_block_lang 2 lang $lang : " . ($ok ? 'ok' : 'ECHEC') . "\n";
}

echo "TERMINE\n";
