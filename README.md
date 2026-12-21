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
when@dev:
    aldaflux_ids_sante:
        proxy:
            enabled: '%env(bool:IDS_PROXY_ENABLED)%'
            ip: '%env(resolve:IDS_PROXY_IP)%'
```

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

`IdsUserSymfonyService::logUserFromIdsSession()` reste disponible mais est déprécié : il ne connecte l'utilisateur qu'une fois, sans revérification.

## Commande

```
bin/console ids:user:test <username>
```
