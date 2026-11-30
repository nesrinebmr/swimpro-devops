
# swimpro-devops

SwimPro est une application web dédiée à la gestion et au suivi des compétitions de natation. Elle a pour objectif de moderniser et de faciliter l'organisation des compétitions en centralisant les informations relatives aux compétitions, aux clubs, aux nageurs, aux épreuves, aux engagements et aux résultats dans une plateforme unique.

## Gestion des engagements, des séries et des résultats

Cette partie permet de gérer les engagements des nageurs aux compétitions, d'organiser les séries et de suivre les résultats.

- **Engagements :** ajout, modification et suppression des engagements.
- **Séries :** génération des séries, gestion des couloirs et suppression des séries.
- **Résultats :** ajout, modification et suppression des résultats des nageurs et des relais.

## Observabilité et healthcheck

L'application intègre un mécanisme de suivi de son fonctionnement afin de faciliter la détection des erreurs.

### Journalisation (Logs)

Le fichier `lib/observability.php` contient la fonction `app_log()` qui permet d'enregistrer les événements importants de l'application au format JSON.

Les événements suivis concernent notamment :
- Les opérations sur les engagements.
- La génération et la gestion des séries.
- L'ajout, la modification et la suppression des résultats.
- Les échecs de certaines opérations.

Les journaux sont enregistrés dans :

`storage/logs/app.log`

Le dossier `storage/logs` est protégé contre l'accès direct depuis le navigateur grâce au fichier `.htaccess`. Le fichier `.gitkeep` permet de conserver le dossier dans Git sans versionner les journaux générés.

### Healthcheck

Le fichier `health.php` permet de vérifier la disponibilité de la connexion à la base de données.

Il retourne une réponse JSON indiquant l'état du service :
- **HTTP 200 :** la connexion à la base de données fonctionne.
- **HTTP 503 :** la connexion à la base de données est indisponible.

Ce point de contrôle peut être utilisé pour surveiller l'état de l'application.
