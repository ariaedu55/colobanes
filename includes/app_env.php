<?php
/**
 * Environnement applicatif explicite.
 *
 * Le mode local (journal de test OTP) ne doit jamais être choisi à partir de
 * HTTP_HOST : un en-tête Host forgé ne doit pas pouvoir détourner la livraison
 * des codes. La valeur vient de la configuration ou de APP_ENV.
 */

if (!function_exists('app_env')) {
    function app_env(): string
    {
        static $env = null;
        if ($env !== null) {
            return $env;
        }

        $value = getenv('APP_ENV');
        if (!is_string($value) || trim($value) === '') {
            $value = '';
            $cfgFile = __DIR__ . '/../config/site.php';
            if (is_file($cfgFile)) {
                $cfg = require $cfgFile;
                if (is_array($cfg) && !empty($cfg['env'])) {
                    $value = (string) $cfg['env'];
                }
            }
        }

        $value = strtolower(trim((string) $value));
        return $env = ($value !== '' ? $value : 'production');
    }
}

if (!function_exists('app_is_local')) {
    function app_is_local(): bool
    {
        return in_array(app_env(), ['local', 'development', 'dev', 'testing'], true);
    }
}
