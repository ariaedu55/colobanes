<?php
/**
 * Marque et textes SEO par défaut — COLObanes, Global Marketplace (achat et vente, tous pays)
 * Inclure avant seo_meta.php ou pour les expéditeurs email / factures.
 */
if (!defined('SITE_BRAND_NAME')) {
    define('SITE_BRAND_NAME', 'COLObanes');
}
if (!defined('SITE_BRAND_TAGLINE')) {
    define('SITE_BRAND_TAGLINE', 'Global Marketplace — toutes les boutiques, tous les produits, partout');
}
if (!defined('SITE_BRAND_CONTACT_EMAIL')) {
    define('SITE_BRAND_CONTACT_EMAIL', 'contact@colobanes.com');
}

if (!function_exists('site_brand_seo_title_default')) {
    function site_brand_seo_title_default() {
        return SITE_BRAND_NAME . ' — Global Marketplace | Achetez et vendez en ligne, boutiques & produits';
    }
}
if (!function_exists('site_brand_seo_description_default')) {
    function site_brand_seo_description_default() {
        return SITE_BRAND_NAME . ' est un marketplace global qui rassemble des boutiques en ligne du monde entier au même endroit. '
            . 'Mode, alimentaire, high-tech, artisanat, beauté, téléphones, électroménager et plus. '
            . 'Achetez auprès de vendeurs de tous les pays, ou ouvrez gratuitement votre boutique en quelques minutes.';
    }
}
if (!function_exists('site_brand_seo_keywords_default')) {
    function site_brand_seo_keywords_default() {
        return implode(', ', [
            'COLObanes', 'Colobanes', 'COLOBANES', 'colobanes', 'colobanes.com', 'Colobanes.com',
            'Colobanes marketplace', 'global marketplace', 'marketplace international', 'marketplace en ligne',
            'marché en ligne', 'achat en ligne', 'vente en ligne', 'shopping en ligne', 'e-commerce',
            'boutique en ligne', 'créer une boutique en ligne', 'ouvrir une boutique', 'vendre en ligne',
            'plateforme marketplace', 'multi-vendeurs', 'marketplace Afrique', 'vendeurs indépendants',
            'mode', 'high-tech', 'électroménager', 'téléphones', 'beauté', 'artisanat', 'alimentaire',
            'application Colobanes', 'Colobanes app',
        ]);
    }
}
