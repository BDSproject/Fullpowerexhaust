<?php
/**
 * "Ficelle" toutes les clauses liées à la douane sur les pages CMS,
 * à l'avantage de FULLPOWEREXHAUST, SANS toucher aux dates de mise à jour.
 *
 * Pages modifiées :
 *  - id_cms=3  CGV                   (ajout mention douane article 5 - l'article 8 est déjà fait)
 *  - id_cms=1  Livraison             (section douane + non-remboursement)
 *  - id_cms=9  Politique de remboursement (cas exclus + section douane)
 *  - id_cms=10 Conditions de retour   (frais de retour + section douane)
 *
 * Idempotent : ne réinsère pas si déjà présent.
 * À exécuter sur le VPS : php /tmp/update_cgv_customs_all.php
 */
define('_PS_ADMIN_DIR_', '/var/www/html/admin123');
require_once '/var/www/html/config/config.inc.php';

$db = Db::getInstance();

function getCmsContent($db, $idCms, $idLang)
{
    return $db->getValue('SELECT content FROM `' . _DB_PREFIX_ . 'cms_lang` WHERE id_cms=' . (int) $idCms . ' AND id_lang=' . (int) $idLang);
}

function setCmsContent($db, $idCms, $idLang, $newContent)
{
    return $db->execute(
        'UPDATE `' . _DB_PREFIX_ . "cms_lang` SET content='" . pSQL($newContent, true) . "' WHERE id_cms=" . (int) $idCms . ' AND id_lang=' . (int) $idLang
    );
}

function applyInsert($db, $idCms, $idLang, $anchor, $marker, $html, $before = true)
{
    $content = getCmsContent($db, $idCms, $idLang);
    if ($content === null || $content === false) {
        echo "CMS $idCms lang $idLang : contenu introuvable\n";
        return;
    }
    if (strpos($content, $marker) !== false) {
        echo "CMS $idCms lang $idLang : deja present\n";
        return;
    }
    if (strpos($content, $anchor) === false) {
        echo "CMS $idCms lang $idLang : ancre introuvable\n";
        return;
    }
    $new = str_replace($anchor, $before ? ($html . "\n\n" . $anchor) : ($anchor . "\n\n" . $html), $content);
    $ok = setCmsContent($db, $idCms, $idLang, $new);
    echo "CMS $idCms lang $idLang : " . ($ok ? 'mis a jour' : 'ECHEC') . "\n";
}

function appendContent($db, $idCms, $idLang, $marker, $html)
{
    $content = getCmsContent($db, $idCms, $idLang);
    if ($content === null || $content === false) {
        $content = '';
    }
    if (strpos($content, $marker) !== false) {
        echo "CMS $idCms lang $idLang : deja present\n";
        return;
    }
    $new = rtrim($content) . "\n\n" . $html;
    $ok = setCmsContent($db, $idCms, $idLang, $new);
    echo "CMS $idCms lang $idLang : " . ($ok ? 'mis a jour' : 'ECHEC') . "\n";
}

/* ==========================================================================
 * 1. CGV (id_cms=3) - mention douane dans l'article 5 (Prix)
 *    L'article 8 contient déjà les clauses frais de douane / colis bloqué.
 * ========================================================================== */
$cgv = [
    1 => [
        'anchor' => '<h2>Article 6 - Order</h2>',
        'marker' => 'prices exclude customs duties',
        'html' => '<p>For deliveries outside the European Union, prices exclude customs duties, import duties, taxes and customs clearance fees, which are payable by the Customer (see Article 8).</p>',
    ],
    2 => [
        'anchor' => '<h2>Article 6 - Commande</h2>',
        'marker' => 'Les prix s\'entendent hors frais de douane',
        'html' => '<p>Pour les livraisons à destination de pays situés hors de l\'Union européenne, les prix s\'entendent hors frais de douane, droits d\'importation, taxes et frais de dédouanement, qui sont à la charge du Client (voir article 8).</p>',
    ],
    3 => [
        'anchor' => '<h2>Artículo 6 - Pedido</h2>',
        'marker' => 'los precios no incluyen los derechos aduaneros',
        'html' => '<p>Para las entregas en países situados fuera de la Unión Europea, los precios no incluyen los derechos aduaneros, aranceles de importación, impuestos y gastos de despacho aduanero, que corren a cargo del Cliente (véase el artículo 8).</p>',
    ],
    4 => [
        'anchor' => '<h2>Articolo 6 - Ordine</h2>',
        'marker' => 'i prezzi si intendono al netto di dazi doganali',
        'html' => '<p>Per le consegne in paesi situati fuori dall\'Unione Europea, i prezzi si intendono al netto di dazi doganali, diritti di importazione, imposte e spese di sdoganamento, a carico del Cliente (vedi articolo 8).</p>',
    ],
];
foreach ($cgv as $lang => $d) {
    applyInsert($db, 3, $lang, $d['anchor'], $d['marker'], $d['html'], true);
}

