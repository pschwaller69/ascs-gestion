<?php /** @var array $saison @var array $frais @var array $reductions @var ?array $reduction @var string $choix @var array $groupes */
use Ascs\Domain\Reductions;

$eur = static fn (?float $v): string => $v === null ? '' : number_format($v, floor($v) == $v ? 0 : 2, ',', "\u{202F}") . "\u{00A0}€";
$avecRed = $reduction !== null;
$nb = array_sum(array_map(static fn ($g) => count($g['lignes']), $groupes));
$mois = ['', 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
$dateLongue = static function (?string $iso) use ($mois): string {
    if (!$iso) {
        return '';
    }
    [$y, $m, $d] = array_map('intval', explode('-', substr($iso, 0, 10)));
    return ($d === 1 ? '1er' : (string) $d) . ' ' . $mois[$m] . ' ' . $y;
};
?>
<form class="ne-pas-imprimer filtres feuille-reglages" method="get">
    <label>Réduction
        <select name="reduction" onchange="this.form.submit()">
            <option value="">Sans réduction (tarifs normaux seuls)</option>
            <?php foreach ($reductions as $r): ?>
                <option value="<?= e($r['id']) ?>"<?= $reduction && $reduction['id'] === $r['id'] ? ' selected' : '' ?>><?= e($r['libelle']) ?> — −<?= e(Reductions::pct($r['pourcentage'])) ?> % dès le <?= e(dfr($r['du'])) ?></option>
            <?php endforeach; ?>
        </select></label>
    <label>Activités
        <select name="activites" onchange="this.form.submit()">
            <option value="ouvertes"<?= $choix === 'ouvertes' ? ' selected' : '' ?>>Ouvertes à l'inscription en ligne</option>
            <option value="saison"<?= $choix === 'saison' ? ' selected' : '' ?>>Avec des inscrits en <?= e($saison['titre']) ?></option>
        </select></label>
    <button type="button" class="btn btn-principal" data-imprimer>Imprimer</button>
    <span class="aide"><?= $nb ?> activité<?= $nb > 1 ? 's' : '' ?>. Une page A4 ; s'il y a beaucoup d'activités, le texte se resserre. Montants calculés comme sur le formulaire d'inscription.</span>
</form>

<section class="feuille-tarifs<?= $nb > 36 ? ' tres-serree' : ($nb > 26 ? ' serree' : '') ?>">
    <header>
        <p class="asso">ASCS — Association Sportive et Culturelle des Semailles · Rillieux-la-Pape</p>
        <h1>Tarifs <?= e($saison['titre']) ?></h1>
        <?php if ($avecRed): ?>
            <p class="bandeau-reduction"><?= e($reduction['libelle']) ?> : <strong>−<?= e(Reductions::pct($reduction['pourcentage'])) ?> %</strong>
                pour toute inscription à partir du <?= e($dateLongue($reduction['du'])) ?><?= $reduction['au'] ? ' et jusqu\'au ' . e($dateLongue($reduction['au'])) : '' ?></p>
        <?php endif; ?>
    </header>

    <?php if (!$groupes): ?>
        <p class="vide">Aucune activité à afficher.</p>
    <?php else: ?>
    <table class="table-tarifs">
        <colgroup><col class="c-act"><col class="c-cre"><col class="c-px"><col class="c-px"><?php if ($avecRed): ?><col class="c-px"><col class="c-px"><?php endif; ?></colgroup>
        <thead>
            <tr><th rowspan="2">Activité</th><th rowspan="2">Horaires</th><th colspan="2">Tarif normal</th>
                <?php if ($avecRed): ?><th colspan="2" class="col-red">Dès le <?= e(dfr($reduction['du'])) ?><br>−<?= e(Reductions::pct($reduction['pourcentage'])) ?> %</th><?php endif; ?></tr>
            <tr><th class="num">Rillieux</th><th class="num">Extérieurs</th>
                <?php if ($avecRed): ?><th class="num col-red">Rillieux</th><th class="num col-red">Extérieurs</th><?php endif; ?></tr>
        </thead>
        <?php foreach ($groupes as $g): ?>
        <tbody>
            <tr class="famille"><th colspan="<?= $avecRed ? 6 : 4 ?>"><?= e($g['famille']) ?></th></tr>
            <?php foreach ($g['lignes'] as $l): ?>
            <tr>
                <td><?= e($l['titre']) ?></td>
                <td class="horaires"><?= e($l['creneaux']) ?></td>
                <?php if ($l['meme_prix']): ?>
                    <td class="num" colspan="2"><?= e($eur($l['exterieur'])) ?> <span class="note">pour tous</span></td>
                <?php else: ?>
                    <td class="num"><?= e($eur($l['rillieux'])) ?></td><td class="num"><?= e($eur($l['exterieur'])) ?></td>
                <?php endif; ?>
                <?php if ($avecRed): ?>
                    <?php if ($l['sans_reduction']): ?>
                        <td class="num col-red sans" colspan="2">pas de réduction</td>
                    <?php elseif ($l['meme_prix']): ?>
                        <td class="num col-red" colspan="2"><strong><?= e($eur($l['exterieur_reduit'])) ?></strong> <span class="note">pour tous</span></td>
                    <?php else: ?>
                        <td class="num col-red"><strong><?= e($eur($l['rillieux_reduit'])) ?></strong></td><td class="num col-red"><strong><?= e($eur($l['exterieur_reduit'])) ?></strong></td>
                    <?php endif; ?>
                <?php endif; ?>
            </tr>
            <?php endforeach; ?>
        </tbody>
        <?php endforeach; ?>
    </table>
    <?php endif; ?>

    <footer class="notes">
        <p>Tarifs pour la saison, adhésion à l'association (<?= e($eur((float) $frais['adhesion'])) ?>) et frais de dossier compris
            (<?= e($eur((float) $frais['rillieux'])) ?> pour les habitants de Rillieux-la-Pape, <?= e($eur((float) $frais['exterieur'])) ?> pour les extérieurs).
            <strong>Rillieux</strong> : habitants de Rillieux-la-Pape et Crépieux (69140).</p>
        <?php if ($avecRed): ?>
            <p>La réduction s'applique à la cotisation de l'activité, hors adhésion et frais de dossier (arrondi à l'euro inférieur), d'après la date d'inscription.</p>
        <?php endif; ?>
    </footer>
</section>
