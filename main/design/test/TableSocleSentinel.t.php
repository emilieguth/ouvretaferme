<?php
namespace design;

/**
 * Test-sentinelle : un tableau du socle n'a qu'un chemin par rendu.
 *
 * Le socle (`reboot.css`, `component.css`, les `template-*.css` de `main/main`) donnait plusieurs
 * chemins au même rendu : quatre filets de rang (`tr-bordered`, `tbody-group-sub`,
 * `util-table-bordered`, `td-border`), deux rendus de `tr-sub` selon qu'il était dans un groupe, deux
 * tailles de `th` dont l'une toujours écrasée, deux alternances pour `tbody-even` et un fond blanc
 * sans classe sur la feuille (décidé le 2026-11-07, lot M2-socle-un-chemin). La sentinelle tient
 * l'unique chemin restant en déclarant, une par une et avec sa raison, les déclarations qui posent
 * chacun de ces rendus :
 * - la valeur du filet de rang : seul le jeton `--table-row-rule` l'écrit, et aucun rang ni aucune
 *   cellule du socle n'écrit un tireté en dur ;
 * - la lecture du jeton ;
 * - la taille, l'encre et le padding vertical d'une sous-ligne ou d'un rang de groupe ;
 * - la taille, la casse, l'encre et le padding vertical d'un en-tête de colonne (`th`,
 *   `util-table-header`, `util-table-head > *`) ;
 * - le fond d'un rang ou d'une cellule.
 * Une déclaration se reconnaît par sa feuille, ses règles @ et son sélecteur déplié, jamais par sa
 * ligne : la clé tient quand la feuille bouge au-dessus d'elle.
 *
 * Les feuilles de package qui écrivent encore le tireté en dur sur un rang ou une cellule sont
 * déclarées en nombre, et ne peuvent que baisser : la valeur se lit par `var(--table-row-rule)`.
 *
 * Ce qu'elle ne voit pas, et qui reste à la relecture :
 * - un rendu posé par une classe d'un package sur ses propres tableaux, hors du tireté ;
 * - un fond posé sur un groupe de rangs par une classe qui ne nomme ni rang ni cellule
 *   (`util-tr-group-hover > *`) ;
 * - un attribut `style`, que borne `InlineStyleSentinel`.
 * Le jumeau d'une règle de la carte du téléphone pour util-table-stack-md-down n'est pas relevé dans
 * les feuilles que lit `TableStackMdDownSentinel`, qui le tient égal à sa règle, laquelle porte la déclaration, et
 * refuse un jumeau qui joint un sélecteur sans garde. Dans une feuille de package, il est relevé comme toute règle.
 */
class TableSocleSentinelTest extends \dev\SentinelTest {

	const SOCLE = '#^main/main/static/css/(reboot|component|template-[a-z]+)\.css$#';

	const RULE_RULE_VALUE = 'valeur du filet de rang';
	const RULE_RULE_READ = 'lecture du filet de rang';
	const RULE_SUB = 'sous-ligne et rang de groupe';
	const RULE_HEAD = 'en-tête de colonne';
	const RULE_BACKGROUND = 'fond de rang ou de cellule';
	const RULE_PACKAGE = 'tireté de rang en dur dans une feuille de package';

	const SUB_PROPERTIES = ['font-size', 'color', 'padding', 'padding-top', 'padding-bottom'];
	const HEAD_PROPERTIES = ['font-size', 'text-transform', 'color', 'padding', 'padding-top', 'padding-bottom'];

	const RULE_VALUE = [
		'main/main/static/css/reboot.css::root {--table-row-rule}' => 'la valeur du filet, écrite une fois pour tous les tableaux',
	];

