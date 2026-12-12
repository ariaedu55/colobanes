<?php
/**
 * Modèle des e-mails de connexion (code, invitation) : logo, carte blanche, pied de page.
 * Tableaux et styles en ligne : c'est ce que lisent correctement Gmail, Outlook et Apple Mail.
 */

if (!function_exists('mail_gabarit_url_site')) {
    function mail_gabarit_url_site(): string
    {
        require_once __DIR__ . '/../includes/site_url.php';
        $url = rtrim((string) get_site_base_url(), '/');
        /* Depuis le site local, les images ne seraient pas visibles : on prend le site en ligne */
        if ($url === '' || stripos($url, 'localhost') !== false || strpos($url, '127.0.0.1') !== false) {
            $url = 'https://colobanes.com';
        }
        return $url;
    }
}

/**
 * Le code en 6 cases, comme sur les sites des banques et des hébergeurs.
 */
function mail_gabarit_cases_code(string $code): string
{
    $cases = '';
    foreach (str_split($code) as $chiffre) {
        $cases .= '<td style="padding:0 3px">'
            . '<div style="width:42px;height:52px;line-height:52px;border:1px solid #d0d5dd;border-radius:8px;background:#f2f4f7;'
            . 'font-family:\'SF Mono\',Menlo,Consolas,\'Courier New\',monospace;font-size:28px;font-weight:700;color:#101828;text-align:center">'
            . htmlspecialchars($chiffre) . '</div></td>';
    }
    return '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:0 auto"><tr>' . $cases . '</tr></table>';
}

/**
 * Bouton principal (lien).
 */
function mail_gabarit_bouton(string $libelle, string $lien): string
{
    return '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:0 auto"><tr>'
        . '<td style="border-radius:10px;background:#3564a6">'
        . '<a href="' . htmlspecialchars($lien) . '" style="display:inline-block;padding:14px 28px;font-family:Poppins,Arial,sans-serif;'
        . 'font-size:16px;font-weight:600;color:#ffffff;text-decoration:none;border-radius:10px">' . htmlspecialchars($libelle) . '</a>'
        . '</td></tr></table>';
}

/**
 * Page complète de l'e-mail.
 *
 * @param string $apercu   texte affiché dans la liste des messages, avant l'ouverture
 * @param string $titre    grand titre de la carte
 * @param string $intro    paragraphe d'introduction (HTML déjà échappé)
 * @param string $bloc     bloc central : cases du code ou bouton
 * @param string $apres    texte sous le bloc (HTML déjà échappé)
 */
function mail_gabarit_page(string $apercu, string $titre, string $intro, string $bloc, string $apres): string
{
    $site = mail_gabarit_url_site();
    $logo = $site . '/image/logo_market.png';
    $annee = date('Y');
    $p = 'font-family:Poppins,Arial,sans-serif;';

    return '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<meta name="color-scheme" content="light"><meta name="supported-color-schemes" content="light">'
        . '<title>' . htmlspecialchars($titre) . '</title></head>'
        . '<body style="margin:0;padding:0;background:#f4f6f9">'
        /* Aperçu dans la boîte de réception (caché dans le message) */
        . '<div style="display:none;max-height:0;overflow:hidden;opacity:0">' . htmlspecialchars($apercu) . '</div>'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f4f6f9">'
        . '<tr><td align="center" style="padding:28px 12px">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:480px">'

        /* Logo */
        . '<tr><td align="center" style="padding:0 0 18px">'
        . '<a href="' . htmlspecialchars($site) . '" style="text-decoration:none">'
        . '<img src="' . htmlspecialchars($logo) . '" width="170" alt="COLObanes" style="display:block;width:170px;max-width:170px;height:auto;border:0"></a>'
        . '</td></tr>'

        /* Carte */
        . '<tr><td style="background:#ffffff;border:1px solid #e4e7ec;border-top:4px solid #3564a6;border-radius:14px;padding:30px 26px">'
        . '<h1 style="' . $p . 'margin:0 0 10px;font-size:22px;line-height:1.3;font-weight:700;color:#101828;text-align:center">' . htmlspecialchars($titre) . '</h1>'
        . '<p style="' . $p . 'margin:0 0 24px;font-size:15px;line-height:1.55;color:#344054;text-align:center">' . $intro . '</p>'
        . $bloc
        . '<p style="' . $p . 'margin:24px 0 0;font-size:13px;line-height:1.55;color:#667085;text-align:center">' . $apres . '</p>'
        . '</td></tr>'

        /* Pied */
        . '<tr><td style="padding:18px 10px 0;' . $p . 'font-size:12px;line-height:1.6;color:#98a2b3;text-align:center">'
        . 'Message automatique, merci de ne pas y répondre.<br>'
        . '© ' . $annee . ' COLObanes · <a href="' . htmlspecialchars($site) . '" style="color:#667085;text-decoration:underline">colobanes.com</a>'
        . '</td></tr>'

        . '</table></td></tr></table></body></html>';
}
