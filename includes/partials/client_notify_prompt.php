<?php
/**
 * Demande d'activation des notifications push pour les acheteurs connectés
 * (site, PWA installée sur Android / iPhone). Les e-mails continuent d'être envoyés en parallèle.
 *
 * Affichage décidé par js/client-notify-prompt.js :
 *  - permission « default », appareil compatible, pas refusé dans les 14 derniers jours ;
 *  - iPhone / iPad hors PWA installée : explication « Ajouter à l'écran d'accueil » (Apple n'autorise le push qu'ainsi).
 * Variables : $enable_firebase_notifications, $firebase_notify_type.
 */
if (empty($enable_firebase_notifications) || ($firebase_notify_type ?? 'user') !== 'user') {
    return;
}
$cnp_js = __DIR__ . '/../../js/client-notify-prompt.js';
$cnp_css = __DIR__ . '/../../css/client-notify-prompt.css';
?>
<link rel="stylesheet" href="/css/client-notify-prompt.css?v=<?php echo (int) @filemtime($cnp_css); ?>">
<div class="cnp" id="clientNotifyPrompt" hidden role="dialog" aria-modal="false" aria-labelledby="cnpTitle">
    <div class="cnp__card">
        <button type="button" class="cnp__close" id="cnpClose" aria-label="Fermer">
            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
        </button>

        <div class="cnp__icon" aria-hidden="true"><i class="fa-solid fa-bell"></i></div>

        <!-- Variante standard : activer -->
        <div class="cnp__body" data-cnp-variant="ask">
            <h2 class="cnp__title" id="cnpTitle">Recevez vos alertes sur ce téléphone</h2>
            <p class="cnp__text">Suivi de commande, réponses des vendeurs, baisses de prix : on vous prévient directement, en plus de l'e-mail.</p>
            <div class="cnp__actions">
                <button type="button" class="cnp__btn cnp__btn--primary" id="btn-enable-notifications" data-notify-type="user">
                    <i class="fa-solid fa-bell" aria-hidden="true"></i> Activer les notifications
                </button>
                <button type="button" class="cnp__btn cnp__btn--ghost" id="cnpLater">Plus tard</button>
            </div>
        </div>

        <!-- Variante iPhone / iPad hors application installée -->
        <div class="cnp__body" data-cnp-variant="ios" hidden>
            <h2 class="cnp__title">Notifications sur iPhone</h2>
            <p class="cnp__text">Sur iPhone, les notifications fonctionnent une fois COLObanes ajouté à l'écran d'accueil :</p>
            <ol class="cnp__steps">
                <li>Touchez <strong>Partager</strong> <i class="fa-solid fa-arrow-up-from-bracket" aria-hidden="true"></i> dans Safari</li>
                <li>Choisissez <strong>Sur l'écran d'accueil</strong></li>
                <li>Ouvrez COLObanes depuis l'icône, puis activez les notifications</li>
            </ol>
            <div class="cnp__actions">
                <button type="button" class="cnp__btn cnp__btn--ghost cnp__btn--full" id="cnpIosOk">J'ai compris</button>
            </div>
        </div>

        <!-- Confirmation -->
        <div class="cnp__body" data-cnp-variant="done" hidden>
            <h2 class="cnp__title">C'est activé</h2>
            <p class="cnp__text">Vous recevrez vos alertes COLObanes sur cet appareil.</p>
        </div>
    </div>
</div>
<script src="/js/client-notify-prompt.js?v=<?php echo (int) @filemtime($cnp_js); ?>" defer></script>