	const RULE_READ = [
		'main/main/static/css/reboot.css::where( table.tr-bordered:not(.util-table-stack) > :is(thead, tbody, tfoot) > tr:not(.hide) ~ tr:not(.tr-title + tr) > *, table.util-list-cards-surface:not(.util-table-stack) > :is(tbody, tfoot) > tr:not(.hide) ~ tr:not(.tr-title + tr) > *, table:is(.tr-bordered, .util-list-cards-surface):not(.util-table-stack) > :is(thead, tbody) + :is(tbody, tfoot) > tr:first-child > *, tbody.tbody-group-sub > tr:not(.hide) ~ tr > * ) {border-top}' => 'le filet d\'un table, au-dessus du rang qui en suit un autre, et d\'une liste posée sur la surface, que rien d\'autre ne sépare ; une util-table-stack le prend en cartes seulement, au téléphone',
		'main/main/static/css/reboot.css::where( .util-table-bordered:not(.util-table-stack) > .util-table-row + :is(.util-table-row, .util-table-title), .util-table-bordered:not(.util-table-stack) > :not(.util-table-head, .util-table-row, .util-table) > .util-table-row + :is(.util-table-row, .util-table-title), .util-table-stack-flat:not(.util-table-stack-grid) > .util-table-row + .util-table-row:not(.util-table-group + *) ) {border-top}' => 'le filet d\'une util-table-bordered, et celui d\'une liste plate à toutes les largeurs',
		'main/main/static/css/reboot.css:@media not all and (min-width: 768px) :where( table.tr-bordered.util-table-stack > :is(thead, tbody, tfoot) > tr:not(.hide) ~ tr:not(.tr-title + tr) > *, table.util-list-cards-surface.util-table-stack > :is(tbody, tfoot) > tr:not(.hide) ~ tr:not(.tr-title + tr) > *, table:is(.tr-bordered, .util-list-cards-surface).util-table-stack > :is(thead, tbody) + :is(tbody, tfoot) > tr:first-child > * ) {border-top}' => 'au téléphone, le filet de tr-bordered et de la surface revient sur une util-table-stack, que le bureau sépare par ses bandes',
		'main/main/static/css/reboot.css:@media not all and (min-width: 768px) :where( .util-table-bordered.util-table-stack > .util-table-row + :is(.util-table-row, .util-table-title), .util-table-bordered.util-table-stack > :not(.util-table-head, .util-table-row, .util-table) > .util-table-row + :is(.util-table-row, .util-table-title) ) {border-top}' => 'au téléphone, le filet d\'une util-table-bordered revient sur une util-table-stack, que le bureau sépare par ses bandes',
		'main/main/static/css/reboot.css:@media not all and (min-width: 768px) :where(.util-table-stack:not(.util-table-stack-grid) > .util-table-row + .util-table-row:not(.util-table-group + *)) {border-top}' => 'le filet d\'une util-table-stack au téléphone, entre ses cartes',
		'main/main/static/css/reboot.css:@media (min-width: 768px) :where( table.util-table-stack:not(.util-table-stack-md-down) > :is(tbody, tfoot) > tr:not(.hide) ~ tr:not(.tr-title + tr) > *, table.util-table-stack:not(.util-table-stack-md-down) > :is(thead, tbody:not(.tbody-group-head)) + :is(tbody, tfoot) > tr:first-child > *, .util-table.util-table-stack:not(.util-table-stack-md-down, .util-table-stack-flat) > .util-table-row + :is(.util-table-row, .util-table-title) ) {border-top}' => 'au bureau, le filet clair entre deux rangs d\'une util-table-stack, que ses bandes séparent : il n\'en marque que le bord, par --table-row-rule-light',
		'main/main/static/css/reboot.css:@media (min-width: 768px) table.util-table-stack:not(.util-table-stack-md-down) > tbody.tbody-group > tr:first-child:where(:not(.tr-title)) > *, table.util-table-stack:not(.util-table-stack-md-down) > tbody.tbody-group-sub > tr > * {border-top}' => 'au bureau, le filet clair au-dessus d\'un groupe et entre les rangs d\'un groupe d\'une util-table-stack, par --table-row-rule-light',
		'main/main/static/css/reboot.css:@media (min-width: 992px) :where( table.util-table-stack:where(.util-table-stack-md-down) > :is(tbody, tfoot) > tr:not(.hide) ~ tr:not(.tr-title + tr) > *, table.util-table-stack:where(.util-table-stack-md-down) > :is(thead, tbody:not(.tbody-group-head)) + :is(tbody, tfoot) > tr:first-child > *, .util-table.util-table-stack:where(.util-table-stack-md-down):not(.util-table-stack-flat) > .util-table-row + :is(.util-table-row, .util-table-title) ) {border-top}' => 'le même filet clair pour une util-table-stack-md-down, qui ne prend ses bandes qu\'à partir de 992 px',
		'main/main/static/css/reboot.css:@media (min-width: 992px) table.util-table-stack:where(.util-table-stack-md-down) > tbody.tbody-group > tr:first-child:where(:not(.tr-title)) > *, table.util-table-stack:where(.util-table-stack-md-down) > tbody.tbody-group-sub > tr > * {border-top}' => 'le même filet clair de groupe pour une util-table-stack-md-down, à partir de 992 px',
		'main/main/static/css/reboot.css:tr:not(:last-child):has(> .td-border) .td-border {border-bottom}' => 'le filet de td-border, sous les seules cellules qui le portent',
		'main/main/static/css/reboot.css:tr.tr-title.tr-title-dashed {border-bottom}' => 'le filet d\'une tête de famille que ses sous-lignes suivent, tireté à la place du filet plein de tr-title',
		'main/main/static/css/component.css:@media not all and (min-width: 768px) table.util-table-cross > thead > tr > td {border-bottom}' => 'la tête d\'un tableau à deux entrées replié devient une liste, un filet sous chaque objet',
		'main/main/static/css/component.css:.util-start-column > .util-start-cards > .util-start-card + .util-start-card {border-top}' => 'deux cartes d\'une colonne de l\'affiche se séparent par le pointillé des tableaux, sans être un tableau',
		'main/main/static/css/component.css:@media not all and (min-width: 768px) :is(table).util-table-stack:not(.util-list-cards) > tbody.tbody-group-sub > :not(.hide) ~ :where(tr) {border-top}' => 'le filet d\'un groupe passe des cellules au rang quand une util-table-stack en tableau se lit en cartes au téléphone, le rang ne fusionnant plus ses bordures',
	];

	const SUB = [];

	const HEAD = [
		'main/main/static/css/reboot.css:table th, .util-table-header, .util-table-head > * {font-size}' => 'l\'en-tête de colonne, au même plancher pour un table et une util-table',
		'main/main/static/css/reboot.css:table th, .util-table-header, .util-table-head > * {padding-top}' => 'l\'en-tête de colonne, au même plancher pour un table et une util-table',
		'main/main/static/css/reboot.css:table th, .util-table-header, .util-table-head > * {padding-bottom}' => 'l\'en-tête de colonne, au même plancher pour un table et une util-table',
		'main/main/static/css/reboot.css:table th, .util-table-header, .util-table-head > * {text-transform}' => 'l\'en-tête de colonne, au même plancher pour un table et une util-table, casse posée par un thème',
		'main/main/static/css/reboot.css:table th, .util-table-header, .util-table-head > * {color}' => 'l\'en-tête de colonne, au même plancher pour un table et une util-table, encre posée par un thème',
		'main/main/static/css/reboot.css:tr.tr-upper, tr.tr-upper td, tr.tr-upper th {text-transform}' => 'tr-upper met tout un rang en capitales, en-têtes compris',
		'main/main/static/css/reboot.css:tr.tr-title td, tr.tr-title th {padding-top}' => 'un intertitre s\'écarte du rang d\'avant, qu\'il soit écrit en td ou en th',
		'main/main/static/css/reboot.css:tr.tr-title td, tr.tr-title th {padding-bottom}' => 'un intertitre se rapproche des rangs qu\'il annonce, qu\'il soit écrit en td ou en th',
		'main/main/static/css/component.css:.util-table-groups + .util-table-head > * {padding-top}' => 'sous les chiffres qui filtrent une liste, l\'en-tête se rapproche d\'eux',
		'main/main/static/css/component.css:table > thead > tr.util-table-groups + tr > th {padding-top}' => 'sous la rangée qui nomme les groupes de colonnes, l\'en-tête se rapproche d\'elle',
		'main/main/static/css/component.css:.util-rows .util-row > .util-table-header {padding-top}' => 'dans une util-rows, l\'intitulé est une étiquette de rang, sans le padding d\'un en-tête',
		'main/main/static/css/component.css:.util-rows .util-row > .util-table-header {padding-bottom}' => 'dans une util-rows, l\'intitulé est une étiquette de rang, sans le padding d\'un en-tête',
		'main/main/static/css/component.css:@media not all and (min-width: 768px) :is(table).util-table-stack.util-table-stack-equal.util-table-stack-equal-head > thead > tr.util-table-stack-head > th {padding}' => 'la tête unique des cartes égales au téléphone, dont le rang porte le retrait des cartes pour que chaque nom tombe au-dessus de sa colonne',
		'main/main/static/css/component.css:@media not all and (min-width: 768px) .util-table-stack-compact > :is(.util-table-head, .util-table-row) > :has(> .util-checkbox) {padding}' => 'au téléphone, la cellule d\'en-tête réduite à sa case laisse à la zone à toucher toute la hauteur, sans le padding d\'un en-tête',
	];

