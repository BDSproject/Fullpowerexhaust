# Migration PrestaShop → VPS OVH

Guide pas-à-pas pour transférer le PrestaShop local (Mac) vers un VPS OVH.

> Remplacer les `[placeholders]` par tes valeurs. Adapter les chemins selon ton
> OS (Debian/Ubuntu recommandés).

---

## 1. Prérequis

- [ ] Un VPS OVH avec accès **SSH** (`ssh [SSH_USER]@[VPS_IP]`).
- [ ] Le **domaine** pointé vers l'IP du VPS (enregistrement A chez le registrar).
- [ ] Un accès root ou sudo.

---

## 2. Installer la stack sur le VPS (Debian/Ubuntu)

```bash
# Se connecter
ssh [SSH_USER]@[VPS_IP]

# Mettre à jour
sudo apt update

# Apache + MariaDB d'abord
sudo apt install -y apache2 mariadb-server

# Détecter la version PHP disponible (évite de forcer une version inexistante)
PHPV=$(apt-cache search --names-only '^php[0-9]\.[0-9]-cli$' | grep -oE 'php[0-9]\.[0-9]' | head -1)
echo "PHP détecté : $PHPV"

# Installer PHP + extensions (paquets numérotés)
sudo apt install -y "$PHPV" "$PHPV-cli" "$PHPV-common" "$PHPV-mysql" \
  "$PHPV-gd" "$PHPV-intl" "$PHPV-curl" "$PHPV-zip" "$PHPV-xml" \
  "$PHPV-mbstring" "$PHPV-bcmath" "libapache2-mod-$PHPV" unzip

# opcache séparément (non bloquant)
sudo apt install -y "$PHPV-opcache" || echo "opcache absent, ignoré"

# Activer les modules Apache
sudo a2enmod rewrite headers ssl
sudo systemctl restart apache2

# Vérifier (PrestaShop 9 supporte PHP 8.1 à 8.4)
php -v
```

> ⚠️ **PHP 8.2 recommandé** pour PrestaShop 9 (pas PHP 8.5 comme en local).

---

## 3. Créer la base de données sur le VPS

```bash
sudo mysql
```

Puis dans MySQL :

```sql
CREATE DATABASE [DB_NAME] CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER '[DB_USER]'@'localhost' IDENTIFIED BY '[DB_PASSWORD]';
GRANT ALL PRIVILEGES ON [DB_NAME].* TO '[DB_USER]'@'localhost';
FLUSH PRIVILEGES;
EXIT;
```

---

## 4. Exporter la base locale (sur ton Mac)

Depuis le dossier du projet :

```bash
mysqldump -u root --default-character-set=utf8mb4 fullpowerexhaust_dev > fullpowerexhaust.sql
```

---

## 5. Transférer les fichiers (du Mac vers le VPS)

Depuis le dossier du projet, sur ton Mac :

```bash
rsync -avz --delete \
  --exclude 'var/cache/*' \
  --exclude 'var/logs/*' \
  --exclude '.git' \
  ./ [SSH_USER]@[VPS_IP]:/var/www/[SITE]/
```

> Remplace `/var/www/[SITE]` par le chemin web réel (ex. `/var/www/html`).

---

## 6. Importer la base sur le VPS

```bash
# Depuis le Mac, envoyer le dump
scp fullpowerexhaust.sql [SSH_USER]@[VPS_IP]:/tmp/

# Sur le VPS
mysql -u [DB_USER] -p[DB_PASSWORD] [DB_NAME] < /tmp/fullpowerexhaust.sql
```

---

## 7. Configurer PrestaShop (parameters.php)

Sur le VPS, éditer `app/config/parameters.php` :

```bash
nano /var/www/[SITE]/app/config/parameters.php
```

Renseigner :

```php
'database_host' => '127.0.0.1',
'database_name' => '[DB_NAME]',
'database_user' => '[DB_USER]',
'database_password' => '[DB_PASSWORD]',
'database_prefix' => 'ps_',
```

---

## 8. Mettre à jour le domaine (base de données)

```bash
mysql -u [DB_USER] -p[DB_PASSWORD] [DB_NAME]
```

Puis :

```sql
UPDATE ps_shop_url
SET domain = '[DOMAINE]', domain_ssl = '[DOMAINE]', physical_uri = '/'
WHERE id_shop_url = 1;

-- Sécurité : régénérer la clé (optionnel mais recommandé)
-- UPDATE ps_configuration SET value = MD5(RAND()) WHERE name = 'PS_CIPHER_ALGORITHM' AND 0;
EXIT;
```

---

## 9. Permissions

```bash
sudo chown -R www-data:www-data /var/www/[SITE]
sudo find /var/www/[SITE] -type d -exec chmod 755 {} \;
sudo find /var/www/[SITE] -type f -exec chmod 644 {} \;
```

---

## 10. Vider le cache + régénérer

```bash
sudo -u www-data rm -rf /var/www/[SITE]/var/cache/*
sudo -u www-data php /var/www/[SITE]/bin/console cache:clear --no-warmup 2>/dev/null || true
```

> PrestaShop régénérera le `.htaccess` au premier accès au back-office
> (ou via « Paramètres avancés → Performance »).

---

## 11. SSL (HTTPS)

```bash
# Avec certbot (Let's Encrypt)
sudo apt install -y certbot python3-certbot-apache
sudo certbot --apache -d [DOMAINE] -d www.[DOMAINE]
```

---

## 12. Tester

- [ ] Le site s'ouvre en HTTPS : `https://[DOMAINE]`
- [ ] Le back-office s'ouvre : `https://[DOMAINE]/admin123/`
- [ ] Passer une commande test (une fois fastCheckout configuré avec les clés live).

---

## En cas de problème

- **Page blanche / erreur 500** : regarder `var/logs/` et `nano /var/log/apache2/error.log`.
- **Cache corrompu** : vider `var/cache/*` (étape 10).
- **Domaines** : vérifier `ps_shop_url` (étape 8).
- **Permissions** : vérifier `www-data` (étape 9).

---

## Résumé des commandes clés

| Étape | Commande |
|---|---|
| Dump local | `mysqldump -u root fullpowerexhaust_dev > fullpowerexhaust.sql` |
| Fichiers | `rsync -avz --delete --exclude 'var/cache/*' ./ user@IP:/var/www/site/` |
| Import DB | `mysql -u DB_USER -p DB_NAME < fullpowerexhaust.sql` |
| Domaine | `UPDATE ps_shop_url SET domain='…', domain_ssl='…' WHERE id_shop_url=1;` |
