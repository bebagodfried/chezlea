# Client Android Chez Léa

Client Android natif léger destiné d’abord aux serveurs. Il ouvre l’application web du restaurant dans une WebView et conserve ses comptes, ses rôles et ses règles métier. Il ne contient ni API, ni base de données serveur, ni services Docker. Le serveur central est nécessaire à la première connexion, à la préparation de la tablette et à la réception définitive des commandes ; la prise de commandes peut ensuite continuer pendant une coupure.

## Installer et configurer

1. Préparer un téléphone ou une tablette sous Android 9 ou plus, avec Android System WebView à jour.
2. Fournir un accès **HTTPS** au serveur et un certificat reconnu sur l’appareil. Utiliser le nom réseau du serveur ; `localhost` désigne le téléphone. Une autorité locale installée par le technicien dans le magasin utilisateur Android est également acceptée. Seules les autorités approuvées par l’établissement doivent être installées : cette confiance vaut pour toutes les connexions du client. Les erreurs de certificat ne sont jamais ignorées.
3. Installer l’APK de test fourni. Android peut demander d’autoriser ponctuellement l’installation depuis l’application qui ouvre le fichier.
4. Lancer **Chez Léa**, saisir l’adresse racine du serveur, par exemple `https://restaurant.example`, puis enregistrer. Un port HTTPS explicite est possible. Les adresses HTTP, les chemins et les identifiants intégrés dans l’adresse sont refusés.
5. Se connecter avec le compte personnel du serveur et contrôler l’arrivée sur **Commandes**. Les autres rôles gardent leurs écrans et autorisations habituels.

Le bouton de retour natif ferme d’abord un document ouvert, puis revient dans l’historique. Le menu `⋮` permet de configurer le serveur et les imprimantes caisse/cuisine. Un changement de serveur demande confirmation, ferme le client puis nécessite de le relancer. Chaque serveur possède son propre profil persistant : sessions et demandes locales ne sont pas mélangées entre établissements.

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

## Alertes de stock

Les écrans autorisés affichent un voyant rouge et un texte lorsque le stock suivi atteint son seuil, puis **Rupture de stock** à zéro. À seuil nul, seule la rupture est signalée ; un stock non suivi ne déclenche pas ce voyant. Le voyant reste fixe si la réduction des animations est active. Les quantités et alertes visibles hors connexion sont issues des dernières données synchronisées et ne garantissent pas la disponibilité actuelle.

Les e-mails sont produits par l’API et ses traitements, pour les administrateurs actifs. La tablette ne doit pas déclencher d’e-mail supplémentaire ni obtenir des droits d’inventaire ou de caisse par l’affichage de ces informations. Les guides et cas de recette v3 sont référencés dans le [README du projet](../../readme).

## Impression et fichiers

### Choisir le circuit d’impression

Si l’administrateur a choisi **Réseau centralisé sur le serveur** dans **Impressions**, les documents utilisent ce circuit et les workers du serveur. Le client reconnaît ce mode et ne déclenche pas une deuxième impression locale. Contrôler les demandes dans Impressions et vérifier le papier avant une reprise ou un duplicata.

La configuration ci-dessous s’applique au **circuit du poste/tablette**. Ne pas cumuler les deux circuits pour un même document.

### Deux imprimantes réseau Epson TM-T20III

Depuis la version **0.3.0**, chaque tablette peut envoyer directement les documents sur deux imprimantes **Epson TM-T20III Ethernet / ESC/POS**, sans poste Windows relais, sans service d’impression Android et sans dialogue de choix à chaque commande. Aucune dépendance supplémentaire n’est installée.

1. Brancher les deux imprimantes au réseau du restaurant ; connecter la tablette au même réseau accessible, sans isolation Wi-Fi entre clients et réseau filaire. La variante USB seule ne suffit pas.
2. Réserver une adresse IPv4 privée stable à chaque imprimante dans le routeur. Exemple : caisse `192.168.1.50`, cuisine `192.168.1.51`. Le port TCP est **9100** par défaut ; le technicien peut le modifier pour correspondre au matériel.
3. Dans l’APK, ouvrir **⋮ → Imprimantes caisse et cuisine**. Activer **Impression réseau directe**, renseigner les deux adresses et leurs ports. Les réglages sont propres à la tablette et au serveur sélectionné.
4. Choisir **80 mm · 576 points**, réglage standard de la TM-T20III. Si le matériel a été physiquement configuré en 58 mm, choisir **58 mm · 416 points utiles** (dans la zone imprimable de 420 points). Le mode Epson 42 colonnes doit être désactivé pour ces réglages.
5. Activer **Découper après chaque ticket** si souhaité. Chaque document reçoit sa propre avance et une demande de coupe partielle. Cela remplace les seuls repères visuels par une commande de massicot.
6. Appuyer sur **Test caisse** puis **Test cuisine** et vérifier physiquement les accents, les lignes, le papier et la découpe. Enregistrer les réglages.
7. Sur Android 17+, autoriser l’accès au réseau local demandé par l’application. Le serveur web reste obligatoirement en HTTPS ; seule la liaison native aux imprimantes utilise TCP/ESC-POS sur le réseau privé. Aucun cookie ni jeton n’est transmis aux imprimantes.

