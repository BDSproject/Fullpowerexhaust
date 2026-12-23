<?php
/**
 * Met à jour l'hébergeur dans les mentions légales (id_cms=2) :
 * O2switch -> OVH SAS (informations officielles OVHcloud).
 * Ne touche aucune date de mise à jour.
 */
define('_PS_ADMIN_DIR_', '/var/www/html/admin123');
require_once '/var/www/html/config/config.inc.php';

$db = Db::getInstance();

$data = [
    1 => [
        'old' => '<p>The website is hosted by <strong>O2switch</strong>, SAS, whose registered office is located at 222-224 Boulevard Gustave Flaubert, 63000 Clermont-Ferrand, France. Telephone: 04 44 44 60 40.</p>',
        'new' => '<p>The website is hosted by <strong>OVH SAS</strong> (OVHcloud), a French simplified joint stock company with a share capital of €10,069,020, whose registered office is located at 2 rue Kellermann, 59100 Roubaix, France - RCS Lille Métropole 424 761 419 - Intra-community VAT: FR 22 424 761 419. Telephone: 1007 (from France) or +33 9 72 10 10 07. Website: <a href="https://www.ovhcloud.com" target="_blank" rel="noopener">www.ovhcloud.com</a>.</p>',
    ],
    2 => [
        'old' => '<p>Le site est hébergé par la société <strong>O2switch</strong>, SAS, dont le siège social est situé au 222-224 Boulevard Gustave Flaubert, 63000 Clermont-Ferrand, France. Téléphone : 04 44 44 60 40.</p>',
        'new' => '<p>Le site est hébergé par la société <strong>OVH SAS</strong> (OVHcloud), SAS au capital de 10 069 020 €, dont le siège social est situé au 2 rue Kellermann, 59100 Roubaix, France - RCS Lille Métropole 424 761 419 - TVA intracommunautaire : FR 22 424 761 419. Téléphone : 1007 (depuis la France) ou +33 9 72 10 10 07. Site web : <a href="https://www.ovhcloud.com" target="_blank" rel="noopener">www.ovhcloud.com</a>.</p>',
    ],
    3 => [
        'old' => '<p>El sitio está alojado por <strong>O2switch</strong>, SAS, con domicilio social en 222-224 Boulevard Gustave Flaubert, 63000 Clermont-Ferrand, Francia. Teléfono: 04 44 44 60 40.</p>',
        'new' => '<p>El sitio está alojado por <strong>OVH SAS</strong> (OVHcloud), sociedad por acciones simplificada con un capital social de 10 069 020 €, con domicilio social en 2 rue Kellermann, 59100 Roubaix, Francia - RCS Lille Métropole 424 761 419 - IVA intracomunitario: FR 22 424 761 419. Teléfono: 1007 (desde Francia) o +33 9 72 10 10 07. Sitio web: <a href="https://www.ovhcloud.com" target="_blank" rel="noopener">www.ovhcloud.com</a>.</p>',
    ],
    4 => [
        'old' => '<p>Il sito è ospitato da <strong>O2switch</strong>, SAS, con sede legale in 222-224 Boulevard Gustave Flaubert, 63000 Clermont-Ferrand, Francia. Telefono: 04 44 44 60 40.</p>',
        'new' => '<p>Il sito è ospitato da <strong>OVH SAS</strong> (OVHcloud), società per azioni semplificata con un capitale sociale di 10 069 020 €, con sede legale in 2 rue Kellermann, 59100 Roubaix, Francia - RCS Lille Métropole 424 761 419 - IVA intracomunitaria: FR 22 424 761 419. Telefono: 1007 (dalla Francia) o +33 9 72 10 10 07. Sito web: <a href="https://www.ovhcloud.com" target="_blank" rel="noopener">www.ovhcloud.com</a>.</p>',
    ],
];

foreach ($data as $lang => $d) {
    $content = $db->getValue('SELECT content FROM `' . _DB_PREFIX_ . 'cms_lang` WHERE id_cms=2 AND id_lang=' . (int) $lang);
    if (!$content) {
        echo "lang $lang : contenu introuvable\n";
        continue;
    }
    if (strpos($content, 'OVH SAS') !== false) {
        echo "lang $lang : deja OVH\n";
        continue;
    }
    if (strpos($content, $d['old']) === false) {
        echo "lang $lang : paragraphe O2switch introuvable\n";
        continue;
    }
    $new = str_replace($d['old'], $d['new'], $content);
    $ok = $db->execute(
        'UPDATE `' . _DB_PREFIX_ . "cms_lang` SET content='" . pSQL($new, true) . "' WHERE id_cms=2 AND id_lang=" . (int) $lang
    );
    echo "lang $lang : " . ($ok ? 'mis a jour' : 'ECHEC') . "\n";
}

echo "TERMINE\n";
