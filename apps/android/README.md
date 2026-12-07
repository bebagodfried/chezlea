# Client Android Chez Léa

Client Android natif léger destiné d’abord aux serveurs. Il ouvre l’application web du restaurant dans une WebView et conserve ses comptes, ses rôles et ses règles métier. Il ne contient ni API, ni base de données serveur, ni services Docker. Le serveur central est nécessaire à la première connexion, à la préparation de la tablette et à la réception définitive des commandes ; la prise de commandes peut ensuite continuer pendant une coupure.

## Installer et configurer

1. Préparer un téléphone ou une tablette sous Android 9 ou plus, avec Android System WebView à jour.
2. Fournir un accès **HTTPS** au serveur et un certificat reconnu sur l’appareil. Utiliser le nom réseau du serveur ; `localhost` désigne le téléphone. Une autorité locale installée par le technicien dans le magasin utilisateur Android est également acceptée. Seules les autorités approuvées par l’établissement doivent être installées : cette confiance vaut pour toutes les connexions du client. Les erreurs de certificat ne sont jamais ignorées.
3. Installer l’APK de test fourni. Android peut demander d’autoriser ponctuellement l’installation depuis l’application qui ouvre le fichier.
4. Lancer **Chez Léa**, saisir l’adresse racine du serveur, par exemple `https://restaurant.example`, puis enregistrer. Un port HTTPS explicite est possible. Les adresses HTTP, les chemins et les identifiants intégrés dans l’adresse sont refusés.
5. Se connecter avec le compte personnel du serveur et contrôler l’arrivée sur **Commandes**. Les autres rôles gardent leurs écrans et autorisations habituels.

Le bouton de retour natif ferme d’abord un document ouvert, puis revient dans l’historique. Le menu `⋮` permet de corriger l’adresse du serveur. Un changement de serveur demande confirmation, ferme le client puis nécessite de le relancer. Chaque serveur possède son propre profil persistant : sessions et demandes locales ne sont pas mélangées entre établissements.

## Commandes et coupure réseau

### Préparer la tablette avant le service

Cette fonction nécessite la version web contenant `/mobile/bootstrap` et `/offline-worker.js`. Le client Android existant utilise ce mode à travers sa WebView ; le technicien doit d’abord mettre à jour le serveur web.

1. Avec le serveur accessible en HTTPS, se connecter avec le compte personnel **serveur**.
2. Dans la barre d’actions, ouvrir **Connexion et envois** et attendre **Hors connexion prêt**. Le chargement des articles seul ne remplace pas cette confirmation : les composants habituels de l’application doivent aussi être téléchargés.
3. Utiliser les écrans habituels **Commandes** et **Passer commande**. Leur interface reste identique pendant une coupure : panier, table et consignes sont conservés au fur et à mesure. Avant le premier service, tester une coupure, une fermeture/réouverture et une reprise sur l’appareil prévu.

L’écran de la tablette conserve le catalogue actif, les tables existantes, les quantités et les consignes. Il permet d’enregistrer plusieurs commandes même si le serveur local ou le réseau n’est plus accessible, y compris après réouverture de l’application. Une première utilisation sans préparation préalable reste impossible.

### Pendant la coupure et à la reprise

Les demandes portent un statut **En attente d’envoi** et une référence propre à la tablette. Elles ne constituent pas encore une validation par le serveur, ne réservent pas le stock global et n’alimentent pas la cuisine. Les prix et stocks restent ceux du dernier catalogue téléchargé. L’ajout d’une table, les opérations de caisse et les changements d’état cuisine nécessitent le serveur.

Au retour du serveur, l’écran vérifie la session et transmet les demandes avec leur référence d’origine. **Réessayer l’envoi** permet aussi de relancer une demande refusée après résolution de sa cause. Une demande refusée pour stock ou produit indisponible reste visible ; ne pas la ressaisir. Un compte différent ou expiré doit être reconnecté avec l’identité d’origine. Les demandes sont conservées, sans transfert automatique à un autre serveur.

Après confirmation, la commande apparaît dans la liste habituelle et ses deux bons sont accessibles depuis ses détails. Les montants définitifs sont ceux du ticket du serveur. Ne pas effacer le stockage, désinstaller le client ou changer de profil pour résoudre un incident : cela pourrait supprimer les demandes qui ne sont présentes que sur la tablette. Chaque appareil conserve sa propre file ; une autre tablette ne reçoit pas les brouillons d’un appareil isolé.

Le parcours reste celui du manuel utilisateur : choisir la table ou la vente à emporter, sélectionner les articles, contrôler le ticket puis valider une seule fois. Les deux bons du lot sont générés à la validation. La cuisine reçoit les articles à préparer immédiatement.

Le stockage local de la WebView est conservé entre les lancements. Si l’application web place une demande en attente, reprendre **la demande existante** dans sa file après rétablissement du réseau. Le client Android ne garantit pas qu’une vente a été enregistrée tant que le serveur ne l’a pas acceptée. Une réponse incertaine impose de vérifier le numéro et l’historique avant toute nouvelle commande. Ne pas effacer les données de l’application pour résoudre une coupure.

