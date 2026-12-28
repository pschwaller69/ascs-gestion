# ASCS — gestion de l'association (migration WinDev → web)

**Version : voir `VERSION` — historique dans `CHANGELOG.md`.**

PHP 8.3 natif + PDO, **aucune dépendance** (pas de Composer à installer sur o2switch). Base MariaDB.

## Installation sur o2switch

1. cPanel → *Bases de données MySQL* : créer la base et l'utilisateur.
2. Déposer le dossier du projet **en dehors** de `public_html` (par ex. `~/ascs`) ; seul `public/` est exposé
   (sous-domaine pointant sur `~/ascs/public`).
3. Copier `.env.example` en `.env` et renseigner `DB_NAME`, `DB_USER`, `DB_PASS`.
4. Créer les tables : `php bin/migrate.php` (terminal cPanel), ou coller dans phpMyAdmin le SQL obtenu avec
   `php bin/migrate.php --print`.

## Mise en route sur o2switch (sans Terminal, depuis 0.2.1)
1. Dans cPanel : PHP 8.3 (Sélectionner une version de PHP), une base MySQL et son utilisateur avec tous les privilèges.
2. Envoyer le projet (gestionnaire de fichiers ou FTP) et faire pointer un sous-domaine sur le dossier `public/`.
3. Copier `.env.example` en `.env` à la racine du projet et le remplir (DB_NAME, DB_USER, DB_PASS, et un `SETUP_CODE` d'au moins 12 caractères).
4. Ouvrir `https://votre-sous-domaine/installation` : la page teste la connexion (et dit quoi corriger), crée les tables, puis le premier compte.
5. Se connecter, puis Paramétrage > Import WinDev pour envoyer les 10 fichiers XML.
6. Les autres comptes : Paramétrage > Comptes du bureau. Le jour de l'abandon de WinDev, sur la page d'import : « Effacer toutes les données » (retire tous les essais, sauvegarde faite avant), dernier import WinDev, puis « Basculer définitivement ».

Les commandes `bin/*.php` restent disponibles pour le Terminal.

## Déploiement automatique (o2switch)
- Le dossier `/home4/mvpm7496/gestion.ascs.fr` est un clone du dépôt public `pschwaller69/ascs-gestion` (cPanel > Git Version Control).
- Une tâche cron lance toutes les 5 minutes `bin/deployer.sh`, qui récupère la dernière version publiée sur GitHub (avance rapide seulement ; jamais `.env` ni `storage/`). Journal : `storage/deploiement.log`.
- Le dossier du clone doit avoir les droits 0711 (cPanel le crée en 0700, ce qui bloque le site avec une erreur 403).
- Ne modifiez pas les fichiers du projet directement sur le serveur : la mise à jour suivante serait bloquée (voir le journal).

## Sous-domaine des adhérents (depuis 0.13.0, facultatif)
Pour séparer le bureau (gestion.ascs.fr) des pages des adhérents (par exemple inscription.ascs.fr) :
1. cPanel > Domaines : créer le sous-domaine `inscription.ascs.fr` avec **le même dossier racine** que gestion.ascs.fr (`…/gestion.ascs.fr/public`).
2. cPanel > SSL/TLS Status : lancer AutoSSL pour avoir le certificat du nouveau sous-domaine.
3. Dans `.env` : `PUBLIC_URL=https://inscription.ascs.fr` (et `APP_URL=https://gestion.ascs.fr`).
4. Facultatif, même principe pour le cours d'essai : sous-domaine `essai.ascs.fr` (même dossier racine, certificat) et `ESSAI_URL=https://essai.ascs.fr` ; son adresse seule ouvre le cours d'essai.

Ensuite, le sous-domaine des adhérents ne sert que l'inscription, le cours d'essai, le paiement en ligne, la désinscription et les listes de présence des animateurs : la connexion, les pages du bureau et `/installation` y répondent « page introuvable ». Les QR codes, les liens des mails (paiement, désinscription) et les liens des animateurs pointent vers lui ; il faut donc **réimprimer les affiches QR** (les anciens QR codes continuent de marcher : gestion.ascs.fr renvoie vers le nouveau sous-domaine). Le bureau connecté sur gestion.ascs.fr garde l'aperçu des formulaires fermés.

## Double authentification du bureau (depuis 0.14.0)
Paramétrage > Comptes du bureau > « Exiger » pour chaque compte concerné. À sa connexion suivante, la personne scanne un QR code avec une application d'authentification (Google Authenticator, Microsoft Authenticator, FreeOTP…) et note ses 10 codes de secours. Case « Se souvenir de cet ordinateur » : plus de code pendant 30 jours sur cet appareil (le mot de passe reste demandé) ; « Oublier les ordinateurs » l'annule. Téléphone perdu : « Réinitialiser » depuis un autre compte. Le serveur doit être à l'heure (c'est le cas chez o2switch) ; côté téléphone, l'heure doit être automatique.