	const BACKGROUND = [
		'main/main/static/css/reboot.css:table:not(.table-unstyled):not(.tr-even) tbody td, table:not(.table-unstyled):not(.tbody-even) tbody th {background-color}' => 'le fond plat d\'un table sans bandes',
		'main/main/static/css/reboot.css:table:is(.tr-even, :where(.util-table-stack:not(.tbody-even))) tbody tr:nth-child(odd of tr:not(.tr-title):not(.hide)) > *, table.tbody-even > tbody:nth-child(odd of tbody:not(.tbody-group-sub, .hide)) > tr > *, table.tbody-even > tbody:nth-child(odd of tbody:not(.tbody-group-sub, .hide)) + tbody.tbody-group-sub > tr > * {background-color}' => 'l\'alternance, rang impair ou tbody impair',
		'main/main/static/css/reboot.css:table:is(.tr-even, :where(.util-table-stack:not(.tbody-even))) tbody tr:nth-child(even of tr:not(.tr-title):not(.hide)) > *, table.tbody-even > tbody:nth-child(even of tbody:not(.tbody-group-sub, .hide)) > tr > *, table.tbody-even > tbody:nth-child(even of tbody:not(.tbody-group-sub, .hide)) + tbody.tbody-group-sub > tr > * {background-color}' => 'l\'alternance, rang pair ou tbody pair',
		'main/main/static/css/reboot.css:table.tr-hover tbody tr:hover > * {background-color}' => 'le survol d\'un rang, un état',
		'main/main/static/css/reboot.css:table.tbody-hover tbody:hover tr > * {background-color}' => 'le survol d\'un tbody, un état',
		'main/main/static/css/reboot.css:tr.row-highlight > * {background-color}' => 'un rang mis en évidence, un état',
		'main/main/static/css/reboot.css:tr.tr-title > * {background-color}' => 'un intertitre sort de l\'alternance',
		'main/main/static/css/reboot.css:thead.thead-sticky > tr > * {background-color}' => 'un en-tête collant prend le fond de ce qui le porte, les rangs passant dessous',
		'main/main/static/css/component.css:@media not all and (min-width: 768px) :is(table).util-table-stack.util-table-stack-equal.util-table-stack-equal-head > thead.thead-sticky > tr.util-table-stack-head {background-color}' => 'la tête unique des cartes égales, collante au téléphone : son rang couvre aussi le retrait que ses cellules ne peignent pas',
		'main/main/static/css/component.css:thead > tr > th.util-table-group-band::before {background-color}' => 'la bande d\'un groupe de colonnes, peinte sous le texte de sa cellule d\'en-tête et pas sur un rang',
		'main/main/static/css/reboot.css:table.td-sticky-first :is(thead, tfoot) tr > :first-child:not([colspan]) {background-color}' => 'la première colonne collante, les cellules passant dessous',
		'main/main/static/css/reboot.css:table.table-unstyled.td-sticky-first :is(thead, tfoot) tr > :first-child:not([colspan]) {background-color}' => 'la première colonne collante d\'un table sans carte',
		'main/main/static/css/reboot.css:table.td-sticky-first.tr-hover tbody tr:hover > :first-child:not([colspan]), table.td-sticky-first.tbody-hover tbody:hover tr > :first-child:not([colspan]) {background-color}' => 'la première colonne collante survolée',
		'main/main/static/css/reboot.css:.util-table-sticky-column > :where(.util-table-head, .util-table-row:not(.util-table-add)) > :first-child, .util-table-sticky-column > :where(:not(.util-table-head, .util-table-row)) > :where(.util-table-row:not(.util-table-add)) > :first-child, .util-table-sticky-column > :where(.util-table-title) > :is(:first-child, h2, h3, h4, h5, h6), .util-table-sticky-column > :where(:not(.util-table-head, .util-table-row)) > :where(.util-table-title) > :is(:first-child, h2, h3, h4, h5, h6), .util-table-sticky-column > :where(.util-table-add) > :first-child, .util-table-sticky-column > :where(:not(.util-table-head, .util-table-row)) > :where(.util-table-add) > :first-child {background-color}' => 'la première colonne collante d\'une util-table',
		'main/main/static/css/reboot.css:.util-table-sticky-column > :where(.util-table-head, .util-table-row:not(.util-table-add)) > :first-child::after, .util-table-sticky-column > :where(:not(.util-table-head, .util-table-row)) > :where(.util-table-row:not(.util-table-add)) > :first-child::after {background-color}' => 'l\'ombre de la première colonne collante d\'une util-table',
		'main/main/static/css/reboot.css:.util-table-row {background-color}' => 'le fond plat d\'une util-table sans bandes',
		'main/main/static/css/reboot.css::where(.util-table-head > *) {background-color}' => 'l\'en-tête d\'une util-table, fond posé par un thème',
		'main/main/static/css/reboot.css::is(.util-table-even, :where(.util-table-stack:not(.util-table-stack-flat))) .util-table-row:nth-child(odd of .util-table-row:where(:not(.util-table-group-sub))) {background-color}' => 'l\'alternance d\'une util-table, rang impair, util-table-stack comprise',
		'main/main/static/css/reboot.css::is(.util-table-even, :where(.util-table-stack:not(.util-table-stack-flat))) .util-table-row:nth-child(even of .util-table-row:where(:not(.util-table-group-sub))) {background-color}' => 'l\'alternance d\'une util-table, rang pair, util-table-stack comprise',
		'main/main/static/css/reboot.css:.util-table-hover:where(:not(.util-table-stack)) .util-table-row:hover {background-color}' => 'le survol d\'un rang d\'une util-table hors util-table-stack, un état',
		'main/main/static/css/reboot.css:@media not all and (min-width: 768px) .util-table-hover:where(.util-table-stack) .util-table-row:hover {background-color}' => 'le survol d\'une carte d\'une util-table-stack en div au téléphone, un état, que le bureau réserve au rang qui mène quelque part (component.css)',
		'main/main/static/css/reboot.css:.util-table-sticky-column.util-table-hover:where(:not(.util-table-stack)) .util-table-row:hover > :first-child {background-color}' => 'la première colonne collante d\'une util-table survolée',
		'main/main/static/css/reboot.css:.util-table-title {background-color}' => 'l\'intertitre d\'une util-table',
		'main/main/static/css/reboot.css::is(.util-table-even, :where(.util-table-stack:not(.util-table-stack-flat))) > :where(.util-table-group:nth-child(odd of .util-table-row:not(.util-table-group-sub))) + .util-table-group-sub {background-color}' => 'le rang d\'un groupe reprend le fond de sa tête, impaire',
		'main/main/static/css/reboot.css::is(.util-table-even, :where(.util-table-stack:not(.util-table-stack-flat))) > :where(.util-table-group:nth-child(even of .util-table-row:not(.util-table-group-sub))) + .util-table-group-sub {background-color}' => 'le rang d\'un groupe reprend le fond de sa tête, paire',
		'main/main/static/css/component.css::is( a.util-table-row[href]:not(.util-table-add), a.util-row[href], :where(.util-link-cover-wide) tr:has(a.util-link-cover[href]), tr.util-table-row-open:has(> .util-table-stack-action > a[href]) ):not(:has(:is(.asset-icon-chevron-right, .asset-icon-arrow-right, .asset-icon-arrow-left, .asset-icon-pencil, .asset-icon-pencil-fill, .asset-icon-plus-circle):not(:is(.btn, .badge) *)))::after {background-color}' => 'l\'encre du chevron que le socle pose au bout d\'un rang, peinte sous son masque : un pseudo-élément, pas un fond de rang',
		'main/main/static/css/component.css:@media (min-width: 768px) @media (hover: hover) .util-table-stack-flat > :is(a.util-table-row, .util-table-row-open):hover {background-color}' => 'le survol d\'un rang qui ouvre sa fiche, liste plate au bureau',
		'main/main/static/css/component.css:@media not all and (min-width: 768px) @media (hover: hover) .util-table-stack > :is(a.util-table-row, .util-table-row-open):hover {background-color}' => 'le survol d\'une carte qui ouvre sa fiche, au téléphone',
		'main/main/static/css/component.css:@media not all and (min-width: 768px) :is(table).util-table-stack > :is(tbody, tfoot) > :where(tr:not(.tr-title)) {background-color}' => 'une util-table-stack en tableau au téléphone, le fond passe des cellules au rang, qui en lit la bande par les jetons',
		'main/main/static/css/component.css:@media not all and (min-width: 768px) :is(table).util-table-stack > tfoot > :where(tr) {background-color}' => 'le pied d\'une util-table-stack en tableau au téléphone reste sur le fond, ce n\'est pas une carte',
		'main/main/static/css/component.css:@media not all and (min-width: 768px) @media (hover: hover) :is(table).util-table-stack > tbody > :where(tr:has(a.util-link-cover):hover, tr.util-table-row-open:hover) {background-color}' => 'le survol d\'une carte en tableau qui ouvre ce que couvre son lien, util-link-cover ou lien d\'un rang util-table-row-open, au téléphone',
		'main/main/static/css/component.css:.util-table > .util-table-row.util-table-row-state:not(.util-table-head), .util-table > .util-table-title.util-table-row-state {background-color}' => 'un rang teinté par son état',
		'main/main/static/css/component.css:table:not(.table-unstyled) tbody tr.util-table-row-state > td, table:is(.tr-even, :where(.util-table-stack:not(.tbody-even))) tbody tr.util-table-row-state:nth-child(n of tr:not(.tr-title):not(.hide)) > td {background-color}' => 'un rang de table teinté par son état, sur ses cellules, devant la bande de tr-even ou d\'une util-table-stack',
		'main/main/static/css/component.css:@media not all and (min-width: 768px) table.util-table-stack tbody tr.util-table-row-state {background-color}' => 'un rang de table teinté par son état, sur la carte entière quand util-table-stack l\'empile au téléphone',
		'main/main/static/css/component.css:.util-table > .util-table-row.util-table-row-unread:not(.util-table-head) {background-color}' => 'un rang pas encore lu',
		'main/main/static/css/component.css:table:not(.table-unstyled) tbody tr.util-table-row-unread > td, table:is(.tr-even, :where(.util-table-stack:not(.tbody-even))) tbody tr.util-table-row-unread:nth-child(n of tr:not(.tr-title):not(.hide)) > td {background-color}' => 'un rang de table pas encore lu, sur ses cellules, devant la bande de tr-even ou d\'une util-table-stack',
		'main/main/static/css/component.css:@media not all and (min-width: 768px) table.util-table-stack tbody tr.util-table-row-unread {background-color}' => 'un rang de table pas encore lu, sur la carte entière quand util-table-stack l\'empile au téléphone',
		'main/main/static/css/component.css:@media not all and (min-width: 768px) [data-list-press]:where(:not([data-list-press="mode"])):has([name="batch[]"]:checked:not(:disabled)) > :not(:has([name="batch[]"]:not(:disabled))):not(.util-table-head, .util-table-title, .tr-title, .tr-sub), [data-batch]:has([name="batch[]"]:checked:not(:disabled)) [data-list-press]:where(:not([data-list-press="mode"])) > :not(:has([name="batch[]"]:not(:disabled))):not(.util-table-head, .util-table-title, .tr-title, .tr-sub) {background-color}' => 'l\'état d\'un rang sans case active pendant le mode de sélection de data-list-press au téléphone, grisé sur --background',
		'main/main/static/css/component.css:.util-paper table:is(.tr-even, :where(.util-table-stack:not(.tbody-even))) tr.tr-title > td {background-color}' => 'sur la feuille, l\'intertitre d\'un tableau à bandes perd son fond',
		'main/main/static/css/component.css::where(.util-paper) :is(.util-table-even, :where(.util-table-stack:not(.util-table-stack-flat))) .util-table-title {background-color}' => 'sur la feuille, l\'intertitre d\'une util-table à bandes perd son fond',
		'main/main/static/css/component.css:@media not all and (min-width: 768px) body[data-template~="community"][data-template~="base"] > main table.util-list-cards:is(.tr-even, :where(.util-table-stack:not(.tbody-even))) > tbody > tr.tr-title > td {background-color}' => 'sous le gabarit d\'un réseau, l\'intertitre d\'une util-list-cards perd son fond, comme sur la feuille d\'un écran de structure',
		'main/main/static/css/component.css:.util-tr-group-selected > *, table.tr-hover tbody tr.util-tr-group-selected:hover > * {background-color}' => 'un groupe de rangs retenu, un état',
		'main/main/static/css/component.css:.util-table-seeds .util-table-row > :not(:first-child), .util-table-seeds-end > :not(:first-child) {background-color}' => 'la grille des semences, dont les colonnes portent leur fond',
		'main/main/static/css/component.css:.util-table-seeds .util-table-row {background-color}' => 'la grille des semences, dont les colonnes portent leur fond',
		'main/main/static/css/component.css:@media not all and (min-width: 992px) .util-table-seeds .util-table-row {background-color}' => 'la grille des semences en cartes, sous 992 px',
		'main/main/static/css/component.css:@media not all and (min-width: 992px) .util-table-seeds .util-table-row > * {background-color}' => 'la grille des semences en cartes, sous 992 px',
		'main/main/static/css/component.css:.util-heat-table td[data-served]::after {background-color}' => 'le rond d\'une semaine servie, une marque posée au centre de la cellule, qui garde son fond',
		'main/main/static/css/component.css:.util-heat-table td[data-served="neutral"]::after {background-color}' => 'le rond d\'une semaine servie sur le rang d\'une espèce, en gris',
		'main/main/static/css/component.css:.util-drop-list > .util-table-row {background-color}' => 'les rangs d\'une zone de dépôt, sur son fond',
		'main/main/static/css/component.css:@media not all and (min-width: 768px) table.util-list-cards > tbody > :is(tr, .util-list-row) > td.util-list-swipe, .util-table.util-list-cards > .util-table-row > div.util-list-swipe {background-color}' => 'le plateau des gestes découvert sous une carte au téléphone, cellule ou rang en div, un état',
		'main/main/static/css/component.css:@media not all and (min-width: 768px) table:is(.tr-even, :where(.util-table-stack:not(.tbody-even))).util-table-cross tbody tr:nth-child(n of tr:not(.tr-title):not(.hide)) > * {background}' => 'un tableau à deux entrées replié perd l\'alternance et la colonne mise en évidence, qui disaient des colonnes qu\'il n\'a plus',
		'main/main/static/css/template-structure.css:body[data-template~="structure"] > main table:is(.tr-even, :where(.util-table-stack:not(.tbody-even))) tr.tr-title > td {background-color}' => 'sur la feuille d\'un écran de structure, l\'intertitre d\'un tableau à bandes perd son fond',
		'main/main/static/css/template-structure.css:body[data-template~="structure"] > main table:is(.tr-even, :where(.util-table-stack:not(.tbody-even))) tr.tr-title.util-stick-main > td {background-color}' => 'un intertitre collant garde le fond de la feuille, les rangs passant dessous',
		'main/main/static/css/template-structure.css::where(body[data-template~="structure"] > main) :is(.util-table-even, :where(.util-table-stack:not(.util-table-stack-flat))) .util-table-title {background-color}' => 'sur la feuille d\'un écran de structure, l\'intertitre d\'une util-table à bandes perd son fond',
	];