## Impression et fichiers

Un document de commande ou de paiement ouvre le **dialogue d’impression Android** après chargement. Le bouton natif **Imprimer** permet de reprendre explicitement une impression. Installer le service d’impression correspondant au matériel ; le pilote doit accepter le format de ticket. Un format 80 mm est proposé, mais les capacités du service peuvent imposer un autre format.

L’impression Android n’est pas silencieuse. La présence d’une imprimante Bluetooth ne suffit pas : les imprimantes ESC/POS nécessitant une liaison directe propriétaire ne sont pas prises en charge par cette première version. L’impression directe de caisse reste disponible sur le client Windows.

Après encaissement, seul le reçu client est demandé ; aucun nouveau bon cuisine. La confirmation du système ne garantit pas la sortie physique du papier. Après un échec, reprendre le document existant sans recréer la vente.

Le sélecteur Android permet de choisir une photo si le rôle dispose de cette action. Les exports CSV/PDF autorisés sont enregistrés à l’emplacement choisi dans le sélecteur système. Les téléchargements restent sur le serveur configuré, y compris après redirection ; une réponse de connexion HTML n’est pas enregistrée comme rapport réussi. Aucun accès général aux fichiers ni à la caméra n’est demandé.

## Compiler et vérifier

Versions du projet : Android Gradle Plugin 9.2.1, Gradle 9.4.1, JDK 17, SDK Android 37. Le Gradle Wrapper vérifie l’empreinte officielle de la distribution. Installer les composants Android SDK et accepter leurs licences sur le poste de compilation.

Depuis ce dossier, sous Linux/macOS :

```sh
export JAVA_HOME=/chemin/vers/jdk-17
export ANDROID_HOME=/chemin/vers/Android/Sdk
./gradlew testDebugUnitTest assembleDebug lintDebug
```

Sous PowerShell :

```powershell
$env:JAVA_HOME = 'C:\chemin\vers\jdk-17'
$env:ANDROID_HOME = "$env:LOCALAPPDATA\Android\Sdk"
.\gradlew.bat testDebugUnitTest assembleDebug lintDebug
```

Livrable Gradle : `app/build/outputs/apk/debug/app-debug.apk`. La livraison de test préparée se trouve dans `dist/ChezLea-Android-0.2.1-debug.apk`, avec son fichier `.sha256`. Cette version est **signée avec une clé de développement**, pour la recette. Une livraison de production nécessite une clé de signature propre à l’établissement, conservée hors du dépôt et réutilisée pour les mises à jour. Les builds issus de clés de développement différentes ne se mettent pas nécessairement à jour l’un sur l’autre : ne pas désinstaller un client contenant des demandes non envoyées.

Vérifier la signature avec `apksigner verify --verbose app-debug.apk` depuis les Android build-tools et comparer l’empreinte SHA-256 du fichier fourni. Aucun déploiement Play Store ni mise à jour automatique n’est configuré.

## Contrôles et recette

Les tests JVM couvrent les URL autorisées, les routes d’impression, la séparation des profils et les redirections de téléchargements authentifiés. Lint conserve un avertissement explicite sur l’acceptation des certificats utilisateur, nécessaire aux autorités locales du restaurant.

Contrôles du 7 décembre 2026 : compilation debug réussie, 9 tests JVM sans échec, Lint sans erreur et signature APK vérifiée. Le démarrage de l’émulateur disponible sur l’hôte échoue avant sa connexion ADB ; aucun parcours connecté ni aucune impression Android physique n’est déclaré validé.

Avant utilisation en service, réaliser ces essais sur le matériel prévu, dans une base de recette :

| Cas | Résultat attendu |
| --- | --- |
| Installer puis relancer | Paramètres conservés, bonne page après connexion, rôle serveur respecté. |
| Saisir HTTP ou un mauvais certificat | Refus explicite, aucune exception TLS acceptée. |
| Créer une commande et un complément | Un seul enregistrement par validation, stock correct, deux documents par lot. |
| Tourner la tablette, ouvrir le clavier et revenir du bon | Panier accessible, retour utilisable, aucune validation automatique. |
| Couper le Wi-Fi avant/après validation, puis reprendre | État vérifié, demande existante reprise, aucun doublon ni faux paiement. |
| Fermer et relancer avec une demande en attente | Profil conservé ; vérifier la file avant toute nouvelle saisie. |
| Changer de serveur puis revenir | Confirmation, relance demandée, profils distincts et ancienne file conservée. |
| Imprimer sur le service réel, annuler puis reprendre | Dialogue natif, reprise explicite, bon cuisine sans prix ni article déstockable, séparation lisible. |
| Encaisser depuis un compte caissier de recette | Ouverture obligatoire, reçu seul après paiement, monnaie correcte. |
| Choisir une photo ou enregistrer un export autorisé | Sélecteur système, document complet, session non transmise à un autre serveur. |

La compilation et les tests unitaires ne remplacent pas la recette du parcours connecté, de la reprise réseau et de l’imprimante physique.
