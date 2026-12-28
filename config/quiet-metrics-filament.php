<?php

return [

    // Le site affiché : sa clé publique (qm_pub_…). Même variable que le SDK
    // de mesure, donc par défaut le site que cette application mesure déjà.
    'public_key' => env('QUIET_METRICS_PUBLIC_KEY'),

    /*
     * Jeton de LECTURE (page « Jetons API » de l'espace membre), distinct des
     * clés de collecte. Lu côté serveur seulement, jamais rendu dans une page.
     * Créez-le restreint à ce seul site.
     */
    'read_token' => env('QUIET_METRICS_READ_TOKEN'),

    // L'API de lecture vit sur le même hôte que la collecte.
    'endpoint' => env('QUIET_METRICS_ENDPOINT', 'https://quietmetrics.dev/api/v1/collect'),

];
