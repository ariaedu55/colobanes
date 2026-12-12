<?php
/**
 * Résolution de l'adresse client derrière le proxy.
 *
 * En production, nginx termine TLS et Apache voit REMOTE_ADDR=127.0.0.1.
 * Cloudflare fournit CF-Connecting-IP ; nginx peut fournir X-Real-IP.
 * Ces en-têtes ne sont acceptés que si le pair immédiat est un proxy local
 * (loopback ou réseau privé), jamais depuis un client Internet direct.
 */

if (!function_exists('client_ip_is_proxy_peer')) {
    function client_ip_is_proxy_peer(string $ip): bool
    {
        if ($ip === '' || !filter_var($ip, FILTER_VALIDATE_IP)) {
            return false;
        }
        if ($ip === '127.0.0.1' || $ip === '::1') {
            return true;
        }
        // Adresse privée ou réservée : pair interne (proxy, conteneur, load-balancer).
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    }
}

if (!function_exists('client_ip_resolve')) {
    function client_ip_resolve(): string
    {
        static $resolved = null;
        if ($resolved !== null) {
            return $resolved;
        }

        $peer = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
        $candidates = [];

        if (client_ip_is_proxy_peer($peer)) {
            // Ordre de confiance : Cloudflare, puis nginx.
            $candidates[] = trim((string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''));
            $candidates[] = trim((string) ($_SERVER['HTTP_X_REAL_IP'] ?? ''));
        }

        foreach ($candidates as $candidate) {
            if ($candidate !== '' && filter_var($candidate, FILTER_VALIDATE_IP)) {
                return $resolved = $candidate;
            }
        }

        return $resolved = ($peer !== '' ? $peer : '0.0.0.0');
    }
}