| Document ouvert après confirmation serveur | Destination |
| --- | --- |
| Ticket de caisse à régler du lot de commande | Caisse |
| Bon cuisine du même lot, déjà filtré sans prix ni article déstockable | Cuisine |
| Ticket de table imprimé par le serveur | Caisse |
| Reçu après encaissement | Caisse uniquement |

L’APK lit chaque document identifié de la page d’impression autorisée, rasterise son texte (y compris les accents et consignes), puis envoie les documents séparément. La mise en page native privilégie du texte monochrome lisible ; elle ne reproduit pas les styles HTML ou les images. Une commande encore en attente de réception par le serveur ne génère pas de bons définitifs.

**Suivi et reprise :** l’état est conservé sur la tablette avant l’envoi. Un document déjà envoyé n’est pas relancé automatiquement si l’autre imprimante échoue. Une coupure avant le premier octet est signalée **non envoyé** ; une interruption pendant l’écriture, ou un arrêt de l’application pendant l’envoi, reste **non confirmé**. Un envoi TCP réussi signifie « envoyé », pas une confirmation de sortie papier.

Pour reprendre, rouvrir **le document existant** puis utiliser le bouton natif **Imprimer**. La liste montre l’état de chaque document ; seuls les documents sans envoi confirmé sont présélectionnés lorsque l’échec est certain. Les documents déjà envoyés ou incertains nécessitent une sélection volontaire et une confirmation de réimpression après vérification du papier. Ne jamais recréer la commande pour résoudre un problème d’imprimante. Il n’y a pas de reprise automatique en arrière-plan ni de synchronisation du journal d’impression entre tablettes : rouvrir les documents sur la tablette d’origine pour conserver ce suivi.

### Autres matériels et fichiers

Si **Impression réseau directe** est désactivée, les documents utilisent le **dialogue d’impression Android** existant. Installer le service correspondant au matériel ; ses capacités peuvent imposer un autre format. Les liaisons Bluetooth/USB directes ne sont pas ajoutées par cette version. Un ticket dépassant les limites du mode réseau doit être imprimé avec le service Android après désactivation du mode direct.

Après encaissement, seul le reçu client est demandé ; aucun nouveau bon cuisine. Après un échec, reprendre le document existant sans recréer la vente. Aucun état d’impression ne modifie un paiement ou une commande.

Références techniques : [guide Epson TM-T20III](https://files.support.epson.com/pdf/pos/bulk/tm-t20iii_trg_en_reva.pdf), [raster ESC/POS GS v 0](https://download4.epson.biz/sec_pubs/pos/reference_en/escpos/gs_lv_0.html), [découpe GS V](https://download4.epson.biz/sec_pubs/pos/reference_en/escpos/gs_cv.html), [autorisation réseau local Android](https://developer.android.com/privacy-and-security/local-network-permission).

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

Livrable Gradle : `app/build/outputs/apk/debug/app-debug.apk`. La livraison de test préparée se trouve dans `dist/ChezLea-Android-0.3.0-debug.apk`, avec son fichier `.sha256`. Cette version est **signée avec une clé de développement**, pour la recette. Une livraison de production nécessite une clé de signature propre à l’établissement, conservée hors du dépôt et réutilisée pour les mises à jour. Les builds issus de clés de développement différentes ne se mettent pas nécessairement à jour l’un sur l’autre : ne pas désinstaller un client contenant des demandes non envoyées.

Vérifier la signature avec `apksigner verify --verbose app-debug.apk` depuis les Android build-tools et comparer l’empreinte SHA-256 du fichier fourni. Aucun déploiement Play Store ni mise à jour automatique n’est configuré.

## Contrôles et recette

Les tests JVM couvrent les URL autorisées, les routes d’impression, la séparation des profils, les redirections de téléchargements authentifiés, les destinations réseau, les trames raster/découpe, la classification des pannes et la prévention des réenvois après succès ou interruption. Lint conserve un avertissement explicite sur l’acceptation des certificats utilisateur, nécessaire aux autorités locales du restaurant.

Contrôles du 7 décembre 2026 : compilation debug réussie, 19 tests JVM sans échec, Lint sans erreur et signature APK vérifiée. Le démarrage de l’émulateur disponible sur l’hôte échoue avant sa connexion ADB ; aucun parcours connecté ni aucune impression Android physique n’est déclaré validé.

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
| Tester les deux TM-T20III en réseau | Ticket test sur la bonne destination, accents lisibles, largeur et découpe correctes. |
| Valider une commande avec plat et article déstockable | Ticket à régler en caisse ; bon cuisine sans prix ni article déstockable ; aucune fenêtre de choix Android. |
| Débrancher uniquement l’imprimante cuisine puis reprendre | Caisse envoyée une fois ; cuisine seule proposée à la reprise après panne certaine. |
| Interrompre le réseau pendant un envoi puis relancer l’APK | État incertain conservé ; pas de renvoi automatique ; confirmation avant réimpression. |
| Désactiver l’impression directe et imprimer via le service Android | Dialogue natif et reprise manuelle disponibles. |
| Encaisser depuis un compte caissier de recette | Ouverture obligatoire, reçu seul après paiement, monnaie correcte. |
| Choisir une photo ou enregistrer un export autorisé | Sélecteur système, document complet, session non transmise à un autre serveur. |

La compilation et les tests unitaires ne remplacent pas la recette du parcours connecté, de la reprise réseau et de l’imprimante physique.