/* ==========================================================================
 * 2. Page Livraison (id_cms=1)
 * ========================================================================== */
$livraisonFr = '<h2>Douane et importation (hors Union européenne)</h2>'
    . '<p>Pour les livraisons à destination de pays situés hors de l\'Union européenne, les frais de douane, droits d\'importation, taxes (notamment TVA) et frais de dédouanement sont à la charge exclusive du Client. Le Vendeur n\'a aucune obligation de les prendre en charge. Si un colis est bloqué, retenu ou saisi par les autorités douanières et que le Client ou l\'importateur refuse de payer les frais, droits et taxes exigés, aucun remboursement ne sera accordé : le prix de vente et les frais de livraison restent acquis au Vendeur. Les délais de dédouanement ne sont pas sous le contrôle du Vendeur et n\'ouvrent droit à aucune indemnité.</p>';

$livraisonEn = '<h2>Customs and imports (outside the European Union)</h2>'
    . '<p>For deliveries outside the European Union, customs duties, import duties, taxes (including VAT) and customs clearance fees are solely at the Customer\'s expense. The Seller is under no obligation to pay them. If a parcel is held, detained or seized by the customs authorities and the Customer or importer refuses to pay the required duties, fees and taxes, no refund will be granted: the sale price and delivery costs remain due to the Seller. Customs clearance times are outside the Seller\'s control and give rise to no compensation.</p>';

appendContent($db, 1, 2, 'Douane et importation (hors Union européenne)', $livraisonFr);
appendContent($db, 1, 3, 'Douane et importation (hors Union européenne)', $livraisonFr);
appendContent($db, 1, 4, 'Douane et importation (hors Union européenne)', $livraisonFr);
appendContent($db, 1, 1, 'Customs and imports (outside the European Union)', $livraisonEn);

/* ==========================================================================
 * 3. Politique de remboursement (id_cms=9)
 * ========================================================================== */
$remboursementFr = '<h2>5. Douane et importation (hors Union européenne)</h2>'
    . '<p>Pour les envois hors Union européenne, les frais de douane, droits d\'importation, taxes et frais de dédouanement sont à la charge exclusive du Client. Si un colis est bloqué, retenu ou saisi par les autorités douanières et que le Client ou l\'importateur refuse de payer les sommes exigées, aucun remboursement ne sera accordé : le prix de vente et les frais de livraison restent acquis au Vendeur. Les délais de dédouanement ne sont pas sous le contrôle du Vendeur et n\'ouvrent droit à aucune indemnité.</p>';

$remboursementEn = '<h2>5. Customs and imports (outside the European Union)</h2>'
    . '<p>For shipments outside the European Union, customs duties, import duties, taxes and customs clearance fees are solely at the Customer\'s expense. If a parcel is held, detained or seized by the customs authorities and the Customer or importer refuses to pay the amounts required, no refund will be granted: the sale price and delivery costs remain due to the Seller. Customs clearance times are outside the Seller\'s control and give rise to no compensation.</p>';

