{**
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 *}
{block name='head_charset'}
  <meta charset="utf-8">
{/block}

{* Pas de redirection automatique de langue (ni par navigateur, ni par IP/cookie) :
   chaque version a son URL distincte, et l'utilisateur change de langue via
   les liens visibles / le sélecteur. *}
{block name='head_ie_compatibility'}
  <meta http-equiv="x-ua-compatible" content="ie=edge">
{/block}

{block name='head_seo'}
  {block name='head_preload'}
    {include file='_partials/preload.tpl'}
  {/block}

  <title>{block name='head_seo_title'}{$page.meta.title}{/block}</title>

  {block name='hook_after_title_tag'}
    {hook h='displayAfterTitleTag'}
  {/block}

  <meta name="description" content="{block name='head_seo_description'}{$page.meta.description}{/block}">

  {if $page.meta.robots !== 'index'}
    <meta name="robots" content="{$page.meta.robots}">
  {/if}

  {if $page.canonical}
    <link rel="canonical" href="{$page.canonical}">
  {/if}

  {block name='head_hreflang'}
    {* hreflang : codes de langue génériques (en, fr, es, it) car une seule version
       par langue (pas de variante régionale) + x-default -> version française
       (langue par défaut de la boutique). URLs absolues, self inclus, réciproques. *}
    {foreach from=$urls.alternative_langs item=pageUrl key=code}
      {assign var='hreflangCode' value=$code|substr:0:2}
      <link rel="alternate" href="{$pageUrl}" hreflang="{$hreflangCode}">
      {if $hreflangCode == 'fr'}{assign var='hreflangDefault' value=$pageUrl}{/if}
    {/foreach}
    {if isset($hreflangDefault)}
      <link rel="alternate" href="{$hreflangDefault}" hreflang="x-default">
    {/if}
  {/block}

  {block name='head_microdata'}
    {include file='_partials/microdata/head-jsonld.tpl'}
  {/block}

  {block name='head_microdata_special'}{/block}

  {block name='head_pagination_seo'}
    {include file='_partials/pagination-seo.tpl'}
  {/block}

  {block name='head_open_graph'}
    <meta property="og:title" content="{$page.meta.title}">
    <meta property="og:description" content="{$page.meta.description}">
    <meta property="og:url" content="{$urls.current_url}">
    <meta property="og:site_name" content="{$shop.name}">
    {if !isset($product) && $page.page_name != 'product'}<meta property="og:type" content="website">{/if}
  {/block}
{/block}

{block name='head_viewport'}
  <meta name="viewport" content="width=device-width, initial-scale=1">
{/block}

{block name='head_icons'}
  <link rel="icon" type="image/vnd.microsoft.icon" href="{$shop.favicon}?{$shop.favicon_update_time}">
  <link rel="shortcut icon" type="image/x-icon" href="{$shop.favicon}?{$shop.favicon_update_time}">
{/block}

{block name='head_fonts'}
  {* FULLPOWEREXHAUST - polices du design system (Outfit + Barlow Condensed) *}
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@400;600;700;800&family=Outfit:wght@300;400;500;600&display=swap">

  {* Tunnel de commande : le SDK PayPal est le script le plus lourd de la page
     (~690 Ko, 170 Ko compressés). On ouvre la connexion au CDN par avance pour
     supprimer le temps de résolution DNS + poignée de main TLS (100 à 300 ms).
     Uniquement sur la page commande : inutile ailleurs.
     NB : on teste la classe du <body> (« page-order ») car `$page.page_name`
     vaut « order » sur l'ancien tunnel mais pas sur le nouveau. *}
  {if isset($page.body_classes['page-order']) || isset($page.body_classes['page-orderopc'])}
    <link rel="preconnect" href="https://assets.prestashop3.com" crossorigin>
    <link rel="dns-prefetch" href="https://assets.prestashop3.com">
    <link rel="preconnect" href="https://api-live.checkout.prestashop.com" crossorigin>
  {/if}
{/block}

{block name='stylesheets'}
  {include file='_partials/stylesheets.tpl' stylesheets=$stylesheets}
  {* FULLPOWEREXHAUST - custom.css est chargé ici, en direct, et NON via le
     bundle CCC : le nom du bundle ne change pas quand le contenu d'un fichier
     change (le hash dépend de la LISTE des fichiers), ce qui obligeait à vider
     le cache après chaque modification. En direct, le navigateur récupère
     toujours la dernière version.
     Pour éviter le double téléchargement, le module « fpecache » retire
     l'enregistrement core « theme-custom » du bundle (hook
     actionFrontControllerSetMedia, exécuté après FrontController::init()).
     Tailwind n'est pas enregistré par le cœur : ce lien est son seul chargement. *}
  <link rel="stylesheet" href="{$urls.theme_assets}css/custom.css" type="text/css" media="all">
  <link rel="stylesheet" href="{$urls.theme_assets}css/tailwind.css" type="text/css" media="all">
{/block}

{block name='javascript_head'}
  {include file='_partials/javascript.tpl' javascript=$javascript.head vars=$js_custom_vars}
{/block}

{block name='hook_header'}
  {$HOOK_HEADER nofilter}
{/block}

{block name='hook_extra'}{/block}
