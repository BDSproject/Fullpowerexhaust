<?php
/**
 * Ajoute le médiateur de la consommation (CM2C) dans l'article 13 des CGV
 * dans les 4 langues. Ne modifie AUCUNE date de mise à jour.
 * Idempotent.
 * À exécuter sur le VPS : php /tmp/update_cgv_mediateur.php
 */
define('_PS_ADMIN_DIR_', '/var/www/html/admin123');
require_once '/var/www/html/config/config.inc.php';

$db = Db::getInstance();

$data = [
    1 => [
        'anchor' => '<p>Failing an amicable agreement, the dispute will be brought before the competent French courts.',
        'html' => '<p><strong>Consumer mediator:</strong> the Customer may have free recourse to the <strong>Centre de la Médiation de la Consommation de Conciliateurs de Justice (CM2C)</strong>, 49 rue de Ponthieu, 75008 Paris - website: <a href="https://www.cm2c.net" target="_blank" rel="noopener">www.cm2c.net</a> - telephone: 01 89 47 00 14. The dispute may be submitted to the mediator via the online referral form available on its website (a prior written complaint to customer service is required). Mediation takes place in French.</p>',
    ],
    2 => [
        'anchor' => '<p>À défaut d\'accord amiable, le litige sera porté devant les juridictions françaises compétentes.',
        'html' => '<p><strong>Médiateur de la consommation :</strong> le Client peut recourir gratuitement au <strong>Centre de la Médiation de la Consommation de Conciliateurs de Justice (CM2C)</strong>, 49 rue de Ponthieu, 75008 Paris - site web : <a href="https://www.cm2c.net" target="_blank" rel="noopener">www.cm2c.net</a> - téléphone : 01 89 47 00 14. Le litige peut être soumis au médiateur par le formulaire de saisine disponible en ligne sur son site web (une réclamation écrite préalable auprès du service client est requise). La médiation se déroule en langue française.</p>',
    ],
    3 => [
        'anchor' => '<p>A falta de acuerdo amistoso, el litigio se someterá a los tribunales franceses competentes.',
        'html' => '<p><strong>Mediador de consumo:</strong> el Cliente puede recurrir gratuitamente al <strong>Centre de la Médiation de la Consommation de Conciliateurs de Justice (CM2C)</strong>, 49 rue de Ponthieu, 75008 Paris - sitio web: <a href="https://www.cm2c.net" target="_blank" rel="noopener">www.cm2c.net</a> - teléfono: 01 89 47 00 14. El litigio puede someterse al mediador mediante el formulario de reclamación en línea disponible en su sitio web (se requiere una reclamación escrita previa al servicio de atención al cliente). La mediación se desarrolla en lengua francesa.</p>',
    ],
    4 => [
        'anchor' => '<p>In mancanza di accordo amichevole, la controversia sarà portata dinanzi ai tribunali francesi competenti.',
        'html' => '<p><strong>Mediatore del consumo:</strong> il Cliente può ricorrere gratuitamente al <strong>Centre de la Médiation de la Consommation de Conciliateurs de Justice (CM2C)</strong>, 49 rue de Ponthieu, 75008 Paris - sito web: <a href="https://www.cm2c.net" target="_blank" rel="noopener">www.cm2c.net</a> - telefono: 01 89 47 00 14. La controversia può essere sottoposta al mediatore tramite il modulo di richiesta online disponibile sul suo sito web (è necessario un previo reclamo scritto al servizio clienti). La mediazione si svolge in lingua francese.</p>',
    ],
];

foreach ($data as $lang => $d) {
    $content = $db->getValue('SELECT content FROM `' . _DB_PREFIX_ . 'cms_lang` WHERE id_cms=3 AND id_lang=' . (int) $lang);
    if (!$content) {
        echo "lang $lang : contenu introuvable\n";
        continue;
    }
    if (strpos($content, 'CM2C') !== false) {
        echo "lang $lang : deja present\n";
        continue;
    }
    if (strpos($content, $d['anchor']) === false) {
        echo "lang $lang : ancre introuvable\n";
        continue;
    }
    $new = str_replace($d['anchor'], $d['html'] . "\n\n" . $d['anchor'], $content);
    $ok = $db->execute(
        'UPDATE `' . _DB_PREFIX_ . "cms_lang` SET content='" . pSQL($new, true) . "' WHERE id_cms=3 AND id_lang=" . (int) $lang
    );
    echo "lang $lang : " . ($ok ? 'mis a jour' : 'ECHEC') . "\n";
}

echo "TERMINE\n";
