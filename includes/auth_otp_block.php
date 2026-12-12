<?php
/**
 * Section « code de confirmation » d'un formulaire e-mail (js/auth-modes-otp.js).
 * Cachée au départ ; elle s'ouvre sous l'adresse une fois le code envoyé.
 */
?>
<div class="al-otp" hidden>
    <p class="al-otp__sent">
        <i class="fas fa-envelope-open-text" aria-hidden="true"></i>
        <span>Code envoyé à <strong class="al-otp__to"></strong></span>
    </p>
    <label class="al-label" for="<?php echo htmlspecialchars($otp_code_id ?? 'otp_code', ENT_QUOTES, 'UTF-8'); ?>">Code de confirmation</label>
    <input class="al-otp__input" type="text" id="<?php echo htmlspecialchars($otp_code_id ?? 'otp_code', ENT_QUOTES, 'UTF-8'); ?>" name="code"
        inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" placeholder="••••••" aria-describedby="<?php echo htmlspecialchars(($otp_code_id ?? 'otp_code') . '_aide', ENT_QUOTES, 'UTF-8'); ?>">
    <p class="al-otp__help" id="<?php echo htmlspecialchars(($otp_code_id ?? 'otp_code') . '_aide', ENT_QUOTES, 'UTF-8'); ?>">6 chiffres, valable 10 minutes. Pensez à regarder dans les courriers indésirables.</p>
    <div class="al-otp__links">
        <button type="button" class="al-link" data-otp-resend>Renvoyer le code</button>
        <button type="button" class="al-link al-link--muted" data-otp-edit>Changer d’adresse</button>
    </div>
</div>
<p class="al-otp-msg" role="status" aria-live="polite" hidden></p>
