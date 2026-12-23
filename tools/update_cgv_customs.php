<?php
/**
 * Ajoute aux CGV (id_cms=3) les clauses douane / non-remboursement.
 * - Frais de douane à la charge du client (hors UE)
 * - Pas de remboursement si colis bloqué en douane et refus de payer
 * Ne touche PAS à la date de mise à jour (contenu ni date_upd).
 * À exécuter sur le VPS : php /tmp/update_cgv_customs.php
 */
define('_PS_ADMIN_DIR_', '/var/www/html/admin123');
require_once '/var/www/html/config/config.inc.php';

$db = Db::getInstance();

$inserts = [
    1 => [
        'anchor' => '<h2>Article 9 - Right of withdrawal</h2>',
        'html' => <<<'HTML'
<p><strong>Customs duties and import taxes (outside the European Union):</strong> For deliveries to countries outside the European Union, all customs duties, import duties, taxes (including VAT) and customs clearance fees are solely at the Customer's expense. These costs are separate from the sale price and the delivery costs charged by the Seller; the Customer is responsible for them and for full payment.</p>
<p><strong>Parcel held at customs:</strong> If a parcel is held, detained or seized by the customs authorities of the destination country and the Customer (or importer) refuses to pay the required customs duties, fees and taxes, no refund will be granted. The sale price and delivery costs remain payable to the Seller; the parcel may be abandoned, destroyed or returned by the customs authorities without the Customer being entitled to any refund.</p>
HTML,
    ],
    2 => [
        'anchor' => '<h2>Article 9 - Droit de rétractation</h2>',
        'html' => <<<'HTML'
<p><strong>Frais de douane et taxes à l'importation (hors Union européenne) :</strong> Pour les livraisons à destination de pays situés hors de l'Union européenne, tous les frais de douane, droits d'importation, taxes (notamment TVA) et frais de dédouanement sont à la charge exclusive du Client. Ces frais sont indépendants du prix de vente et des frais de livraison facturés par le Vendeur ; le Client en assume la responsabilité et le paiement intégral.</p>
<p><strong>Colis bloqué en douane :</strong> Si un colis est bloqué, retenu ou saisi par les autorités douanières du pays de destination et que le Client (ou l'importateur) refuse de payer les frais de douane, droits et taxes exigés, aucun remboursement ne sera accordé. Le prix de vente et les frais de livraison restent acquis au Vendeur ; le colis pourra être abandonné, détruit ou retourné par les autorités douanières sans que le Client puisse prétendre à un remboursement.</p>
HTML,
    ],
    3 => [
        'anchor' => '<h2>Artículo 9 - Derecho de desistimiento</h2>',
        'html' => <<<'HTML'
<p><strong>Derechos aduaneros e impuestos de importación (fuera de la Unión Europea):</strong> Para las entregas en países situados fuera de la Unión Europea, todos los derechos aduaneros, aranceles de importación, impuestos (incluido el IVA) y gastos de despacho aduanero corren a cargo exclusivo del Cliente. Estos gastos son independientes del precio de venta y de los gastos de envío facturados por el Vendedor; el Cliente asume la responsabilidad y el pago íntegro.</p>
<p><strong>Paquete bloqueado en aduana:</strong> Si un paquete es bloqueado, retenido o incautado por las autoridades aduaneras del país de destino y el Cliente (o importador) se niega a pagar los derechos, gastos e impuestos aduaneros exigidos, no se concederá ningún reembolso. El precio de venta y los gastos de envío quedan adquiridos por el Vendedor; el paquete podrá ser abandonado, destruido o devuelto por las autoridades aduaneras sin que el Cliente pueda reclamar reembolso alguno.</p>
HTML,
    ],
    4 => [
        'anchor' => '<h2>Articolo 9 - Diritto di recesso</h2>',
        'html' => <<<'HTML'
<p><strong>Dazi doganali e imposte di importazione (fuori dall'Unione Europea):</strong> Per le consegne in paesi situati fuori dall'Unione Europea, tutti i dazi doganali, i diritti di importazione, le imposte (inclusa l'IVA) e le spese di sdoganamento sono esclusivamente a carico del Cliente. Tali spese sono indipendenti dal prezzo di vendita e dalle spese di spedizione fatturate dal Venditore; il Cliente ne assume la responsabilità e il pagamento integrale.</p>
<p><strong>Pacco bloccato in dogana:</strong> Se un pacco viene bloccato, trattenuto o sequestrato dalle autorità doganali del paese di destinazione e il Cliente (o l'importatore) rifiuta di pagare i dazi, le spese e le imposte doganali richieste, non sarà concesso alcun rimborso. Il prezzo di vendita e le spese di spedizione restano acquisiti al Venditore; il pacco potrà essere abbandonato, distrutto o restituito dalle autorità doganali senza che il Cliente possa reclamare alcun rimborso.</p>
HTML,
    ],
];

$markers = [
    1 => 'Parcel held at customs',
    2 => 'Colis bloqué en douane',
    3 => 'Paquete bloqueado en aduana',
    4 => 'Pacco bloccato in dogana',
];

foreach ($inserts as $idLang => $data) {
    $content = $db->getValue('SELECT content FROM `' . _DB_PREFIX_ . 'cms_lang` WHERE id_cms=3 AND id_lang=' . (int) $idLang);
    if (!$content) {
        echo "lang $idLang: pas de contenu\n";
        continue;
    }

    if (strpos($content, $markers[$idLang]) !== false) {
        echo "lang $idLang: deja present\n";
        continue;
    }

    if (strpos($content, $data['anchor']) === false) {
        echo "lang $idLang: ancre introuvable\n";
        continue;
    }

    $newContent = str_replace($data['anchor'], $data['html'] . "\n\n" . $data['anchor'], $content);

    $ok = $db->execute(
        'UPDATE `' . _DB_PREFIX_ . "cms_lang` SET content='" . pSQL($newContent, true) . "' WHERE id_cms=3 AND id_lang=" . (int) $idLang
    );
    echo "lang $idLang: " . ($ok ? 'mis a jour' : 'ECHEC') . "\n";
}

echo "TERMINE\n";
