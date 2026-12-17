<?php
declare(strict_types=1);

namespace Ascs\Web\Controllers;

use Ascs\Domain\JournalMails;
use Ascs\Web\App;

/** Mail > Mails envoyés : journal de tous les mails partis de l'application. */
final class MailsController
{
    public function __construct(private readonly App $app)
    {
    }

    public function index(array $p): string
    {
        $g = static fn (string $k) => is_string($_GET[$k] ?? null) ? trim($_GET[$k]) : '';
        $type = isset(JournalMails::TYPES[$g('type')]) ? $g('type') : 'hors_mailing';
        $etat = in_array($g('etat'), ['ok', 'echec'], true) ? $g('etat') : '';
        $date = static fn (string $v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : '';
        $du = $date($g('du'));
        $au = $date($g('au'));
        $q = mb_substr($g('q'), 0, 100);
        $page = max(1, (int) $g('page'));
        $parPage = 100;
        $r = (new JournalMails($this->app->pdo))->liste($type, $q, $etat, $du, $au, $page, $parPage);
        return $this->app->render('mails/journal', $r + compact('type', 'etat', 'du', 'au', 'q', 'page', 'parPage'), 'Mails envoyés', 'mail');
    }
}