	// Les règles de survol de component.css qui copient la condition du rang qui mène quelque part, par famille et par bloc :
	// au bureau, le rang qui pose les jetons de calque, générique puis à bandes, et le rang en div ; à 992 px, de même
	// pour util-table-stack-md-down.
	const HOVER_COPIES = ['div 768' => 1, 'div 992' => 1, 'tr 768' => 2, 'tr 992' => 2];

	/**
	 * Les feuilles de package qui écrivent le tireté en dur sur un rang ou une cellule, relevées sur
	 * l'arbre du lot M2-socle-un-chemin le 2026-11-07.
	 */
	const PACKAGE = [
		'accounting/invoicing/static/css/pdf.css' => 1,
		'commercialisation/catalog/static/css/offerVariant.css' => 1,
		'commercialisation/selling/static/css/item.css' => 1,
		'commercialisation/selling/static/css/pdf.css' => 1,
		'production/series/static/css/planning.css' => 1,
	];

	/**
	 * Les déclarations tenues que la même feuille écrit deux fois, au même sélecteur et sous les mêmes
	 * règles @ : une déclaration est relevée par sa clé, et la seconde prendrait la place de la
	 * première sans que la déclaration le voie.
	 *
	 * @var string[]
	 */
	private array $duplicates = [];

	private array $hoverConditions = [];