## Mise à jour vers une nouvelle version
Remplacer les fichiers du projet (sans toucher à `.env` ni au dossier `storage/`). À la première page ouverte, l'application crée elle-même les tables nouvelles (depuis 0.3.4).

## Envoi des mails (SMTP, depuis 0.5.1)
Dans `.env` du serveur :
```
SMTP_HOST=<serveur mail o2switch>   # cPanel > Comptes de messagerie > Connect Devices : « Serveur sortant »
SMTP_PORT=465
SMTP_SECURITE=ssl
SMTP_USER=contact@a.ascs.fr
SMTP_PASS=<mot de passe du compte>
# facultatif, compte réservé aux mailings en nombre :
SMTP_MAILING_USER=contact@m.ascs.fr
SMTP_MAILING_PASS=<mot de passe>
```
Puis Paramétrage > Facture : adresse de réponse, et « M'envoyer un mail d'essai ».

## Mailings et SMS (depuis 0.5.0)
- Tâche cron toutes les 5 minutes pour envoyer les lots suivants : `/usr/local/bin/php /home4/mvpm7496/gestion.ascs.fr/bin/envois.php`
- SMS depuis le téléphone de l'association : rien à configurer (désactiver les messages de groupe MMS/RCS dans l'application Messages).
- SMS automatiques (facultatif) : application « SMS Gateway for Android » sur le téléphone, identifiants dans `.env` (SMS_USER, SMS_PASS).

## Facture (depuis 0.3.8)
1. Paramétrage > Facture : coordonnées de l'association, signataire, logo et signature (PNG ou JPEG), adresse d'envoi des mails (une adresse existante du domaine chez o2switch, par exemple contact@ascs.fr).
2. Sur une inscription : « Facture PDF » pour l'ouvrir ou l'imprimer, « Envoyer la facture par mail » pour l'envoyer en pièce jointe. Les images sont gardées dans `storage/documents` (jamais servies directement).

## Remise de chèques (depuis 0.3.3)
1. Accueil > Remise de chèques : choisir la date de pose, décocher les chèques absents du paquet, « Créer la remise ». Au-delà de 30 chèques, plusieurs remises sont créées.
2. Imprimer le contrôle de chaque remise, remplir un bordereau de la banque par remise et noter son numéro dans la remise (facultatif mais conseillé).
3. Quand la ligne « REM CHQ » arrive dans les comptes, elle est ventilée automatiquement par section principale.

