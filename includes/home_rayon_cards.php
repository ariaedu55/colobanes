<?php
/**
 * Accueil — cartes « par rayon » (titre + 4 produits en 2×2), sous les bannières Promos / Nouveautés.
 * Une seule requête : produits en ligne avec photo, filtrés pays / région comme le reste du catalogue,
 * mélangés avec la graine de la visite, puis regroupés par rayon (catégorie générale) en PHP.
 *
 * Pagination : $offset / $max_rayons sur la liste complète des cartes (défilement infini de l'accueil).
 *
 * @return list<array{id:int, nom:string, href:string, produits:list<array>}>
 */
function home_rayon_cards(int $seed = 1, int $max_rayons = 12, int $par_carte = 4, int $offset = 0): array
{
    global $db;
    if (!$db instanceof PDO) {
        return [];
    }
    try {
        $rf = function_exists('produits_region_sql_with_alias') ? produits_region_sql_with_alias(null) : ['sql' => ''];
        $stmt = $db->prepare("
            SELECT p.id, p.nom, p.prix, p.prix_promotion, p.image_principale,
                   g.id AS gid, g.nom AS gnom
            FROM produits p
            JOIN categories c ON c.id = p.categorie_id
            JOIN categories_generales g ON g.id = c.categorie_generale_id
            WHERE p.statut IN ('actif', 'rupture_stock')
              AND p.image_principale IS NOT NULL AND p.image_principale <> ''
              " . ($rf['sql'] ?? '') . "
            ORDER BY CRC32(CONCAT(p.id, ':', :seed)), p.id
            LIMIT 1500
        ");
        $stmt->bindValue(':seed', max(1, $seed), PDO::PARAM_INT);
        if (function_exists('produits_bind_region_stmt')) {
            produits_bind_region_stmt($stmt, null);
        }
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        error_log('[home_rayon_cards] ' . $e->getMessage());
        return [];
    }

    $cartes = rayon_cards_from_rows($rows, $par_carte, false);
    return array_slice($cartes, max(0, $offset), $max_rayons);
}

/**
 * Regroupe des lignes produits (avec gid / gnom) en cartes rayon de $par_carte produits, en alternant les rayons.
 * $garder_restes : garde aussi les cartes incomplètes (1 à 3 produits) — page Nouveautés, où aucun produit ne doit manquer.
 * $a_la_suite : garde l'ordre d'arrivée des groupes et met toutes leurs cartes à la suite (tranches de remise des promos),
 *               au lieu d'alterner les rayons.
 */
function rayon_cards_from_rows(array $rows, int $par_carte = 4, bool $garder_restes = false, bool $a_la_suite = false): array
{
    $groupes = [];
    foreach ($rows as $r) {
        $gid = (int) $r['gid'];
        if (!isset($groupes[$gid])) {
            $groupes[$gid] = ['id' => $gid, 'nom' => (string) $r['gnom'], 'href' => $r['ghref'] ?? null, 'produits' => []];
        }
        $groupes[$gid]['produits'][] = $r;
    }

    /* Chaque rayon est découpé en cartes de 4 produits (un reste de 2–3 donne une carte à 2) */
    $paquets = [];
    foreach ($groupes as $g) {
        $href = $g['href'] ?? (function_exists('nav_categorie_generale_href')
            ? nav_categorie_generale_href($g['id'])
            : '/categorie.php?generale=' . $g['id']);
        $liste = [];
        foreach (array_chunk($g['produits'], $par_carte) as $chunk) {
            $n = count($chunk);
            if (!$garder_restes) {
                if ($n < 2) {
                    continue;
                }
                if ($n < $par_carte) {
                    $chunk = array_slice($chunk, 0, 2);
                }
            }
            $liste[] = ['id' => $g['id'], 'nom' => $g['nom'], 'href' => $href, 'produits' => $chunk];
        }
        if ($liste) {
            $paquets[] = $liste;
        }
    }

    if ($a_la_suite) {
        return $paquets ? array_merge(...$paquets) : [];
    }

    /* Ordre de défilement : une carte par rayon (cartes pleines d'abord), puis la suite des grands rayons */
    usort($paquets, static function ($x, $y) {
        return count($y[0]['produits']) <=> count($x[0]['produits']) ?: count($y) <=> count($x);
    });
    $cartes = [];
    for ($tour = 0; ; $tour++) {
        $ajout = false;
        foreach ($paquets as $liste) {
            if (isset($liste[$tour])) {
                $cartes[] = $liste[$tour];
                $ajout = true;
            }
        }
        if (!$ajout) {
            break;
        }
    }
    return $cartes;
}

/** Ajoute gid / gnom (rayon) aux produits d'une liste à partir de leur catégorie ; ceux sans rayon sont écartés. */
function rayon_rows_attach_generale(array $produits): array
{
    global $db;
    $cids = array_values(array_unique(array_filter(array_map(static function ($p) { return (int) ($p['categorie_id'] ?? 0); }, $produits))));
    if (!$cids || !$db instanceof PDO) {
        return [];
    }
    try {
        $ph = implode(',', array_fill(0, count($cids), '?'));
        $st = $db->prepare("SELECT c.id, g.id AS gid, g.nom AS gnom FROM categories c
            JOIN categories_generales g ON g.id = c.categorie_generale_id WHERE c.id IN ($ph)");
        $st->execute($cids);
        $map = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $map[(int) $r['id']] = $r;
        }
    } catch (Throwable $e) {
        error_log('[rayon_rows_attach_generale] ' . $e->getMessage());
        return [];
    }
    $out = [];
    foreach ($produits as $p) {
        $m = $map[(int) ($p['categorie_id'] ?? 0)] ?? null;
        if ($m) {
            $p['gid'] = (int) $m['gid'];
            $p['gnom'] = (string) $m['gnom'];
            $out[] = $p;
        }
    }
    return $out;
}