	public function init() {

		foreach(\dev\SentinelLib::getFiles('.css') as $file => $path) {

			if($file === 'main/main/static/css/component.css') {
				$this->hoverConditions = self::getHoverConditionGaps(file_get_contents($path));
			}

			$isSocle = (preg_match(self::SOCLE, $file) === 1);
			$rows = self::inventory(file_get_contents($path), $isSocle, in_array($file, TableStackMdDownSentinelTest::SHEETS, TRUE));

			foreach(self::getDuplicates($rows) as $duplicate) {
				$this->duplicates[] = $file.':'.$duplicate;
			}

			foreach($rows as [$rule, $key, $line]) {

				if($rule === self::RULE_PACKAGE) {
					$this->addFound($rule, $file, [$line]);
				} else {
					$this->addFoundKey($rule, $file, $key, $line);
				}

			}

		}

	}

	/**
	 * Les déclarations d'une feuille que la sentinelle tient, chacune sous sa règle.
	 *
	 * @return array<int, array{0: string, 1: string, 2: int}>
	 */
	private static function inventory(string $css, bool $isSocle, bool $hasTwins = FALSE): array {

		$found = [];

		foreach(\dev\CssLib::parse($css) as $row) {

			// Le jumeau d'une règle de la carte du téléphone pour util-table-stack-md-down suit la déclaration de sa règle, dont TableStackMdDownSentinel le tient égal
			if($hasTwins and str_starts_with($row['media'], TableStackMdDownSentinelTest::TWIN) and str_contains($row['selector'], TableStackMdDownSentinelTest::GUARD)) {
				continue;
			}

			$key = ($row['media'] !== '' ? $row['media'].' ' : '').$row['selector'].' {'.$row['property'].'}';
			$property = $row['property'];
			$isBorder = str_starts_with($property, 'border');
			$isRow = self::isRow($row['selector']);

			if($isSocle === FALSE) {

				if($isRow and $isBorder and str_contains($row['value'], 'dashed')) {
					$found[] = [self::RULE_PACKAGE, $key, $row['line']];
				}

				continue;

			}

			if($property === '--table-row-rule' or ($isRow and $isBorder and str_contains($row['value'], 'dashed'))) {
				$found[] = [self::RULE_RULE_VALUE, $key, $row['line']];
			}

			if(str_contains($row['value'], 'var(--table-row-rule')) {
				$found[] = [self::RULE_RULE_READ, $key, $row['line']];
			}

			if(preg_match('/(?<![\w-])(tr-sub|tbody-group-sub)(?![\w-])/', self::withoutNegations($row['selector'])) === 1 and in_array($property, self::SUB_PROPERTIES, TRUE)) {
				$found[] = [self::RULE_SUB, $key, $row['line']];
			}

			if(self::isHead($row['selector']) and in_array($property, self::HEAD_PROPERTIES, TRUE)) {
				$found[] = [self::RULE_HEAD, $key, $row['line']];
			}

			if($isRow and in_array($property, ['background', 'background-color'], TRUE)) {
				$found[] = [self::RULE_BACKGROUND, $key, $row['line']];
			}

		}

		return $found;

	}

