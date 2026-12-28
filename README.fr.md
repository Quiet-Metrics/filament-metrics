# quiet-metrics/filament-metrics

![Quiet Metrics : plugin Filament](art/banner.png)

> 🇬🇧 [English version](README.md)

[Quiet Metrics](https://quietmetrics.dev) (QuietSystems) dans [Filament](https://filamentphp.com) : une page **Audience** et des widgets qui montrent les chiffres de votre site dans votre propre administration. Le plugin ne fait que lire les statistiques, côté serveur, par l'[API de lecture](https://quietmetrics.dev/fr/docs/api). Il ne mesure rien lui-même : pour cela, utilisez le [script ou le pont Laravel](https://quietmetrics.dev/fr/docs/laravel).

Compatible Filament 4 et 5, Laravel 12 et 13, PHP >= 8.3.

![La page Audience dans un panel Filament](art/audience-fr.png)

<details>
<summary>Mode sombre</summary>

![La page Audience en mode sombre](art/audience-dark.png)

</details>

La page suit votre panel : ses couleurs, son mode clair ou sombre, sa langue (français et anglais). Aucune feuille de style à publier, aucun thème à compiler.

## Prérequis

L'API de lecture est réservée aux plans Pro et Agence et aux essais en cours. Sur un autre plan, la page indique que l'accès est refusé.

## Installation

```bash
composer require quiet-metrics/filament-metrics
```

1. Dans Quiet Metrics, **Espace membre → Jetons API**, créez un jeton **restreint à ce site**. Il ne fait que lire les statistiques et reste distinct des clés de collecte : le révoquer n'arrête jamais la mesure.
2. Ajoutez-le au `.env`, à côté de la clé publique du site :

   ```dotenv
   # Le site à afficher. Déjà renseignée si le pont Laravel mesure cette application.
   QUIET_METRICS_PUBLIC_KEY=qm_pub_xxxx
   QUIET_METRICS_READ_TOKEN=12|xxxxxxxxxxxxxxxx
   ```

3. Enregistrez le plugin dans le provider de votre panel :

   ```php
   use QuietMetrics\Filament\QuietMetricsPlugin;

   $panel->plugin(QuietMetricsPlugin::make());
   ```

La page se trouve à l'adresse `/audience` de votre panel. Après un changement du `.env` avec une configuration en cache, relancez `php artisan config:cache`.

## Un seul site, le vôtre

Le plugin montre **un site par application** : celui dont la clé publique est dans `QUIET_METRICS_PUBLIC_KEY`. C'est la variable que le pont Laravel utilise déjà : par défaut, vous voyez donc le domaine que cette application mesure. La page nomme toujours le site qui a répondu et les dates couvertes. Personne ne peut choisir un autre site depuis votre administration, et un jeton restreint à ce site ne pourrait de toute façon pas en lire un autre.

## Qui voit les chiffres

Par défaut, toute personne qui peut ouvrir le panel. Pour restreindre :

```php
$panel->plugin(
    QuietMetricsPlugin::make()
        ->authorize(fn (): bool => auth()->user()->isAdmin())
        ->navigationGroup('Site')
        ->navigationSort(10),
);
```

La règle couvre la page et les widgets, et se vérifie de nouveau à chaque requête. Un widget posé ailleurs, dans un autre panel ou une vue Blade, la suit aussi. Si aucun panel n'enregistre le plugin, un widget est visible de toute personne qui ouvre la page qui le porte.

## La page Audience

- **Chiffres** : visiteurs en ligne, puis visiteurs par jour (cumulés), pages vues, sessions, taux de rebond et durée moyenne avec leur évolution.
- **Période** : aujourd'hui, hier, 7 ou 30 derniers jours, ce mois-ci, le mois dernier, 12 derniers mois, ou deux dates. Comparée à la période précédente ou aux mêmes dates un an plus tôt.
- **Courbe** des visiteurs et des pages vues, par heure, jour, semaine ou mois selon la période.
- **Classements**, dix lignes chacun : pages (vues, entrées, sorties), sources (canal, site référent, campagne), pays, régions et langues, appareils, navigateurs et systèmes, événements.
- **Objectifs**, tous, avec leur taux de conversion.

Une personne venue deux jours compte deux fois dans « visiteurs par jour, cumulés » : Quiet Metrics ne reconnaît personne d'un jour à l'autre. Une période de comparaison qui n'a pas été mesurée affiche « Pas de comparaison », jamais une baisse.

## Des widgets sur votre tableau de bord

Chaque bloc de la page est un widget. En dehors de la page Audience, ils lisent les 30 derniers jours, ou le filtre `period` de votre tableau de bord s'il en a un :

```php
use QuietMetrics\Filament\Widgets\AudienceChart;
use QuietMetrics\Filament\Widgets\AudienceOverview;
use QuietMetrics\Filament\Widgets\Breakdown;
use QuietMetrics\Filament\Widgets\Goals;

$panel->widgets([
    AudienceOverview::class,
    AudienceChart::class,
    Breakdown::make(['group' => 'sources']),
    Goals::class,
]);
```

`group` vaut `pages`, `sources`, `places`, `devices` ou `events`.

## Configuration

Les variables d'environnement suffisent. Pour changer l'origine des valeurs :

```bash
php artisan vendor:publish --tag=quiet-metrics-filament-config
```

`QUIET_METRICS_ENDPOINT` (par défaut `https://quietmetrics.dev/api/v1/collect`) est l'adresse de collecte partagée avec le SDK de mesure ; l'API de lecture est sur le même hôte.

## Sécurité

- Le jeton de lecture reste sur le serveur. Il n'est jamais écrit dans une page, dans l'état que garde le navigateur, ni dans une clé de cache.
- Il ne part qu'en https (localhost excepté) et ne suit jamais une redirection.
- Les filtres viennent du navigateur : seules les périodes, dates et dimensions connues atteignent l'API.
- Chemins, référents et noms d'événements viennent des navigateurs de vos visiteurs : ils s'affichent toujours comme du texte, jamais comme du HTML ni comme un lien.
- Une erreur affiche un message neutre, jamais la réponse du serveur.
- Une faille à signaler ? En privé, comme l'explique [SECURITY.md](SECURITY.md).

## Cache

Les réponses restent dix minutes dans le cache de l'application, le nombre de visiteurs en ligne cinquante secondes, un échec une minute : un service qui ne répond pas ne ralentit pas chaque affichage.

- Un même chiffre n'est demandé qu'une fois à la fois, même si plusieurs personnes ouvrent la page ensemble.
- Chaque application n'envoie pas plus de 60 appels par minute, la moitié de ce que l'API accorde à un jeton.
- Si le service ne répond pas, les derniers chiffres connus restent affichés une heure au plus (cinq minutes pour les visiteurs en ligne). Un jeton refusé, lui, masque chaque chiffre dès sa lecture suivante, dix minutes au plus.

Ces règles demandent un cache partagé entre les requêtes (`redis`, `file`, ou `database` avec sa table `cache_locks`), pas `array`.

## Si vous utilisiez le widget du pont Laravel

`quiet-metrics/laravel-metrics` fournit un petit widget de tableau de bord depuis la version 0.7.0. Il continue de fonctionner et lit les mêmes variables ; ce plugin n'en dépend pas. Si vous installez les deux, retirez `QuietMetricsWidget` de votre panel : `AudienceOverview` le remplace.

## Tests

```bash
composer update && composer test
```

## Licence

MIT. Un produit [QuietSystems](https://quietsystems.dev) pour [Quiet Metrics](https://quietmetrics.dev).