// Cas exclus du remboursement : ajout d'un item dans la liste + section douane (FR/ES/IT partagent le FR)
foreach ([2, 3, 4] as $lang) {
    $c = getCmsContent($db, 9, $lang);
    if ($c !== false && strpos($c, 'Colis bloqué, retenu ou saisi en douane') === false
        && strpos($c, '</ul><h2>4. Modalités de remboursement</h2>') !== false) {
        $new = str_replace(
            '</ul><h2>4. Modalités de remboursement</h2>',
            '<li>Colis bloqué, retenu ou saisi en douane (hors Union européenne) : si le Client ou l\'importateur refuse de payer les frais de douane, droits, taxes et frais de dédouanement exigés, aucun remboursement ne sera accordé ; le prix de vente et les frais de livraison restent acquis au Vendeur.</li></ul><h2>4. Modalités de remboursement</h2>',
            $c
        );
        echo "CMS 9 lang $lang (item liste) : " . (setCmsContent($db, 9, $lang, $new) ? 'mis a jour' : 'ECHEC') . "\n";
    } else {
        echo "CMS 9 lang $lang (item liste) : deja present/introuvable\n";
    }
    // Section douane avant "5. Contact" + renumérotation contact en 6.
    $c = getCmsContent($db, 9, $lang);
    if ($c !== false && strpos($c, 'Douane et importation (hors Union européenne)') === false
        && strpos($c, '<h2>5. Contact</h2>') !== false) {
        $new = str_replace('<h2>5. Contact</h2>', $remboursementFr . "\n\n<h2>6. Contact</h2>", $c);
        echo "CMS 9 lang $lang (section) : " . (setCmsContent($db, 9, $lang, $new) ? 'mis a jour' : 'ECHEC') . "\n";
    } else {
        echo "CMS 9 lang $lang (section) : deja present/introuvable\n";
    }
}

// Langue 1 (EN) : contenu vide -> on ajoute la section douane en anglais
$c1 = getCmsContent($db, 9, 1);
if ($c1 !== false && trim($c1) === '') {
    echo "CMS 9 lang 1 : " . (setCmsContent($db, 9, 1, $remboursementEn) ? 'mis a jour (section EN)' : 'ECHEC') . "\n";
} else {
    echo "CMS 9 lang 1 : deja rempli\n";
}

/* ==========================================================================
 * 4. Conditions de retour (id_cms=10)
 * ========================================================================== */
$retourFraisFr = '<p>Pour tout retour en provenance d\'un pays situé hors de l\'Union européenne, les frais de douane, droits d\'importation, taxes et frais de dédouanement sont à la charge exclusive du Client.</p>';

$retourSectionFr = '<p><strong>Douane et importation (hors Union européenne) :</strong> les frais de douane, droits d\'importation, taxes et frais de dédouanement liés à un retour ou à un envoi hors Union européenne sont à la charge exclusive du Client. Si un colis est bloqué, retenu ou saisi en douane et que le Client ou l\'importateur refuse de payer les sommes exigées, aucun remboursement ne sera accordé et le colis pourra être abandonné ou détruit par les autorités douanières.</p>';

$retourSectionEn = '<p><strong>Customs and imports (outside the European Union):</strong> customs duties, import duties, taxes and customs clearance fees relating to a return or a shipment outside the European Union are solely at the Customer\'s expense. If a parcel is held, detained or seized by customs and the Customer or importer refuses to pay the amounts required, no refund will be granted and the parcel may be abandoned or destroyed by the customs authorities.</p>';

foreach ([2, 3, 4] as $lang) {
    $c = getCmsContent($db, 10, $lang);
    if ($c !== false && strpos($c, 'Pour tout retour en provenance d\'un pays situé hors de l\'Union européenne') === false
        && strpos($c, '<h2>4. Délai de traitement</h2>') !== false) {
        $new = str_replace('<h2>4. Délai de traitement</h2>', $retourSectionFr . "\n\n" . $retourFraisFr . "\n\n<h2>4. Délai de traitement</h2>", $c);
        echo "CMS 10 lang $lang : " . (setCmsContent($db, 10, $lang, $new) ? 'mis a jour' : 'ECHEC') . "\n";
    } else {
        echo "CMS 10 lang $lang : deja present/introuvable\n";
    }
}

$c1 = getCmsContent($db, 10, 1);
if ($c1 !== false && trim($c1) === '') {
    echo "CMS 10 lang 1 : " . (setCmsContent($db, 10, 1, $retourSectionEn) ? 'mis a jour (section EN)' : 'ECHEC') . "\n";
} else {
    echo "CMS 10 lang 1 : deja rempli\n";
}

echo "TERMINE\n";
