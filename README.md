# AldafluxIdsSanteBundle

Bundle Symfony pour se connecter à l'hébergeur de données de santé IDS (https://ids.host/) via son API REST.

## Installation

```
composer require aldaflux/ids-sante-bundle:dev-main
```

## Routes exposées

| Route | Méthode | Rôle |
|---|---|---|
| `/ids/rest/auth/login` | POST | Vérification login / mot de passe appelée par IDS (JSON `CheckPasswordIn` → `CheckPasswordOut`) |
| `/ids/rest/auth/send-otp/default` | POST | Réception d'un OTP à transmettre à l'utilisateur |
| `/ids/test/checkpassword` | GET, POST | Page de test du login (uniquement en `APP_ENV=dev`, étend `base.html.twig`) |

## config/routes/ids_routes.yaml

```
ids_routes:
    resource: "@AldafluxIdsSanteBundle/Resources/config/routing/routes.yml"
```

## config/packages/aldaflux_ids_sante.yaml

```
aldaflux_ids_sante:
    application_name: appname
    active: false # default
    prefixe: '03' # default
    api_root_url: 'https://api-test.idshost.fr:8443/v2/api/' # default
    application_key: '%env(IDS_APPLICATION_KEY)%'
    token: '%env(IDS_TOKEN)%'
    user:
        class: "App\\Entity\\User"
        find_by: "findOneByUsername" # default
    counter_call:
        route_name: send_mail_otp # optionnel : OTP envoyé par l'application plutôt que par mail
    authenticator:
        failure_route: ~ # optionnel, voir « Authentification via la session IDS »
when@dev:
    aldaflux_ids_sante:
        proxy:
            enabled: '%env(bool:IDS_PROXY_ENABLED)%'
            ip: '%env(resolve:IDS_PROXY_IP)%'
```

`proxy` ne sert qu'à l'adresse du CounterCall `client:` (option `counter_call.route_name`) :
si `proxy.enabled` est vrai, l'adresse envoyée à IDS est `http://` + `proxy.ip` + chemin de la route ;
sinon, c'est l'adresse normale de l'application.

## Authentification via la session IDS (recommandé)

Le bundle fournit `IdsSessionAuthenticator`, qui connecte l'utilisateur Symfony à partir du cookie IDS `sessionids` (appel `AuthGetUserInfo`) **et revérifie à chaque requête** que l'utilisateur connecté correspond toujours à cette session. Si le cookie change, l'utilisateur est reconnecté avec le bon compte ; si la session IDS n'est plus valide, il est déconnecté.

`config/packages/security.yaml` :

```
security:
    firewalls:
        main:
            custom_authenticators:
                - Aldaflux\AldafluxIdsSanteBundle\Security\IdsSessionAuthenticator
```

Option dans `aldaflux_ids_sante.yaml` :

```
aldaflux_ids_sante:
    authenticator:
        failure_route: ~ # route de redirection si la session IDS est invalide (doit être hors firewall, sinon boucle) ; par défaut réponse 401
```

L'authenticator ne fait rien si `active` vaut `false` : un ancien cookie `sessionids` ne gêne donc pas la connexion par formulaire quand IDS est désactivé.

Il fonctionne avec un firewall `lazy: true` : tant que le cookie IDS ne change pas et que l'utilisateur est connecté, IDS n'est pas rappelé.

`IdsUserSymfonyService::logUserFromIdsSession()` reste disponible mais est déprécié : il ne connecte l'utilisateur qu'une fois, sans revérification.

## Bouton de déconnexion

La déconnexion doit fermer **la session IDS et la session Symfony**. Sinon, avec `IdsSessionAuthenticator`, l'utilisateur est reconnecté aussitôt par son cookie IDS encore valide.

Le bundle fournit le formulaire `@AldafluxIdsSante/logout_form.html.twig`. Il envoie à IDS (`POST /disconnect`, l’adresse interceptée par le proxy IDS) :
- `requester` : l'identifiant IDS de l'utilisateur (en-tête `HTTP_IDS_USER` s'il existe, sinon l'identifiant mémorisé à la connexion) ;
- `target` : l'URL de ta route de déconnexion Symfony, vers laquelle IDS redirige ensuite.

1. Déclarer la déconnexion Symfony dans `config/packages/security.yaml` :

```
security:
    firewalls:
        main:
            logout:
                path: app_logout
                target: app_home   # page après déconnexion
```

et la route dans `config/routes.yaml` :

```
app_logout:
    path: /deconnexion
    methods: [GET, POST]
```

2. Dans ton layout (par ex. `templates/base.html.twig`), inclure le formulaire et un bouton qui le soumet :

```
{% if app.user %}
    {{ include('@AldafluxIdsSante/logout_form.html.twig', { logout_path: 'app_logout' }) }}
    <button type="submit" form="disconnect" class="btn btn-outline-secondary">Se déconnecter</button>
{% endif %}
```

`form="disconnect"` relie le bouton au formulaire caché du bundle, où qu'il soit placé dans la page.

## Refus de connexion

Quand le login est inconnu ou le mot de passe faux, `/ids/rest/auth/login` renvoie toujours `DenialReason=Identifiant ou mot de passe incorrect;`, pour ne pas révéler quels comptes existent. Le détail reste dans les logs (canal `ids`).

## Tests

```
composer install
composer test
```

Les tests (PHPUnit) couvrent l'authenticator, la vérification du mot de passe (dont le CounterCall avec ou sans proxy), la barre de debug, la commande `ids:user:test` et le chargement de la configuration. Ils tournent automatiquement sur GitHub Actions à chaque push et PR : PHP 8.2 et 8.3 avec Symfony 7.4, PHP 8.4 avec Symfony 8.

## Commande

```
bin/console ids:user:test <username>
```

Vérifie qu'un identifiant IDS (avec ou sans préfixe) correspond à un utilisateur de la base. Code retour 0 si trouvé, 1 sinon.
