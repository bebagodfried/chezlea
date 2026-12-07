# Client Windows Chez Léa

Le client affiche l’application du serveur du restaurant dans une fenêtre Windows. Le serveur Laravel/Next.js et sa base de données doivent déjà fonctionner. Docker est nécessaire sur le serveur uniquement si celui-ci est déployé avec Docker ; il n’est pas nécessaire sur chaque poste client.

## Installer sur le poste de caisse

1. Exécuter `ChezLea-Setup-0.1.0-x64.exe` et suivre l’assistant. Un raccourci Chez Léa est créé sur le bureau et dans le menu Démarrer.
2. Au premier lancement, saisir l’adresse HTTPS du serveur local. Pour un serveur sur le même poste, `http://localhost:3000` est également accepté. Un certificat HTTPS local doit être approuvé par Windows ; le client ne contourne pas les erreurs de certificat.
3. Choisir l’imprimante installée dans Windows. Régler son format papier sur **80 mm** dans les préférences du pilote.
4. Cocher **Imprimer directement sur cette imprimante** pour envoyer les tickets sans dialogue. Sans cette option, une fenêtre de choix d’impression s’ouvre.
5. Enregistrer, puis se connecter avec son compte habituel. Les rôles, la double authentification et l’ouverture de caisse restent contrôlés par le serveur.

Le menu **Chez Léa → Paramètres du poste** (`Ctrl+,`) permet de modifier l’adresse ou l’imprimante. Changer uniquement l’imprimante conserve la page de travail. Changer de serveur demande confirmation et ferme les fenêtres ouvertes ; terminer les opérations en cours auparavant.

## Tickets et connexion

- Après validation d’une commande : ticket de caisse à régler et bon cuisine, dans le même travail d’impression.
- Après encaissement : reçu client uniquement.
- Les bons conservent les repères de découpe et la numérotation.
- Si l’imprimante configurée disparaît, le client affiche une erreur et n’en choisit pas une autre automatiquement. Vérifier le papier, la connexion et l’historique avant de réimprimer depuis le bouton du ticket.
- Une confirmation du système d’impression signifie que le travail a été accepté ; elle ne prouve pas la sortie physique du papier.
- Le client conserve la session de connexion et le stockage du navigateur pour chaque serveur séparément. La file de commandes temporairement hors connexion suit le fonctionnement de l’application web ; un paiement nécessite une confirmation du serveur.
- Le client ne contient aucune base métier et ne synchronise pas lui-même les données vers Internet. La synchronisation local → réplique distante reste celle du serveur existant.

## Développement et génération de l’installateur

Utiliser Node.js 24 sur le poste de génération. Depuis `apps/desktop` :

```sh
npm ci
npm test
npm start
npm run build:win
```

Le résultat est dans `apps/desktop/dist/`. `npm run pack:win` produit le dossier de l’application sans installateur. Le paquet contient le client et son logo, pas les fichiers du serveur, ses identifiants ou sa base de données.

La compilation de l’installateur NSIS fonctionne sur Windows, ou sur Linux avec Wine. Le Wine intégré à electron-builder a échoué sur l’hôte Fedora ; une installation utilisateur de Wine 11.22 est disponible via `~/.local/bin/wine` (runtime dans `~/.local/share/chezlea/wine-fedora-11.22`). Elle ne modifie pas les paquets système.

Pour utiliser ce Wine local lors de la compilation Linux :

```sh
USE_SYSTEM_WINE=true npm run build:win
```

Dans un environnement utilisant un proxy HTTP, ajouter `ELECTRON_GET_USE_PROXY=true` aux commandes de compilation si le téléchargement des composants Electron ne progresse pas.

Pour générer uniquement une archive ZIP de l’application Windows :

```sh
npm run build:win:zip -- --config.win.signAndEditExecutable=false
```

Décompresser l’archive dans un dossier, puis lancer **Chez Léa.exe**. Conserver tous les fichiers du dossier à côté de l’exécutable. Cette archive ne crée pas de raccourci ni d’entrée dans les applications installées.

Le workflow GitHub Actions **Windows client**, déclenché manuellement, exécute les tests et génère un installateur sur Windows avec le logo de l’application. Il conserve l’installateur et son empreinte SHA-256 comme artefacts pendant 14 jours. Aucune publication automatique n’est effectuée.

`npm run test:smoke` vérifie le premier démarrage réel avec Electron dans un profil temporaire. `npm run test:smoke:server` vérifie une connexion à un serveur de test local et le partage de session avec les fenêtres de tickets. Aucun de ces tests n’utilise le serveur du restaurant ni une imprimante réelle.

Une signature numérique Windows nécessite un certificat de signature fourni au processus de compilation. Sans certificat, l’installateur est non signé et Windows peut afficher un avertissement. Tester l’installation, la connexion et l’impression sur le poste Windows réel avant mise en service.

## Emplacement de la configuration

Le fichier `settings.json` est enregistré dans le dossier utilisateur Electron de Chez Léa (`%APPDATA%\Chez Léa` sur Windows). Il contient seulement l’adresse du serveur, le nom système de l’imprimante et le choix d’impression directe. Les jetons de connexion restent dans les cookies du profil Chromium, jamais dans ce fichier.