## Inscriptions et cours d'essai en ligne (depuis 0.3.1)
1. Paramétrage > Inscriptions en ligne : cocher « Inscriptions en ligne ouvertes » et/ou « Demandes de cours d'essai ouvertes », choisir la saison ; Paramétrage > Activités en ligne (ou la fiche de chaque section) : les cases « Inscription en ligne » et « Cours d'essai » (texte et lien de paiement HelloAsso facultatifs). Les sections « Z ESSAI » ne sont plus utilisées : un essai validé est noté sur l'activité et apparaît à part sur la liste de présence de l'animateur.
2. Accueil > QR codes : « Imprimer les deux affiches » : un QR code pour les inscriptions, un pour les cours d'essai (une affiche A4 chacun). Mettre `APP_URL` dans `.env` si l'adresse des QR doit être différente de celle utilisée par le bureau.
3. Les demandes arrivent dans Accueil > Demandes (rappel sur la page d'accueil) : choisir la fiche existante ou « Nouvelle fiche », puis valider.

## HelloAsso (depuis 0.3.0)
1. Sur helloasso.com, « Mon compte > Intégrations et API » : créer les identifiants API.
2. Dans `.env` : `HELLOASSO_CLIENT_ID`, `HELLOASSO_CLIENT_SECRET`, `HELLOASSO_ORGANISATION` (le nom dans helloasso.com/associations/<nom>).
3. Dans l'application : Accueil > HelloAsso > « Synchroniser maintenant ». Les 12 derniers mois sont lus ; « Récupérer des adhésions plus anciennes » pour remonter plus loin.
4. cPanel > Tâches Cron, toutes les 15 minutes : `php ~/ascs/bin/helloasso.php` (adapter le chemin du projet ; utiliser le PHP 8.3 si cPanel le demande).
5. Validation automatique (depuis 0.3.6, réglage sur la page HelloAsso) : une adhésion est validée seule quand il n'y a aucun doute (fiche unique très probable, ou nouvelle personne sans fiche ressemblante avec le genre dans le formulaire, et section déjà retenue pour ce formulaire et ce tarif). Les autres attendent la validation du bureau, avec la raison affichée.
6. Facultatif, notifications instantanées : mettre un jeton secret dans `HELLOASSO_WEBHOOK_TOKEN` et déclarer chez HelloAsso l'URL `https://<sous-domaine>/helloasso/notification/<jeton>`. La notification ne sert qu'à déclencher une synchronisation : les données sont toujours relues sur l'API.
7. Paiement en ligne à l'inscription (depuis 0.12.0, réglage sur la page HelloAsso, coupé à l'installation) : quand la personne choisit « Carte bancaire » comme seul moyen de paiement dans le formulaire d'inscription, la page de fin et le mail de confirmation proposent de payer le reste à régler sur HelloAsso (Checkout), en 1 fois ou en 3 fois. Il faut que le client API ait le droit « Checkout » et que l'association soit vérifiée par HelloAsso pour recevoir des paiements. Pour essayer sans vrai paiement : compte et identifiants sur helloasso-sandbox.com et `HELLOASSO_API_URL=https://api.helloasso-sandbox.com`. Les règlements « HelloAsso » sont créés à la validation de la demande, partagés entre les activités au prorata de leur montant ; la tâche cron (point 4) et les notifications (point 6) suivent les paiements non revenus sur le site et les échéances.

## Importer les données WinDev (rejouable à volonté)

1. Exporter les 10 tables en XML depuis WinDev, dans un même dossier, avec ces noms :
   `saison, famille_section, section_principale, section, adherent, inscription, reglement, type_compte, compte, detail_compte` (`.xml`).
   Les fichiers `.xsl` ne servent pas. Les tables tampon SMS et mailing ne sont pas importées.
2. Essai à blanc (n'écrit rien) : `php bin/import.php ~/export --dry-run`
3. Import réel : `php bin/import.php ~/export`

Chaque import lit le rapport affiché (et enregistré dans `storage/`). Il est **atomique** : en cas d'erreur
ou de référence cassée, rien n'est modifié.

Règles :
- Les identifiants WinDev sont conservés : un nouvel import **met à jour** ce qui existe, **ajoute** le nouveau
  et **supprime** ce qui a disparu de WinDev. Tant que WinDev reste utilisé, c'est lui la référence ;
  ne pas saisir de données dans l'application web sur ces tables avant la bascule.
- Inscriptions en double (même adhérent, section, saison) : fusionnées à l'import. Plusieurs payées → la plus
  ancienne est gardée, montants additionnés, règlements rattachés. Une seule payée → celle-là. Aucune payée → la plus récente.
- Chaque section reçoit un **jeton de présence** (UUID) à sa première apparition ; il n'est jamais modifié par
  les imports suivants (pour la page sans mot de passe des animateurs).
- `adherent.genre` : 0 = femme, 1 = homme.
- Non repris : `Signature` (vide), `AssuranceSport`/`CLeProgrès`/`CPlaquette`/`CBoiteAuxLettres` (toujours à 0),
  `compte.Details` (texte recalculable depuis `detail_compte`).

## Contrôles

`DB_DRIVER=sqlite DB_SQLITE_PATH=/tmp/t.sqlite php bin/migrate.php && php bin/import.php <xml> && php tests/verify.php <xml>`
recalcule les totaux directement depuis les XML, vérifie l'absence d'orphelins et de doublons, et prouve que
rejouer l'import ne change rien.

`php tests/ged.php` contrôle les justificatifs contre un faux Microsoft Graph (`tests/faux_graph.php`) : lecture des noms, index,
montants des PDF, propositions, liens et leur rattachement après un import WinDev.

## Contacts Outlook (Microsoft 365)

Les adhérents de la saison (ou de la saison et de la précédente) sont recopiés dans un dossier de contacts « ASCS » de la boîte Microsoft 365 de l'association, et tenus à jour : création, modification, retrait quand la personne n'est plus inscrite. Seuls les contacts créés par l'application sont touchés. Page : Mail > Contacts Outlook.

Déclaration de l'application, une fois (centre d'administration Microsoft Entra, entra.microsoft.com, avec un compte administrateur) :