	/**
	 * Les clés relevées plus d'une fois sous la même règle, avec leurs lignes.
	 *
	 * @param array<int, array{0: string, 1: string, 2: int}> $found
	 * @return string[]
	 */
	private static function getDuplicates(array $found): array {

		$lines = [];

		foreach($found as [$rule, $key, $line]) {
			if($rule !== self::RULE_PACKAGE) {
				$lines[$rule.' · '.$key][] = $line;
			}
		}

		$duplicates = [];

		foreach($lines as $key => $list) {
			if(count($list) > 1) {
				$duplicates[] = $key.' (lignes '.implode(', ', $list).')';
			}
		}

		return $duplicates;

	}

	/**
	 * Un sélecteur de la liste vise-t-il un rang ou une cellule : son dernier composé est un `tr`, un
	 * `td`, un `th`, un rang ou un intertitre d'util-table, ou n'importe quel enfant de l'un d'eux.
	 */
	private static function isRow(string $selector): bool {

		foreach(\dev\CssLib::split($selector) as $single) {

			$compounds = self::getCompounds($single);
			$last = end($compounds);
			$previous = $compounds[count($compounds) - 2] ?? '';

			if(preg_match('/^:where\((.*)\)$/', $last, $match) === 1 and self::isRow($match[1])) {
				return TRUE;
			}

			if(preg_match('/^(td|th|tr)(?![\w-])|\.util-table-(row|title|group-sub|header)(?![\w-])/', $last) === 1) {
				return TRUE;
			}

			if(preg_match('/^[*:]/', $last) === 1 and preg_match('/^(tr|td)(?![\w-])|\.util-table-(row|head|title)(?![\w-])/', $previous) === 1) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * Un sélecteur de la liste vise-t-il un en-tête de colonne : un `th`, un `util-table-header`, ou
	 * un enfant d'un `util-table-head`.
	 */
	private static function isHead(string $selector): bool {

		foreach(\dev\CssLib::split($selector) as $single) {

			$compounds = self::getCompounds(self::withoutNegations($single));
			$last = end($compounds);
			$previous = $compounds[count($compounds) - 2] ?? '';

			if(preg_match('/^th(?![\w-])|\.util-table-header(?![\w-])/', $last) === 1) {
				return TRUE;
			}

			if(preg_match('/^[*:]/', $last) === 1 and preg_match('/\.util-table-head(?![\w-])/', $previous) === 1) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * Le sélecteur sans ses `:not()`, arguments compris : une règle qui écarte les sous-lignes ou l'en-tête en les
	 * nommant sous `:not()` ne les vise pas.
	 */
	private static function withoutNegations(string $selector): string {

		$result = '';
		$depth = 0;

		for($i = 0; $i < strlen($selector); $i++) {

			if($depth === 0 and substr($selector, $i, 5) === ':not(') {
				$depth = 1;
				$i += 4;
				continue;
			}

			if($depth > 0) {

				if($selector[$i] === '(') {
					$depth++;
				} else if($selector[$i] === ')') {
					$depth--;
				}

				continue;

			}

			$result .= $selector[$i];

		}

		return $result;

	}

	/**
	 * Les composés d'un sélecteur, séparés par ses combinateurs de premier niveau.
	 *
	 * @return string[]
	 */
	private static function getCompounds(string $selector): array {

		$compounds = [];
		$depth = 0;
		$current = '';

		foreach(str_split($selector) as $character) {

			if($character === '(' or $character === '[') {
				$depth++;
			} else if($character === ')' or $character === ']') {
				$depth--;
			}

			if($depth === 0 and in_array($character, [' ', '>', '+', '~'], TRUE)) {

				if(trim($current) !== '') {
					$compounds[] = trim($current);
				}

				$current = '';
				continue;

			}

			$current .= $character;

		}

		if(trim($current) !== '') {
			$compounds[] = trim($current);
		}

		return $compounds;

	}

	public function testDetectors(): void {

		$css = <<<'CSS'
			:root { --table-row-rule: 1px dashed var(--border); }
			table.x tr { border-bottom: 1px dashed var(--border); }
			.util-table-x .util-table-row + .util-table-row { border-top: var(--table-row-rule); }
			.util-seed-head { border-bottom: 2px dashed red; }
			tbody.tbody-group-sub > tr.tr-sub > td { font-size: inherit; color: inherit; }
			.stick-lg { table th { font-size: 0.8rem; } }
			@media (min-width: 1400px) { table th { padding: 1rem 0.5rem; } }
			.util-table-head > * { text-transform: none; }
			table.tr-even tbody tr:nth-child(even) > * { background-color: red; }
			div.div-even > *:nth-of-type(even) { background-color: white; }
			table.x > tbody > tr:not(.tr-title, .tr-sub) > td { color: red; }
			table.x > tbody > tr.tr-sub:not(.tr-title) > td { color: red; }
			.util-table-x > :not(.util-table-head) > * { color: red; }
			CSS;

		$keys = array_map(fn(array $found) => $found[0].' · '.$found[1].' · '.$found[2], self::inventory($css, TRUE));

		$this->assertEquals([
			self::RULE_RULE_VALUE.' · :root {--table-row-rule} · 1',
			self::RULE_RULE_VALUE.' · table.x tr {border-bottom} · 2',
			self::RULE_RULE_READ.' · .util-table-x .util-table-row + .util-table-row {border-top} · 3',
			self::RULE_SUB.' · tbody.tbody-group-sub > tr.tr-sub > td {font-size} · 5',
			self::RULE_SUB.' · tbody.tbody-group-sub > tr.tr-sub > td {color} · 5',
			self::RULE_HEAD.' · .stick-lg table th {font-size} · 6',
			self::RULE_HEAD.' · @media (min-width: 1400px) table th {padding} · 7',
			self::RULE_HEAD.' · .util-table-head > * {text-transform} · 8',
			self::RULE_BACKGROUND.' · table.tr-even tbody tr:nth-child(even) > * {background-color} · 9',
			self::RULE_SUB.' · table.x > tbody > tr.tr-sub:not(.tr-title) > td {color} · 12',
		], $keys);

		$this->assertEquals([
			self::RULE_PACKAGE.' · table.x tr {border-bottom} · 2',
		], array_map(fn(array $found) => $found[0].' · '.$found[1].' · '.$found[2], self::inventory($css, FALSE)));

		$this->assertEquals([], self::getDuplicates(self::inventory($css, TRUE)));

		$cssTwice = $css."\n".'table.tr-even tbody tr:nth-child(even) > * { background-color: white; }';

		$this->assertEquals([
			self::RULE_BACKGROUND.' · table.tr-even tbody tr:nth-child(even) > * {background-color} (lignes 9, 14)',
		], self::getDuplicates(self::inventory($cssTwice, TRUE)));

	}

	/**
	 * Le survol d'un rang de liste ne se pose que sur un rang qui mène quelque part (component.css), et la condition
	 * qui le dit est copiée dans chaque règle de survol qui la lit. Dans un tableau, le rang la lit et pose ses calques en
	 * jetons, que la cellule et la cellule t-highlight lisent sans condition : portée par la cellule, sujet qui suit le
	 * :has() du rang, elle faisait recalculer les styles de toute la page à chaque élément ajouté au DOM. Restent une copie
	 * par famille de tableau, générique et à bandes, et le rang en div. L'imbrication par & l'écrirait une fois, mais
	 * aucune feuille du socle n'imbrique sous &. Les copies restent donc identiques, comparées entières dans leur
	 * famille (le rang d'un tableau, le rang en div), du rang survolé jusqu'à :hover : les rangs écartés, la marque du
	 * lien, la cellule du geste d'un util-table-row-open et son lien, cachés par les mêmes classes, onclick et
	 * data-ajax. Chaque copie de tableau garde aussi les tableaux qui ont leur survol (tr-hover, tbody-hover). Le bloc
	 * de 992 px ajoute hide-lg-up à chaque liste de classes qui cachent, et rien d'autre. Le compte des copies, par
	 * famille et par bloc, est HOVER_COPIES.
	 *
	 * @return string[] les copies qui s'écartent, nommées par leur ligne
	 */
	private static function getHoverConditionGaps(string $css, array $expected = self::HOVER_COPIES): array {

		$hide = '.hide-xs-up, .hide-sm-up, .hide-md-up, .util-table-stack-card-only';
		$gaps = [];
		$cores = [];
		$counts = [];

		preg_match_all('/[^{}\/]*\.util-table-row-open:has\(> \.util-table-stack-action:not\([^{]*\{/', $css, $matches, PREG_OFFSET_CAPTURE);

		foreach($matches[0] as [$selector, $offset]) {

			$line = substr_count($css, "\n", 0, $offset + strlen($selector) - strlen(ltrim($selector, "*\n\t "))) + 1;
			$selector = trim($selector, "*\n\t {");

			$block = self::getEnclosingHoverBlock($css, $offset);
			$family = str_starts_with($selector, ':is(table)') ? 'tr' : 'div';

			$normalized = str_replace($block === '992' ? $hide.', .hide-lg-up' : $hide, 'H', $selector);

			if(str_contains($normalized, '.hide-') or str_contains($normalized, 'card-only')) {
				$gaps[] = 'ligne '.$line.' : les classes qui cachent le lien';
			}

			if($family === 'tr') {
				$guarded = str_contains(strstr($normalized, '> tbody >', TRUE) ?: '', '.tr-hover, .tbody-hover');
				$core = strstr($normalized, '> tbody > :where(tr:not(');
			} else {
				$guarded = TRUE;
				$core = strstr($normalized, '.util-table-row:where(');
			}

			if($guarded === FALSE) {
				$gaps[] = 'ligne '.$line.' : un tableau qui a son survol (tr-hover, tbody-hover) n\'est plus écarté';
			}

			$cores[$family][$line] = ($core === FALSE) ? '' : substr($core, 0, (int)strpos($core, '):hover'));
			$counts[$family.' '.$block] = ($counts[$family.' '.$block] ?? 0) + 1;

		}

		foreach($cores as $family => $byLine) {
			if(count(array_unique($byLine)) > 1) {
				$gaps[] = 'lignes '.implode(', ', array_keys($byLine)).' : la condition du rang '.($family === 'tr' ? 'd\'un tableau' : 'en div').' n\'est pas la même partout';
			}
		}

		ksort($counts);
		ksort($expected);

		if($counts !== $expected) {
			$gaps[] = 'copies relevées '.json_encode($counts).', attendues '.json_encode($expected);
		}

		return $gaps;

	}

	/**
	 * La largeur du bloc `@media (hover: hover) and (min-width: N)` qui enferme la position, '0' hors de tout bloc de
	 * ce genre. Les commentaires sont blanchis avant le compte des accolades.
	 */
	private static function getEnclosingHoverBlock(string $css, int $offset): string {

		$before = preg_replace_callback('#/\*.*?\*/#s', fn(array $match) => str_repeat(' ', strlen($match[0])), substr($css, 0, $offset));
		$stack = [];

		preg_match_all('/([^{}]*)([{}])/', $before, $tokens, PREG_SET_ORDER);

		foreach($tokens as [, $head, $brace]) {
			if($brace === '{') {
				$stack[] = preg_match('/@media \(hover: hover\) and \(min-width: (\d+)px\)/', $head, $media) ? $media[1] : NULL;
			} else {
				array_pop($stack);
			}
		}

		foreach(array_reverse($stack) as $block) {
			if($block !== NULL) {
				return $block;
			}
		}

		return '0';

	}

	public function testHoverConditionDetector(): void {

		$hide = '.hide-xs-up, .hide-sm-up, .hide-md-up, .util-table-stack-card-only';
		$tr = fn(string $h, string $head = ':is(table).x:where(:not(.tr-hover, .tbody-hover))', string $skip = '.tr-title, .row-highlight', string $mark = ':is(:is(.util-link-cover-wide > tbody > *):has(a.util-link-cover[href]:not(:is(%H), :is(%H) *))') => str_replace('%H', $h, $head.' > tbody > :where(tr:not('.$skip.')'.$mark.', .util-table-row-open:has(> .util-table-stack-action:not(%H) > a[href]:not(%H)), [onclick], [data-ajax])):hover > * {}');
		$div = fn(string $h) => str_replace('%H', $h, '.util-table-hover.x .util-table-row:where(:not(.util-table-row-state):is(a[href]:not(.util-table-add), .util-table-row-open:has(> .util-table-stack-action:not(%H) > a[href]:not(%H)), [onclick], [data-ajax])):hover {}');
		$css = fn(array $narrow, array $wide) => "@media (hover: hover) and (min-width: 768px) {\n".implode("\n", $narrow)."\n}\n@media (hover: hover) and (min-width: 992px) {\n".implode("\n", $wide)."\n}";
		$large = $hide.', .hide-lg-up';
		$expected = ['div 768' => 1, 'div 992' => 1, 'tr 768' => 2, 'tr 992' => 1];

		$this->assertEquals([], self::getHoverConditionGaps($css([$tr($hide), $tr($hide), $div($hide)], [$tr($large), $div($large)]), $expected));

		// Une copie du bloc 992 qui perd hide-lg-up, une copie du bloc 768 qui le gagne
		$this->assertEquals(['ligne 7 : les classes qui cachent le lien', 'lignes 2, 3, 7 : la condition du rang d\'un tableau n\'est pas la même partout'], self::getHoverConditionGaps($css([$tr($hide), $tr($hide), $div($hide)], [$tr($hide), $div($large)]), $expected));
		$this->assertEquals(['ligne 2 : les classes qui cachent le lien', 'lignes 2, 3, 7 : la condition du rang d\'un tableau n\'est pas la même partout'], self::getHoverConditionGaps($css([$tr($large), $tr($hide), $div($hide)], [$tr($large), $div($large)]), $expected));

		// Le lien du rang ouvert caché par d'autres classes que sa cellule
		$this->assertEquals(['ligne 4 : les classes qui cachent le lien', 'lignes 4, 8 : la condition du rang en div n\'est pas la même partout'], self::getHoverConditionGaps($css([$tr($hide), $tr($hide), str_replace('a[href]:not('.$hide.')', 'a[href]:not(.hide-md-up)', $div($hide))], [$tr($large), $div($large)]), $expected));

		// Une copie de tableau qui prend la marque du div, qui perd un rang écarté ou la garde des tableaux à survol
		$this->assertEquals(['lignes 2, 3, 7 : la condition du rang d\'un tableau n\'est pas la même partout'], self::getHoverConditionGaps($css([$tr($hide), $tr($hide, mark: ':is(a[href]:not(.util-table-add)'), $div($hide)], [$tr($large), $div($large)]), $expected));
		$this->assertEquals(['lignes 2, 3, 7 : la condition du rang d\'un tableau n\'est pas la même partout'], self::getHoverConditionGaps($css([$tr($hide), $tr($hide, skip: '.tr-title'), $div($hide)], [$tr($large), $div($large)]), $expected));
		$this->assertEquals(['ligne 3 : un tableau qui a son survol (tr-hover, tbody-hover) n\'est plus écarté'], self::getHoverConditionGaps($css([$tr($hide), $tr($hide, ':is(table).x:where(:not(.tbody-hover))'), $div($hide)], [$tr($large), $div($large)]), $expected));

		// Une copie sortie de son bloc, qui poserait le survol à toutes les largeurs et au toucher
		$this->assertEquals(['copies relevées {"div 0":1,"div 768":1,"tr 768":2,"tr 992":1}, attendues {"div 768":1,"div 992":1,"tr 768":2,"tr 992":1}'], self::getHoverConditionGaps($css([$tr($hide), $tr($hide), $div($hide)], [$tr($large)])."\n".$div($hide), $expected));

		// Une copie retirée
		$this->assertEquals(['copies relevées {"div 768":1,"div 992":1,"tr 768":1,"tr 992":1}, attendues {"div 768":1,"div 992":1,"tr 768":2,"tr 992":1}'], self::getHoverConditionGaps($css([$tr($hide), $div($hide)], [$tr($large), $div($large)]), $expected));

	}

	public function testHoverCondition(): void {
		$this->assertEquals([], $this->hoverConditions, 'la condition du survol d\'un rang qui mène quelque part a une forme, copiée dans chaque règle de survol de component.css (le code fait foi : reporter dans chaque copie les rangs écartés, la marque, les classes qui cachent la cellule et son lien, et la suite onclick, data-ajax ; le bloc de 992 px n\'ajoute que hide-lg-up ; une copie ajoutée ou retirée se compte dans HOVER_COPIES)');
	}

	public function testDuplicate(): void {
		$this->assertEquals([], $this->duplicates, 'une déclaration tenue s\'écrit une fois par feuille, au même sélecteur et sous les mêmes règles @ (le code fait foi : fondre les deux règles en une, la seconde prenant sinon la place de la première dans la déclaration)');
	}

	public function testRuleValue(): void {
		$this->assertDeclared(self::RULE_RULE_VALUE, self::RULE_VALUE, 'le filet de rang ne s\'écrit que par le jeton --table-row-rule (reboot.css fait foi : une règle du socle qui pose un tireté sur un rang ou une cellule lit var(--table-row-rule), et le jeton ne se redéclare pas)');
	}

	public function testRuleRead(): void {
		$this->assertDeclared(self::RULE_RULE_READ, self::RULE_READ, 'le filet de rang a un chemin, la règle groupée de reboot.css (le code fait foi : un tableau qui veut un filet entre ses rangs prend tr-bordered, util-table-bordered ou util-table-stack, ou entre dans la liste de la règle groupée ; une règle de plus qui lit le jeton se déclare avec sa raison)');
	}

	public function testSub(): void {
		$this->assertDeclared(self::RULE_SUB, self::SUB, 'une sous-ligne et un rang de groupe ont un rendu, celui de reboot.css (le code fait foi : retirer la déclaration qui leur redonne une taille, une encre ou un padding propres, ou la déclarer avec sa raison si le rendu change pour tous)');
	}

	public function testHead(): void {
		$this->assertDeclared(self::RULE_HEAD, self::HEAD, 'un en-tête de colonne a un plancher, la règle groupée de reboot.css (le code fait foi : retirer la déclaration qui lui redonne une taille, une casse, une encre ou un padding vertical, ou la déclarer avec sa raison)');
	}

	public function testBackground(): void {
		$this->assertDeclared(self::RULE_BACKGROUND, self::BACKGROUND, 'le fond d\'un rang ou d\'une cellule du socle a un régime, le fond plat ou l\'alternance de reboot.css (le code fait foi : un fond de plus est un état, un survol ou une colonne collante, et se déclare avec sa raison ; un second fond de repos se retire)');
	}

	public function testPackage(): void {
		$this->assertRatchet(self::RULE_PACKAGE, self::PACKAGE, 'une feuille de package lit le filet de rang par var(--table-row-rule), sans le réécrire (le code fait foi : une feuille neuve ne se déclare pas, une feuille déclarée ne monte pas)');
	}

}
?>
