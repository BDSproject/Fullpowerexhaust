<?php
/**
 * Configure les modules standards de la page d'accueil (FullPowerExhaust)
 * - ps_imageslider : hero
 * - ps_banner      : bandeau Black Friday
 * - ps_customtext  : bloc rachat
 * - blockreassurance : bandeau réassurance
 * À exécuter sur le VPS : php tools/configure_home_modules.php
 */
define('_PS_ADMIN_DIR_', '/var/www/html/admin123');
require_once '/var/www/html/config/config.inc.php';

$db = Db::getInstance();
$langs = Language::getLanguages(false);
$ids = array_map(fn ($l) => (int) $l['id_lang'], $langs);
$base = 'https://fullpowerexhaust.com/';
echo "Langues : " . implode(',', $ids) . "\n";

/* ---------- 1. ps_imageslider : slide hero ---------- */
$slideImg = 'hero.jpeg';
$slideUrl = $base . '6-echappements-moto';
foreach ($ids as $idLang) {
    $db->execute(
        'UPDATE `' . _DB_PREFIX_ . "homeslider_slides_lang`
         SET image='" . pSQL($slideImg) . "', url='" . pSQL($slideUrl) . "',
             title='FullPowerExhaust', legend='FullPowerExhaust',
             description='Spécialiste de l\\'échappement performance'
         WHERE id_homeslider_slides=1 AND id_lang=" . $idLang
    );
}
$db->execute('UPDATE `' . _DB_PREFIX_ . 'homeslider_slides` SET active=1, position=1 WHERE id_homeslider_slides=1');
$db->execute('UPDATE `' . _DB_PREFIX_ . 'homeslider_slides` SET active=0 WHERE id_homeslider_slides IN (2,3)');
echo "→ ps_imageslider configuré (slide 1 = hero.jpeg)\n";

/* ---------- 2. ps_banner : Black Friday ---------- */
$bannerImg = 'fullpower_blackfriday.jpg';
$vImg = $vLink = $vDesc = [];
foreach ($langs as $l) {
    $id = (int) $l['id_lang'];
    $vImg[$id] = $bannerImg;
    $vLink[$id] = $base . '6-echappements-moto';
    $vDesc[$id] = 'Black Friday -10% sur tout notre site - Code promo K2DM8V31';
}
Configuration::updateValue('BANNER_IMG', $vImg);
Configuration::updateValue('BANNER_LINK', $vLink);
Configuration::updateValue('BANNER_DESC', $vDesc);
echo "→ ps_banner configuré (blackfriday)\n";

/* ---------- 3. ps_customtext : bloc rachat ---------- */
$custom = '<h2>Vous souhaitez vendre votre ligne d\'échappement moto ?</h2>'
    . '<p>Nous rachetons vos lignes d\'échappement d\'occasion. '
    . 'Obtenez une estimation rapide sur notre site dédié.</p>'
    . '<p><a class="btn btn-primary" href="https://power-exhaust.com" target="_blank" rel="noopener nofollow">Vendre ma ligne</a></p>';
foreach ($ids as $idLang) {
    $db->execute(
        'UPDATE `' . _DB_PREFIX_ . "info_lang` SET text='" . pSQL($custom, true) . "'
         WHERE id_info=1 AND id_shop=1 AND id_lang=" . $idLang
    );
}
echo "→ ps_customtext configuré (bloc rachat)\n";

/* ---------- 4. blockreassurance : 4 arguments ---------- */
$reassurance = [
    1 => ['Performance', 'Contrôlée avant mise en vente'],
    2 => ['Sonorité unique', 'Chaque ligne testée à l\'oreille'],
    3 => ['Qualité garantie', 'Pièces inspectées et certifiées'],
];
foreach ($reassurance as $idPs => $data) {
    foreach ($ids as $idLang) {
        $db->execute(
            'UPDATE `' . _DB_PREFIX_ . "psreassurance_lang`
             SET title='" . pSQL($data[0]) . "', description='" . pSQL($data[1]) . "'
             WHERE id_psreassurance=" . (int) $idPs . ' AND id_lang=' . $idLang
        );
    }
}
echo "→ blockreassurance mis à jour\n";

/* ---------- 5. Hooks : displayHome ---------- */
$order = ['ps_imageslider' => 1, 'ps_customtext' => 2, 'ps_banner' => 3];
$idHome = (int) Hook::getIdByName('displayHome');
foreach ($order as $name => $position) {
    $module = Module::getInstanceByName($name);
    if (!$module) {
        echo "!! module $name introuvable\n";
        continue;
    }
    $idModule = (int) $module->id;
    $exists = (int) $db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'hook_module` WHERE id_hook=' . $idHome . ' AND id_module=' . $idModule);
    if (!$exists) {
        $module->registerHook('displayHome');
        echo "  + hook displayHome ajouté pour $name\n";
    }
    $db->execute('UPDATE `' . _DB_PREFIX_ . 'hook_module` SET position=' . (int) $position . ' WHERE id_hook=' . $idHome . ' AND id_module=' . $idModule);
}
echo "→ hooks displayHome configurés\n";

/* ---------- 6. Nettoyage cache ---------- */
Tools::clearAllCache();
echo "→ cache vidé\n";
echo "TERMINE\n";