1. Applications > Inscriptions d'applications > Nouvelle inscription : nom « ASCS gestion contacts », « Comptes dans cet annuaire d'organisation uniquement », sans URI de redirection.
2. Sur la page de l'application : « ID d'application (client) » → `M365_CLIENT_ID` ; « ID de l'annuaire (locataire) » → `M365_TENANT`.
3. Certificats et secrets > Nouveau secret client (24 mois) : copier la **Valeur** (pas l'ID) → `M365_CLIENT_SECRET`. Noter la date d'expiration : il faudra en créer un nouveau avant.
4. Autorisations d'API > Ajouter une autorisation > Microsoft Graph > **Autorisations d'application** > `Contacts.ReadWrite` > Ajouter, puis « Accorder un consentement d'administrateur ».
5. `M365_BOITE` = l'adresse de la boîte qui reçoit les contacts (ex. contact@ascs.fr).
6. Recommandé : limiter l'application à cette seule boîte (Exchange Online, contrôle d'accès des applications / ApplicationAccessPolicy), sinon le droit vaut pour toutes les boîtes du tenant.
7. Tâche cron chaque jour à 19 h (`0 19 * * *`) : `/usr/local/bin/php /home4/mvpm7496/gestion.ascs.fr/bin/contacts.php` (n'affiche rien quand tout va bien).

Sur le téléphone : application Outlook > Réglages > le compte > « Synchroniser les contacts ».

## Justificatifs SharePoint (depuis 0.26.0)

Les justificatifs (factures, notes de frais, remises de chèques, relevés) restent dans la bibliothèque SharePoint de l'association. L'application lit seulement leurs noms, dossiers et montants pour les retrouver et les relier aux opérations bancaires (Financier > Justificatifs). Elle n'écrit rien dans SharePoint.

Mise en place, une fois (avec l'application Entra déjà déclarée pour les contacts Outlook ; sinon la déclarer comme dans « Contacts Outlook », points 1 à 3) :

1. entra.microsoft.com > Applications > Inscriptions d'applications > l'application de l'ASCS > Autorisations d'API > Ajouter une autorisation > Microsoft Graph > **Autorisations d'application** > `Sites.Selected` > Ajouter, puis « Accorder un consentement d'administrateur ». Ce droit seul ne donne accès à **aucun** site : il faut ensuite ouvrir le site voulu.
2. Ouvrir le site à l'application, en lecture seule, avec l'Afficheur Graph (developer.microsoft.com/graph/graph-explorer), connecté avec un compte administrateur (accepter l'autorisation `Sites.FullControl.All` pour l'Afficheur Graph, onglet « Modifier les autorisations ») :
   - `GET https://graph.microsoft.com/v1.0/sites/<tenant>.sharepoint.com:/sites/<site>?$select=id,webUrl` : noter `id` ;
   - `POST https://graph.microsoft.com/v1.0/sites/<id>/permissions` avec le corps
     `{"roles":["read"],"grantedToIdentities":[{"application":{"id":"<M365_CLIENT_ID>","displayName":"ASCS gestion"}}]}`.
   - Vérification : `GET https://graph.microsoft.com/v1.0/sites/<id>/permissions` montre l'application avec le rôle `read`.
3. Dans `.env` : `GED_SITE=https://<tenant>.sharepoint.com/sites/<site>` (adresse du site dans le navigateur, sans « /Shared Documents » ni « /Forms/… »). Facultatif : `GED_BIBLIOTHEQUE` (par défaut `Documents`), `GED_DOSSIERS` (par défaut `Compte,Chèques`, dossiers du premier niveau de la bibliothèque).
4. Financier > Justificatifs > « Mettre à jour maintenant » : premier index (si un message d'erreur s'affiche, il dit quoi corriger : site, droit, bibliothèque).
5. Tâche cron toutes les heures : `/usr/local/bin/php /home4/mvpm7496/gestion.ascs.fr/bin/ged.php` (n'affiche rien quand tout va bien). Chaque passage lit les changements de SharePoint puis les montants de 100 PDF au plus : la première lecture de tous les PDF prend une quinzaine d'heures, sans rien bloquer. `php bin/ged.php --tout` relit tout depuis le début (après un changement de `GED_DOSSIERS`).

Montants : lus avec `pdftotext` si le serveur l'a, sinon par une lecture simple des PDF produits par un logiciel. Les PDF scannés (images) n'ont pas de texte : ils sont proposés d'après le tiers de leur nom et leur date.

Texte (depuis 0.44.0) : le texte lu dans les PDF ou par OCR est gardé dans la base, numéros de compte masqués, pour la recherche et pour Financier > Dossier de ventilation. Les fichiers restent dans SharePoint.

### Renommage et classement (depuis 0.29.0)

Financier > Justificatifs > Classement propose un nom « JJ.MM.AA - FOURNISSEUR - Facture n° » et le dossier du mois pour les scans déposés dans `Compte/A CLASSER` (à créer dans SharePoint ; autre chemin : `GED_A_CLASSER`), et un nom pour les fichiers hors règle ou mal datés. Rien n'est fait sans validation ; chaque opération est annulable.

Il faut que l'application ait le rôle `write` sur le site (au lieu de `read`), avec l'Afficheur Graph connecté en administrateur :
- `GET https://graph.microsoft.com/v1.0/sites/<id>/permissions` : noter l'`id` de la permission de l'application ;
- `PATCH https://graph.microsoft.com/v1.0/sites/<id>/permissions/<id de la permission>` avec `{"roles":["write"]}`.

L'application ne fait que renommer et déplacer (jamais de suppression), et seulement à l'intérieur des dossiers suivis (`GED_DOSSIERS`).

### OCR des scans (depuis 0.28.0)

Les justificatifs scannés n'ont pas de texte : l'application peut les faire lire par Azure AI Document Intelligence (offre gratuite F0 : 500 pages par mois, 2 premières pages de chaque document, fichiers de 4 Mo au plus).

1. Il faut un abonnement Azure dans le tenant de l'association (portal.azure.com > Abonnements). La ressource F0 est gratuite ; l'abonnement « paiement à l'utilisation » demande quand même une carte, ou une offre Azure pour associations.
2. portal.azure.com > Créer une ressource > « Document Intelligence » (Azure AI services) : groupe de ressources au choix, région France Central (ou West Europe), nom unique (par exemple `ascs-ocr`), niveau tarifaire **Free F0**.
3. La ressource > Clés et point de terminaison : copier le point de terminaison et la clé 1 dans `.env` : `OCR_ENDPOINT=https://ascs-ocr.cognitiveservices.azure.com` et `OCR_CLE=…`.
4. Rien d'autre : la tâche horaire `bin/ged.php` passe 20 scans par heure à l'OCR (après la lecture du texte des PDF), jusqu'à `OCR_PAGES_MOIS` pages dans le mois (450 par défaut, marge sous les 500 gratuites), puis reprend le mois suivant. Financier > Justificatifs affiche les pages utilisées.

Un scan dont l'analyse échoue est marqué « illisible » et n'est pas renvoyé (il le sera s'il est modifié dans SharePoint). Une clé refusée ou le quota atteint arrêtent le passage sans rien marquer.

## Chèques de caution (depuis 0.11.0)
1. Saisir le chèque laissé en caution comme un règlement « Chèque », avec « caution » dans les remarques, à la date où il sera déposé en banque (1er ou 15).
2. Accueil > Règlement > Chèques de caution : cocher « Envoyer le rappel automatiquement » (le texte et le délai, 7 jours par défaut, sont modifiables). La tâche cron `bin/envois.php` envoie les rappels chaque jour à partir de 9 h.
3. Quand la personne apporte les espèces, passer le règlement en « Espèces » et lui rendre le chèque.
