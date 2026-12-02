<?php
declare(strict_types=1);

namespace Ascs;

/** Configuration lue dans l'environnement ou dans le fichier .env à la racine du projet. */
final class Config
{
    /** @return array{driver:string,host:string,name:string,user:string,pass:string,sqlite_path:string,setup_code:string,app_url:string,public_url:string,essai_url:string,ha_client_id:string,ha_client_secret:string,ha_organisation:string,ha_webhook_token:string,ha_api_url:string,mail_transport:string,smtp_host:string,smtp_port:string,smtp_user:string,smtp_pass:string,smtp_securite:string,smtp_mailing_user:string,smtp_mailing_pass:string,imap_host:string,imap_port:string,imap_user:string,imap_pass:string,imap_securite:string,imap_actif:string,sms_url:string,sms_user:string,sms_pass:string,sms_transport:string,m365_tenant:string,m365_client_id:string,m365_secret:string,m365_boite:string,m365_login_url:string,m365_graph_url:string,ged_site:string,ged_bibliotheque:string,ged_dossiers:string,ocr_endpoint:string,ocr_cle:string,ocr_modele:string,ocr_pages_mois:int,ocr_taille_max:int,ged_a_classer:string} */
    public static function load(?string $root = null): array
    {
        $root ??= dirname(__DIR__);
        $env = [];
        $file = $root . '/.env';
        if (is_file($file)) {
            foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                $line = trim($line);
                if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
                    continue;
                }
                [$k, $v] = explode('=', $line, 2);
                $env[trim($k)] = trim($v, " \t\"'");
            }
        }
        $get = static fn (string $k, string $default = ''): string =>
            (getenv($k) !== false ? (string) getenv($k) : ($env[$k] ?? $default));

        return [
            'driver'      => $get('DB_DRIVER', 'mysql'),
            'host'        => $get('DB_HOST', 'localhost'),
            'name'        => $get('DB_NAME'),
            'user'        => $get('DB_USER'),
            'pass'        => $get('DB_PASS'),
            'sqlite_path' => $get('DB_SQLITE_PATH', $root . '/storage/ascs.sqlite'),
            // Code d'accès à la page /installation (12 caractères minimum, sinon la page reste fermée)
            'setup_code'  => $get('SETUP_CODE'),
            // Adresse publique de l'application (QR codes), ex. https://gestion.ascs.fr — facultatif
            'app_url'     => $get('APP_URL'),
            // HelloAsso (API v5) : identifiants créés dans « Mon compte > Intégrations et API »
            'public_url'       => $get('PUBLIC_URL'),
            'essai_url'        => $get('ESSAI_URL'),
            'ha_client_id'     => $get('HELLOASSO_CLIENT_ID'),
            'ha_client_secret' => $get('HELLOASSO_CLIENT_SECRET'),
            'ha_organisation'  => $get('HELLOASSO_ORGANISATION'),
            'ha_webhook_token' => $get('HELLOASSO_WEBHOOK_TOKEN'),
            // Adresses de l'API (à ne changer que pour la sandbox HelloAsso ou les tests)
            'ha_api_url'       => $get('HELLOASSO_API_URL', 'https://api.helloasso.com'),
            // Envoi des mails : « mail » (serveur d'o2switch) ou « fichier » (tests : écrits dans storage/mails)
            'mail_transport'   => $get('MAIL_TRANSPORT', 'mail'),
            // SMTP authentifié (compte mail o2switch) : utilisé dès que SMTP_HOST est renseigné
            'smtp_host'        => $get('SMTP_HOST'),
            'smtp_port'        => $get('SMTP_PORT', '465'),
            'smtp_user'        => $get('SMTP_USER'),
            'smtp_pass'        => $get('SMTP_PASS'),
            'smtp_securite'    => $get('SMTP_SECURITE', 'ssl'),
            // Second compte, réservé aux mailings en nombre (facultatif : sinon le compte ci-dessus sert à tout)
            'smtp_mailing_user' => $get('SMTP_MAILING_USER'),
            'smtp_mailing_pass' => $get('SMTP_MAILING_PASS'),
            // Relève de la boîte des mailings (avis de non-remise, désinscriptions par mail) : par défaut le serveur SMTP
            // et le compte SMTP_MAILING_* (même boîte chez o2switch) ; IMAP_ACTIF=non pour ne pas relever.
            'imap_host'        => $get('IMAP_HOST'),
            'imap_port'        => $get('IMAP_PORT', '993'),
            'imap_user'        => $get('IMAP_USER'),
            'imap_pass'        => $get('IMAP_PASS'),
            'imap_securite'    => $get('IMAP_SECURITE', 'ssl'),
            'imap_actif'       => $get('IMAP_ACTIF', 'oui'),
            // SMS : passerelle « SMS Gateway for Android » (identifiants affichés dans l'application du téléphone)
            'sms_url'          => $get('SMS_URL', 'https://api.sms-gate.app/3rdparty/v1/messages'),
            'sms_user'         => $get('SMS_USER'),
            'sms_pass'         => $get('SMS_PASS'),
            'sms_transport'    => $get('SMS_TRANSPORT', 'passerelle'),
            // Contacts dans Microsoft 365 (Outlook) : application déclarée dans Microsoft Entra, droit Contacts.ReadWrite (application)
            'm365_tenant'      => $get('M365_TENANT'),
            'm365_client_id'   => $get('M365_CLIENT_ID'),
            'm365_secret'      => $get('M365_CLIENT_SECRET'),
            'm365_boite'       => $get('M365_BOITE'),
            // Adresses de Microsoft (à ne changer que pour les tests)
            'm365_login_url'   => $get('M365_LOGIN_URL', 'https://login.microsoftonline.com'),
            'm365_graph_url'   => $get('M365_GRAPH_URL', 'https://graph.microsoft.com/v1.0'),
            // Justificatifs (mini-GED) : site SharePoint de l'association, lu par la même application Entra (droit Sites.Selected)
            'ged_site'         => $get('GED_SITE'),
            'ged_bibliotheque' => $get('GED_BIBLIOTHEQUE', 'Documents'),
            // Dossiers de la bibliothèque à indexer (premier niveau), séparés par des virgules
            'ged_dossiers'     => $get('GED_DOSSIERS', 'Compte,Chèques'),
            // OCR des justificatifs scannés : Azure AI Document Intelligence (ressource « Document Intelligence », offre gratuite F0)
            // Dossier de dépôt des scans à ranger (chemin dans la bibliothèque) : l'application propose nom et dossier de destination
            'ged_a_classer'    => trim($get('GED_A_CLASSER', 'Compte/A CLASSER'), '/'),
            'ocr_endpoint'     => rtrim($get('OCR_ENDPOINT'), '/'),
            'ocr_cle'          => $get('OCR_CLE'),
            'ocr_modele'       => $get('OCR_MODELE', 'prebuilt-invoice'),
            // F0 : 500 pages gratuites par mois, 2 pages lues par document, 4 Mo par fichier
            'ocr_pages_mois'   => (int) $get('OCR_PAGES_MOIS', '450'),
            'ocr_taille_max'   => (int) $get('OCR_TAILLE_MAX', '4000000'),
        ];
    }
}
