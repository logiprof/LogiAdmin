# LogiAdmin by LogiProf — 1.0.15

## Nouveautés 1.0.15

- Menu admin : quand le sous-menu d'un outil s'ouvre (3e niveau), la liste du groupe (2e niveau) reste
  visible. WordPress la renvoyait hors de l'écran (`top: -1000em`) dès que la souris la quittait ;
  elle est maintenue tant que le sous-menu est ouvert (`.logiprof-amm-menu-open`).

## Nouveautés 1.0.14

- **Accès réservé à un seul compte** (`includes/class-logiadmin-access.php`). Option `logiadmin_owner` :
  le premier administrateur qui ouvre l'administration après la mise à jour devient propriétaire.
  Les autres comptes, même administrateurs : menu LogiAdmin masqué, pages LogiAdmin refusées (403),
  actions admin-post et ajax de LogiAdmin refusées (repérées par le fichier qui les traite), liens
  Désactiver/Supprimer retirés de la liste des extensions, pas de bouton « ↔ Marges » sur le site.
- Restent ouverts à tous : ce que les outils font sur le site (accueil selon le groupe, compteurs,
  LogiPDF, largeur des leçons), les groupes du menu latéral et leur page « Vue d'ensemble », le lien
  « Voir l'accueil public » de la barre d'administration pour les rédacteurs.
- Carte « Accès à LogiAdmin » sur le tableau de bord : compte propriétaire, et « Confier LogiAdmin à un
  autre compte administrateur ». Si le compte est supprimé ou perd son rôle d'administrateur, l'accès
  n'est plus réservé jusqu'à la prochaine ouverture par un administrateur.
- Secours : `define( 'LOGIADMIN_OWNER', 'identifiant' );` dans wp-config.php fixe le compte, ou
  `wp option delete logiadmin_owner` avec WP-CLI.

## Nouveautés 1.0.13

- **Menu admin revu : interface plein écran « Personnaliser le menu »** (LogiAdmin › Menu admin). La barre
  d'administration et le menu WordPress sont masqués ; bandeau, tuiles et pictogrammes à la charte LogiOne.
  L'accueil propose : Organiser le menu, Groupes d'outils, Sauvegarde, et des raccourcis vers les autres
  personnalisations LogiAdmin.
- **Organiser le menu** : tableau en colonnes. La première montre le menu principal tel qu'il apparaîtra ;
  les suivantes sont les groupes. Glisser-déposer, liste « Placer dans » (clavier, tactile), recherche,
  avertissement en cas de changements non enregistrés. Un groupe se crée directement depuis le tableau.
- **Groupes d'outils** : nom, icône (32 Dashicons) et couleur (vert, anthracite, jaune, blanc). Chaque groupe
  non vide devient une entrée du menu latéral, avec sous-menu au survol (pages de chaque outil), une page
  « Vue d'ensemble » en tuiles, et reste ouvert quand on est sur la page d'un de ses outils. Jusqu'à
  20 groupes. Supprimer un groupe remet ses outils dans le menu principal.
- **Sauvegarde** : export et import de l'organisation en .json, remise à zéro.
- Données : `logiprof_amm_hidden_slugs` et `logiprof_amm_menu_order` sont conservés et gardent leur sens ;
  s'y ajoutent `logiprof_amm_groups` et `logiprof_amm_placement`. Ce qui était rangé dans « Menu admin »
  reste dans ce groupe par défaut (renommable, non supprimable). Les outils absents au moment de
  l'enregistrement (extension désactivée) gardent leur rangement.

## Nouveautés 1.0.12

