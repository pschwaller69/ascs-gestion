# Journal des versions

Chaque livraison porte un numéro (fichier `VERSION`, nom du zip `ascs-X.Y.Z.zip`, rappel dans le rapport d'import).
`X` = bascule majeure, `Y` = nouvelle fonctionnalité, `Z` = correction ou ajustement.

## 0.44.0

- Dossier de ventilation (demande de Patrick du 28/12/2026, pour Claude dans Chrome) : Financier > Banque. Dix opérations à ventiler par page, avec la ventilation proposée, les opérations semblables déjà ventilées, les documents probables et le début de leur texte. Rien n'est enregistré depuis cette page. Remises de chèques à part.
- Justificatifs : bouton « Texte » pour lire un document sans ouvrir SharePoint, « Voir le fichier » (PDF ou image), et « Lire ce document par OCR » pour un scan (dans la limite des pages gratuites du mois). La recherche porte aussi sur le texte des documents.
- Page d'une opération : cases « Relier aussi un justificatif » enregistrées avec la ventilation, et bouton « Enregistrer et ouvrir la suivante ».
- Le texte des documents est gardé dans la base (nouvelle table ged_texte, 15 000 caractères au plus), numéros de compte et de carte bancaires masqués. Les PDF déjà lus sont repris par la tâche planifiée.
- Correction : un libellé contenant « frais » dans un mot (PANIFRAIS) faisait proposer la facture de commissions.

## 0.43.1

- Justificatifs : après « Effacer toutes les données », l'index SharePoint ne reprenait que les documents modifiés depuis (37 au lieu de plus de 800). Il est maintenant relu en entier, une fois, au prochain passage de la tâche planifiée.
- Remises passées en banque : seules les remises d'une seule section sont cochées d'avance ; celles de plusieurs sections sont marquées « à vérifier ».

## 0.43.0

- Remises passées en banque (Règlement > Remise de chèques) : les lignes « REM CHQ » du relevé sans remise sont rapprochées des chèques saisis (même date de pose, regroupés par section principale, montant exact, une seule possibilité). Après validation, les remises sont créées avec leur numéro de bordereau et les lignes ventilées par section. Lien sur chaque ligne « REM CHQ » à ventiler.
- Correction : une remise enregistrée sur l'ancien numéro du compte courant (20351001) n'était pas retrouvée sur le nouveau (21178301).

## 0.42.2

- Compte bancaire (demande de Patrick du 27/12/2026) : après une ventilation, retour à la même liste (« À ventiler », période, recherche) au lieu du relevé complet ; le filtre reste aussi quand on change de compte.

## 0.42.1

- Contrôle des soldes : fait jour par jour. L'ordre des opérations dans une même journée ne déclenche plus de fausse alerte, y compris pour une opération ajoutée après coup.

## 0.42.0

- Accueil : alerte pour télécharger les relevés de la banque avant qu'ils deviennent payants (demande de Patrick du 27/12/2026). La banque ne laisse télécharger que les opérations récentes : 60 jours par défaut, réglable sur la page Importer un relevé. Orange à la moitié du délai, rouge aux trois quarts ; elle disparaît quand un relevé récent du compte est lu ou importé, ou avec « Rien de nouveau ».
- Page Importer un relevé : date limite du prochain téléchargement de chaque compte.
- Test `tests/releves.php`.

## 0.41.1

- Compte bancaire : les trois comptes de la banque, au lieu de cinq (demande de Patrick du 27/12/2026). Les numéros changés par la banque en juin 2026 (20351001, 20351008, 20351009) sont regroupés avec les actuels (21178301, 21178308, 21178309) : historique, solde, import, contrôle, justificatifs, remises et export du comptable. Les lignes gardent leur numéro d'origine, donc rien à refaire après un import WinDev.
- Noms par défaut : Compte courant, Livret Bleu, Livret OBNL Triplex (modifiables avec « Nommer ce compte »).
- Le contrôle des soldes compare aussi la fin de l'ancien numéro et le début du nouveau : une période jamais importée apparaît.

## 0.41.0

Corrections du contrôle complet du 24/12/2026.

- Mot de passe d'un compte du bureau changé : ses sessions ouvertes se ferment et ses ordinateurs de confiance sont oubliés (avant, une session déjà ouverte restait valable). Le mot de passe actuel de la personne connectée est demandé, et le titulaire du compte est prévenu par mail.
- Sauvegarde automatique chaque nuit après 3 h (bin/envois.php, déjà lancé toutes les 5 minutes) : toute la base (14 jours gardés), logo, signature et pièces des mailings (3 jours gardés), dans storage/sauvegardes. Liste, date de la dernière et téléchargement en bas de la page Import WinDev. Le fichier SQL s'importe maintenant tel quel (il crée les tables absentes et remplace leur contenu). À copier aussi hors du serveur.
- Cartes PASS'Région : photo et code effacés automatiquement 90 jours après le traitement de la demande, ou tout de suite avec « Effacer maintenant » sur la demande. Position GPS retirée des photos HEIC (iPhone), y compris celles déjà reçues.
- Feuille des tarifs (A4) : les listes « Réduction » et « Activités » fonctionnent (leur script était bloqué par la politique de sécurité).
- Test `tests/controle.php`.

## 0.40.0

- Pages des animateurs, des cours et des contrôleurs installables sur le téléphone (demande de Patrick du 17/12/2026) : bandeau « Installer sur votre téléphone » en haut de la liste. Android (Chrome, Edge, Samsung) : bouton « Installer » qui ouvre la fenêtre d'installation du téléphone ; iPhone/iPad : explications (Partager > Sur l'écran d'accueil) ; autres navigateurs : explications par le menu. Rien sur ordinateur ni une fois installée ; « Plus tard » masque le bandeau 14 jours.
- Chaque lien a son propre manifeste (`/animateur/<jeton>/manifeste`, `/presence/<jeton>/manifeste`, `/controle/<jeton>/manifeste`) : l'application installée s'ouvre directement sur la page de l'animateur (« Mes cours »), du cours ou du contrôleur, jamais sur le bureau. Lien changé par le bureau : l'ancienne icône ouvre « Lien inconnu », il faut réinstaller depuis le nouveau lien.
- Contrôleurs : mail facultatif (à la création ou ensuite, Par section > Contrôleurs), bouton « Envoyer le lien » pour chacun et « Envoyer leur lien à tous les contrôleurs ». Mail « Liste de présence – contrôle des inscriptions », compté dans Mail > Mails envoyés sous « Liens des animateurs et contrôleurs ». Nouvelle table controleur_mail, gardée à l'effacement des données. Essai possible avec un compte de test (mail redirigé).
- Mails des liens (animateurs, cours, contrôleurs) : une ligne signale le bouton « Installer ».
- Page « Pas de connexion » : « Réessayer » recharge la page demandée (au lieu de l'accueil).

## 0.39.1

- Correction : « Modifier » et « Supprimer » d'une réduction par période répondaient « Page introuvable » (le routeur n'accepte que des chiffres dans {id}, les réductions ont un identifiant en lettres et chiffres). Vérifié sur un serveur de test avec un compte du bureau : affichage, modification et suppression.
- Liste des réductions : « Sans réduction » replié (« 14 sections », la liste s'ouvre au clic).

## 0.39.0

- Mail > Mails envoyés (demande de Patrick du 17/12/2026) : journal de tous les mails partis de l'application, pas seulement les mailings. Type (factures, confirmations des demandes en ligne, devis coupon et autres mails d'une inscription, liens des animateurs, rappels des chèques de caution, tâches du bureau, mailings, autres), destinataire, objet, adhérent (lien vers l'inscription), envoyé ou en échec avec la raison, qui l'a envoyé. Filtres : texte (destinataire, objet, nom), type (par défaut tous sauf les mailings), état, période ; 100 par page.
- Test `tests/journal_mails.php` : 15 contrôles.

## 0.38.1

- Tableau de bord : le « reste dû » de la tuile « inscriptions non payées » était négatif (−2 777,01 €) : il faisait total des inscriptions − total des règlements de la saison, trop-perçus compris. Il reprend maintenant le calcul de la liste des inscriptions non payées (somme des restes des inscriptions non soldées).

## 0.38.0

- Réduction Rillieux (−10 €) réglable section par section : Paramétrage > Tarifs et réductions, « Même tarif pour tous » (paramètre sans_reduction_rillieux). Tant que rien n'est enregistré : jogging, marche, J'adore chanter / chorale (nouveau, demande de Patrick du 17/12/2026), bénévole, conseil d'administration.
- Correction : un tarif de 10 € ou moins (séance de J'adore chanter à 5 €) n'est plus jamais réduit (il tombait à 0 € pour les Rilliards).
- Test `tests/reductions.php` : 18 contrôles.

## 0.37.1

- Correction : erreur « max_user_connections » (trop de connexions simultanées à la base chez o2switch), vue sur une fiche d'inscription. Depuis 0.33.0, le prix proposé de chaque section ouvrait une nouvelle connexion, gardée jusqu'à la fin de la page (une par section de la liste). L'application n'utilise plus qu'une connexion par page ou par tâche (`Db::partagee()`), y compris dans les gabarits, les mailings et le mode test.

## 0.37.0

- Mail des tâches du bureau (demandes de Patrick du 17/12/2026) : par défaut à contact@ascs.fr, du lundi au jeudi à partir de 14 h, une fois par jour, seulement s'il y a quelque chose à faire. Objet du genre « ASCS — à faire : 2 inscriptions en ligne à valider, remise de chèques du 01/01 ».
  - À valider : demandes en ligne (date, nom, activités) et adhésions HelloAsso, avec les liens.
  - Remise de chèques : annoncée le dernier jour d'envoi avant la date de pose (1er ou 15 ; ex. jeudi 31/12 pour le vendredi 01/01), avec nombre, total, nombre de bordereaux (30 chèques au plus) et chèques de caution à vérifier ; chèques d'une date passée pas encore remis signalés « en retard ».
  - Garanties par carte prélevées dans les 15 jours (aide à confirmer) ; changements de cours faits par les animateurs, pas encore vus.
  - Pour information (ne déclenche pas le mail seul) : nombre d'inscriptions de la saison pas entièrement réglées.
  - Tâche bin/envois.php (déjà lancée toutes les 5 minutes pour les mailings). Envoyé par le compte des mails transactionnels (SMTP_USER), noté dans les envois de mails.
  - Réglages en bas de la page Demandes : marche/arrêt, adresse(s), jours, heure ; bouton « Enregistrer et envoyer maintenant ».
- Test `tests/alerte.php` : 19 contrôles.

## 0.36.0

- Feuille des tarifs à imprimer sur une page A4 (demande de Patrick du 17/12/2026) : Paramétrage > Tarifs et réductions > « Feuille des tarifs (A4) ».
  - Par activité, regroupées par famille (Sport, Culture…) : horaires, tarif Rillieux et tarif extérieurs, puis les deux mêmes avec la réduction choisie (ex. « Dès le 01/01/2027 −35 % »). Jogging, marche : « pour tous » ; cartes de séances et activités exclues de la réduction : « pas de réduction ».
  - Montants calculés comme sur le formulaire d'inscription (−10 € Rillieux, réduction hors adhésion et frais de dossier, arrondi à l'euro inférieur) ; adhésion et frais de dossier de la saison rappelés en pied de page.
  - Au choix (non imprimé) : la réduction (par défaut celle en cours, sinon la prochaine de la saison ; ou aucune) et les activités (ouvertes à l'inscription en ligne, ou avec des inscrits cette saison). Sans bénévole, conseil d'administration, cours d'essai ni activités arrêtées. Le texte se resserre au-delà de 26 activités pour tenir sur une page.
- Test `tests/tarifs.php` : 11 contrôles.

## 0.35.1

- Correction d'affichage (adhésion HelloAsso, et toutes les fiches en deux colonnes) : un intitulé long (« Cours choisi (jour) - info obligatoire… ») ou une adresse web sans espace élargissait le tableau du reçu, qui passait sous le bloc Validation et le poussait hors de l'écran. Les tableaux d'informations gardent maintenant la largeur de leur colonne (intitulés sur plusieurs lignes, longues adresses coupées).
- Reçu HelloAsso : une réponse qui est un lien (justificatif de domicile…) s'affiche « Ouvrir le fichier ↗ ».

## 0.35.0

- Demandes à valider : on voit où était la personne la saison précédente (demande de Patrick du 17/12/2026), pour la mettre dans les bons cours. Activités et créneaux (jour, heure), hors cours d'essai, la dernière saison avant celle de la demande.
  - Liste « À traiter » : sous les activités demandées, « l'an dernier : 2025-2026 : Judo enfants (Mardi 17:30) », quand la fiche est sûre (lien de réinscription, fiche retrouvée par le formulaire, ou un seul doublon certain).
  - Page de la demande : la même ligne sous chaque fiche proposée, ou « Pas inscrit(e) les saisons précédentes ».
- Âge affiché à côté de la date de naissance (page de la demande, fiches proposées, liste) : âge du jour, et l'âge à la rentrée de la saison de la demande quand il est différent (« 12 ans, 11 ans à la rentrée 2026 »).
- Test `tests/reprise.php` : 13 contrôles.

## 0.34.0

- Formulaire d'inscription en ligne : un ancien adhérent n'a plus à tout ressaisir (demande de Patrick du 17/12/2026, version « reprise sans affichage »). Dès que nom, prénom et date de naissance correspondent à une seule fiche complète (mail, portable, adresse, parent pour un mineur), le formulaire l'indique et masque genre, parent et coordonnées : ils sont repris de la fiche à l'envoi. Une case « Mes coordonnées ont changé » réaffiche les champs (vides : seuls ceux remplis remplacent la fiche).
  - Aucune coordonnée n'est jamais envoyée au navigateur (la page ne reçoit que : trouvée ou non, mineur, habitant de Rillieux pour le prix). Accents, casse et espaces ignorés ; deux fiches identiques (doublon) ou fiche incomplète : formulaire normal.
  - Recherches limitées à 15 par heure et par connexion (table reprise_tentative) ; reprise valable 12 h, seulement si nom, prénom et date envoyés sont ceux de la fiche retrouvée.
  - La demande est rattachée à la fiche, comme avec le lien de réinscription.
- Test `tests/reprise.php` : 10 contrôles.

## 0.33.1

- Formulaire d'inscription : « Nombre de chèques » n'apparaît plus quand « Chèque » n'est pas coché. Cause : la mise en page des champs passait par-dessus l'attribut hidden ; corrigé pour toutes les pages (règle `[hidden]` prioritaire).
- Chèques en plusieurs fois limités au 31/12 de l'année où commence la saison : le formulaire ne propose que les nombres possibles (encaissement le 1er ou le 15, à partir de la prochaine de ces dates, puis chaque mois). Ex. le 5 octobre : 3 chèques ; le 16 octobre : 2 ; à partir du 16 novembre : 1 seul, sans liste. Contrôlé aussi à l'envoi.

## 0.33.0

- Paramétrage > Tarifs et réductions (nouvelle page, demandes de Patrick du 16/12/2026).
- Réductions par période : nom, date de début, date de fin (facultative), pourcentage, sections sans réduction (cochées par défaut : cartes de séances, jogging, bénévole, conseil d'administration). Exemple : −35 % à partir du 1er janvier ; d'autres en fin de saison (si deux périodes se chevauchent, celle qui commence le plus tard s'applique).
  - Calcul : tarif de la personne (−10 € Rillieux compris) moins l'adhésion et les frais de dossier de la saison (Rillieux ou extérieurs), pourcentage appliqué au reste, arrondi à l'euro inférieur, puis adhésion et frais rajoutés. Ex. extérieur 300 € → 209 €, Rillieux 290 € → 199 €.
  - D'après la date de l'inscription (bureau) ou de la demande (en ligne). Seul le montant proposé change : nouvelle inscription, validation des demandes, formulaire public (prix barrés, bandeau de la réduction, récapitulatif et paiement HelloAsso). Inscriptions déjà saisies inchangées.
- Adhésion et frais de dossier Rillieux / extérieurs réglables par saison sur la même page (avant : seulement depuis l'export du comptable).
- Test `tests/reductions.php` : 13 contrôles.

## 0.32.0

- Mailings : nouvelle cible « Membres du CA à jour de leur adhésion » (bouton « Mail aux membres du CA » sur la page des mailings, et « Membres du CA » dans le ruban Mail). Destinataires : fiches cochées « Membre CA » inscrites à une section de la saison en cours (hors cours d'essai), inscription entièrement réglée (règlements à venir compris).
- Comme un message important de section : pas de lien de désinscription, envoyé aussi aux personnes désinscrites des mails d'information (jamais aux adresses invalides) ; pied « Vous recevez ce message en tant que membre du conseil d'administration de l'association. » Par SMS, les refus de SMS restent exclus.
- Correction : sur « Nouveau mail », les listes de sections restaient affichées pour toutes les cibles (la règle CSS de la grille masquait l'attribut hidden).
- Test `tests/mailing.php` : 23 contrôles.

## 0.31.5

- Pièces jointes des mailings : les seuils sont affichés avant l'ajout (pièce jointe jusqu'à 500 Ko au total par mail, lien de téléchargement au-delà), avec ce qui est déjà joint et la place restante. Au choix d'un fichier, la page dit tout de suite s'il partira en pièce jointe ou en lien, et prévient si un fichier déjà joint passera alors en lien.

## 0.31.4

- Nouveau règlement : même chose pour « Espèces », daté du jour quand on le choisit (sauf date tapée à la main). Le passage d'un chèque de caution en espèces, sur un règlement déjà enregistré, garde sa date.

## 0.31.3

- Nouveau règlement : choisir « CB » met la date du jour, même si une autre date était proposée (suite d'une série de chèques, bouton « Prochain 1er / 15 », date d'encaissement d'une aide). Une date tapée à la main n'est jamais remplacée. Sans effet sur un règlement déjà enregistré.

## 0.31.2

- « Envoyer leur lien aux animateurs » : plus rien pour les sections vides (aucun inscrit de la saison) ni pour les sections arrêtées. Un animateur qui n'a que des cours vides ne reçoit pas de mail ; dans le mail des autres, seuls les cours avec des inscrits sont listés.
- Sections arrêtées retirées des listes des animateurs (page des animateurs, lien personnel).

## 0.31.1

- Mailings : un nouveau mail et le modèle WhatsApp commencent par « Bonjour {prenom_parent}, » (on écrit en général aux parents ; pour un adulte sans parent sur sa fiche, c'est son propre prénom). {prenom_parent} et {nom_parent} passent en tête de l'aide des variables.

## 0.31.0

- Mailings : pièces jointes (demande de Patrick du 15/12/2026), sur la page du brouillon, 5 fichiers au plus (PDF, image, Word, Excel, LibreOffice ; 10 Mo chacun ; type vérifié dans le contenu du fichier).
  - Mode mixte : les plus petits fichiers partent en pièce jointe tant que leur total reste sous 500 Ko ; les autres sont remplacés par un lien de téléchargement (`/document/<jeton>`, sur le sous-domaine des adhérents s'il est réglé), placé à l'endroit de `{documents}` dans le message, sinon à la fin (avant le pied de désinscription).
  - La page de l'envoi indique pour chaque fichier « jointe au mail » ou « lien de téléchargement », puis le nombre de téléchargements après l'envoi. Fichiers figés une fois l'envoi validé ; effacés avec le brouillon.
  - Les mails de test reçoivent les mêmes pièces jointes et liens.
  - Noms de pièces jointes avec accents : nom exact transmis (RFC 2231), nom sans accent pour les anciennes messageries.
- Nouvelles variables `{prenom_parent}` et `{nom_parent}` (fiche sans parent, adulte : prénom et nom de l'adhérent). `{prenom}` et `{nom}` restent ceux de l'adhérent (l'enfant pour un mineur).
- Nouvelle table `campagne_piece` (créée par la mise à jour automatique de la base). Fichiers dans `storage/mailing/<campagne>/`.
- Test `tests/mailing.php` (21 contrôles).

## 0.30.1

- Ventilation rapide : les mots collés par un tiret ou une apostrophe dans le libellé de la banque (« FFTDA-LICENCE », « ASSIST'CLIC ») sont reconnus pour proposer le bon bouton en premier.

## 0.30.0

- Ventilation rapide (comme les boutons de WinDev) : sur la page d'une opération bancaire, chaque règle d'affectation active est un bouton qui remplit la ventilation (sections, catégories, parts, observation) ; il reste à vérifier et enregistrer. Les boutons dont un mot distinctif (nom du prestataire…) se trouve dans le libellé passent en premier, les autres sont repliés. Utile quand la banque n'écrit pas toujours le libellé de la même façon (« VIR BESSON SOPHRO SEPT 26 » pour la règle « VIR BESSON FACTURE »).
- Règles d'affectation : nouveau type « bouton seulement », jamais appliqué automatiquement ; son texte (facultatif) sert à le proposer en premier.
- « Faire un bouton de cette ventilation » sur une opération déjà ventilée : ouvre une nouvelle règle « bouton seulement » préremplie (parts en %, libellé, nom du prestataire).

## 0.29.1

Import des relevés : corrections après l'essai du 02/12/2026 sur les vrais fichiers de la Société Générale (Windows-1252, débits négatifs, numéro de compte seulement dans le nom du fichier).
- Mauvais compte : alerte si le nom du fichier (`00021178301_1.csv`) indique un autre compte que celui choisi, si des opérations du fichier sont déjà sur un autre compte, ou si aucune opération n'est connue alors que le compte en a sur la période. L'import demande alors une confirmation.
- Opérations déjà enregistrées sur un autre compte (même date, montant, libellé et solde) : reconnues et jamais importées en double. Couvre les changements de numéro de la banque (lignes de 20351008 lues dans un relevé 21178308).
- « Autre compte » sans numéro saisi : le numéro est pris dans le nom du fichier.
- Remises de chèques : l'aperçu n'annonçait « rapprochée automatiquement » que d'après le libellé. Il indique maintenant la remise trouvée (même bordereau, ou même montant), sinon « aucune remise correspondante ». Le décompte de l'aperçu suit celui de l'import.
- Chèque impayé (« IMPAYE CHEQUE n° … ») : signalé dans l'aperçu avec le ou les règlements qui portent ce numéro de chèque (lien vers l'inscription).
- Test `tests/banque.php` (26 contrôles).

## 0.29.0

- Justificatifs > Classement : renommage et rangement assistés dans SharePoint.
  - « À classer » : les scans déposés dans le dossier `Compte/A CLASSER` (réglage `GED_A_CLASSER`) passent en premier à l'OCR, puis reçoivent un nom « JJ.MM.AA - FOURNISSEUR - Facture n° » et le dossier du mois de la facture (`Compte/<saison>/<NN - MOIS>`, dossier existant du mois repris, sinon créé).
  - « Noms hors règle » : fichiers d'une saison dont le nom ne commence pas par « JJ.MM.AA - » ; « Dates à vérifier » : date du nom différente de plus de 45 jours de celle de la facture (proposition du bon nom et du bon mois).
  - Nom et dossier modifiables avant validation ; fichiers cochés appliqués d'un coup ; « (2) » ajouté si le nom existe déjà ; extension jamais changée ; relevés, factures de commissions, remises et chèques jamais renommés ; destination limitée aux dossiers suivis.
  - Journal des opérations avec « Annuler » (ancien nom et ancien dossier). Jamais de suppression.
- Demande le rôle « write » de l'application sur le site SharePoint (au lieu de « read ») ; sans lui, un message l'indique.

## 0.28.1

- OCR : rythme adapté à l'offre gratuite F0 (20 appels par minute, envoi et lectures du résultat compris) : 4 s entre deux documents, résultat relu toutes les 4 s, une nouvelle tentative après un refus « trop de requêtes ». Environ 10 scans par passage de la tâche horaire.

## 0.28.0

- Justificatifs : OCR des scans par Azure AI Document Intelligence (modèle facture). Les PDF sans texte et les photos des dossiers suivis (hors relevés et photos de chèques) sont lus : fournisseur, date, numéro et total de la facture, montants du texte. Ils servent au rapprochement (montant, fournisseur dans le libellé, date exacte à la place du mois du dossier) et à la recherche (fournisseur, numéro).
- Limite gratuite respectée : pages comptées par mois (`OCR_PAGES_MOIS`, 450 par défaut sur les 500 de l'offre F0), 2 pages par document, fichiers de 4 Mo au plus ; la suite reprend le mois suivant. 20 scans par passage de la tâche horaire, 5 par « Mettre à jour maintenant ».
- Réglages `OCR_ENDPOINT`, `OCR_CLE` (voir README) ; sans eux, rien ne change.


- Justificatifs : premier index refusé par MariaDB (taille cumulée d'un dossier de plus de 2 Go hors de la colonne) ; la taille n'est plus gardée que pour les fichiers. Une erreur de base pendant l'index est maintenant affichée dans « Dernière mise à jour » au lieu d'interrompre le passage.

## 0.27.0

Corrections après la campagne de tests du 01/12/2026.

- Présences : une séance future ou hors saison est refusée avec un message, au lieu d'être enregistrée à la date du jour (ce qui écrasait les présences déjà notées ce jour-là). Même règle pour « Ajouter une personne non inscrite ».
- Paiement en ligne HelloAsso : garanties des aides et échéances ramenées au 27 du mois au plus tard (HelloAsso refusait « Aucune échéance après le 27 de chaque mois » : avec un Pass'Sport ou un coupon, le paiement ne s'ouvrait jamais). Calcul « +1 mois » sans débordement (31/01 → 27/02, plus 03/03). Échec d'ouverture inscrit au Journal des erreurs.
- Texte des garanties : l'aide est confirmée par la mairie (coupons), l'organisme du Pass'Sport ou la Région, au lieu de « la mairie » pour toutes.
- Demande en ligne (bureau) : « Lien de paiement » affiché avec « Copier le lien », pour le renvoyer à une famille dont la session HelloAsso a expiré.
- Remises de chèques : un chèque mis dans une remise ne peut plus être modifié (montant, moyen, n°, date) ni supprimé, ni son inscription supprimée ; message renvoyant au bouton « Retirer » de la remise. Les remarques restent modifiables.
- Garde-fous de saisie : inscription au-delà de 3 fois le tarif de la section (+ 300 €) refusée ; règlement daté à plus de 6 mois de la saison, ou de plus de 2 fois le montant de l'inscription (+ 300 €), refusé. Les remboursements (montants négatifs) restent possibles.
- Facture : « Réglée le » prend la date du dernier règlement déjà encaissé (jamais un règlement à venir) ; total des règlements et trop-perçu affichés.
- Cours d'essai sans date choisie : placé au prochain cours d'après les créneaux (et plus « ce jour ») ; la page de fin indique le jour et l'heure. Texte d'accueil du formulaire d'essai cohérent avec la validation automatique.
- Changements de cours faits par les animateurs : alerte sur le tableau de bord tant qu'ils ne sont pas vus, et mention sur l'inscription avec l'écart de tarif. Les sections « Z … » ne sont plus proposées comme nouveau cours.
- Adhérents : « Supprimer cette fiche » pour une fiche créée par erreur, seulement sans inscription, présence, demande, envoi… (sinon : fusion avec la bonne fiche).
- Mailings : les désinscriptions faites après la préparation du brouillon sont relues à l'envoi (destinataire retiré).
- Validation d'une demande dont l'activité était déjà inscrite : « rien de créé en double » au lieu de « Inscription créée ».
- Import de relevé : une ligne à date invalide est signalée (« Ligne N ignorée (date invalide) ») au lieu de disparaître.
- Venues sans inscription : téléphone saisi par l'animateur mis en forme (06 12 34 56 78).

## 0.26.0

- Justificatifs (mini-GED) : les documents de SharePoint (dossiers « Compte » et « Chèques » de la bibliothèque de l'association) sont indexés par Microsoft Graph, en lecture seule ; ils restent dans SharePoint. L'application garde le nom, le dossier, la date, le tiers et le type lus dans le nom du fichier (« JJ.MM.AA - TIERS - … », remises de chèques, extraits et factures de commissions de la banque, photos de chèques), et les montants lus dans le texte des PDF (pas dans les scans).
- Financier > Justificatifs > Rechercher : par mots du nom ou du dossier, par montant, par dates ; ouverture du document dans SharePoint et opérations déjà reliées.
- Page d'une opération bancaire : bloc « Justificatifs » avec les documents reliés, les documents proposés (montant trouvé dans le PDF, tiers du nom dans le libellé, remise de chèques, facture de commissions, date, liens déjà faits pour le même libellé) et une recherche ; « Relier » / « Retirer ».
- Financier > Justificatifs > Sans justificatif : opérations d'un compte et d'une période sans justificatif (hors virements internes), avec la meilleure proposition et « Relier » ; « Relier les propositions sûres » d'un coup (montant trouvé et une autre raison, sans concurrent proche). Pastille sur les opérations justifiées dans Compte bancaire.
- Les liens survivent aux imports WinDev (rattachés à l'opération de même compte, date, montant et libellé si son numéro change).
- Photos de chèques : les numéros de compte écrits par le scanner dans le nom sont masqués avant d'entrer dans la base.
- Tâche cron `bin/ged.php` (toutes les heures) ; réglages `GED_SITE`, `GED_BIBLIOTHEQUE`, `GED_DOSSIERS` ; même application Entra que les contacts Outlook, avec le droit Sites.Selected (voir README).

## 0.25.1

- Cours d'essai bloqués quand l'activité est complète (nombre de places atteint) : grisée dans le formulaire avec « Complet : pas de cours d'essai pour le moment », et refusée à l'envoi. Le bureau garde la main sur les demandes déjà reçues.

## 0.25.0

- Nombre de places par activité (capacité de la salle), sur la fiche de la section ou dans Paramétrage > Activités en ligne ; vide : pas de limite.
- Inscriptions en ligne : places occupées = inscriptions de la saison + demandes en ligne encore à traiter. « Plus que N places » à partir de 3 places libres ; activité complète grisée avec « Complet : contactez le bureau pour la liste d'attente », et refusée à l'envoi.
- Bureau (gestion) : jamais bloqué. Message à la création d'une inscription ou à la validation d'une demande : « activité maintenant complète », ou en rouge « capacité de la salle dépassée de N ». Places affichées dans la liste des sections de « Nouvelle inscription » (ex. 18/20, complet), sur les demandes et sur les cartes des activités.

## 0.24.1

- Photo de la carte PASS'Région réduite automatiquement : dans le téléphone avant l'envoi (1600 px, JPEG ; une photo de 12 Mo part en moins de 1 Mo), puis par le serveur si besoin (même taille, sens de la photo corrigé). HEIC et PDF lus ailleurs que sur iPhone : gardés tels quels. Taille acceptée portée à 20 Mo.

## 0.24.0

- Pass'Région et Pass'Région Senior : dans le formulaire d'inscription, photo de la carte (côté numéro ; appareil photo du téléphone ou fichier, JPEG/PNG/HEIC/PDF, 10 Mo au plus) et code à 4 chiffres, facultatifs (sinon carte à montrer au bureau, rappelée dans les pièces). Photo rangée hors du site (storage/cartes), code chiffré ; visibles sur la demande par le bureau connecté seulement ; effacés si la demande est refusée.
- Pass'Sport : code reçu par mail obligatoire, de la forme XX-XXXX-XXXX (tirets et espaces facultatifs, remis en forme) ; plus de QR code ou courrier à apporter.

## 0.23.0

- Aides selon la famille de l'activité : coupon sport et Pass'Sport proposés seulement avec une activité d'une famille « Sport », coupon culture avec une famille « Culture » (grisés sinon, et refusés à l'enregistrement). Nature de chaque famille dans Paramétrage > Aides (par défaut d'après le nom : Sport et Bien-être -> sport, Culture et Musique -> culture).
- Nouvelle aide en ligne : Pass'Région Senior, 15 €, plus de 65 ans ayant la carte PASS'Région ; proposée seulement si la date de naissance donne 65 ans ou plus. Copie de la carte demandée dans les pièces.

## 0.22.1

- Lien WhatsApp unique : celui de la communauté WhatsApp de l'association (même réglage que Mail > Mailing, modifiable aussi dans Paramétrage > Inscriptions en ligne). Proposé sur la page de fin et dans le mail de confirmation (« Vous ne trouvez pas le cours, une question ? »). Plus de lien WhatsApp par activité.
- Liens de paiement HelloAsso par activité retirés (réglages et page de fin) : le paiement par carte passe par le paiement en ligne intégré.
- Paiement par carte : encadré « Pas de frais à payer à HelloAsso » sur la page de paiement et la page de fin, et rappel dans le mail : la contribution volontaire proposée par HelloAsso n'est pas obligatoire et peut être mise à 0 €.

## 0.22.0

- Réglages des inscriptions en ligne déplacés dans Paramétrage, groupe « En ligne » : « Inscriptions en ligne » (ouverture, saison, validation automatique des essais, horaires du bureau, message, règlement intérieur), « Activités en ligne », « Aides » (bénéficiaires, dates limites, garanties) et « Paiement HelloAsso ». Accueil > QR codes ne garde que l'état (ouvert / fermé), les QR codes et les affiches.
- Fiche d'une section (Paramétrage > Sections) : bloc « En ligne » avec les mêmes réglages que la liste des activités (inscription en ligne, cours d'essai, dates de reprise et d'essai, texte, adresse).
- Adresse du cours par activité : affichée dans les formulaires ; page de fin et mail de confirmation avec l'adresse et un lien vers le plan.

## 0.21.0

- Aides : « Qui y a droit » affiché en évidence sous chaque aide du formulaire d'inscription, séparé du fonctionnement de l'aide. Texte modifiable par aide dans Accueil > QR codes (à revoir à chaque rentrée ; vide : texte par défaut).
- Textes par défaut : coupons de la mairie (6-16 ans, Rillieux-la-Pape, allocation de rentrée scolaire), PASS'Région jeunes, Pass'Sport selon les règles 2026-2027 (6-17 ans avec quotient familial CAF/MSA ≤ 699 €, AEEH 6-19 ans, AAH 16-30 ans, étudiants boursiers de moins de 28 ans ; activités sportives uniquement).
- Pass'Sport : date limite par défaut au 31/12 (validité des codes).

## 0.20.1

- Accueil > QR codes : le tableau des activités devient une liste de cartes (nom et tarif, pastilles « Inscription en ligne » et « Cours d'essai » à cliquer, dates côte à côte, texte et lien empilés). Liseré coloré sur les activités en ligne, nom grisé sinon ; nombre d'activités en ligne affiché. S'adapte aux écrans étroits.

## 0.20.0

- Dates par activité et par saison (Accueil > QR codes, tableau des activités) : « Reprise des cours » et « Essais à partir du » (vide : la date de reprise).
- Formulaire d'inscription : « Reprise des cours le … » sous chaque activité. Formulaire de cours d'essai : « Essai possible à partir du … » ; une date souhaitée plus tôt est refusée, et sans date choisie l'essai est noté au premier jour possible.
- Page de fin et mail de confirmation : bloc « À retenir » (reprise des cours de chaque activité choisie, ou jour du cours d'essai).

## 0.19.0

- Cours d'essai validés automatiquement dès l'envoi du formulaire, sans action du bureau, quand la fiche ne fait pas de doute : une seule fiche avec même nom et même date de naissance (ou, à défaut, même nom et même mail ou téléphone), complétée si des champs sont vides ; aucune fiche approchante : nouvelle fiche. Nom proche à une lettre près ou plusieurs fiches possibles : la demande attend dans Demandes comme avant.
- Page de fin et mail de confirmation : « l'animateur a votre nom sur sa liste » au lieu de « le bureau vous recontacte » quand l'essai est validé.
- La tâche cron HelloAsso valide aussi les cours d'essai restés à traiter qui ne font plus de doute (demandes envoyées avant la mise à jour comprises).
- Réglage « Valider seuls les cours d'essai » (Accueil > QR codes), coché par défaut ; demandes marquées « Validation automatique ».

## 0.18.0

- Cours d'essai sur les activités elles-mêmes : les sections « Z ESSAI … » ne sont plus proposées en ligne (elles restent en base pour l'historique et WinDev).
- Inscriptions en ligne > Réglages : un seul tableau des activités avec deux cases par ligne, « Inscription en ligne » et « Cours d'essai », indépendantes (une activité peut être ouverte à l'essai sans inscription en ligne, et inversement). Par défaut, essai ouvert si l'inscription en ligne l'est, sauf la couture. Remplace la case « Bloquer » de la 0.14.2.
- Validation d'une demande de cours d'essai : la personne est notée en essai sur l'activité (date souhaitée), sans inscription ni cotisation.
- Liste de présence de l'animateur : bloc « Cours d'essai » alimenté par ces essais (14 derniers jours) et par les anciens Z ESSAI de la saison, une seule ligne par personne, retirée dès qu'elle est inscrite au cours.

## 0.17.0

- Aides : date limite de demande et date de garantie par carte, réglables par aide (Inscriptions en ligne > Réglages, format jj/mm rapporté à la saison). Après la date limite, l'aide n'est plus proposée dans le formulaire (coupons de la mairie : 08/11 par défaut). Date limite et garantie affichées sous chaque aide.
- Garantie par carte : quand la personne paie par carte sur HelloAsso en demandant un coupon de la mairie, le montant du coupon est ajouté en dernière échéance programmée (15/01 par défaut), au lieu du chèque de caution. Expliqué sur la page de paiement et la page de fin.
- Règlement > Garanties par carte : « Aide confirmée : annuler le prélèvement » (annulation sur HelloAsso ; si une échéance normale reste à venir, annulation programmée et faite par la tâche automatique dès qu'elle est passée). Sans confirmation, la garantie est prélevée et devient un règlement ; « Rembourser » si l'aide est confirmée après coup. Garanties affichées sur la demande.
- La garantie ne crée pas de règlement « à venir » tant qu'elle n'est pas prélevée ; remboursement d'une demande : garanties annulées.

## 0.16.0

- Devis « coupon sport et/ou coupon culture » de la ville de Rillieux-la-Pape, en PDF pré-rempli (modèle 2026-2027) : partie famille (nom, prénom, date de naissance, sexe, représentant légal, adresse, mail, téléphone ; date et signature laissées à la famille) et partie association (enfant, nom de l'association, activité, cotisation, date, signature et tampon de Paramétrage > Facture). Une page par inscription.
- Envoi par mail du devis et de la procédure de la ville (PDF joint) : case cochée d'office à la validation d'une demande en ligne avec coupon sport ou culture, et bouton sur la fiche de chaque inscription (texte modifiable).
- Paramétrage > Coupons mairie : procédure PDF à déposer chaque saison, nom de l'association, texte du bas du devis (dates limites), objet et texte du mail.

## 0.15.4

- Règlement par chèque : les chèques sont à déposer au bureau de l'association (plus « au premier cours »), ouvert du lundi au jeudi de 14 h à 18 h. Indiqué sur le formulaire (choix du chèque), la page de fin (« À déposer au bureau ») et le mail de confirmation. Horaires modifiables dans Inscriptions en ligne > Réglages.

## 0.15.3

- Tarif conseil d'administration : 10 € pour tous, sans la réduction Rillieux.

## 0.15.2

- Tarifs bénévole et conseil d'administration : 10 € pour tous, sans la réduction Rillieux (comme le jogging et la marche).

## 0.15.1

- Demande payée en ligne : avertissement avant et après le refus (« la refuser ne rembourse pas »).
- Bouton « Rembourser sur HelloAsso » sur une demande payée en ligne, à traiter ou refusée : remboursement de toutes les échéances encaissées par l'API (POST /payments/{id}/refund, mail de HelloAsso à la personne) et annulation des échéances à venir (cancelOrder). Confirmation obligatoire du montant. Erreurs HelloAsso affichées (ex. solde insuffisant si l'argent est déjà versé : remboursement alors depuis l'espace HelloAsso). Paiement noté « remboursé », règlements éventuels retirés.

## 0.15.0

- Lien de réinscription personnel (inscription.ascs.fr/r/…) : le formulaire d'inscription s'ouvre déjà rempli avec la fiche (identité, contacts, adresse, parent) et les activités de la dernière saison encore ouvertes, pré-cochées. Lien signé, valable pour la saison des inscriptions en ligne seulement ; expiré : page d'explication avec le formulaire normal.
- Mailings : balise {lien_reinscription}. Par mail, une ligne « Prénom : lien » par membre de la famille qui partage l'adresse et n'est pas encore réinscrit ; par SMS, le lien de la fiche. Retirée de l'envoi SMS par paquet.
- La demande arrive rattachée à la fiche : à la validation, la fiche est choisie d'office (« lien de réinscription de cette fiche »), les coordonnées modifiées sont listées (ancien → nouveau) avec la case « Mettre à jour la fiche avec ces nouvelles coordonnées ». Plus de doublon.
- Fiche adhérent : lien de réinscription à copier (pour un SMS) et bouton « Couper le lien ».

## 0.14.3

- Paiement en ligne en plusieurs fois : la dernière échéance ne dépasse jamais le 31 décembre de l'année où commence la saison. Jusqu'à fin octobre : 3 fois ; en novembre : 2 fois ; à partir de décembre : 1 fois seulement. Le bouton affiche le bon nombre d'échéances (« Payer en 2 fois… »).

## 0.14.2

- Cours d'essai en ligne proposés pour toutes les sections « Z ESSAI … » (hors sections arrêtées), sans avoir à les ouvrir une par une. Inscriptions en ligne : case « Bloquer » par section d'essai (ex. couture). Les sections de mailing marquées « essai » (Z MAIRIE, Z ASSOCIATIONS…) ne sont jamais proposées.
- Listes de présence des animateurs : bloc séparé « Cours d'essai » sous les inscrits (cadre violet, pastille « essai », date de l'essai, « Essai ce jour »), avec les essais de la même activité (même section principale ou même nom) depuis 14 jours. Une personne déjà inscrite au cours n'y apparaît plus.

## 0.14.1

- Sous-domaine du cours d'essai (facultatif, `ESSAI_URL` dans `.env`, par exemple https://essai.ascs.fr) : son adresse seule ouvre le formulaire de cours d'essai ; comme le sous-domaine des adhérents, il ne sert que les pages publiques. Les QR codes et liens du cours d'essai pointent vers lui.

## 0.14.0

- Double authentification des comptes du bureau, exigée compte par compte (Paramétrage > Comptes du bureau, bouton « Exiger »). À chaque connexion, après le mot de passe : code à 6 chiffres d'une application d'authentification (Google Authenticator, Microsoft Authenticator, FreeOTP…, norme TOTP).
- À la première connexion après « Exiger » : QR code à scanner (ou lien direct vers l'application sur le téléphone, ou clé à saisir), premier code pour confirmer, puis 10 codes de secours à usage unique affichés une seule fois (stockés hachés).
- Un code déjà utilisé est refusé ; 5 codes faux renvoient au mot de passe, et comptent dans la limite des essais de connexion. Étape du code valable 10 minutes.
- « Réinitialiser » (téléphone perdu ou changé) : sessions ouvertes fermées, application et codes de secours à enregistrer de nouveau. « Exiger » ferme aussi la session en cours du compte. « Ne plus exiger » : retour au mot de passe seul.
- « Se souvenir de cet ordinateur pendant 30 jours » (case sous le code) : sur cet appareil, le mot de passe suffit ; ailleurs, le code reste demandé. Cookie protégé (HttpOnly), seul son hachage est gardé en base. Comptes du bureau : nombre d'ordinateurs de confiance et bouton « Oublier les ordinateurs » ; « Réinitialiser » et « Ne plus exiger » les oublient aussi.
- Pages de connexion introuvables sur le sous-domaine des adhérents.

## 0.13.0

- Deux sous-domaines (facultatif, `PUBLIC_URL` dans `.env`, par exemple https://inscription.ascs.fr) : celui des adhérents ne sert que l'inscription, le cours d'essai, le paiement en ligne, la désinscription et les listes de présence des animateurs. La connexion, toutes les pages du bureau et la page d'installation y sont introuvables.
- QR codes, liens de paiement et de désinscription des mails, liens des animateurs et des contrôleurs : sur le sous-domaine des adhérents.
- Sur gestion.ascs.fr, les pages publiques renvoient vers le sous-domaine des adhérents (anciens QR codes et liens toujours valables) ; les envois en cours (formulaire déjà ouvert, désinscription en un clic des anciens mails) restent acceptés, et le bureau connecté garde l'aperçu des formulaires fermés.

## 0.12.0

- Paiement en ligne à la fin de l'inscription en ligne (HelloAsso Checkout, sans frais pour l'association). Quand la personne choisit « Carte bancaire » comme seul moyen de paiement, la page de fin du formulaire propose « Payer maintenant » le reste à régler (aides déduites), en 1 fois ou en 3 fois à partir de 60 € (échéances mensuelles sur la même carte). Le mail de confirmation contient aussi le lien, pour payer plus tard.
- Au retour de HelloAsso, la commande est relue sur l'API (l'adresse de retour seule ne prouve rien). Les paiements abandonnés en cours de route sont rattrapés par la tâche `bin/helloasso.php` et par les notifications HelloAsso ; les échéances suivantes sont suivies de la même façon.
- Règlements créés automatiquement à la validation de la demande par le bureau : mode « HelloAsso », identifiant = numéro de commande, un règlement par échéance et par activité, partagés au prorata du montant des inscriptions (arrondis compensés). Échéances futures : règlements à venir ; prélevées : date réelle ; refusées : règlement retiré. Un règlement modifié par le bureau n'est plus touché.
- Demandes en ligne : pastille « payé » dans la liste, détail du paiement (échéances, commande) sur la demande.
- Accueil > HelloAsso : réglage « Paiement en ligne à l'inscription » (coupé à l'installation) et « Paiement en 3 fois ».
- Mode transition : les règlements des paiements en ligne effacés par un import WinDev sont recréés.

## 0.11.0

- Chèques de caution (Accueil > Règlement > Chèques de caution) : les chèques laissés par les personnes qui paient en espèces, saisis comme règlement « Chèque » avec le mot « caution » dans les remarques, à leur date de pose. Liste de ceux qui ne sont pas encore remis en banque, avec l'état du rappel (envoyé, échec, pas de mail valide avec le téléphone à appeler, date prévue).
- Rappel automatique par mail 7 jours avant la date de pose (délai réglable), envoyé chaque jour à partir de 9 h par la tâche automatique `bin/envois.php` : un seul mail par adresse et par date, même pour plusieurs enfants, avec le numéro, le montant et la section de chaque chèque. Un chèque n'est rappelé qu'une fois par date de pose (de nouveau si la date change). Quand la personne apporte les espèces, passer le règlement en « Espèces » : il n'est plus relancé.
- Désactivé à l'installation : à activer sur la page, où l'objet et le texte du mail sont modifiables. Bouton « Envoyer les rappels du jour » et aperçu du mail.
- Nouvelle remise de chèques : les chèques de caution portent une pastille « caution ».

## 0.10.0

- Mailings : deux sortes d'envoi.
  - Mails d'information (inscrits de la saison, sections choisies, non réinscrits, anciens) : lien de désinscription en bas, comme avant, et maintenant aussi les en-têtes de désinscription en un clic (List-Unsubscribe et List-Unsubscribe-Post) que demandent Gmail, Yahoo et Outlook et que contrôlent les testeurs comme aboutmy.email. Jamais envoyés aux personnes désinscrites.
  - Information importante à une section (saison en cours, une seule section : cours annulé, changement d'horaire…) : pas de lien de désinscription, envoyée aussi aux personnes désinscrites des mails d'information (pas aux adresses invalides). En bas du mail : « Vous recevez ce message car vous êtes inscrit(e) à la section … cette saison ».
- Désinscription en un clic depuis la messagerie (bouton « Se désabonner » de Gmail, Outlook…) ou par mail à la boîte des mailings.
- Retours des mailings (Mailings et SMS > Retours des mailings) : la boîte contact@m.ascs.fr est relevée toutes les 15 minutes par la tâche automatique (ou par un bouton). Avis de non-remise classés : adresse inconnue (envoi en échec et mail marqué invalide sur les fiches), autre rejet (boîte pleine, filtrage : envoi en échec, adresse gardée), retard ; désinscriptions par mail appliquées ; réponses et réponses automatiques notées. Chaque envoi affiche ses retours. Les messages restent dans la boîte.
- Liens de désinscription corrects aussi dans les lots partis par la tâche automatique quand APP_URL n'est pas renseigné (adresse de l'application notée à la préparation de l'envoi).

## 0.9.9

- Téléphone : plus aucune page ne déborde sur le côté (panneaux du tableau de bord, lien WhatsApp des mailings, réglage des comptes de test) ; bandeau « Mode test » plus compact sur petit écran.

## 0.9.8

- Formulaires en ligne (inscription, cours d'essai) : un membre du bureau connecté, ou un compte de test, peut les ouvrir et les envoyer même quand ils sont fermés au public (bandeau « Aperçu pour le bureau » ; toutes les activités de la saison si aucune n'est encore ouverte). Pratique pour les essayer sur un téléphone avant de les ouvrir.
- Comptes de test : envoi des formulaires en ligne permis (les mails partent vers l'adresse de test).

## 0.9.7

- Comptes de test : les mails ne sont plus bloqués mais redirigés vers une adresse de test (par défaut contact@ascs.fr, réglable dans Comptes du bureau), avec « [TEST pour <vrai destinataire>] » dans l'objet et une ligne en tête du texte. Les stagiaires peuvent donc essayer l'envoi d'une facture, d'un lien d'animateur, d'un test de mailing ou du mail d'essai de la facture. Les SMS ne partent jamais, les mailings ne peuvent toujours pas être validés.

## 0.9.6

- Comptes de test (stagiaires, formation), dans Paramétrage > Comptes du bureau : case « Compte de test » à la création, ou bouton sur un compte existant. Bandeau « Mode test » en haut de chaque page.
- Avec un compte de test, aucun mail ne part (noté « mode test, non envoyé » dans l'historique). Permis : fiches, inscriptions, règlements, présences, cartes, personnes à relancer, ventilation d'une ligne bancaire, brouillons de mailing. Refusé avec un message : réglages et paramétrage, comptes, imports (WinDev, banque), effacement et sauvegardes, fusions, changements de cours, validations (demandes, HelloAsso), remises de chèques, envois (factures, liens, mailings, WhatsApp), synchronisation Outlook, règles d'affectation.

## 0.9.5

- Ventilation à la main d'une ligne bancaire : sans proposition, le montant entier est déjà sur la première ligne (il suffit de choisir la section et la catégorie). Pour partager, en choisissant la section d'une autre ligne, le reste à répartir s'y met tout seul ; le reste est affiché en direct.

## 0.9.4

- Règles d'affectation (Financier > Banque) : le traitement automatique de WinDev repris tel quel (31 règles : URSSAF, LCT Paie, APICIL et prévoyance partagés 50/50 batterie / taekwondo, factures des intervenants, abonnements, intérêts, subventions…). À l'import d'un relevé, une opération dont le libellé commence par (ou contient) le texte d'une règle, avec un montant exact si besoin, est ventilée toute seule sur une ou plusieurs sections, avec l'observation « Traitement Automatique fait le … ».
- Les règles passent avant la ventilation apprise de l'historique ; création, modification, ordre et désactivation depuis la page, nombre d'opérations concernées cette saison, et bouton pour ventiler d'un coup les opérations déjà importées qu'une règle sait traiter.
- Page d'une ligne bancaire : la proposition indique la règle utilisée.

## 0.9.3

- Export pour le comptable : nouveau classeur « Résultat par section (comme WinDev) ». Une feuille par section principale (opérations de banque ventilées, règlements des inscriptions avec le mode, adhésion et frais de dossier de chaque inscription), totaux en formules, et une feuille Synthèse avec le résultat de chaque section, celui de la saison précédente, les opérations sans section et le résultat de la saison.
- Frais ASCS réglables par saison sur la page d'export : 10 € d'adhésion + 20 € (Rillieux) / 30 € (extérieurs) à partir de 2026-2027, 15 € / 25 € avant. Pas de frais sur les cours d'essai ni les inscriptions à 0 €.
- Aperçu du résultat par section sur la page d'export.
- Import des relevés : la colonne « Date de valeur » des CSV de la banque est maintenant lue.

## 0.9.2

- Présences aux cours : nouvelle page (Accueil > Cours) avec, pour chaque cours, séances notées, dernière séance, présents en moyenne et taux.
- Fiche d'une section : grille des présences de la saison (adhérent × séance, ✓ présent / – absent, venues par adhérent, présents par séance), personnes non inscrites comprises ; sur téléphone, les séances récentes s'affichent d'abord.
- Feuille d'émargement : les séances déjà pointées par l'animateur sont pré-remplies (✓ / abs).

## 0.9.1

- Contacts Outlook : synchronisation automatique chaque soir à 19 h (texte de la page et README).

## 0.9.0

- Contacts Outlook (Mail > Contacts Outlook) : les adhérents de la saison, ou de la saison et de la précédente, sont recopiés dans un dossier de contacts « ASCS » de la boîte Microsoft 365 de l'association, et tenus à jour toutes les heures (bin/contacts.php) ou par « Synchroniser maintenant » : nouvel adhérent, numéro ou adresse modifiés, retrait quand la personne n'est plus inscrite, recréation d'un contact ou du dossier supprimés à la main. Chaque contact : nom, prénom, mail, portable, autre téléphone, adresse, société « ASCS », service et catégories = ses sections, notes = n° d'adhérent et parent. Les autres contacts de la boîte ne sont jamais touchés. Remplace l'ancienne synchronisation de WinDev ; l'export CSV reste disponible.
- Configuration : application Microsoft Entra avec le droit Graph Contacts.ReadWrite (application), lignes M365_ du .env (README, « Contacts Outlook »).

## 0.8.12

- Rappel du réglage « SMS individuels » sous chaque bouton d'SMS groupé (SMS à tout le cours, relances des non-inscrits, cartes terminées, envoi depuis le téléphone de l'association) : comment désactiver les messages de groupe sur Android (Messages de Google), Samsung et iPhone, pour que chacun reçoive un SMS séparé sans voir les numéros des autres.

## 0.8.11

- Communauté WhatsApp (Mail > Mailings et SMS) : le lien d'invitation s'enregistre une fois (vérifié : https://chat.whatsapp.com/…), puis « Inviter par mail » ou « Inviter par SMS » prépare l'envoi à tous les adhérents de la saison avec un message prêt, personnalisé au prénom. Il suit le circuit habituel : nombre de destinataires, envoi de test, validation ; les personnes qui ont refusé les mails ou les SMS sont exclues. Le lien n'est pas écrit dans le programme (dépôt public), seulement dans les réglages.

## 0.8.10

- Nouvelle inscription : le parcours de l'adhérent s'affiche au-dessus du formulaire, avec une ligne « Reprendre » qui propose les cours des saisons passées (sans les cours d'essai, les activités arrêtées et ceux déjà pris cette saison). Un clic choisit la section et met le tarif à jour : plus besoin de chercher le jour (Pilates samedi ou mercredi…).
- Recherche de l'adhérent à inscrire : chaque résultat indique ses cours de la dernière saison où il était inscrit.

## 0.8.9

- Fiche adhérent : un encadré « parcours » en haut de la fiche, visible quel que soit l'onglet. Inscriptions de la saison (payé ou reste dû, présences notées, séances restantes de la carte), cours où la personne est venue sans être inscrite, et ses saisons précédentes (dépliables, une ligne par saison avec ses sections). L'onglet Inscriptions est regroupé par saison, avec le total, le reste dû et les présences de chaque inscription.

## 0.8.8

- Activités arrêtées (Paramétrage > Section > Activités arrêtées) : arrêter une activité entière (section principale, par exemple Atelier Batterie / musique) ou une seule section. Elle n'est plus proposée : nouvelle inscription (refusée même si on force la saisie), inscription en ligne (fermée automatiquement), HelloAsso, changement de cours. L'historique reste : inscriptions et règlements passés (modifiables, la section reste dans leur choix), filtre de la liste des inscriptions, résultats, reporting, mailings aux anciens. La page signale les activités qui n'ont plus personne cette saison ; « Reprendre » les propose de nouveau.

## 0.8.7

- Contrôleurs : bénévoles qui vérifient que tout le monde est inscrit. Chacun a un lien personnel sans mot de passe (Par section > Contrôleurs : ajouter, voir, copier, changer le lien, supprimer). Le lien ouvre la liste de tous les cours de la saison, rangés par jour en commençant par aujourd'hui, avec l'heure et une recherche ; chaque cours s'ouvre comme chez l'animateur (inscrits, cartes, non-inscrits). Le contrôleur peut noter une personne non inscrite (retrouvée par le bureau dans « Venus sans inscription », avec son nom) mais ne peut pas changer un adhérent de cours.

## 0.8.6

- Plusieurs animateurs pour un cours : le mail d'animateur d'une section peut contenir plusieurs adresses séparées par un point-virgule (comme dans WinDev). Chacun a son propre lien avec ce cours, et « Envoyer » écrit à chaque adresse séparément (avant : « erreur de mail » avec deux adresses). Le Paramétrage des sections accepte et vérifie plusieurs adresses.

## 0.8.5

- Ruban : nouveau groupe « Cours » dans l'onglet Accueil (Par section, Cartes de séances, Venus sans inscription), au lieu de l'onglet Mail. Liens vers les cartes et les non-inscrits en haut de la page Par section.

## 0.8.4

- Correction : après le déploiement de la 0.8.2, les tables des cartes de séances n'avaient pas été créées (« Table section_carte doesn't exist » sur la page de l'animateur). Pendant le déploiement, le serveur pouvait encore utiliser l'ancien programme en cache tout en lisant le nouveau numéro de version : la mise à jour était marquée faite sans les nouvelles tables. La mise à jour se repère maintenant à l'empreinte du schéma connu par le programme, et une table manquante déclenche la mise à jour puis recharge la page.

## 0.8.3

- Cartes de séances : Modelage est réglé d'office à la carte (10 séances, sa propre liste de présence), même si la détection des cartes a déjà eu lieu. Pilates et Arts martiaux artistiques et acrobatiques gardent les deux formules : à l'année et à la carte (porteurs de carte affichés dans le cours à l'année du même jour).

## 0.8.2

- Cartes de séances (Par section > Cartes de séances) : une section « à la carte » donne un nombre de séances par carte (10 par défaut), utilisables dans un cours. Détection automatique au premier affichage (« À LA CARTE », « 10 COURS ») avec le cours du même jour : Pilates à la carte mercredi → Pilates mercredi, etc. ; Modelage ou toute autre section s'ajoute à la main.
- Chez l'animateur : les porteurs de carte apparaissent dans la liste du cours normal avec les séances restantes (verte, orange à 2 ou moins, rouge si terminée ou dépassée) ; l'onglet de la section à la carte disparaît. Chaque présence cochée consomme une séance.
- Bureau : séances utilisées / achetées / restantes, dernière venue, filtres « terminées » et « 2 ou moins », SMS groupé aux cartes terminées, « Ajouter une carte » quand l'adhérent en rachète une (séances, montant, date, note).
- Toute la batterie de tests repasse (19 suites).

## 0.8.1

- L'animateur peut ajouter une personne qui vient au cours sans être inscrite : un ancien adhérent de l'activité (recherche par nom, seulement parmi les anciens de cette activité) ou une nouvelle personne (nom, prénom, téléphone). Elle est notée présente, apparaît ensuite dans la liste « Pas encore inscrits » avec SMS et appel, et ses présences sont suivies.
- Bureau : Par section > Venus sans inscription. Coordonnées, cours, nombre de venues et dates, qui l'a ajoutée ; « Relancé » (daté), « Inscrit », « Retirer » ; SMS groupé aux personnes à relancer ; « créer la fiche » préremplie pour une nouvelle personne. Une personne passe en « Inscrit » toute seule dès qu'une inscription existe pour sa fiche (ou une fiche à son nom).
- Correction d'affichage : la liste des liens des animateurs débordait sur téléphone (mail coupé). Elle s'affiche maintenant en une ligne par animateur, boutons côte à côte. Plus de défilement horizontal parasite de la page Par section.

## 0.8.0

- Page de l'animateur : un lien unique par animateur (repéré par le mail d'animateur des sections), sans mot de passe, avec tous ses cours en onglets ; le cours du jour s'ouvre en premier. Recherche par nom, bouton SMS et bouton d'appel pour chaque adhérent, « SMS à tout le cours » pour prévenir d'un retard ou d'une annulation (messagerie du téléphone, numéros préremplis).
- Changement de cours par l'animateur (erreur d'inscription, changement de niveau ou d'horaire) vers un autre cours de la même activité ; le tarif ne change pas. Le bureau voit chaque changement dans Par section (« à voir », tarif différent signalé) et peut l'annuler. En mode transition, les changements sont refaits après chaque import WinDev.
- Bureau : Par section > Liens des animateurs (voir exactement leur page, copier, envoyer, changer le lien) ; bouton « Voir » sur chaque cours et « Voir la page de l'animateur » sur la fiche d'un cours. « Envoyer leur lien aux animateurs » envoie un seul mail par animateur.
- Feuille d'émargement lisible sur téléphone (défilement horizontal, dates lisibles, noms figés à gauche).
- Effacement des données : saisons, sections et liens des animateurs sont gardés, pour que les liens restent valables après la bascule.

## 0.7.6

- Correction : la synchronisation HelloAsso échouait (« SQLSTATE[22007] … datetime value: '' ») et la validation d'une réinscription donnait « Une erreur est survenue », dès qu'une fiche existante était complétée avec la date de naissance. MariaDB (o2switch, mode strict) refuse de comparer une date à un texte vide ; SQLite, utilisé pour les tests, l'acceptait. Même correction pour les demandes en ligne.
- Messages d'erreur détaillés : explication en clair (date refusée, doublon, base inaccessible, service extérieur muet…), puis pour le bureau la référence, la page, le message technique et l'emplacement dans le programme. Chaque erreur est enregistrée dans Paramétrage > Journal des erreurs. L'échec d'une synchronisation HelloAsso est expliqué de la même façon.
- Tests : l'application est désormais aussi testée sur MariaDB en mode strict, comme chez o2switch.

## 0.7.5

- Mode transition = mode essai pour le financier : la ventilation d'une ligne bancaire et l'import d'un relevé sont permis pour tester. Le prochain import WinDev remet la ventilation de WinDev et efface les lignes ajoutées (bandeau « Mode essai » sur les pages concernées).
- Ventilation sur téléphone : une carte par ligne (section, catégorie, montant, observation avec leurs étiquettes) au lieu d'un tableau tronqué.
- Paramétrage > Import WinDev : bouton « Effacer toutes les données » (mode transition seulement, confirmation en tapant EFFACER). Efface adhérents, inscriptions, règlements, comptes, HelloAsso, demandes, mailings, présences, remises, fusions ; garde les comptes du bureau et les réglages. Sauvegarde complète de la base (SQL compressé, rechargeable dans phpMyAdmin) faite juste avant et téléchargeable depuis la même page.

## 0.7.4

Corrections issues d'une relecture complète du code.

- Mailings : un refus (désinscription) vaut pour l'adresse ou le numéro, plus seulement pour la fiche. Une famille qui partage un mail et se désinscrit ne reçoit plus rien par les autres fiches.
- Mailings : un seul envoi de lot à la fois (tâche automatique et bouton ne peuvent plus servir deux fois le même destinataire) ; chaque destinataire est réservé avant l'envoi. Un envoi coupé en route apparaît « envoi interrompu ».
- Mails : nom de l'expéditeur mis entre guillemets s'il contient une virgule ou un point ; connexion SMTP rouverte après une coupure au lieu de faire échouer tout le reste du lot.
- Exports CSV : un texte commençant par = ou @ n'est plus lu comme une formule par Excel.

## 0.7.3

- Compte bancaire : choix de la période (saison ou année civile, sur la date des opérations). Si le compte n'a aucune opération dans la saison choisie en haut de page, la dernière saison qui en a est affichée, avec un message. Sur téléphone, les onglets des comptes passent à la ligne.
- Export pour le comptable (Financier > Export comptable) : classeur Excel par saison, année civile ou dates libres, comptes au choix. Feuilles Synthèse (soldes d'ouverture et de clôture par compte, écart avec le dernier solde relevé, résultat par catégorie hors virements internes), Journal de banque, Ventilation, Par catégorie, Par section, À justifier. Synthèse visible à l'écran avant téléchargement ; ventilation seule en CSV.

## 0.7.2 — 09/11/2026
- **Mailings et SMS : envoi de test** vers quelques adresses ou numéros (5 au plus, gardés pour la fois suivante) : message préfixé [TEST], personnalisé avec le premier destinataire ; les destinataires de l'envoi ne reçoivent rien. SMS sans passerelle : bouton « Ouvrir Messages » pour le test.
- **Nombre de destinataires bien visible** : compteur en grand, recalculé dès qu'on change la cible ou les sections (avec la liste des noms et les exclus) ; sur l'envoi, compteur « N adresses recevront ce mail », destinataires numérotés, « N sur M » quand on en retire, nombre rappelé sur le bouton de validation.

## 0.7.1 — 09/11/2026
- Inscription en ligne : plus de question « droit à l'image » (l'adhésion l'accorde, comme le dit le règlement intérieur).
- Règlement intérieur par défaut : la séance d'essai est gratuite (le bulletin papier indiquait 10 €).

## 0.7.0 — 09/11/2026
- **Bulletin d'inscription en ligne**, repris du bulletin papier 2026/2027, pour une saisie sur téléphone :
  - tél. portable et tél. domicile, attestation pour le comité d'entreprise, « Où avez-vous connu l'ASCS ? » (plusieurs choix, dont Le Progrès, Plaquette, Boîte aux lettres, et « Autre ») ;
  - **règlement** : moyens prévus (chèque — en 1 à 3 fois —, espèces, chèques ANCV avec 5 € de frais, carte bancaire) et aides du bulletin (coupons sport / culture de la mairie, Pass'Région, Pass'Sport avec son code), conditions affichées ; **récapitulatif en direct** : tarif de chaque activité (réduction Rillieux d'après l'adresse saisie), aides déduites, frais, reste à régler ;
  - assurance « groupements sportifs » : souscrite (option n°) ou non ;
  - **règlement intérieur** affiché, case « reconnais avoir pris connaissance du règlement intérieur », « Je soussigné(e) » proposé (le parent pour un mineur), fait à, date du jour.
- Après l'envoi : récapitulatif et **pièces à apporter** (certificat médical pour les activités sportives, coupon et chèque de caution, copie Pass'Région, Pass'Sport, chèques), aussi dans le mail de confirmation.
- Côté bureau : tout apparaît sur la demande ; à la validation, tél. domicile, attestation CE et canaux vont sur la fiche, le règlement prévu, l'assurance et la signature dans les remarques de l'inscription.
- Règlement intérieur modifiable dans Accueil > QR codes (texte du bulletin 2026/2027 par défaut).

## 0.6.0 — 08/11/2026
- **Compte bancaire** (onglet Financier) : comptes avec leur solde (nommables : « Compte courant », « Livret »…), opérations par saison ou toutes saisons, recherche, filtres recettes / dépenses / à ventiler, état de la ventilation de chaque ligne.
- **Ventilation d'une opération** : plusieurs lignes (section principale, catégorie, montant, observation), total contrôlé, virement interne. Ventilation proposée d'après l'historique.
- **Import des relevés bancaires** : CSV de la banque (format WinDev « date ; date valeur ; débit ; crédit ; libellé ; solde », ou CSV avec titres de colonnes) ou OFX. Aperçu avant d'enregistrer ; opérations déjà présentes reconnues (un relevé peut être réimporté sans doublon) ; saison déduite de la date.
  - **Ventilation automatique** des opérations récurrentes (URSSAF, retraite, assurance, banque…) : reprise de la ventilation des deux dernières opérations au même libellé, y compris les partages (50 / 50 entre deux sections), avec la mention « Traitement Automatique fait le … » comme dans WinDev. Sur la saison 2025-2026, la proposition est juste dans 97 % des cas où elle est faite.
  - Remises de chèques rapprochées et ventilées juste après l'import.
- **Contrôle** : opérations non ventilées ou mal ventilées, soldes qui ne s'enchaînent pas (opération manquante), remises de chèques déposées sans ligne bancaire.
- **Export Excel** (CSV) des comptes de la saison, une ligne par ventilation.
- **Reporting** : adhérents (femmes / hommes, Rillieux / extérieurs, nouveaux / réinscrits / de retour, tranches d'âge, écart avec la saison précédente), adhérents par section sur trois saisons, courbe d'inscriptions cumulées sur trois saisons, reporting mairie par activité (Rillieux, mineurs, femmes / hommes) avec export Excel.
- Mode transition : les comptes restent tenus dans WinDev ; l'import d'un relevé fonctionne en aperçu seulement et la ventilation est en lecture. Tout s'active après la bascule.

## 0.5.2 — 08/11/2026
- **Deux comptes d'envoi** : les mailings en nombre partent d'un compte SMTP à part (SMTP_MAILING_USER / SMTP_MAILING_PASS, par exemple contact@m.ascs.fr), les factures, confirmations et liens des animateurs du compte principal (SMTP_USER, par exemple contact@a.ascs.fr). Un mailing mal reçu n'abîme pas la réputation des envois individuels. Sans second compte, le principal sert à tout.

## 0.5.1 — 08/11/2026
- **Envoi des mails par SMTP authentifié** (compte mail o2switch, par exemple contact@m.ascs.fr) : réglé dans `.env` (SMTP_HOST, SMTP_PORT, SMTP_SECURITE, SMTP_USER, SMTP_PASS). L'expéditeur est alors ce compte ; une connexion par lot d'envois.
- **Adresse de réponse** (Paramétrage > Facture) : les réponses des adhérents arrivent à cette adresse (par exemple contact@ascs.fr).
- Bouton **« M'envoyer un mail d'essai »** dans Paramétrage > Facture.
- Un lot de mailing s'arrête dès la première erreur d'identifiant ou de connexion SMTP (au lieu d'échouer 40 fois).

## 0.5.0 — 08/11/2026
- **Mailings** (onglet Mail) : destinataires = inscrits de la saison, de sections choisies, inscrits N-1 pas encore réinscrits, ou anciens adhérents. Nombre de destinataires et exclus affichés avant de préparer ; {prenom} et {nom} personnalisés.
  - Toujours un brouillon d'abord : aperçu, liste des destinataires (on peut en retirer), puis validation par le bureau.
  - Exclus d'office : refus de mail, adresse marquée invalide ou mal formée ; une adresse partagée par une famille ne reçoit qu'un mail.
  - Envoi par lots de 40 (limite horaire du serveur mail) : premier lot à la validation, les suivants par bouton ou par la tâche planifiée `bin/envois.php`.
  - Lien de désinscription en bas de chaque mail (page de confirmation, puis « refus de mail » coché sur la fiche).
- **SMS** : mêmes destinataires (portables seulement, refus de SMS exclus, un SMS par numéro), compteur de caractères et de SMS.
  - Depuis le téléphone de l'association : la page de l'envoi ouvre l'application Messages avec numéros et texte, par paquets de 10 ou un par un, puis « envoyé ».
  - En option, envoi automatique par la passerelle « SMS Gateway for Android » (SMS_USER / SMS_PASS dans .env).
- **Validation des mails** : adresses mal formées, fautes de frappe connues (gmial.com, hotmail.fe…) avec correction en un clic, domaines qui ne reçoivent pas de mail ; marquer / retirer « invalide ».
- **Ajout Outlook** : export CSV des inscrits de la saison au format d'import des contacts Outlook (catégories = sections).
- **Demandes en ligne** : mail de confirmation à la personne (référence et activités demandées).
- Mode transition : désinscriptions et adresses marquées invalides sont réappliquées après un import WinDev (sauf si le mail a changé).

## 0.4.1 — 08/11/2026
- **Inscriptions par section** (Accueil > Par section) : effectifs de la saison, séances notées, mail de l'animateur ; fiche de section avec les inscrits (âge, téléphone, mail, parent, état du paiement, nombre de présences).
- **Feuille d'émargement** à imprimer (A4 paysage) : inscrits, téléphone, une colonne par séance datée d'après les créneaux de la section (première séance et nombre de colonnes réglables), trois lignes libres pour les essais.
- **Liste de présence des animateurs** : page pour téléphone ouverte par un lien secret propre à chaque section, sans mot de passe (QR code et lien sur la fiche de section). L'animateur coche les présents de la séance du jour ou d'une séance passée de la saison et enregistre ; il ne voit que prénom, nom, âge des mineurs et téléphone.
- Envoi du lien par mail à l'animateur d'une section, ou à tous les animateurs d'un coup ; « Changer le lien » coupe l'ancien.
- La fusion de fiches reprend aussi les présences.

## 0.4.0 — 08/11/2026
- **Tableau de bord** (page d'accueil) pour la saison choisie : inscrits sur trois saisons (avec l'écart à la précédente), inscriptions non payées et reste dû, montant des inscriptions et réglé, recettes / dépenses / résultat d'après les relevés bancaires, inscrits par famille, répartition femmes / hommes, recettes et dépenses par catégorie. Cours d'essai exclus des effectifs.
- **Paramétrage** : saisons, familles, sections principales et sections (tarif extérieurs, section principale, cours d'essai, mail de l'animateur, campagne HelloAsso, seuil de rentabilité, créneaux jour + heure). Création, modification ; suppression seulement si rien ne s'en sert. Nouvelle saison proposée à la suite de la dernière.
- **Résultat par section** (inscrits, inscriptions, réglé, écart au seuil de rentabilité) et **par section principale** (inscriptions, recettes et dépenses ventilées, résultat).
- Mode transition : un import WinDev remplace le paramétrage (rappel sur les pages).

## 0.3.11 — 08/11/2026
- **Fusion de deux fiches en double** (toujours à la main) : sur une fiche, dans « fiches ressemblantes », bouton « Comparer et fusionner ».
  - Écran de comparaison côte à côte : pour chaque champ différent, on coche la valeur à garder ; bouton pour inverser la fiche gardée.
  - La fiche gardée reçoit toutes les inscriptions et règlements de l'autre, ses canaux, ses remarques (mises bout à bout) et les cases cochées (membre du CA, attestation CE, refus de mail / SMS / WhatsApp), puis l'autre fiche est supprimée.
  - Inscription en double (même activité, même saison) : signalée avant la fusion ; l'inscription de la fiche gardée reste et reçoit les règlements de l'autre.
  - Les adhésions HelloAsso et demandes en ligne liées à l'ancienne fiche suivent.
  - Mode transition : chaque fusion est enregistrée et refaite automatiquement après un import WinDev (rapport d'import), tant qu'elle n'a pas été faite aussi dans WinDev.

## 0.3.10 — 08/11/2026
- **Tarif Rillieux** : le tarif enregistré sur la section est celui des extérieurs ; les habitants de Rillieux-la-Pape (code postal 69140 ou ville Rillieux / Crépieux) ont 10 € de réduction, sauf pour le jogging et la marche.
  - Nouvelle inscription et fiche inscription : le montant proposé tient compte de l'adresse de l'adhérent (rappel sous le champ Montant).
  - Validation d'une demande en ligne : même règle, d'après l'adresse saisie dans la demande.
  - Formulaire public : les deux tarifs sont affichés (« 245,00 € · 235,00 € pour les habitants de Rillieux »).
  - HelloAsso : inchangé, le montant est celui payé sur HelloAsso.

## 0.3.9 — 08/11/2026
- **Chèques en plusieurs fois : la série continue.** Sur « Nouveau règlement » d'une inscription qui a déjà des chèques et n'est pas soldée, le chèque suivant est proposé un mois après le dernier, le même jour de pose (15/11 → 15/12 → 15/01), pour le montant du chèque précédent sans dépasser le reste à régler. Bouton « Suite de la série » à côté de « Prochain 1er / Prochain 15 ». Fonctionne aussi avec « Valider + autre règlement ».

## 0.3.8 — 08/11/2026
- **Règlements par type** (Accueil > Par type) : pour la saison, nombre et montant par moyen de paiement, avec la part encaissable et la part à venir ; coupons culture / sport et Pass Senior distingués. Chaque ligne ouvre la liste des règlements correspondants. Rappel du total des inscriptions et du reste à régler.
- **Facture PDF** (bouton « Facture PDF » sur l'inscription), modèle WinDev : logo, n° d'inscription, adresse, inscription, règlements (à venir signalés), mention « Réglée le … » (ou ce qui reste à encaisser), attestation signée, pied de page de l'association.
- **Envoi de la facture par mail** depuis l'inscription, PDF joint, message modifiable ; chaque envoi est tracé sur la fiche.
- **Paramétrage > Facture** : coordonnées de l'association, signataire, logo, signature et tampon (PNG ou JPEG), adresse d'envoi des mails.
- **Aides au paiement : date d'encaissement proposée** — coupons mairie au 1er janvier suivant, Pass Sport un mois plus tard, Pass Région et Pass Senior 15 jours plus tard (toujours modifiable).
- Bibliothèque FPDF 1.9 (licence libre) incluse pour les PDF.

## 0.3.7 — 08/11/2026
- **Règlements à venir** : tout ce qui est sûr est enregistré, même pas encore encaissé.
  - HelloAsso en plusieurs fois : chaque échéance prévue devient un règlement daté du prélèvement, avec la mention « (prélèvement prévu) ». Une fois prélevée, la date réelle remplace la date prévue et la mention disparaît ; refusée ou annulée, le règlement est retiré (signalé dans le résumé de synchronisation).
  - Chèques à poser, coupons et pass à recevoir : à saisir avec leur date prévue (rappel sous le champ Date).
  - Dans les listes de règlements, une pastille « à venir » marque ceux dont la date n'est pas encore passée.

## 0.3.6 — 08/11/2026
- **Validation automatique des adhésions HelloAsso sans doute possible** (activée par défaut, réglage sur la page HelloAsso) :
  - réinscription : une seule fiche « très probable », même nom, prénom et date de naissance ;
  - nouvelle personne : aucune fiche ressemblante, genre donné par une question du formulaire (« Genre », « Sexe », « Civilité ») ;
  - dans les deux cas : section déjà retenue pour ce formulaire et ce tarif, saison reconnue, paiement encaissé.
- Les autres restent « À valider », avec la raison affichée (homonyme, plusieurs fiches, nouveau formulaire, genre manquant, annulée…). Les validations automatiques portent la marque « auto ».
- À la réactivation du réglage, les adhésions en attente qui remplissent les conditions sont validées tout de suite.

## 0.3.5 — 08/11/2026
- **Application installable** sur téléphone et ordinateur : icône ASCS, ouverture en plein écran (Android : « Installer l'application » ; iPhone : Partager > « Sur l'écran d'accueil »).
  - Aucune page ni donnée n'est gardée sur l'appareil : seuls les fichiers d'interface sont en cache. Sans réseau, une page « Pas de connexion » s'affiche.
- **Version et heure de la dernière mise à jour affichées en haut de chaque page** (et en pied des formulaires publics), pour vérifier d'un coup d'œil qu'on est sur la dernière version.
- Déploiement automatique : o2switch récupère chaque version publiée sur GitHub toutes les 5 minutes (`bin/deployer.sh`).

## 0.3.4 — 07/11/2026
- **Aides au paiement** sur la fiche Règlement : boutons Coupon sport mairie (48 €), Coupon culture mairie (90 €), Pass Sport (50 €), Pass Région (30 €), Pass Senior (15 €). Ils remplissent le moyen de paiement, le montant (toujours modifiable) et la référence.
  - Le coupon qui correspond à l'activité est proposé en premier (culture pour les familles Culture et Musique, sport sinon) ; choisir « Coupon Mairie » dans la liste prend le bon montant.
  - Mêmes types que WinDev : les deux coupons restent du type « Coupon Mairie » (référence COUPON SPORT / COUPON CULTURE) et le Pass Senior est un « Pass Région » de référence PASS REGION SENIOR, comme dans vos données.
  - Un montant tapé à la main n'est jamais remplacé.
- **Mise à jour automatique de la base** : après le dépôt d'une nouvelle version, les tables qui manquent sont créées à la première page ouverte (plus besoin du Terminal).
- **Corrections pour MariaDB** (o2switch) :
  - les enregistrements de HelloAsso, des réglages en ligne et des correspondances de sections passaient leurs valeurs d'une façon que MariaDB refuse (SQLite l'acceptait) : corrigé à la source pour toute l'application ;
  - la recherche par nom (adhérents, inscriptions, règlements) utilisait un caractère d'échappement invalide en MariaDB : corrigé.

## 0.3.3 — 07/11/2026
- **Remise de chèques** (Accueil > Remise de chèques).
  - Chèques à remettre regroupés par date de pose (1er ou 15 du mois), avec le nombre de remises nécessaires.
  - **30 chèques au plus par remise** : au-delà, répartition automatique sur plusieurs remises de tailles égales (50 chèques → 25 + 25), un bordereau chacune. Le décompte se met à jour en direct quand on décoche un chèque.
  - Contrôle imprimable par remise : adhérent, parent, n° de chèque, section, montant, total, ventilation par section.
  - Retirer un chèque ou supprimer une remise tant qu'elle n'est pas passée en banque ; les chèques redeviennent « à remettre ».
- **Ventilation automatique dans les comptes** : la ligne de la banque est retrouvée par le n° du bordereau (« REM CHQ N… ») ou, à défaut (relevés d'avant septembre 2025), par le montant exact dans les 3 semaines après le dépôt. Elle est ventilée par section principale en type « Inscription », comme dans WinDev. Ligne déjà ventilée : rien n'est touché ; montant différent : signalé, rien n'est écrit.
- Mode transition : une ventilation effacée par un import WinDev est réécrite juste après l'import.
- Bordereau à 30 chèques au plus. Les anciens chèques (avant la date « depuis », 20 jours par défaut) sont considérés comme déjà remis.

## 0.3.2 — 07/11/2026
- QR codes simplifiés : un seul pour les inscriptions et un seul pour les cours d'essai ; la personne choisit son activité dans le formulaire. Bouton « Imprimer les deux affiches » (une affiche A4 par page, seulement pour ce qui est ouvert). Les QR par activité et la planche à découper sont retirés.

## 0.3.1 — 07/11/2026
- **Inscriptions et cours d'essai en ligne**, remplis par les adhérents eux-mêmes (pages `/inscription` et `/essai`, sans compte, adaptées au téléphone).
  - Le bureau choisit les activités ouvertes, leur texte (horaires, public) et, s'il le souhaite, un lien de paiement HelloAsso affiché après l'envoi (Accueil > QR codes).
  - Mineur : nom du parent obligatoire. Droit à l'image, « comment avez-vous connu l'ASCS », consentement à l'enregistrement des données.
  - Protection contre les robots (champ piège, délai minimal) et 10 envois par heure au plus depuis une même connexion.
  - Chaque envoi donne une référence à la personne et arrive dans Accueil > Demandes : fiches ressemblantes, nouvelle fiche pré-remplie, une inscription par activité au tarif de la section. Un cours d'essai devient une inscription gratuite dans la section « essai », comme dans WinDev.
  - Rien n'est créé sans validation du bureau ; bouton « Refuser ».
- **QR codes** : formulaire général et un QR par activité (l'activité est alors pré-cochée), en planche à découper ou en affiches A4 imprimables. QR générés dans le navigateur (bibliothèque libre intégrée, aucun service extérieur), vérifiés par lecture automatique.
- Mode transition : juste après un import WinDev, les adhésions HelloAsso et les demandes en ligne validées dans l'application sont refaites automatiquement (le rapport d'import le dit), sauf si elles ont été saisies entre-temps dans WinDev.
- Heure de Paris aussi en ligne de commande (noms des rapports d'import).

## 0.3.0 — 07/11/2026
- **HelloAsso par l'API** (remplace l'import CSV prévu) : les adhésions sont lues directement chez HelloAsso, quel que soit le formulaire (plus de problème de colonnes différentes).
  - Synchronisation : bouton « Synchroniser maintenant », tâche cron `php bin/helloasso.php` (toutes les 15 min) et, en option, notification instantanée de HelloAsso.
  - Accueil > HelloAsso : liste des adhésions à valider. Pour chacune, fiches ressemblantes (détection de doublons), nouvelle fiche pré-remplie (le payeur devient le parent), section et saison proposées, montant = tarif + options − remise.
  - La section choisie pour un formulaire + tarif est retenue pour les suivantes.
  - Validation : inscription + un règlement HelloAsso par paiement encaissé (part de chaque enfant quand une commande en regroupe plusieurs). Les échéances suivantes d'un paiement en 3 fois deviennent des règlements à chaque synchronisation.
  - Commandes déjà saisies dans WinDev reconnues par leur référence (identifiant du règlement) : classées « déjà saisie », rien n'est créé en double.
  - Mode transition : une adhésion validée ici puis effacée par un import WinDev est revalidée automatiquement à la synchronisation suivante.
  - Adhésions annulées ou remboursées signalées ; bouton « Ignorer ».
- Accueil : rappel du nombre d'adhésions HelloAsso à valider.

## 0.2.1 — 04/11/2026
- Page **/installation** : diagnostic de la connexion à la base (message exact et conseil), création des tables et du premier compte, sans Terminal. Ouverte par le code `SETUP_CODE` du fichier `.env`, fermée dès qu'un compte existe.
- Page **Paramétrage > Import WinDev** : envoi des 10 fichiers XML (reconnus d'après leur nom, envoi possible en plusieurs fois), simulation avec rapport, puis import. Bascule définitive et retour au mode transition depuis la même page.
- Page **Paramétrage > Comptes du bureau** : créer un compte, changer un mot de passe, désactiver / réactiver.
- Base vide : l'application renvoie vers /installation au lieu d'une erreur.

## 0.2.0 — 04/11/2026
- Application web : connexion du bureau (mot de passe haché, 5 essais par mail / 20 par IP sur 15 min, jeton anti-CSRF, en-têtes de sécurité), ruban à cinq onglets (les boutons des versions futures sont grisés avec leur numéro).
- Fiches Adhérent (onglets Adhérent / Inscriptions / Règlements), Inscription et Règlement, avec listes filtrables et paginées ; saison choisie en haut de page.
- Inscription : tarif de la section pré-rempli, une seule inscription par adhérent, section et saison. Règlement : avertissement si le total dépasse le montant, boutons « prochain 1er / 15 » pour la date de pose des chèques.
- Doublons d'adhérents : fiches ressemblantes affichées pendant la saisie, et page d'avertissement avec « Créer quand même » à l'enregistrement. Aucune fusion automatique.
- Bandeau « mode transition » tant que la bascule n'a pas été faite (`bin/bascule.php`).
- `bin/utilisateur.php` : créer / lister / changer le mot de passe / désactiver un compte.
- Import : code postal « 0 » de WinDev enregistré comme vide (90 fiches).

## 0.1.1 — 04/11/2026
- Créneaux : `creneau.heure` renommée `heure_debut` (début du 1er / 2e cours de la journée, confirmé).
- `Genre` : 0 = femme, 1 = homme (déduit des prénoms, documenté dans le README).
- Numéro de version affiché par `migrate.php` et dans le rapport d'import.

## 0.1.0 — 04/11/2026
- Schéma de base (15 tables) et import XML WinDev rejouable avec fusion des inscriptions en double.
- Contrôles indépendants (`tests/verify.php`) : totaux, intégrité, idempotence.

## À venir (plan révisé le 04/11/2026 : MonClub et Sportyneo n'existent plus, HelloAsso est la seule source d'import)
- Après 0.6.0 : bascule (arrêt de WinDev), puis corrections et demandes au fil de l'usage.
- Abandonnés : scan de chèques, Copilot, imports MonClub et Sportyneo.
