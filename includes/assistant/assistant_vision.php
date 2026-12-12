<?php
/**
 * Recherche visuelle dans un rayon : l'IA regarde les photos des produits
 * quand la recherche par mots ne trouve aucun nom correspondant.
 *
 * Utilise Gemini (vision) si une clé est configurée. Les images sont lues en
 * mémoire, jamais stockées, et le résultat est mis en cache 7 jours.
 */

require_once __DIR__ . '/assistant_engine.php';
require_once __DIR__ . '/assistant_ai.php';
require_once dirname(__DIR__, 2) . '/models/model_produits.php';

if (!function_exists('assistant_vision_available')) {
    function assistant_vision_available(): bool
    {
        if (!function_exists('assistant_keys_load')) {
            return false;
        }
        $keys = assistant_keys_load();
        return trim((string) ($keys['gemini_api_key'] ?? '')) !== '';
    }
}

if (!function_exists('assistant_vision_cache_file')) {
    function assistant_vision_cache_file(string $key): string
    {
        $dir = dirname(__DIR__, 2) . '/storage/assistant_ia/cache';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        return $dir . '/vision_' . preg_replace('/[^a-f0-9]/', '', $key) . '.json';
    }
}

if (!function_exists('assistant_vision_cache_lire')) {
    function assistant_vision_cache_lire(string $key): ?array
    {
        $f = assistant_vision_cache_file($key);
        if (!is_readable($f)) {
            return null;
        }
        $c = json_decode((string) @file_get_contents($f), true);
        if (!is_array($c) || (int) ($c['expire'] ?? 0) < time()) {
            @unlink($f);
            return null;
        }
        return is_array($c['ids'] ?? null) ? $c['ids'] : null;
    }
}

if (!function_exists('assistant_vision_cache_ecrire')) {
    function assistant_vision_cache_ecrire(string $key, array $ids): void
    {
        @file_put_contents(
            assistant_vision_cache_file($key),
            json_encode(['expire' => time() + 604800, 'ids' => array_values(array_map('intval', $ids))], JSON_UNESCAPED_UNICODE),
            LOCK_EX
        );
    }
}

if (!function_exists('assistant_vision_gemini')) {
    /**
     * Envoie un prompt + des images à Gemini et renvoie le texte de réponse.
     *
     * @param list<array{mime:string,data:string}> $images
     */
    function assistant_vision_gemini(string $prompt, array $images, int $timeout = 14): string
    {
        $keys = assistant_keys_load();
        $key = trim((string) ($keys['gemini_api_key'] ?? ''));
        if ($key === '' || $images === []) {
            return '';
        }

        $parts = [['text' => $prompt]];
        foreach (array_slice($images, 0, 6) as $img) {
            $parts[] = ['inline_data' => [
                'mime_type' => (string) ($img['mime'] ?? 'image/jpeg'),
                'data' => (string) ($img['data'] ?? ''),
            ]];
        }

        $models = array_values(array_unique(array_merge(
            ['gemini-2.5-flash', 'gemini-2.0-flash', 'gemini-1.5-flash'],
            function_exists('assistant_ai_modeles') ? assistant_ai_modeles('gemini', []) : []
        )));

        foreach ($models as $model) {
            $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent';
            $http = assistant_ai_http($url, [
                'Content-Type: application/json',
                'x-goog-api-key: ' . $key,
            ], [
                'contents' => [['role' => 'user', 'parts' => $parts]],
                'generationConfig' => ['temperature' => 0.1, 'maxOutputTokens' => 500],
            ], $timeout);

            if (!$http['ok']) {
                $class = assistant_ai_error_class($http);
                if ($class === 'auth') {
                    return '';
                }
                continue;
            }
            $body = $http['json'];
            $txt = '';
            foreach ((array) ($body['candidates'][0]['content']['parts'] ?? []) as $part) {
                if (isset($part['text'])) {
                    $txt .= (string) $part['text'];
                }
            }
            $txt = trim($txt);
            if ($txt !== '') {
                return $txt;
            }
        }
        return '';
    }
}

if (!function_exists('assistant_vision_json')) {
    function assistant_vision_json(string $text): ?array
    {
        $start = strpos($text, '{');
        $end = strrpos($text, '}');
        if ($start === false || $end === false || $end <= $start) {
            return null;
        }
        $data = json_decode(substr($text, $start, $end - $start + 1), true);
        return is_array($data) ? $data : null;
    }
}

if (!function_exists('assistant_vision_product_image')) {
    /**
     * Image locale optimisée d'un produit, encodée en base64.
     *
     * @return array{mime:string,data:string}|null
     */
    function assistant_vision_product_image(array $produit): ?array
    {
        $rel = trim((string) ($produit['image_principale'] ?? ''));
        if ($rel === '') {
            return null;
        }
        if (!function_exists('image_optimizer_resolve_relative_path')) {
            require_once __DIR__ . '/../image_optimizer.php';
        }
        $uploadRoot = dirname(__DIR__, 2) . '/upload/';
        $rel = image_optimizer_resolve_relative_path($rel);
        $sm = image_optimizer_variant_relative_path($rel, 'sm');
        $candidates = [$sm, $rel];
        foreach ($candidates as $candidate) {
            $path = $uploadRoot . ltrim((string) $candidate, '/');
            if (!is_file($path) || filesize($path) <= 100) {
                continue;
            }
            $blob = @file_get_contents($path);
            if (!is_string($blob) || strlen($blob) > 1500000) {
                continue;
            }
            $mime = '';
            if (function_exists('finfo_open')) {
                $fi = finfo_open(FILEINFO_MIME_TYPE);
                if ($fi) {
                    $mime = (string) finfo_buffer($fi, $blob);
                }
            }
            if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                continue;
            }
            return ['mime' => $mime, 'data' => base64_encode($blob)];
        }
        return null;
    }
}

