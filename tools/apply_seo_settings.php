<?php
/**
 * 1) Désactive la détection automatique de langue/pays (pas de redirection
 *    automatique par navigateur/IP).
 * 2) Régénère robots.txt avec des règles cohérentes pour toutes les langues.
 * 3) Supprime les anciens sitemaps gsitemap (localhost) pour ne garder que
 *    le sitemap.xml multilingue généré par generate_sitemap.php.
 */
define('_PS_ADMIN_DIR_', '/var/www/html/admin123');
require_once '/var/www/html/config/config.inc.php';

$_SERVER['SERVER_NAME'] = $_SERVER['SERVER_NAME'] ?? 'fullpowerexhaust.com';
$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'fullpowerexhaust.com';

/* 1) Désactiver la détection automatique langue / pays */
Configuration::updateValue('PS_DETECT_LANG', 0);
Configuration::updateValue('PS_DETECT_COUNTRY', 0);
Configuration::updateValue('PS_GEOLOCATION_ENABLED', 0);
echo "PS_DETECT_LANG = 0, PS_DETECT_COUNTRY = 0, PS_GEOLOCATION_ENABLED = 0\n";

/* 2) Supprimer les anciens sitemaps gsitemap (URLs localhost:8000) */
$removed = 0;
foreach (glob('/var/www/html/*sitemap*.xml') as $f) {
    if (basename($f) === 'sitemap.xml') {
        continue;
    }
    if (@unlink($f)) {
        $removed++;
    }
}
echo "anciens sitemaps supprimes : $removed\n";

/* 3) Régénérer robots.txt (règles pour toutes les langues) */
if (Tools::generateRobotsFile(true)) {
    $rf = '/var/www/html/robots.txt';
    $content = file_get_contents($rf);
    // Remplacer toute ligne Sitemap existante par notre sitemap.xml
    $content = preg_replace('/^Sitemap:.*$/m', '', $content);
    $content = rtrim($content) . "\n\nSitemap: https://fullpowerexhaust.com/sitemap.xml\n";
    file_put_contents($rf, $content);
    @chown($rf, 'www-data');
    @chmod($rf, 0664);
    echo "robots.txt regenere\n";
} else {
    echo "ECHEC generation robots.txt (droits ?)\n";
}

echo "TERMINE\n";
