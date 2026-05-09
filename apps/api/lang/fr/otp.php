<?php

declare(strict_types=1);

return [
    'failed'   => 'Les informations d\'identification fournies ne correspondent pas à nos enregistrements. :attempts tentatives restantes.',
    'expired'  => 'Le jeton fourni est introuvable ou expiré.',
    'warning'  => 'Le jeton fourni sera verrouillé à la prochaine tentative échouée (:attempts).',
    'revoked'  => 'Les informations d\'identification fournies ont été révoquées.',
    'success'  => 'Les informations d\'identification fournies ont été confirmées avec succès.',
    'invalid'  => 'Les informations de vérification ne correspondent pas à nos enregistrements.',
    'verified' => 'OTP vérifié avec succès. Vous pouvez maintenant réinitialiser votre mot de passe.',

    'request' => [
        'failed' => 'Impossible d\'envoyer votre code de vérification.',
        'sent'   => 'Un code de vérification a été envoyé à :email.',
    ],
];