if (!function_exists('assistant_vision_general_category_id')) {
    function assistant_vision_general_category_id(string $query): int
    {
        $q = assistant_norm($query);
        if ($q === '') {
            return 0;
        }
        global $db;
        if (!$db instanceof PDO) {
            return 0;
        }
        try {
            $rows = $db->query('SELECT id, nom FROM categories_generales ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            return 0;
        }
        $best = 0;
        $bestLen = 0;
        foreach ($rows as $row) {
            $nom = assistant_norm((string) ($row['nom'] ?? ''));
            if ($nom === '') {
                continue;
            }
            if (strpos($nom, $q) !== false || strpos($q, $nom) !== false) {
                $len = mb_strlen($nom);
                if ($len > $bestLen) {
                    $bestLen = $len;
                    $best = (int) $row['id'];
                }
            }
        }
        return $best;
    }
}

if (!function_exists('assistant_vision_match_products')) {
    /**
     * Fait regarder par Gemini les photos des produits d'un rayon et renvoie
     * les produits visuellement pertinents pour la demande.
     *
     * @return list<array<string,mixed>>
     */
    function assistant_vision_match_products(string $query, int $categoryId = 0, int $limit = 6): array
    {
        $query = trim($query);
        if ($query === '' || !assistant_vision_available()) {
            return [];
        }

        $generalId = $categoryId;
        if ($generalId <= 0) {
            $generalId = assistant_vision_general_category_id($query);
        }

        $rows = [];
        try {
            if ($generalId > 0 && function_exists('get_produits_by_categorie_generale')) {
                $rows = get_produits_by_categorie_generale($generalId, null) ?: [];
            }
            if ($rows === [] && $generalId > 0) {
                $rows = search_produits_with_filters('', null, null, $generalId, 'date', 0, 30) ?: [];
            }
            if ($rows === [] && $generalId > 0) {
                // Dernier recours : les produits dont la catégorie appartient au rayon.
                global $db;
                if ($db instanceof PDO) {
                    $st = $db->prepare('SELECT p.* FROM produits p INNER JOIN categories c ON c.id = p.categorie_id WHERE c.categorie_generale_id = :gid AND p.statut IN (\'actif\',\'rupture_stock\') LIMIT 30');
                    $st->execute(['gid' => $generalId]);
                    $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
                }
            }
        } catch (Throwable $e) {
            error_log('[assistant_vision] candidates : ' . $e->getMessage());
            return [];
        }

        $rows = array_slice(array_values(array_filter($rows, 'is_array')), 0, 12);
        if ($rows === []) {
            return [];
        }

        $cacheKey = md5($query . '|' . $generalId . '|' . implode(',', array_map(static fn ($r) => (int) ($r['id'] ?? 0), $rows)));
        $cached = assistant_vision_cache_lire($cacheKey);
        if ($cached !== null) {
            $byId = [];
            foreach ($rows as $r) {
                $byId[(int) ($r['id'] ?? 0)] = $r;
            }
            $out = [];
            foreach ($cached as $id) {
                if (isset($byId[$id])) {
                    $out[] = $byId[$id];
                }
            }
            return array_slice($out, 0, $limit);
        }

        $images = [];
        $labels = [];
        foreach ($rows as $i => $r) {
            $img = assistant_vision_product_image($r);
            if ($img === null) {
                continue;
            }
            $images[] = $img;
            $labels[] = 'Produit #' . (int) ($r['id'] ?? 0) . ' : ' . mb_substr((string) ($r['nom'] ?? ''), 0, 90);
            if (count($images) >= 6) {
                break;
            }
        }
        if ($images === []) {
            return [];
        }

        $prompt = "Tu es le moteur de recherche visuelle de COLObanes. "
            . "La demande du client est : « " . $query . " ».\n"
            . "Voici des produits du rayon, chacun avec son identifiant et sa photo. "
            . "Regarde les images et sélectionne uniquement ceux qui correspondent visuellement à la demande, "
            . "même si leur nom ne contient pas le mot exact. Ignore les produits sans rapport.\n"
            . implode("\n", $labels) . "\n"
            . "Réponds UNIQUEMENT en JSON : {\"ids\": [identifiants des produits pertinents, du plus pertinent au moins pertinent]}.";

        $answer = assistant_vision_gemini($prompt, $images, 14);
        $data = $answer !== '' ? assistant_vision_json($answer) : null;
        $ids = is_array($data['ids'] ?? null) ? array_values(array_map('intval', $data['ids'])) : [];
        $ids = array_values(array_filter($ids, static fn ($id) => $id > 0));
        assistant_vision_cache_ecrire($cacheKey, $ids);

        $byId = [];
        foreach ($rows as $r) {
            $byId[(int) ($r['id'] ?? 0)] = $r;
        }
        $out = [];
        foreach ($ids as $id) {
            if (isset($byId[$id])) {
                $out[] = $byId[$id];
            }
        }
        return array_slice($out, 0, $limit);
    }
}