- **LogiPDF : réglages d'affichage.** Sur la page LogiAdmin › LogiPDF, réglages du site : hauteur, largeur maximale et position, zoom à l'ouverture (largeur, page entière ou taille fixe en %), lecture en défilement ou une page à la fois, barre d'outils en haut, en bas ou masquée, boutons Télécharger et Plein écran, nom du PDF.
- Chaque bloc « PDF (LogiPDF) » peut remplacer ces réglages (barre latérale de l'éditeur). Le code court accepte les mêmes options : [logipdf url="…" height="700" zoom="page" mode="single" toolbar="bottom" download="non"].
- Nouveau bouton ↔ dans la barre : alterne entre « ajusté à la largeur » et « page entière ».
- Les réglages des anciens blocs PDF Embedder (largeur, hauteur, barre) sont respectés. Bouton « Convertir en LogiPDF » (par contenu ou pour tous) pour les régler ensuite dans l'éditeur ; une révision est créée à chaque conversion.

## Nouveautés 1.0.11

- Nouveau module **LogiPDF** (Site) : affiche les PDF des leçons et des pages sans l'extension PDF Embedder.
  - Reprend tels quels les PDF déjà publiés avec PDF Embedder (blocs et code court [pdf-embedder]), y compris les PDF « sécurisés » de PDF Embedder Premium (réservés aux personnes connectées). Aucun contenu n'est modifié.
  - Tant que PDF Embedder est actif, LogiPDF le laisse faire : on peut le désactiver quand on veut, et le réactiver pour revenir en arrière.
  - Lecteur page par page avec zoom, plein écran et téléchargement (PDF.js, inclus : aucun service extérieur).
  - Nouveau bloc « PDF (LogiPDF) » et code court [logipdf url="…"] pour les prochains PDF.
  - Page LogiAdmin › LogiPDF : tous les contenus qui affichent un PDF, avec vérification que chaque fichier est bien présent.

## Nouveautés 1.0.10

- Accueil selon groupe : une page chargée dans un cadre (lecteur PDF Embedder, intégrations) n'est plus renvoyée vers la page personnelle. Corrige le PDF d'une leçon qui affichait LogiClass (ou la page d'accueil personnelle) à la place du document.

## Nouveautés 1.0.9

- Leçons pleine largeur : nouveau groupe « Autres pages du site » (désactivé par défaut). Les rangées Divi
  (`.et_pb_row`, 80 % / 1080 px) et `#main-content .container` prennent `100 % − 2 × marge`, plafonné à la
  largeur maximale (0 = aucune limite). Les rangées imbriquées et les fonds de section ne sont pas touchés ;
  les leçons et cours gardent leurs propres réglages.
- Le bouton « ↔ Marges » apparaît sur toutes les pages du site pour les administrateurs, sauf dans
  l'éditeur visuel Divi et l'outil de personnalisation.

## Nouveautés 1.0.8

- Correction : le bouton « ↔ Marges » n'ouvrait pas le panneau avec Divi. Le défilement doux de Divi
  intercepte les liens contenant « # » (`return false`, qui arrête aussi la propagation) ; le clic est
  désormais traité en phase de capture, avant les scripts du thème.

## Nouveautés 1.0.7

- Leçons pleine largeur : nouvelle case « Aussi pour la page du cours » (activée par défaut), qui applique
  la marge à la page de présentation du cours.
- Case « Masquer la barre latérale et sa ligne verticale » (activée par défaut) : Divi dessine la ligne avec
  `#main-content .container:before`, même quand la barre est vide ; elle est masquée sur les pages concernées
  et le contenu prend toute la largeur.
- Réglage de l'en-tête (désactivé par défaut) : le cadre de l'en-tête Divi (`#main-header .container`,
  `#top-header .container`, en-tête du Theme Builder) est élargi à `100 % − 2 × distance`, ce qui place le
  logo à la distance choisie du bord gauche et le menu à la même distance du bord droit, sur tout le site.
  Sur téléphone, la marge téléphone s'applique.
- Les réglages déjà enregistrés sont conservés ; les nouveaux s'ajoutent avec leur valeur par défaut.

## Nouveautés 1.0.6

- Leçons pleine largeur : prise en charge du thème Divi. Divi limite le contenu à 80 % et 1080 px (`.container`,
  `.et_pb_row`) ; la marge est maintenant posée sur `#main-content` et ces cadres prennent toute la largeur.
  Le réglage et l'aperçu « ↔ Marges » agissent donc aussi sur un site Divi (texte simple et Divi Builder).


## Nouveautés 1.0.5

- Nouvel outil **Leçons pleine largeur** (reprise de « Sensei – Leçons pleine largeur » 1.2.0) : le contenu
  des leçons et des quiz Sensei occupe toute la largeur disponible, avec une marge réglable à gauche et à droite
  (ordinateur et téléphone).
- Réglages dans LogiAdmin › Leçons pleine largeur, avec un aperçu ordinateur / téléphone qui suit les curseurs.
  Sur une leçon, le bouton « ↔ Marges » de la barre d'administration ouvre les mêmes réglages avec un aperçu en direct.
- Le réglage reste l'option `lpl_reglages` : les marges déjà choisies sont reprises. Si l'ancienne extension est
  encore active, LogiAdmin propose de la désactiver d'un clic.


## Nouveautés 1.0.4

- LogiPlanning est retiré de LogiAdmin : il est géré par LogiOne (page des élèves, vue enseignant,
  administration des plans). LogiAdmin réunit désormais six outils.
- Les plannings ne sont pas touchés : plans, journées, branches et messages restent dans les tables
  `wp_logiplanning_*`, que LogiOne utilise. Aucune table n'est supprimée, ni à la mise à jour ni à la désinstallation.

## Nouveautés 1.0.3

- LogiPlanning était à la fois dans LogiOne et dans LogiAdmin, avec le même shortcode et le même nom de
  feuille de style : le planning pouvait s'afficher sans mise en forme. LogiAdmin le laissait à LogiOne.

## Nouveautés 1.0.2

- Mises à jour depuis WordPress, sur le modèle de LogiAi : LogiAdmin lit la dernière version publiée
  dans le dépôt public `logiadmin-releases` et la propose dans Extensions et dans
  LogiAdmin › Tableau de bord › Mises à jour (bouton « Vérifier maintenant »).
- Chaque paquet est signé (Ed25519) : LogiAdmin refuse tout paquet modifié ou qui ne porte pas la signature LogiProf.

## Publier une version

Le code reste dans ce dépôt privé ; les sites ne lisent que le dépôt public
[logiadmin-releases](https://github.com/logiprof/logiadmin-releases) (`latest.json`, `notes/`, `versions/X.Y.Z/logiadmin.zip`).

1. Augmenter la version dans `logiadmin.php` (en-tête `Version:` et constante `LOGIADMIN_VERSION`).
2. Écrire les nouveautés dans `notes/X.Y.Z.txt`, puis committer.
3. Lancer `scripts/publier-version.sh X.Y.Z <clone de logiadmin-releases>` : le script fabrique
   `logiadmin.zip` (sans `scripts/` ni `notes/`), le signe et met à jour `latest.json`.
4. Committer et pousser `logiadmin-releases` : les sites voient la mise à jour (vérification toutes les 12 h,
   ou tout de suite avec « Vérifier maintenant »).

La clé privée de signature est lue dans la variable `LOGIADMIN_SIGNING_KEY` ou dans
`~/.config/logiprof/logiadmin-signing.key`. Elle ne doit **jamais** être committée. Sans elle, aucune
nouvelle version ne peut être publiée ; si elle est perdue, il faut générer une nouvelle paire de clés et
installer à la main une version de LogiAdmin qui contient la nouvelle clé publique
(`includes/class-logiadmin-updater.php`, constante `PUBLIC_KEY`).


## Nouveautés 1.0.1

- Accueil selon groupe : une personne qui modifie le site (administrateur, éditeur, enseignant)
  n'est plus redirigée quand elle ouvre le constructeur Divi, l'éditeur WordPress, un aperçu ou le
  Theme Builder, y compris sur l'accueil public. Les liens « Accueil » ne sont pas réécrits pendant l'édition.
- Nouveau lien « Voir l'accueil public » dans la barre d'administration.
- Les élèves restent toujours envoyés vers leur page d'accueil, même s'ils ajoutent ces paramètres à l'adresse.

Une seule extension d'administration qui réunit sept outils LogiProf, à l'habillage LogiOne
(anthracite, vert, jaune « marquage d'entrepôt », police Poppins intégrée, pictogrammes en cubes).

| Outil | Ancienne extension | Page |
|---|---|---|
| Export Sensei | LogiSensei Export Pro 0.4.0 | LogiAdmin › Export Sensei |
| Shortcodes Sensei | Sensei Shortcode 1.3.9 | LogiAdmin › Shortcodes Sensei |
| Compteurs | Logiprof Animated Counters 1.4.0 | LogiAdmin › Compteurs |
| Leçons pleine largeur | Sensei – Leçons pleine largeur 1.2.0 | LogiAdmin › Leçons pleine largeur |
| Accueil selon groupe | Accueil selon groupe 1.0.4 | LogiAdmin › Accueil selon groupe |
| Médias inutilisés | Logiprof Unused Media Finder 1.0.0 | LogiAdmin › Médias inutilisés |
| Menu admin | Logiprof Admin Menu Manager 1.2.0 | LogiAdmin › Menu admin |

## Installation

1. Extensions › Ajouter › Téléverser `logiadmin.zip`, puis Activer.
2. À l'activation, LogiAdmin désactive les six anciennes extensions (sans lancer leurs routines
   de désactivation) et reprend leur travail.
3. Le tableau de bord LogiAdmin confirme la reprise. Les anciennes extensions peuvent ensuite être
   supprimées : aucune n'efface de données à la suppression.

## Données conservées

Aucune donnée n'est copiée, déplacée ni renommée : LogiAdmin lit exactement les mêmes tables,
réglages et métadonnées que les anciennes extensions.

- Réglages `logisensei_export_settings`, `logisensei_export_history`, `logiprof_amm_hidden_slugs`,
  `logiprof_amm_menu_order`, `logiprof_um_connected_home_url`, `lpl_reglages`.
- Métadonnées `_logiprof_allowed_profile_roles` (cours) et `_logiprof_um_connected_home_url` (utilisateurs).
- Les shortcodes `[logiprof_sensei]`, `[logiprof_compteurs]`, `[logiprof_compteur]`,
  `[logiprof_counters]`, `[logiprof_counter]` gardent leur nom et leur rendu.
- Le menu parent garde l'identifiant `logiprof-tools` : l'ordre et les éléments rangés par « Menu admin » restent valables.

La désinstallation de LogiAdmin ne retire que ses deux options internes (`logiadmin_version`,
`logiadmin_migration`) ; les données des outils restent en place.

## Sécurité anti-doublon

Si une ancienne extension est réactivée, LogiAdmin met l'outil correspondant en pause (pas d'erreur
fatale) et propose un bouton pour revenir à LogiAdmin.

## Corrections apportées en passant

- Compteurs et Médias inutilisés : leurs styles et scripts d'administration ne se chargeaient jamais
  (boutons « Copier » inactifs, mise en page brute).
- Médias inutilisés : chaque fichier était compté comme « utilisé » à cause de ses propres métadonnées
  WordPress ; le rapport trouve maintenant les fichiers réellement orphelins. « Relancer l'analyse »
  menait à une page interdite.
- Accueil selon groupe : l'enregistrement de l'URL de secours provoquait une erreur fatale ; le champ
  refusait aussi les adresses commençant par « / ».
- Export Sensei : un administrateur sans le droit Sensei « edit_courses » ne voyait pas l'outil ;
  un export reste téléchargeable si le dossier d'export a été renommé.
- Shortcodes Sensei : le script du générateur était chargé deux fois.

## Ergonomie

- Tableau de bord avec une tuile par outil et ses chiffres clés ; interrupteurs pour activer/désactiver un outil.
- Bandeau commun, fil d'Ariane, onglets, notifications et confirmations avant suppression.
- Shortcodes Sensei : seuls les champs utiles au type choisi s'affichent ; groupe et cours se choisissent dans une liste.
- Compteurs : aperçu en direct avec les vrais chiffres du site, palettes prêtes (LogiOne, Anthracite, Sarcelle).
- Export Sensei : compteur de cours sélectionnés, « Tout sélectionner / désélectionner ».
- Menu admin : la colonne « Après enregistrement » suit les cases cochées en direct.
