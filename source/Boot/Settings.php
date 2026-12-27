<?php

/**
 * ERP | A configuração base para o sistema
 *
 *
 * Este arquivo contém as seguintes configurações:
 *
 * * PROJECT URLs
 * * DAODS DO SISTEMA
 * * REDES SOCIAL
 * * VERSION DO SISTEMA
 * * THEMES VIEW
 * * CONFIGURAÇÕES ENVIO DE MAIL
 *
 * @author Djalma Martins
 *
 */

/**
 * CONNECT
 */

use Source\Models\Auth;

$setup = \Source\Models\Settings\Settings::dados();

// O domínio do pedido decide o site. O principal usa as Configurações; os outros têm os próprios dados.
$requestHost = (string)($_SERVER["HTTP_HOST"] ?? "");
$requestSite = \Source\Services\Sites\Sites::byHost($requestHost);
if (!$requestSite->is_main) {
    foreach (["site_name" => $requestSite->name, "site_title" => $requestSite->title ?: $requestSite->name, "site_desc" => $requestSite->description, "site_phone" => $requestSite->phone, "site_whatsapp" => $requestSite->whatsapp, "mail_suport" => $requestSite->email,
        "site_photo" => "", "site_logo_svg" => "", "site_icon" => "", "site_favicon" => "", "site_street" => "", "site_number" => "", "site_complement" => "", "site_city" => "", "site_state" => "", "site_code" => "", "site_district" => "",
        "social_instagram_page" => "", "social_fb_page" => "", "social_youtube_page" => "", "social_linkedin_page" => ""] as $field => $value) {
        $setup->{$field} = (string)$value;
    }
}
date_default_timezone_set($setup->timezone_set);

/**
 * PROJECT URLs
 */
$requestHttps = (($_SERVER["HTTPS"] ?? "") !== "" && $_SERVER["HTTPS"] !== "off") || strtolower((string)($_SERVER["HTTP_X_FORWARDED_PROTO"] ?? "")) === "https";
// Só um domínio cadastrado entra nos links: o cabeçalho Host vem do navegador e pode ser forjado.
define("CONF_URL_SSL", preg_match("/^[a-z0-9.-]+(:\d{1,5})?$/i", $requestHost) && \Source\Services\Sites\Sites::knows($requestHost)
    ? ($requestHttps ? "https" : "http") . "://" . strtolower($requestHost)
    : rtrim((string)(CONF_APP_URL ?: $setup->site_domain_ssl), "/"));
define("CONF_URL_LOCAL", "https://localhost/erp");


/**
 * SITE
 */
define("CONF_SITE_NAME", "{$setup->site_name}");
define("CONF_SITE_TITLE", "{$setup->site_title}");
define("CONF_SITE_DESC", "{$setup->site_desc}");
define("CONF_SITE_LANG", "{$setup->site_lang}");
define("CONF_SITE_DOMAIN", "{$setup->site_domain_ssl}");
define("CONF_SITE_PHOTO", "{$setup->site_photo}");
define("CONF_SITE_LOGO_SVG", "{$setup->site_logo_svg}");
define("CONF_SITE_ICON", "{$setup->site_icon}");
define("CONF_SITE_FAVICON", "{$setup->site_favicon}");
define("CONF_SITE_PHONE", "{$setup->site_phone}");
define("CONF_SITE_WHATSAPP", "{$setup->site_whatsapp}");
define("CONF_SITE_ADDR_STREET", "{$setup->site_street}");
define("CONF_SITE_ADDR_NUMBER", "{$setup->site_number}");
define("CONF_SITE_ADDR_COMPLEMENT", "{$setup->site_complement}");
define("CONF_SITE_ADDR_CITY", "{$setup->site_city}");
define("CONF_SITE_ADDR_STATE", "{$setup->site_state}");
define("CONF_SITE_ADDR_ZIPCODE", "{$setup->site_code}");
define("CONF_SITE_ADDR_DISTRICT", "{$setup->site_district}");

/**
 * SOCIAL
 */
define("CONF_SOCIAL_TWITTER_CREATOR", "{$setup->social_tw_creator}");
define("CONF_SOCIAL_TWITTER_PUBLISHER", "{$setup->social_tw_publisher}");
define("CONF_SOCIAL_FACEBOOK_APP", "{$setup->social_fb_app}");
define("CONF_SOCIAL_FACEBOOK_PAGE", "{$setup->social_fb_page}");
define("CONF_SOCIAL_FACEBOOK_AUTHOR", "{$setup->social_fb_author}");
define("CONF_SOCIAL_GOOGLE_PAGE", "{$setup->social_google_page}");
define("CONF_SOCIAL_GOOGLE_AUTHOR", "{$setup->social_google_author}");
define("CONF_SOCIAL_INSTAGRAM_PAGE", "{$setup->social_instagram_page}");
define("CONF_SOCIAL_YOUTUBE_PAGE", "{$setup->social_youtube_page}");
define("CONF_SOCIAL_LINKEDIN_PAGE", "{$setup->social_linkedin_page}");


/**
 * VIEW
 */
define("CONF_MODE", "{$setup->mode}");
define("CONF_VIEW_PATH", __DIR__ . "/../../shared/pages");
define("CONF_VIEW_EXT", "php");
define("CONF_VIEW_THEMES", "{$setup->view_theme}");
define("CONF_VIEW_SUPPORT", "{$setup->view_support}");
define("CONF_VIEW_APP", "{$setup->view_app}");
define("CONF_VIEW_ERP", "{$setup->view_erp}");
define("CONF_VIEW_STUDIO", "{$setup->view_admin}");
define("CONF_VIEW_MAIL", "{$setup->view_mail}");
define("CONF_ACCESS_SITE", (bool)($setup->access_site ?? true));
define("CONF_ACCESS_SUPPORT", (bool)($setup->access_support ?? true));

if (CONF_MODE === "2")
{
    $user = Auth::user();
    if ($user && $user->level >= 5) {
        define("CONF_VIEW_THEME", CONF_VIEW_THEMES);
    } else {
        define("CONF_VIEW_THEME", "{$setup->view_upkeep}");
    }
}else{
    define("CONF_VIEW_THEME", CONF_VIEW_THEMES);
}


/**
 * versin
 */
const VERSION_SITE = "1.0.0";
const VERSION_APP = "ALFA";
define("VERSION_STUDIO", cms("version"));
const VERSION_ERP = "ALFA";
const VERSION_SUPPORT = "1.0.0";


/**
 * MAIL
 */
define("CONF_MAIL_HOST", "{$setup->mail_host}");
define("CONF_MAIL_PORT", "{$setup->mail_port}");
define("CONF_MAIL_USER", "{$setup->mail_user}");
define("CONF_MAIL_PASS", "{$setup->mail_pass}");
define("CONF_MAIL_SENDER", ["name" => "{$setup->mail_name}", "address" => "{$setup->mail_address}"]);
define("CONF_MAIL_SUPPORT", "{$setup->mail_suport}");
define("CONF_MAIL_OPTION_LANG", "{$setup->mail_lang}");
define("CONF_MAIL_OPTION_HTML", $setup->mail_html);
define("CONF_MAIL_OPTION_AUTH", $setup->mail_auth);
define("CONF_MAIL_OPTION_SECURE", "{$setup->mail_secure}");
define("CONF_MAIL_OPTION_CHARSET", "{$setup->mail_charset}");
