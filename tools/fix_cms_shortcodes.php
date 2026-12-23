<?php
/**
 * Remplace les shortcodes {url entity='cms' id=X} non interprétés dans les
 * contenus CMS par les vraies URLs (préfixe de langue correct).
 * Corrige notamment le lien CGV des mentions légales (404).
 * Ne touche aucune date.
 */
define('_PS_ADMIN_DIR_', '/var/www/html/admin123');
require_once '/var/www/html/config/config.inc.php';

$db = Db::getInstance();

$isoById = [];
foreach ($db->executeS('SELECT id_lang, iso_code FROM `' . _DB_PREFIX_ . 'lang`') as $r) {
    $isoById[(int) $r['id_lang']] = $r['iso_code'];
}
$defaultLang = (int) Configuration::get('PS_LANG_DEFAULT');

$linkByCmsLang = [];
foreach ($db->executeS('SELECT id_cms, id_lang, link_rewrite FROM `' . _DB_PREFIX_ . 'cms_lang`') as $r) {
    $linkByCmsLang[(int) $r['id_cms']][(int) $r['id_lang']] = $r['link_rewrite'];
}

$rows = $db->executeS("SELECT id_cms, id_lang, content FROM `" . _DB_PREFIX_ . "cms_lang` WHERE content LIKE '%{url%'");
if (!$rows) {
    echo "Aucun shortcode a remplacer\n";
} else {
    foreach ($rows as $row) {
        $idCms = (int) $row['id_cms'];
        $idLang = (int) $row['id_lang'];
        $content = $row['content'];

        $new = preg_replace_callback(
            '~\{url\s+entity=\'cms\'\s+id=(\d+)\}~',
            function ($m) use ($idLang, $linkByCmsLang, $isoById, $defaultLang) {
                $target = (int) $m[1];
                $lr = $linkByCmsLang[$target][$idLang] ?? ($linkByCmsLang[$target][$defaultLang] ?? '');
                $prefix = ($idLang === $defaultLang) ? '' : '/' . ($isoById[$idLang] ?? '');
                return 'https://fullpowerexhaust.com' . $prefix . '/content/' . $target . '-' . $lr;
            },
            $content
        );

        if ($new !== null && $new !== $content) {
            $ok = $db->execute(
                'UPDATE `' . _DB_PREFIX_ . "cms_lang` SET content='" . pSQL($new, true) . "' WHERE id_cms=$idCms AND id_lang=$idLang"
            );
            echo "cms $idCms lang $idLang : " . ($ok ? 'ok' : 'ECHEC') . "\n";
        } else {
            echo "cms $idCms lang $idLang : inchange\n";
        }
    }
}
echo "TERMINE\n";
