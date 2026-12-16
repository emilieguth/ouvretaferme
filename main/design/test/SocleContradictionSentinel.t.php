<?php
namespace design;

/**
 * Test-sentinelle : une feuille de package ne contredit pas le socle.
 *
 * Le socle est ce que posent `reboot.css`, `component.css`, `juiciness.css`, `onboarding.css`,
 * `chart.css`, `lock.css` et `keypad.css` de `main/main`, `form.css`, `lime.css`, `steps.css` et `batch.css` de
 * `framework/util` (`SOCLE`). `juiciness.css` se charge partout avec `component.css` et porte le mouvement du socle.
 * `onboarding.css`, `chart.css`, `lock.css`, `steps.css` et `batch.css` se chargent par `\Asset::css()` sur les
 * écrans qui emploient leur composant, que la page du design system présente : le parcours de mise en
 * route, les graphiques (`\main\ChartUi`, classes `analyze-*`), le verrou d'une fonctionnalité réservée
 * (`\main\DesignUi::getLocked()`, classes `util-locked-*`), les étapes (`util-steps`) et l'action
 * sur des lignes cochées (`batch-*`). Une règle d'une feuille de package le contredit quand son sujet, le composé
 * le plus à droite du sélecteur, est un élément que le socle stylise (`ELEMENTS`) ou une classe du socle
 * qui nomme un composant (`COMPONENT_PREFIXES`), et qu'une de ses déclarations pose une propriété que
 * le socle pose sur ce sujet avec une autre valeur (sans `!important`, blancs réduits). Une entrée par
 * sélecteur déplié, à la ligne de la première déclaration qui contredit.
 * Reprendre une valeur que le socle pose sur ce sujet (« la valeur reprise », plus bas), ou ajouter
 * une propriété qu'il ne pose pas, ne compte pas, et la borne du sélecteur de la feuille non plus :
 * `.role-list-header .btn { margin-bottom: … }` contredit `.btn` partout où il s'écrit.
 *
 * Une règle du socle ne se confronte qu'à ce qui vise le même élément qu'elle :
 * - le même pseudo-élément. `::before` ne se compare qu'à `::before`, l'élément nu qu'à l'élément nu ;
 *   `:before` et `:after` s'écrivent comme `::before` et `::after` ;
 * - aucune borne qui manque. Les bornes d'une règle du socle sont les classes de son sélecteur qui
 *   restreignent les éléments qu'elle atteint (`getBounds()`) : `.util-table-stack-line` dans
 *   `.util-table-stack-line > .util-table-row`, `.util-presentation-row` et `.btn` pour `a` dans
 *   `.util-presentation-row a.btn`. Elle ne s'applique à une règle de feuille que si toutes ses bornes
 *   sont dans le sélecteur de celle-ci, ancêtres ou composées. Sans quoi la feuille vise un
 *   `.util-table-row` qui n'est pas sous cette variante, et ce que la variante pose ne le concerne pas.
 *   Une classe d'état ne borne pas : l'élément qui la porte est le même à un autre moment, et la
 *   règle de feuille qui ne l'écarte pas par `:not()` l'atteint aussi. Est un état une classe qu'un
 *   script du dépôt retire ou bascule (`readStates()` : `.btn-selected`, `.field-switch-on`,
 *   `.dropdown-list-open`, `.tbody-group-open`…), et seulement elle : une classe que le PHP pose au
 *   rendu sans qu'aucun script la retire (`.is-today`, `.util-table-row-open`) est une variante, son
 *   nom n'y change rien. Une classe de `CONTAINERS` ne borne pas non plus.
 * La valeur reprise se lit sur les mêmes règles : seules celles qui s'appliquent à la règle de feuille
 * excusent la valeur qu'elle pose. Une feuille qui pose sur `.util-table-row` le padding de
 * `.util-table-stack-line` sans nommer `.util-table-stack-line` contredit le padding de base, elle ne
 * reprend pas celui de la variante. Une variante ajoutée au socle ne fait donc tomber aucune entrée
 * d'une feuille qui ne la nomme pas.
 *
 * Ce compte tient le ménage CSS de la migration mobile du design system (décidé le 2026-11-08,
 * piste A de la planche de cohérence) : une page migrée laisse les composants dessiner, donc ses
 * feuilles tombent à zéro. L'existant est déclaré feuille par feuille dans `DECLARED`, et ne peut
 * que baisser : une règle de plus échoue en nommant sa ligne, une de moins demande de baisser la
 * déclaration. La raison est la même pour toutes les entrées, une dette relevée et non une
 * tolérance ; aucune ne se justifie seule. `PAGES` tient la liste des pages à migrer, avec leurs
 * feuilles : une page ne passe « migrée » que lorsque chacune de ses feuilles est à zéro. Un écran
 * qui ne charge aucune feuille de package hors de son gabarit s'inscrit avec `'sheets' => []`, pour
 * que sa migration se suive comme celle des autres. Les feuilles que charge le gabarit de la page
 * (`TEMPLATES`, choisi par `getTemplate()`) comptent parmi celles qu'elle charge sans que son entrée
 * les recopie, et n'entrent pas dans son passage « migrée » (`checkPages()`).
 * `.claude/recette/compte-ds.py` imprime les deux, sans relire aucune feuille : le chiffre qui fait
 * foi est celui de ce test.
 *
 * Les feuilles lues sont celles des répertoires `static/css/` que git suit, hors du socle et de ses voisines
 * (`main/main/static/css/`, `framework/util/static/css/`) et hors des polices. Les thèmes de
 * boutique et de site (`design-*.css`) sont comptés comme les autres, pour qu'ils ne montent pas
 * pendant qu'ils attendent leur tour.
 *
 * `DECLARED` est repris sur `origin/main` à `92925f5ba4` le 2026-11-09, quand la confrontation s'est
 * bornée au même élément : 1 257 règles dans 157 feuilles, 629 hors thèmes, contre 2 089 dans 185
 * feuilles avant. Aucune feuille n'est montée. Des 832 règles qui tombent, 807 visaient un élément
 * ou un composant que le socle ne stylise que sous une autre classe (`.articles-home-categories a`
 * contre `.util-summarize a`) et 37 un autre pseudo-élément, 12 relevant des deux.
 * La valeur reprise est devenue stricte le même jour, sur `origin/main` à `5a042cd147` : 1 595
 * règles dans 181 feuilles, 895 hors thèmes, 123 feuilles montées dont 24 qui n'étaient pas
 * déclarées. Des 338 règles de plus, 337 posent sur un composant ou un élément une valeur que le
 * socle ne pose que sous une variante absente de leur sélecteur
 * (`production/map/static/css/scene.css:1342`, que `.util-presentation-row a.btn` excusait). La
 * dernière vient des états de `CONDITIONS` : `main/learning/static/css/learning.css:150` contredit
 * l'ombre que `.btn.btn-chosen, .btn.btn-selected.btn-selected` pose, et l'une ou l'autre des deux
 * classes lue comme un état suffit à la compter.
 *
 * Les états se lisent dans le JS du dépôt depuis le 2026-11-10, sur `origin/main` à `8194d2d6c9` :
 * 36 classes du socle de plus deviennent des états, et le compte passe de 1 580 à 1 582 règles dans
 * les mêmes 181 feuilles. Neuf règles entrent dans quatre feuilles
 * (`commercialisation/quotation/static/css/quotation.css:1523` contre l'`input` de
 * `.form-error-wrapper`, `main/association/static/css/association.css:47`…), sept sortent de quatre,
 * dont l'état excuse désormais la valeur (`base/dashboard/static/css/dashboard.css:279`, le
 * `display: none` de `.hide`) ; `production/map/static/css/scene.css` est des deux côtés.
 * Le nom d'une classe a cessé d'en faire un état le même jour, sur `origin/main` à `3a618f3494` :
 * douze classes du socle que seul le PHP pose (`.is-today`, `.is-warning`, `.is-1`,
 * `.util-procedure-step-open`…) bornent désormais comme les variantes qu'elles sont, et une règle
 * sort, `production/map/static/css/scene.css:174`, que le fond de `.util-day.is-warning` comptait
 * alors que la scène ne pose pas cette classe. `.tbody-group-open`, que les `onclick` des `.u.php`
 * basculent, reste un état parce que ces fichiers sont lus avec les scripts.
 * `onboarding.css` est entrée au socle et `onboarding-` aux préfixes de composant le même jour, sur
 * `origin/main` à `128e429731` : huit règles entrent dans cinq feuilles qui retouchent le parcours de
 * mise en route (`main/learning/static/css/learning.css:1663`, qui aplatit `.onboarding-panel` et
 * `.onboarding-steps` par `display: contents`), et le compte passe de 1 566 à 1 574 règles. Le préfixe
 * seul n'en faisait entrer aucune, la feuille du composant n'étant pas lue avec le socle.
 * `chart.css`, `steps.css` et `batch.css` sont entrées au socle le 2026-11-10, sur `origin/main` à
 * `c293bc77e8`, avec les préfixes `analyze-` et `batch-` de leurs classes, `row-highlight` et
 * `annotation` de `reboot.css`, et `onboarding` à la place d'`onboarding-` pour que la racine du
 * composant compte comme celle de `btn` ou de `tab`. Le compte passe de 1 573 à 1 579 règles : dix
 * entrent dans cinq feuilles (`commercialisation/quotation/static/css/quotation.css:1960`, qui
 * retouche `.util-steps-circle`, `production/series/static/css/series.css:599` sur `.batch-one-wrapper`,
 * `main/learning/static/css/learning.css:1261` sur `.onboarding`…), et quatre sortent
 * d'`accounting/overview/static/css/analyze.css`, qui recopiait une règle de `chart.css`. Cette
 * feuille, dont `25cf5b5929` avait retiré les derniers chargements, est retirée le même jour avec
 * les quatre règles qu'elle portait encore au compte, qui tombe à 1 575. `asset-icon` reste hors
 * du compte : il y ferait entrer 32 règles dans huit feuilles, et 52 dans seize à
 * `PackageSubjectSentinel`, dont quinze et seize dans `production/map/static/css/scene.css`.
 * `row-highlight` et `annotation` n'en font entrer aucune.
 * `juiciness.css` est entrée au socle le 2026-11-10, sur `446aa60405`, sans préfixe neuf : ses
 * classes sont des `util-*` (`util-flash`, `util-vanish`, `util-pending`, `util-waiting`), et elle
 * pose une transition sur `.panel` et `.dropdown-backdrop`. Aucune règle n'entre au compte, qui
 * reste à 1 575. `PackageSubjectSentinel` en compte quatre de plus, dans la démonstration du
 * mouvement de `main/design/static/css/design.css`.
 * `lock.css` est entrée au socle le 2026-11-12, sans préfixe neuf, avec le verrou d'une
 * fonctionnalité réservée : ses classes sont des `util-*` (`util-locked-*`, et la carte de l'offre sortie de
 * `component.css`, retirée le 2026-11-17). Aucune règle n'entre au compte, ici ni à `PackageSubjectSentinel`.
 * `keypad.css` est entrée au socle le 2026-12-07, sans préfixe neuf, avec le pavé de saisie remonté de
 * `commercialisation/selling` : ses classes sont des `util-keypad-*`. Les feuilles qui l'emploient choisissent ses
 * variantes (`util-keypad-fill`, `util-keypad-inset`, `util-keypad-keys-touch`, `util-keypad-field-replaced`) et rangent
 * leurs cases par leurs propres classes.
 *
 * Le compte part de celui de l'inventaire de cohérence du 2026-11-07 (`inv.py`), lu ici par
 * `\dev\CssLib::parseRules()`. Il s'en écarte sur deux points : une propriété personnalisée
 * (`--btn-height`, `--page-hero-background`…) ne compte pas, c'est un réglage que le composant lit et
 * non une valeur qu'on lui impose ; et la confrontation au même élément, que `inv.py` ne fait pas.
 *
 * Une valeur autre sur un sujet `util-*` compte ici et dans la règle `CHASSIS` de
 * `framework/dev/test/CssSentinel.t.php` : le lot qui la retire baisse les deux déclarations.
 * `PackageSubjectSentinel` lit le sujet par les mêmes fonctions et compte toute règle qui vise le
 * socle, contradiction ou non : une contradiction retirée d'une feuille d'écran baisse les deux
 * déclarations, une valeur ramenée à celle du socle ne baisse que celle-ci.
 *
 * Ce qu'elle ne voit pas, et qui reste à la relecture :
 * - une règle de feuille qui vise un composant sous une variante sans nommer la variante
 *   (`.cash-flow-list > .util-table-row` sur un `.util-table-stack`) : elle n'est confrontée qu'au
 *   composant de base. La variante se lit sur l'émetteur, pas dans la feuille ;
 * - une classe toujours présente que `CONTAINERS` ne nomme pas borne comme une variante, et la règle
 *   qu'elle porte se tait ;
 * - une classe qu'un script bascule par un nom calculé (`` `${name}-open` ``, une variable, un
 *   `className` réaffecté), depuis un fichier que `isStateSource()` ne lit pas, ou que seul un rendu
 *   ajax d'un fragment neuf change n'est pas lue comme un état, et borne. `.util-figure-selected`
 *   borne, à raison : seul le PHP la pose, au rendu de la tuile de l'année affichée ;
 * - une classe qu'un script retire d'un nœud qu'il prépare, et non d'un élément affiché, est lue comme
 *   un état (`text-center`, que `flatten()` retire dans `framework/util/static/js/lime.js`) : un
 *   compte de trop ;
 * - une classe qu'un script ne fait qu'ajouter n'est pas un état : il la pose sur l'élément qu'il
 *   construit (`.util-toast-icon`), comme le PHP au rendu ;
 * - `getExcluded()` ne regarde pas où le `:not()` est posé : écarté sur un ancêtre sans rapport,
 *   l'état fait taire la règle sur le sujet, et sa valeur n'excuse plus la feuille ;
 * - les arguments de `:has()`, et ceux d'un `:is()` ou d'un `:where()` à plusieurs termes hors du
 *   composé sujet, ne bornent pas : `.x:has(> .y) > .z` se lit comme `.x > .z`, et une feuille qui
 *   nomme une variante dans `:is(.a, .b) .z` ne la nomme pas. Dans le composé sujet, chaque terme qui
 *   porte le sujet le borne par ses propres classes (`getTermTargets()`) : la règle
 *   `:where(.btn, a:where(.util-quick))` ne vise que le lien rapide. Un `:is()` ou un `:where()` à un
 *   seul terme se lit comme ce terme (`unwrapSingle()`) ;
 * - une remise en page volontaire d'un composant (`display: grid` d'un `util-deck-row`) se compte
 *   comme une contradiction : c'est à la page qui migre de la porter par une variante du composant ;
 * - une règle qui contredit le socle sur un sujet qui n'est ni un élément stylisé ni une classe de
 *   composant (une classe utilitaire `mb-*`, `color-*`) ;
 * - une feuille de `main/main/static/css/` ou de `framework/util/static/css/` hors de `SOCLE`
 *   (`column.css`, `place.css`, les gabarits `template-*.css`) : ses classes ne sont pas lues, et une
 *   feuille qui les retouche n'est confrontée à rien. Une feuille de composant qui s'y ajoute entre
 *   dans `SOCLE`, avec le préfixe de ses classes ;
 * - une classe du socle qui nomme un composant sans préfixe de `COMPONENT_PREFIXES` : `asset-icon`,
 *   que 35 feuilles retouchent et qui attend que sa dette se mesure contre le lot qui la baisse,
 *   `footer-`, `h-menu`, `waiter`. Une feuille qui pose sur `.asset-icon` une autre taille que le
 *   socle n'est pas comptée ;
 * - le sujet d'un `:is()` ou d'un `:where()` à plusieurs termes se lit par `getSubject()`, qui efface
 *   la liste jusqu'à sa première parenthèse fermante et lit ce qui reste derrière : le dernier terme
 *   quand un terme précédent porte des parenthèses (`:where(.btn:not(.btn-readonly), button,
 *   a:where(.util-quick))` se lit sur `a`), rien quand seul le dernier en porte et que la liste est
 *   détachée du composé (`.x :is(.a, .b:not(.c))`), l'ancêtre, sans borne, quand aucun n'en porte et
 *   que la liste suit une espace (`.util-list-cards .util-list-subject :is(.util-annotation,
 *   .util-text-state)` se lit sur `.util-list-subject`), et rien quand elle suit un combinateur, `>`,
 *   `+` ou `~` :
 *   `production/planning/static/css/planning.css` retouche `.annotation` par
 *   `> :is(.annotation, .flow-timeline-fertilizer)`, et n'est pas comptée. Lire le sujet sur chaque
 *   terme (`expandSubject()`) ferait monter une quarantaine de feuilles, surtout sur des termes nus
 *   (`button`, `h2`, `b`) que borne un ancêtre à plusieurs termes, `:where(tr, .util-table-row)`,
 *   que la sentinelle ne lit pas ;
 * - un raccourci et ses formes longues ne se rapprochent pas : `padding` posé par le socle sur `.btn`
 *   et `padding-left` posé par une feuille sont deux propriétés, et la feuille n'est pas comptée ;
 * - un attribut `style`, que borne `InlineStyleSentinel` ;
 * - une feuille qu'une page charge sans que son entrée de `PAGES` ni son gabarit (`TEMPLATES`) la
 *   nomme, `'sheets' => []` compris. La sentinelle croit `PAGES` : elle ne lit que les sources, et ce
 *   qu'une page charge dépend de l'adresse, de la donnée et de qui la regarde. C'est la sonde
 *   `.claude/recette/sheets.js` qui le vérifie, dans Chrome, à l'inscription de la page et à son
 *   passage « migrée » (skill `migrer-mobile`). Une feuille chargée et non déclarée se déclare ; une
 *   feuille déclarée que le premier rendu ne charge pas se garde, un panneau ou un état peut la charger.
 *
 * Lancement : dev/test package=design file=SocleContradictionSentinel
 */
class SocleContradictionSentinelTest extends \dev\SentinelTest {

	const RULE = 'socleContradiction';

	/**
	 * Les jetons que seules les règles de table du socle posent, sur la table qui s'ouvre (component.css), et vident
	 * partout ailleurs (reboot.css) : hors de cette table, une cellule dessine leur repli. --table-open-head-rule n'en
	 * est pas : il reçoit none hors de cette table, et son repli ne vaut que dedans.
	 */
	const SOCLE_TOKENS = [
		'--table-open-radius',
		'--table-open-top-cell',
		'--table-open-top-head',
	];

	const SOCLE = [
		'main/main/static/css/reboot.css',
		'main/main/static/css/component.css',
		'main/main/static/css/juiciness.css',
		'framework/util/static/css/form.css',
		'framework/util/static/css/lime.css',
		'main/main/static/css/onboarding.css',
		'main/main/static/css/chart.css',
		'main/main/static/css/lock.css',
		'main/main/static/css/keypad.css',
		'framework/util/static/css/steps.css',
		'framework/util/static/css/batch.css',
	];

	const ELEMENTS = [
		'table', 'thead', 'tbody', 'tfoot', 'th', 'td', 'tr', 'caption',
		'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
		'a', 'input', 'select', 'textarea', 'label', 'button', 'fieldset', 'legend',
		'ul', 'ol', 'li', 'p', 'hr', 'dl', 'dt', 'dd', 'small', 'code', 'pre', 'blockquote', 'b', 'strong',
		'img', 'svg', 'body', 'html', 'nav', 'header', 'footer', 'main', 'details', 'summary', 'figure',
	];

	const COMPONENT_PREFIXES = [
		'util-', 'btn', 'badge', 'form-', 'field-', 'input-', 'dropdown', 'tab', 'panel',
		'tr-', 'td-', 'tbody-', 'thead-', 'autocomplete', 'pagination', 'nav',
		'onboarding', 'analyze-', 'batch-', 'row-highlight', 'annotation',
	];

	// Un état ou une position ne change pas le sujet d'une règle : `.btn:hover` restyle `.btn`
	const PSEUDO_IGNORED = [
		':hover', ':focus', ':active', ':first-child', ':last-child', ':not', ':is', ':where', ':has',
		':nth-child', ':nth-of-type', ':focus-visible', ':focus-within', ':checked', ':disabled', ':empty',
		':first-of-type', ':last-of-type', ':only-child', ':before', ':after', ':placeholder', ':visited',
		':target', ':root',
	];

	const STATES = ['à migrer', 'migrée'];

	// Une classe toujours présente autour du sujet, que l'émetteur pose sans exception : elle ne borne rien
	const CONTAINERS = [
		'form-group' => 'parent de chaque libellé de champ (`framework/util/ui/Form.u.php`)',
	];

	const DECLARED = [
		'accounting/account/static/css/account.css' => 1,
		'accounting/asset/static/css/asset.css' => 2,
		'accounting/bank/static/css/cashflow.css' => 3,
		'accounting/bank/static/css/reconciliation.css' => 2,
		'accounting/cash/static/css/cash.css' => 6,
		'accounting/cash/static/css/transaction.css' => 1,
		// 7 à 6 le 2026-11-30 : le socle sépare aussi les bordures d'une table au bureau (bug 688556 de Mozilla, component.css), et le border-collapse de table.table-bordered ne le contredit plus
		'accounting/company/static/css/company.css' => 6,
		'accounting/company/static/css/onboarding.css' => 2,
		'accounting/company/static/css/pdf.css' => 2,
		// 10 à 9 le 2026-11-29 : la synthèse de l'exercice reprend la disposition de la facture, et les règles de son ancienne carte partent
		'accounting/financialYear/static/css/financialYear.css' => 9,
		'accounting/financialYear/static/css/pdf.css' => 6,
		'accounting/invoicing/static/css/pdf.css' => 13,
		'accounting/journal/static/css/journal.css' => 6,
		'accounting/journal/static/css/operation.css' => 6,
		// Le socle a bougé avec formulaire-suite : form.css:326-327 écarte de --space-lg un groupe qui suit un bloc fini par une
		// rubrique. La barre des trames ne suit jamais de rubrique et garde sa marge, le compte revient à 2 si elle prend celle du socle.
		'accounting/journal/static/css/pattern.css' => 3,
		'accounting/loan/static/css/loan.css' => 1,
		'accounting/overview/static/css/analysis.css' => 2,
		'accounting/overview/static/css/balance.css' => 6,
		'accounting/overview/static/css/incomeStatement.css' => 5,
		'accounting/overview/static/css/sig.css' => 1,
		'accounting/preaccounting/static/css/import.css' => 2,
		'accounting/preaccounting/static/css/invoicing.css' => 2,
		'accounting/preaccounting/static/css/preaccounting.css' => 14,
		'accounting/preaccounting/static/css/reconciliate.css' => 1,
		'accounting/preaccounting/static/css/step.css' => 1,
		'accounting/taxReturn/static/css/pdf.css' => 6,
		'accounting/taxReturn/static/css/taxReturn.css' => 13,
		'accounting/town/static/css/town.css' => 7,
		'accounting/training/static/css/training.css' => 1,
		'accounting/vat/static/css/vat.css' => 14,
		// 17 à 14 le 2026-12-06 : la liste du « / » passe au socle (util-caret-list)
		// 14 à 13 le 2026-12-07 : la pastille du bloc ouvert et sa croix passent au socle (badge-removable)
		'base/block/static/css/block.css' => 13,
		'base/block/static/css/read.css' => 4,
		'base/product/static/css/category.css' => 2,
		'base/scene/static/css/scene.css' => 1,
		'base/structure/static/css/admin.css' => 1,
		'base/structure/static/css/apiKey.css' => 1,
		'base/structure/static/css/share.css' => 1,
		'base/structure/static/css/survey.css' => 2,
		'base/structure/static/css/weather.css' => 3,
		'base/user/static/css/avatar.css' => 3,
		'base/user/static/css/tos.css' => 2,
		'base/user/static/css/user.css' => 3,
		'commercialisation/amap/static/css/engagement.css' => 1,
		// Cette règle (le padding des cellules de la table imprimée du PDF de la feuille de distribution, `sheet.css:57`) se mesure en millimètres, l'unité de la page imprimée, là où le socle pose celui de `table td` en rem : elle ne tombe qu'avec un réglage d'impression au socle, et chaque page de PAGES qui déclare la feuille reste « à migrer » jusque-là
		'commercialisation/amap/static/css/sheet.css' => 1,
		'commercialisation/catalog/static/css/offer.css' => 4,
		'commercialisation/local/static/css/local.css' => 4,
		'commercialisation/quotation/static/css/panel.css' => 1,
		'commercialisation/selling/static/css/analyzeVariant.css' => 2,
		'commercialisation/selling/static/css/campaign.css' => 1,
		'commercialisation/selling/static/css/composition.css' => 3,
		'commercialisation/selling/static/css/customer.css' => 1,
		'commercialisation/selling/static/css/item.css' => 4,
		'commercialisation/selling/static/css/market.css' => 21,
		'commercialisation/selling/static/css/merchant.css' => 10,
		'commercialisation/selling/static/css/order.css' => 2,
		'commercialisation/selling/static/css/pdf.css' => 12,
		'commercialisation/selling/static/css/preparation.css' => 3,
		'commercialisation/selling/static/css/sale.css' => 6,
		'commercialisation/shop/static/css/audit.css' => 4,
		'commercialisation/shop/static/css/basket.css' => 4,
		'commercialisation/shop/static/css/date.css' => 2,
		'commercialisation/shop/static/css/design-ami.css' => 22,
		'commercialisation/shop/static/css/design-bucolique.css' => 22,
		'commercialisation/shop/static/css/design-bulles.css' => 21,
		'commercialisation/shop/static/css/design-carnet.css' => 19,
		'commercialisation/shop/static/css/design-collage.css' => 19,
		'commercialisation/shop/static/css/design-contour.css' => 24,
		'commercialisation/shop/static/css/design-epure.css' => 21,
		'commercialisation/shop/static/css/design-futur.css' => 30,
		'commercialisation/shop/static/css/design-guinguette.css' => 26,
		'commercialisation/shop/static/css/design-halo.css' => 22,
		'commercialisation/shop/static/css/design-joyeux.css' => 24,
		'commercialisation/shop/static/css/design-kraft.css' => 24,
		'commercialisation/shop/static/css/design-medaillon.css' => 22,
		'commercialisation/shop/static/css/design-origami.css' => 24,
		// 21 à 20 le 2026-12-09 : .btn:where(.btn-only-icon, .util-help) ne pose plus son padding-left sur tout bouton
		'commercialisation/shop/static/css/design-profil.css' => 20,
		'commercialisation/shop/static/css/design-psychedelique.css' => 25,
		'commercialisation/shop/static/css/design-reportage.css' => 25,
		'commercialisation/shop/static/css/design-splash.css' => 22,
		'commercialisation/shop/static/css/design-vintage.css' => 22,
		'commercialisation/shop/static/css/manage.css' => 8,
		'commercialisation/shop/static/css/menu.css' => 7,
		'commercialisation/shop/static/css/shop.css' => 19,
		'framework/dev/static/css/dev.css' => 3,
		'framework/dev/static/css/doc.css' => 2,
		'framework/dev/static/css/monitoring.css' => 1,
		'internal/communication/static/css/note.css' => 3,
		'main/admin/static/css/statistic.css' => 11,
		'main/analyze/static/css/report.css' => 2,
		'main/design/static/css/design.css' => 19,
		'main/presentation/static/css/aides.css' => 1,
		'main/presentation/static/css/conformite.css' => 1,
		'main/presentation/static/css/landing-objects.css' => 2,
		'main/presentation/static/css/landing.css' => 5,
		'main/presentation/static/css/pricing.css' => 1,
		'main/website/static/css/customize.css' => 2,
		'main/website/static/css/design-arche.css' => 17,
		'main/website/static/css/design-atelier.css' => 26,
		'main/website/static/css/design-classique.css' => 23,
		'main/website/static/css/design-content.css' => 4,
		'main/website/static/css/design-etal.css' => 22,
		'main/website/static/css/design-gazette.css' => 19,
		'main/website/static/css/design-geek.css' => 22,
		'main/website/static/css/design-horizon.css' => 21,
		'main/website/static/css/design-kermesse.css' => 22,
		'main/website/static/css/design-medaillon.css' => 21,
		'main/website/static/css/design-pele-mele.css' => 18,
		'main/website/static/css/design-simple.css' => 11,
		'main/website/static/css/design-sommaire.css' => 24,
		'main/website/static/css/design-submenu.css' => 1,
		'main/website/static/css/widget.css' => 5,
		'production/aid/static/css/admin.css' => 1,
		'production/aid/static/css/aid.css' => 2,
		'production/gallery/static/css/photo.css' => 1,
		'production/map/static/css/bed.css' => 2,
		'production/map/static/css/onboarding.css' => 5,
		'production/map/static/css/plan.css' => 9,
		'production/map/static/css/scene.css' => 26,
		'production/map/static/css/scenePublic.css' => 1,
		'production/map/static/css/zone.css' => 5,
		// 70 à 62 le 2026-12-08 : le tiroir et la feuille des Récoltes partent, le pavé les remplace. 62 à 59 le
		// 2026-12-11 : les rangées de jours passent par DesignUi::getDays(). 59 à 56 le 2026-12-15 : le panneau de durée
		// passe dans duration.css, que le récapitulatif de l'équipe charge à la place de la feuille entière
		'production/planning/static/css/planning.css' => 56,
		'production/plant/static/css/analyze.css' => 7,
		'production/plant/static/css/community.css' => 1,
		'production/plant/static/css/varietyRating.css' => 1,
		'production/sequence/static/css/crop.css' => 1,
		'production/sequence/static/css/flow.css' => 7,
		'production/series/static/css/gardenChairs.css' => 1,
		'production/series/static/css/place.css' => 10,
		'production/series/static/css/placeGarden.css' => 2,
		'production/series/static/css/planning.css' => 1,
		'production/series/static/css/series.css' => 20,
		'production/series/static/css/seriesSheet.css' => 1,
		'production/series/static/css/task.css' => 5,
		'production/series/static/css/timesheet.css' => 2,
		'production/toolbox/static/css/calculator.css' => 4,
		// 39 à 38 le 2026-12-09 : .btn:where(.btn-only-icon, .util-help) ne pose plus son padding-left sur tout bouton
		'production/toolbox/static/css/composition.css' => 38,
		'production/toolbox/static/css/fertilization.css' => 3,
		'production/toolbox/static/css/maintenance.css' => 9,
		'production/toolbox/static/css/pdf.css' => 1,
		'production/toolbox/static/css/pdfTable.css' => 4,
		'production/toolbox/static/css/toolbox.css' => 5,
		'production/toolbox/static/css/treatment.css' => 4,
		'production/work/static/css/routine.css' => 1,
	];

	// Les feuilles que le gabarit d'une page charge, quelle que soit la page : l'avatar du compte connecté par `MediaUi`, la cloche de la structure pour qui en est membre, `entry.css` et `tool.css` que la sonde relève sur chaque page de la ferme, la tête du groupe. Elles comptent pour chaque page du gabarit (`getTemplate()`), et son entrée ne les recopie pas
	const TEMPLATES = [
		'connecté' => ['base/media/static/css/media.css', 'base/media/static/css/upload.css'],
		'amap' => ['base/media/static/css/media.css', 'base/media/static/css/upload.css', 'base/notification/static/css/notification.css'],
		'ferme' => ['base/media/static/css/media.css', 'base/media/static/css/upload.css', 'base/notification/static/css/notification.css', 'base/entry/static/css/entry.css', 'base/structure/static/css/tool.css'],
		'groupe' => ['base/media/static/css/media.css', 'base/media/static/css/upload.css', 'base/notification/static/css/notification.css', 'base/structure/static/css/community.css'],
	];

	const PAGES = [
		'/groupe/{id}/releves-de-prix' => ['page' => 'commercialisation/quotation/page/community.p.php', 'sheets' => ['commercialisation/quotation/static/css/quotation.css'], 'state' => 'migrée'],
		'/groupe/{id}/releves-de-prix/collecte/{collect}' => ['page' => 'commercialisation/quotation/page/community.p.php', 'sheets' => ['commercialisation/quotation/static/css/quotation.css'], 'state' => 'migrée'],
		'/groupe/{id}/releves-de-prix/collecte/{collect}/participants' => ['page' => 'commercialisation/quotation/page/community.p.php', 'sheets' => ['commercialisation/quotation/static/css/quotation.css'], 'state' => 'migrée'],
		'/groupe/{id}/releves-de-prix/e-mails' => ['page' => 'commercialisation/quotation/page/community.p.php', 'sheets' => ['commercialisation/quotation/static/css/quotation.css', 'base/mail/static/css/mail.css'], 'state' => 'migrée'],
		'/groupe/{id}/releves-de-prix/cotations' => ['page' => 'commercialisation/quotation/page/community.p.php', 'sheets' => ['commercialisation/quotation/static/css/quotation.css', 'production/plant/static/css/plant.css'], 'state' => 'migrée'],
		'/groupe/{id}/releves-de-prix/reglages' => ['page' => 'commercialisation/quotation/page/community.p.php', 'sheets' => ['commercialisation/quotation/static/css/quotation.css', 'framework/editor/static/css/editor.css'], 'state' => 'à migrer'],
		'/groupe/{id}/releves-de-prix/reglages/filieres' => ['page' => 'commercialisation/quotation/page/community.p.php', 'sheets' => ['commercialisation/quotation/static/css/quotation.css'], 'state' => 'migrée'],
		'/groupe/{id}/formations' => ['page' => 'main/learning/page/community.p.php', 'sheets' => ['main/learning/static/css/learning.css'], 'state' => 'migrée'],
		'/formation/{id}/edition' => ['page' => 'main/learning/page/course.p.php', 'sheets' => ['main/learning/static/css/learning.css'], 'state' => 'migrée'],
		'/formation/date/{id}' => ['page' => 'main/learning/page/dateEnrollment.p.php', 'sheets' => ['main/learning/static/css/learning.css'], 'state' => 'migrée'],
		'/groupe/{id}/formations/avis' => ['page' => 'main/learning/page/community.p.php', 'sheets' => ['main/learning/static/css/learning.css'], 'state' => 'migrée'],
		'/groupe/{id}/formations/questions' => ['page' => 'main/learning/page/community.p.php', 'sheets' => ['main/learning/static/css/learning.css'], 'state' => 'migrée'],
		'/groupe/{id}/formations/integrer' => ['page' => 'main/learning/page/community.p.php', 'sheets' => ['main/learning/static/css/learning.css'], 'state' => 'migrée'],
		'/formation/{id}/suivi' => ['page' => 'main/learning/page/progress.p.php', 'sheets' => ['main/learning/static/css/learning.css'], 'state' => 'migrée'],
		'/ferme/{id}/roles' => ['page' => 'base/structure/page/role.p.php', 'sheets' => ['base/structure/static/css/role.css'], 'state' => 'migrée'],
		// Les règles d'aid.css (les entrées effacées pendant la recherche, la hauteur de `ul.autocomplete-list`, que component.css fixe à 20rem) ne tombent qu'avec leur réglage au socle
		'/groupe/{id}/aides' => ['page' => 'production/aid/page/aid.p.php', 'sheets' => ['production/aid/static/css/aid.css', 'framework/editor/static/css/editor.css'], 'state' => 'à migrer'],
		'/groupe/{id}/comparer' => ['page' => 'base/structure/page/community.p.php', 'sheets' => ['production/series/static/css/series.css', 'production/series/static/css/compare.css', 'production/series/static/css/cultivation.css', 'production/sequence/static/css/crop.css', 'production/series/static/css/place.css', 'production/plant/static/css/plant.css'], 'state' => 'à migrer'],
		'/groupe/{id}/maraichage' => ['page' => 'base/structure/page/community.p.php', 'sheets' => ['production/series/static/css/vegetableDashboard.css', 'production/plant/static/css/plant.css'], 'state' => 'migrée'],
		'/ferme/{id}/equipe' => ['page' => 'base/structure/page/member.p.php', 'sheets' => ['base/hr/static/css/teammate.css', 'base/structure/static/css/invite.css'], 'state' => 'migrée'],
		'/ferme/{id}/equipe/absences' => ['page' => 'base/hr/page/absence.p.php', 'sheets' => ['base/hr/static/css/absence.css'], 'state' => 'migrée'],
		'/ferme/{id}/equipe/recapitulatif' => ['page' => 'base/hr/page/recap.p.php', 'sheets' => ['base/hr/static/css/recap.css', 'production/planning/static/css/duration.css', 'production/series/static/css/task.css', 'production/series/static/css/timesheet.css'], 'state' => 'à migrer'],
		'/website/manage?id={id}' => ['page' => 'main/website/page/manage.p.php', 'sheets' => ['main/website/static/css/manage.css'], 'state' => 'à migrer'],
		'/ferme/{id}/tableau-de-bord' => ['page' => 'commercialisation/amap/page/dashboard.p.php', 'sheets' => ['commercialisation/amap/static/css/dashboard.css', 'base/dashboard/static/css/dashboard.css', 'commercialisation/amap/static/css/start.css'], 'state' => 'migrée'],
		'/amap/{id}/charte' => ['page' => 'commercialisation/amap/page/configuration.p.php', 'sheets' => ['framework/editor/static/css/editor.css'], 'state' => 'migrée'],
		'/ferme/{id}/configuration/charte' => ['page' => 'commercialisation/amap/page/configuration.p.php', 'sheets' => ['framework/editor/static/css/editor.css'], 'state' => 'migrée'],
		'/ferme/{id}/configuration/cotisation' => ['page' => 'commercialisation/amap/page/configuration.p.php', 'sheets' => ['commercialisation/amap/static/css/membershipPrice.css', 'base/mail/static/css/mail.css'], 'state' => 'migrée'],
		'/ferme/{id}/configuration/rappels' => ['page' => 'commercialisation/amap/page/configuration.p.php', 'sheets' => ['base/mail/static/css/mail.css'], 'state' => 'migrée'],
		'/ferme/{id}/configuration/permanences' => ['page' => 'commercialisation/amap/page/configuration.p.php', 'sheets' => ['commercialisation/amap/static/css/duty.css'], 'state' => 'migrée'],
		'/ferme/{id}/amap/{amap}/contrats/creer' => ['page' => 'commercialisation/amap/page/contract.p.php', 'sheets' => ['commercialisation/amap/static/css/contract.css'], 'state' => 'migrée'],
		'/ferme/{id}/producteurs/{producer}/contrats/creer' => ['page' => 'commercialisation/amap/page/contract.p.php', 'sheets' => ['commercialisation/amap/static/css/contract.css'], 'state' => 'migrée'],
		'/ferme/{id}/amap/{amap}/contrats/{contract}' => ['page' => 'commercialisation/amap/page/contract.p.php', 'sheets' => ['commercialisation/amap/static/css/contract.css', 'base/product/static/css/product.css'], 'state' => 'migrée'],
		'/ferme/{id}/producteurs/{producer}/contrats/{contract}' => ['page' => 'commercialisation/amap/page/contract.p.php', 'sheets' => ['commercialisation/amap/static/css/contract.css', 'base/product/static/css/product.css'], 'state' => 'migrée'],
		'/ferme/{id}/amap/{amap}/contrats/{contract}/distributions' => ['page' => 'commercialisation/amap/page/contract.p.php', 'sheets' => ['commercialisation/amap/static/css/contract.css', 'commercialisation/amap/static/css/distribution.css'], 'state' => 'migrée'],
		'/ferme/{id}/producteurs/{producer}/contrats/{contract}/distributions' => ['page' => 'commercialisation/amap/page/contract.p.php', 'sheets' => ['commercialisation/amap/static/css/contract.css', 'commercialisation/amap/static/css/distribution.css'], 'state' => 'migrée'],
		'/ferme/{id}/amap/{amap}/contrats/{contract}/produits' => ['page' => 'commercialisation/amap/page/contract.p.php', 'sheets' => ['commercialisation/amap/static/css/contract.css', 'base/product/static/css/product.css'], 'state' => 'migrée'],
		'/ferme/{id}/producteurs/{producer}/contrats/{contract}/produits' => ['page' => 'commercialisation/amap/page/contract.p.php', 'sheets' => ['commercialisation/amap/static/css/contract.css', 'base/product/static/css/product.css'], 'state' => 'migrée'],
		'/ferme/{id}/amap/{amap}/contrats/{contract}/attente' => ['page' => 'commercialisation/amap/page/contract.p.php', 'sheets' => ['commercialisation/amap/static/css/contract.css'], 'state' => 'migrée'],
		'/ferme/{id}/producteurs/{producer}/contrats/{contract}/attente' => ['page' => 'commercialisation/amap/page/contract.p.php', 'sheets' => ['commercialisation/amap/static/css/contract.css'], 'state' => 'migrée'],
		'/ferme/{id}/amap/{amap}/contrats/{contract}/reglages' => ['page' => 'commercialisation/amap/page/contract.p.php', 'sheets' => ['commercialisation/amap/static/css/contract.css', 'framework/editor/static/css/editor.css'], 'state' => 'migrée'],
		'/ferme/{id}/producteurs/{producer}/contrats/{contract}/reglages' => ['page' => 'commercialisation/amap/page/contract.p.php', 'sheets' => ['commercialisation/amap/static/css/contract.css', 'framework/editor/static/css/editor.css'], 'state' => 'migrée'],
		'/ferme/{id}/amap/{amap}/contrats/{contract}/bilan' => ['page' => 'commercialisation/amap/page/contract.p.php', 'sheets' => ['commercialisation/amap/static/css/contract.css', 'commercialisation/amap/static/css/distribution.css'], 'state' => 'migrée'],
		'/ferme/{id}/producteurs/{producer}/contrats/{contract}/bilan' => ['page' => 'commercialisation/amap/page/contract.p.php', 'sheets' => ['commercialisation/amap/static/css/contract.css', 'commercialisation/amap/static/css/distribution.css'], 'state' => 'migrée'],
		'/ferme/{id}/amap/{amap}/contrats/{contract}/publier' => ['page' => 'commercialisation/amap/page/contract.p.php', 'sheets' => ['commercialisation/amap/static/css/contract.css'], 'state' => 'migrée'],
		'/ferme/{id}/amap/{amap}/contrats/{contract}/periode' => ['page' => 'commercialisation/amap/page/contract.p.php', 'sheets' => ['commercialisation/amap/static/css/contract.css'], 'state' => 'migrée'],
		'/ferme/{id}/amap/{amap}/contrats/{contract}/reglement' => ['page' => 'commercialisation/amap/page/contract.p.php', 'sheets' => ['commercialisation/amap/static/css/contract.css'], 'state' => 'migrée'],
		'/ferme/{id}/adherents' => ['page' => 'commercialisation/amap/page/customer.p.php', 'sheets' => ['commercialisation/amap/static/css/customer.css'], 'state' => 'migrée'],
		'/adherent/{customer}' => ['page' => 'commercialisation/amap/page/customer.p.php', 'sheets' => ['commercialisation/amap/static/css/customer.css', 'commercialisation/amap/static/css/subscription.css', 'commercialisation/payment/static/css/payment.css'], 'state' => 'migrée'],
		'/ferme/{id}/distributions' => ['page' => 'commercialisation/amap/page/distribution.p.php', 'sheets' => ['commercialisation/amap/static/css/distribution.css'], 'state' => 'migrée'],
		'/ferme/{id}/permanences' => ['page' => 'commercialisation/amap/page/duty.p.php', 'sheets' => ['commercialisation/amap/static/css/distribution.css', 'commercialisation/amap/static/css/duty.css'], 'state' => 'migrée'],
		'/amap/{id}' => ['page' => 'commercialisation/amap/page/home.p.php', 'sheets' => ['commercialisation/amap/static/css/duty.css', 'commercialisation/amap/static/css/subscription.css', 'base/product/static/css/product.css', 'commercialisation/payment/static/css/wallet.css', 'framework/editor/static/css/editor.css', 'production/plant/static/css/plant.css'], 'state' => 'migrée'],
		'/amap/{id}/distribution' => ['page' => 'commercialisation/amap/page/home.p.php', 'sheets' => ['commercialisation/amap/static/css/duty.css', 'base/product/static/css/product.css', 'production/plant/static/css/plant.css'], 'state' => 'migrée'],
		'/amap/{id}/contrats' => ['page' => 'commercialisation/amap/page/home.p.php', 'sheets' => ['commercialisation/amap/static/css/subscription.css', 'base/product/static/css/product.css', 'commercialisation/payment/static/css/wallet.css', 'framework/editor/static/css/editor.css', 'production/plant/static/css/plant.css'], 'state' => 'migrée'],
		'/amap/{id}/reglements' => ['page' => 'commercialisation/amap/page/home.p.php', 'sheets' => ['commercialisation/amap/static/css/subscription.css', 'commercialisation/payment/static/css/wallet.css'], 'state' => 'migrée'],
		'/amap/{id}/adhesion' => ['page' => 'commercialisation/amap/page/home.p.php', 'sheets' => ['framework/editor/static/css/editor.css', 'framework/editor/static/css/zoom.css'], 'state' => 'migrée'],
		'/amap/{id}/decouvrir' => ['page' => 'commercialisation/amap/page/home.p.php', 'sheets' => ['commercialisation/amap/static/css/producer.css', 'commercialisation/amap/static/css/referent.css'], 'state' => 'migrée'],
		'/ferme/{id}/amap/{amap}' => ['page' => 'commercialisation/amap/page/index.p.php', 'sheets' => ['commercialisation/amap/static/css/distribution.css', 'commercialisation/amap/static/css/subscription.css'], 'state' => 'migrée'],
		'/ferme/{id}/amap/{amap}/reglements' => ['page' => 'commercialisation/amap/page/index.p.php', 'sheets' => ['commercialisation/amap/static/css/subscription.css', 'commercialisation/payment/static/css/payment.css'], 'state' => 'migrée'],
		'/amap/{id}/adherer' => ['page' => 'commercialisation/amap/page/membershipRequest.p.php', 'sheets' => ['commercialisation/amap/static/css/membershipRequest.css'], 'state' => 'migrée'],
		'/amap/{id}/adherer/confirmer' => ['page' => 'commercialisation/amap/page/membershipRequest.p.php', 'sheets' => ['commercialisation/amap/static/css/membershipRequest.css'], 'state' => 'migrée'],
		'/amap/{id}/entrer' => ['page' => 'commercialisation/amap/page/membershipRequest.p.php', 'sheets' => ['commercialisation/amap/static/css/membershipRequest.css'], 'state' => 'migrée'],
		'/ferme/{id}/demandes' => ['page' => 'commercialisation/amap/page/membershipRequest.p.php', 'sheets' => ['commercialisation/amap/static/css/membershipRequest.css'], 'state' => 'migrée'],
		'/ferme/{id}/producteurs' => ['page' => 'commercialisation/amap/page/producer.p.php', 'sheets' => ['commercialisation/amap/static/css/producer.css', 'base/structure/static/css/invite.css', 'framework/editor/static/css/editor.css'], 'state' => 'migrée'],
		'/ferme/{id}/producteurs/{producer}' => ['page' => 'commercialisation/amap/page/producer.p.php', 'sheets' => ['commercialisation/amap/static/css/producer.css', 'commercialisation/amap/static/css/contract.css', 'commercialisation/amap/static/css/referent.css', 'commercialisation/amap/static/css/distribution.css', 'framework/editor/static/css/editor.css'], 'state' => 'migrée'],
		'/ferme/{id}/referents' => ['page' => 'commercialisation/amap/page/referent.p.php', 'sheets' => ['commercialisation/amap/static/css/referent.css'], 'state' => 'migrée'],
		// La règle de sheet.css (le padding en millimètres des cellules de la table imprimée du PDF, `sheet.css:57`) ne tombe qu'avec un réglage d'impression au socle
		'/ferme/{id}/distributions/{distribution}/feuille' => ['page' => 'commercialisation/amap/page/sheet.p.php', 'sheets' => ['commercialisation/amap/static/css/distribution.css', 'commercialisation/amap/static/css/sheet.css'], 'state' => 'à migrer'],
		'/ferme/{id}/amap/{amap}/distributions/{distribution}/feuille' => ['page' => 'commercialisation/amap/page/sheet.p.php', 'sheets' => ['commercialisation/amap/static/css/distribution.css', 'commercialisation/amap/static/css/sheet.css'], 'state' => 'à migrer'],
		'/amap/{id}/contrats/souscrire' => ['page' => 'commercialisation/amap/page/subscription.p.php', 'sheets' => ['commercialisation/amap/static/css/subscription.css', 'framework/editor/static/css/editor.css'], 'state' => 'migrée'],
		'/amap/{id}/contrats/{contract}/souscrire' => ['page' => 'commercialisation/amap/page/subscription.p.php', 'sheets' => ['commercialisation/amap/static/css/subscription.css', 'framework/editor/static/css/editor.css'], 'state' => 'migrée'],
		'/amap/{id}/souscriptions/{subscription}' => ['page' => 'commercialisation/amap/page/subscription.p.php', 'sheets' => ['commercialisation/amap/static/css/subscription.css', 'commercialisation/payment/static/css/wallet.css', 'framework/editor/static/css/editor.css'], 'state' => 'migrée'],
		'/ferme/{id}/amap/{amap}/contrats/{contract}/inscrire' => ['page' => 'commercialisation/amap/page/subscription.p.php', 'sheets' => ['commercialisation/amap/static/css/subscription.css', 'framework/editor/static/css/editor.css'], 'state' => 'migrée'],
		'/ferme/{id}/producteurs/{producer}/contrats/{contract}/inscrire' => ['page' => 'commercialisation/amap/page/subscription.p.php', 'sheets' => ['commercialisation/amap/static/css/subscription.css', 'framework/editor/static/css/editor.css'], 'state' => 'migrée'],
		'/ferme/{id}/amap/{amap}/souscriptions/{subscription}' => ['page' => 'commercialisation/amap/page/subscription.p.php', 'sheets' => ['commercialisation/amap/static/css/subscription.css', 'commercialisation/payment/static/css/wallet.css', 'framework/editor/static/css/editor.css'], 'state' => 'migrée'],
		'/ferme/{id}/producteurs/{producer}/souscriptions/{subscription}' => ['page' => 'commercialisation/amap/page/subscription.p.php', 'sheets' => ['commercialisation/amap/static/css/subscription.css', 'commercialisation/payment/static/css/wallet.css', 'framework/editor/static/css/editor.css'], 'state' => 'migrée'],
		'/amap/{id}/rappels/arreter' => ['page' => 'commercialisation/amap/page/subscription.p.php', 'sheets' => ['commercialisation/amap/static/css/membershipRequest.css'], 'state' => 'migrée'],
		'/ferme/{id}/cagnottes-adherents' => ['page' => 'commercialisation/amap/page/subscriptionPayment.p.php', 'sheets' => ['commercialisation/amap/static/css/subscription.css'], 'state' => 'migrée'],
		// Aucune feuille hors du gabarit : la réponse à une invitation ne pose que des composants du socle
		'/amap/{id}/partager' => ['page' => 'commercialisation/amap/page/subscriptionInvitation.p.php', 'sheets' => [], 'state' => 'migrée'],
		'/amap/{id}/permanences' => ['page' => 'commercialisation/amap/page/volunteer.p.php', 'sheets' => ['commercialisation/amap/static/css/duty.css', 'commercialisation/amap/static/css/volunteer.css'], 'state' => 'migrée'],
		'/ferme/{id}/producteurs/{producer}/contrats' => ['page' => 'commercialisation/amap/page/contract.p.php', 'sheets' => ['commercialisation/amap/static/css/contract.css'], 'state' => 'migrée'],
		'/ferme/{id}/amap/{amap}/contrats' => ['page' => 'commercialisation/amap/page/contract.p.php', 'sheets' => ['commercialisation/amap/static/css/contract.css'], 'state' => 'migrée'],
		'/ferme/{id}/amap/{amap}/retrait' => ['page' => 'commercialisation/amap/page/index.p.php', 'sheets' => ['commercialisation/amap/static/css/producer.css'], 'state' => 'migrée'],
		// Aucune feuille hors du gabarit : le logo de chaque AMAP passe par `MediaUi`, dont les feuilles sont celles du gabarit
		'/ferme/{id}/amap' => ['page' => 'commercialisation/amap/page/index.p.php', 'sheets' => [], 'state' => 'migrée'],
		'/ferme/{id}/configuration/fonctionnalites' => ['page' => 'commercialisation/amap/page/configuration.p.php', 'sheets' => ['base/structure/static/css/structure.css'], 'state' => 'migrée'],
		// Aucune feuille hors du gabarit : ce réglage ne pose que des rangs du socle
		'/ferme/{id}/configuration/formulaire' => ['page' => 'commercialisation/amap/page/configuration.p.php', 'sheets' => [], 'state' => 'migrée'],
		// Aucune feuille hors du gabarit : la page d'un collectif fermé tient en un bloc vide du socle
		'/amap/{id}/collectif-ferme' => ['page' => 'commercialisation/amap/page/home.p.php', 'sheets' => [], 'state' => 'migrée'],
		'/groupe/{id}' => ['page' => 'base/structure/page/community.p.php', 'sheets' => ['base/structure/static/css/structure.css', 'commercialisation/quotation/static/css/quotation.css', 'main/learning/static/css/learning.css'], 'state' => 'migrée'],
		'/groupe/{id}/membres' => ['page' => 'base/structure/page/community.p.php', 'sheets' => ['base/structure/static/css/invite.css'], 'state' => 'migrée'],
		'/groupe/{id}/fermes' => ['page' => 'base/structure/page/community.p.php', 'sheets' => ['base/structure/static/css/structure.css', 'production/map/static/css/cartography.css', 'production/map/static/css/mapbox.css'], 'state' => 'migrée'],
		'/groupe/{id}/fermes/gerer' => ['page' => 'base/structure/page/community.p.php', 'sheets' => [], 'state' => 'migrée'],
		'/groupe/{id}/fermes/ecole' => ['page' => 'base/structure/page/community.p.php', 'sheets' => ['base/structure/static/css/structure.css', 'base/structure/static/css/profile.css'], 'state' => 'migrée'],
		'/groupe/{id}/notifications' => ['page' => 'base/notification/page/notification.p.php', 'sheets' => [], 'state' => 'migrée'],
		// Les deux listes de factures électroniques ont la forme de la liste des factures de vente, au bureau comme au téléphone, et invoicing.css ne contredit plus le socle ; reste company.css, que la page charge au premier rendu (sonde du 30/11 sur la 7)
		'/{id}/facturation-electronique/achats/' => ['page' => 'accounting/invoicing/page/index.p.php', 'sheets' => ['accounting/invoicing/static/css/invoicing.css', 'accounting/company/static/css/company.css', 'commercialisation/payment/static/css/payment.css', 'base/structure/static/css/selector.css'], 'state' => 'à migrer'],
		'/{id}/facturation-electronique/ventes/' => ['page' => 'accounting/invoicing/page/index.p.php', 'sheets' => ['accounting/invoicing/static/css/invoicing.css', 'accounting/company/static/css/company.css', 'commercialisation/payment/static/css/payment.css', 'base/structure/static/css/selector.css'], 'state' => 'à migrer'],
		'/' => ['page' => 'main/main/page/index.p.php', 'sheets' => ['main/learning/static/css/learning.css'], 'state' => 'à migrer'],
		'/reseau/{fqn}' => ['page' => 'base/structure/page/communityAddress.p.php', 'sheets' => ['main/learning/static/css/learning.css'], 'state' => 'migrée'],
		'/reseau/{fqn}/formations' => ['page' => 'main/learning/page/public.p.php', 'sheets' => ['main/learning/static/css/learning.css'], 'state' => 'migrée'],
		'/reseau/{fqn}/formations/{date}' => ['page' => 'main/learning/page/public.p.php', 'sheets' => ['main/learning/static/css/learning.css', 'framework/editor/static/css/editor.css'], 'state' => 'à migrer'],
		'/reseau/{fqn}/faq' => ['page' => 'main/learning/page/public.p.php', 'sheets' => ['main/learning/static/css/learning.css', 'framework/editor/static/css/editor.css'], 'state' => 'à migrer'],
		'/reseau/{fqn}/inscription/{token}' => ['page' => 'main/learning/page/public.p.php', 'sheets' => ['main/learning/static/css/learning.css', 'framework/editor/static/css/editor.css'], 'state' => 'à migrer'],
		'/reseau/{fqn}/inscription/{token}/avis' => ['page' => 'main/learning/page/public.p.php', 'sheets' => ['main/learning/static/css/learning.css'], 'state' => 'migrée'],
		// La grille des prix est celle de /releves-de-prix/contribuer et seule l'étape des prix a été reprise pour le téléphone ; le gabarit du réseau charge aussi learning.css et design-bucolique.css, dont les règles ne tombent qu'avec les pages publiques des formations
		'/reseau/{fqn}/releves-de-prix/{hash}' => ['page' => 'commercialisation/quotation/page/response.p.php', 'sheets' => ['commercialisation/quotation/static/css/quotation.css', 'commercialisation/quotation/static/css/response.css', 'production/plant/static/css/plant.css', 'main/learning/static/css/learning.css'], 'state' => 'à migrer'],
		// L'appel à contribuer charge aussi main/main/static/css/public.css, le bandeau et les blocs publics, qui n'est pas une feuille de package
		'/releves-de-prix' => ['page' => 'commercialisation/quotation/page/public.p.php', 'sheets' => ['commercialisation/quotation/static/css/quotation.css', 'production/plant/static/css/plant.css'], 'state' => 'à migrer'],
		// Ses feuilles ne portent plus de règle contraire au socle, mais seule l'étape des prix a été reprise pour le téléphone : celles des filières, de la ferme et du compte restent à relever
		'/releves-de-prix/contribuer' => ['page' => 'commercialisation/quotation/page/contribute.p.php', 'sheets' => ['commercialisation/quotation/static/css/quotation.css', 'production/plant/static/css/plant.css'], 'state' => 'à migrer'],
		'/{id}/justificatifs' => ['page' => 'accounting/proof/page/index.p.php', 'sheets' => ['accounting/proof/static/css/proof.css', 'base/structure/static/css/selector.css'], 'state' => 'migrée'],
		'/{id}/banque/operations' => ['page' => 'accounting/bank/page/cashflow.p.php', 'sheets' => ['accounting/bank/static/css/cashflow.css', 'accounting/bank/static/css/annotation.css', 'accounting/company/static/css/company.css', 'accounting/journal/static/css/journal.css', 'accounting/journal/static/css/operation.css', 'accounting/journal/static/css/pattern.css', 'accounting/proof/static/css/proof.css', 'base/structure/static/css/selector.css'], 'state' => 'à migrer'],
		// La page d'une opération bancaire, ouverte par le rang de la liste le 2026-11-30, sur la forme de la page d'une facture
		'/{id}/banque/operation/{id}' => ['page' => 'accounting/bank/page/cashflow.p.php', 'sheets' => ['accounting/bank/static/css/cashflow.css', 'accounting/bank/static/css/annotation.css', 'accounting/proof/static/css/proof.css', 'base/structure/static/css/selector.css'], 'state' => 'à migrer'],
		'/preaccounting/reconciliate?structure={id}' => ['page' => 'accounting/preaccounting/page/reconciliate.p.php', 'sheets' => ['accounting/preaccounting/static/css/reconciliate.css', 'accounting/proof/static/css/proof.css', 'base/structure/static/css/selector.css', 'commercialisation/payment/static/css/payment.css', 'commercialisation/selling/static/css/sale.css'], 'state' => 'à migrer'],
		// La liste d'un import (SaleUi::getTableGroups()) sert ces quatre écrans ; company.css et account.css viennent du nom de compte de chaque écriture (AccountUi), que les achats et la banque chargent dès que leur liste a une ligne
		'/{id}/import/ventes' => ['page' => 'accounting/preaccounting/page/sale.p.php', 'sheets' => ['accounting/preaccounting/static/css/preaccounting.css', 'accounting/preaccounting/static/css/import.css', 'accounting/preaccounting/static/css/invoicing.css', 'accounting/company/static/css/company.css', 'accounting/account/static/css/account.css', 'base/structure/static/css/selector.css'], 'state' => 'à migrer'],
		'/{id}/import/importer' => ['page' => 'accounting/preaccounting/page/import.p.php', 'sheets' => ['accounting/preaccounting/static/css/preaccounting.css', 'accounting/preaccounting/static/css/import.css', 'accounting/preaccounting/static/css/invoicing.css', 'accounting/company/static/css/company.css', 'accounting/account/static/css/account.css', 'base/structure/static/css/selector.css'], 'state' => 'à migrer'],
		'/{id}/import/achats' => ['page' => 'accounting/preaccounting/page/purchase.p.php', 'sheets' => ['accounting/preaccounting/static/css/preaccounting.css', 'accounting/preaccounting/static/css/import.css', 'accounting/preaccounting/static/css/invoicing.css', 'accounting/company/static/css/company.css', 'accounting/account/static/css/account.css', 'base/structure/static/css/selector.css'], 'state' => 'à migrer'],
		'/{id}/import/banque' => ['page' => 'accounting/preaccounting/page/bank.p.php', 'sheets' => ['accounting/preaccounting/static/css/preaccounting.css', 'accounting/preaccounting/static/css/import.css', 'accounting/preaccounting/static/css/invoicing.css', 'accounting/company/static/css/company.css', 'accounting/account/static/css/account.css', 'base/structure/static/css/selector.css'], 'state' => 'à migrer'],
		// La fiche d'un client, servie dans le gabarit de la ferme sans que son adresse le dise : notification.css, entry.css et tool.css, que ce gabarit charge, sont déclarées ici
		'/client/{id}' => ['page' => 'commercialisation/selling/page/customer.p.php', 'sheets' => ['commercialisation/selling/static/css/customer.css', 'commercialisation/selling/static/css/sale.css', 'base/product/static/css/priceInitial.css', 'base/mail/static/css/contact.css', 'base/structure/static/css/selector.css', 'base/notification/static/css/notification.css', 'base/entry/static/css/entry.css', 'base/structure/static/css/tool.css'], 'state' => 'à migrer'],
	];

	/**
	 * Les classes que le dépôt retire ou bascule, lues à `init()`.
	 *
	 * @var array<string, string[]>
	 */
	private array $states = [];

	public function init() {

		$sheets = [];

		foreach(self::SOCLE as $file) {
			$sheets[$file] = file_get_contents(\dev\SentinelLib::getRoot().'/'.$file);
		}

		$this->states = self::readStates(self::getStateSources());

		$socle = self::readSocle($sheets, $this->states);

		foreach(\dev\SentinelLib::getFiles('.css') as $file => $path) {

			if(self::isPackageSheet($file)) {
				$this->addFound(self::RULE, $file, self::findContradictions(file_get_contents($path), $socle));
			}

		}

	}

	public static function isPackageSheet(string $file): bool {

		return (
			str_contains($file, '/static/css/') and
			str_contains($file, '/font-') === FALSE and
			preg_match('#^(main/main|framework/util)/static/css/#', $file) === 0
		);

	}

	/**
	 * Ce que le socle pose, et les classes qu'il nomme.
	 *
	 * `properties` réunit tout ce que le socle pose sur un sujet, pseudo-élément et bornes confondus :
	 * `PackageSubjectSentinel` n'y lit que les éléments que le socle stylise. `subjects` sépare ce que
	 * la confrontation doit séparer : par sujet et pseudo-élément (`.util-table-row::before`), puis
	 * par bornes, ce qui est posé, les classes d'état mises à part (`conditions`).
	 *
	 * @param array<string, string> $sheets
	 * @param array<string, string[]> $states les classes basculées par un script (`readStates()`)
	 * @return array{properties: array<string, array<string, array<string, true>>>, subjects: array<string, array<string, array{bounds: string[], conditions: string[], properties: array<string, array<string, true>>}>>, classes: array<string, true>}
	 */
	public static function readSocle(array $sheets, array $states = []): array {

		$properties = [];
		$subjects = [];
		$classes = [];

		foreach($sheets as $css) {

			foreach(\dev\CssLib::parseRules($css) as $rule) {

				foreach($rule['selectors'] as $selector) {

					preg_match_all('/\.([A-Za-z0-9_-]+)/', $selector, $matches);

					foreach($matches[1] as $class) {
						$classes[$class] = TRUE;
					}

					foreach(self::getTermTargets($selector) as [$term, $target]) {

						$pseudoElement = self::getPseudoElement($term);
						$classesBound = self::getBounds($term, $target);
						$conditions = array_values(array_filter($classesBound, fn(string $bound) => array_key_exists(substr($bound, 1), $states)));
						$bounds = array_values(array_diff($classesBound, $conditions));
						$key = implode(' ', $classesBound);

						$subjects[$target.$pseudoElement][$key] ??= ['bounds' => $bounds, 'conditions' => $conditions, 'properties' => []];

						foreach($rule['declarations'] as [$property, $value]) {
							$properties[$target][$property][$value] = TRUE;
							$subjects[$target.$pseudoElement][$key]['properties'][$property][$value] = TRUE;
						}

					}

				}

			}

		}

		return ['properties' => $properties, 'subjects' => $subjects, 'classes' => $classes];

	}

	/**
	 * Les lignes des règles qui contredisent le socle, une par sélecteur déplié.
	 *
	 * @param array{properties: array<string, array<string, array<string, true>>>, subjects: array<string, array<string, array{bounds: string[], conditions: string[], properties: array<string, array<string, true>>}>>, classes: array<string, true>} $socle
	 * @return int[]
	 */
	public static function findContradictions(string $css, array $socle): array {

		$found = [];

		foreach(\dev\CssLib::parseRules($css) as $rule) {

			foreach($rule['selectors'] as $selector) {

				$targets = array_filter(
					self::getTargets(self::getSubject($selector)),
					fn(string $target) => str_starts_with($target, '.') ?
						self::isComponent(substr($target, 1), $socle['classes']) :
						isset($socle['properties'][$target])
				);

				if($targets === []) {
					continue;
				}

				$excluded = self::getExcluded($selector);

				// Par sujet, ce que posent les règles du socle qui s'appliquent ici : une valeur posée sous une variante que la feuille ne nomme pas ne l'excuse pas
				$applied = [];

				foreach(self::getTermTargets($selector) as [$term, $target]) {

					if(in_array($target, $targets, TRUE) === FALSE) {
						continue;
					}

					$bounds = self::getBounds($term, $target);

					foreach($socle['subjects'][$target.self::getPseudoElement($term)] ?? [] as $entry) {

						if(
							array_diff($entry['bounds'], $bounds) !== [] or
							array_intersect($entry['conditions'], $excluded) !== []
						) {
							continue;
						}

						foreach($entry['properties'] as $property => $values) {
							foreach(array_keys($values) as $value) {
								foreach(self::getFallbacks($value) as $fallback) {
									$applied[$target][$property][$fallback] = TRUE;
								}
							}
						}

					}

				}

				foreach($rule['declarations'] as [$property, $value, $line]) {

					if(str_starts_with($property, '--')) {
						continue;
					}

					$posed = array_filter($applied, fn(array $poses) => isset($poses[$property]));
					$taken = array_filter(array_keys($posed), fn(string $target) => isset($applied[$target][$property][$value]));

					if($posed !== [] and $taken === []) {
						$found[] = $line;
						break;
					}

				}

			}

		}

		return $found;

	}

	/**
	 * Une valeur du socle et les replis qu'elle porte derrière un jeton de `SOCLE_TOKENS` :
	 * `var(--table-open-radius, var(--radius))` rend aussi `var(--radius)`. Hors de la table qui s'ouvre, le socle
	 * dessine ce repli, et une feuille qui l'écrit le redit au lieu de le contredire. Un jeton qu'un thème ou une
	 * feuille de package peut poser (`--secondary-on-light`) n'a pas de repli sûr : sa valeur ne compte pas.
	 *
	 * @return string[]
	 */
	public static function getFallbacks(string $value): array {

		$values = [$value];

		while(
			preg_match('/^var\(\s*(--[A-Za-z0-9_-]+)\s*,\s*(.+)\)$/s', $value, $match) and
			in_array($match[1], self::SOCLE_TOKENS, TRUE)
		) {

			// Le repli s'arrête à la parenthèse qui ferme le var() : `var(--a, 1px) var(--b, 2px)` n'en a pas
			$depth = 0;

			foreach(str_split($match[2]) as $character) {

				$depth += match($character) {
					'(' => 1,
					')' => -1,
					default => 0
				};

				if($depth < 0) {
					return $values;
				}

			}

			$value = trim($match[2]);
			$values[] = $value;

		}

		return $values;

	}

	/**
	 * Le pseudo-élément du sujet d'un sélecteur, en deux-points doubles, ou une chaîne vide.
	 */
	public static function getPseudoElement(string $selector): string {

		$compounds = preg_split('/\s*[>+~]\s*|\s+/', trim(self::removeArguments($selector)));

		if(preg_match('/::?(before|after|first-line|first-letter)\b|::([a-z-]+)/', end($compounds), $match) === 1) {
			return '::'.(($match[1] ?? '') !== '' ? $match[1] : $match[2]);
		}

		return '';

	}

	/**
	 * Les bornes d'un sujet, triées : les classes du sélecteur qui restreignent les éléments que la
	 * règle atteint, hors des arguments d'une pseudo-classe fonctionnelle.
	 *
	 * Ne bornent pas le sujet `.x` : `.x` lui-même ; une classe dont le nom préfixe le sien, qui est
	 * son composant et l'entoure toujours (`.util-table` pour `.util-table-row`) ; une classe de
	 * `CONTAINERS`. Une classe composée avec `.x` ne le borne pas non plus quand elle est de sa famille
	 * sans prolonger son nom (`.util-table-row` et `.util-table-break`, `.tabs-item` et `.tabs-sm`) :
	 * rien dans les noms ne dit laquelle des deux est la base, donc aucune ne borne l'autre, ce qui
	 * compte de trop plutôt que de taire. Une composée qui prolonge le nom (`.btn-panel` pour `.btn`)
	 * ou vient d'un autre composant (`.util-omnibox-action` pour `.btn`) en est une variante, et borne.
	 * Les classes d'état (`readStates()`) sont rendues ici comme les autres, et triées à la lecture du
	 * socle.
	 *
	 * @return string[]
	 */
	public static function getBounds(string $selector, string $target): array {

		$selector = self::removeArguments(self::unwrapSingle($selector));

		preg_match_all('/\.([A-Za-z0-9_-]+)/', $selector, $matches);
		preg_match_all('/\.([A-Za-z0-9_-]+)/', self::getSubject($selector), $compound);

		$bounds = [];

		foreach(array_unique($matches[1]) as $class) {

			$bound = '.'.$class;

			if(
				$bound === $target or
				str_starts_with($target, $bound.'-') or
				array_key_exists($class, self::CONTAINERS) or
				(
					in_array($class, $compound[1], TRUE) and
					str_starts_with($bound, $target.'-') === FALSE and
					self::getFamily($bound) === self::getFamily($target)
				)
			) {
				continue;
			}

			$bounds[] = $bound;

		}

		sort($bounds);

		return $bounds;

	}

	/**
	 * Le composant d'une classe : ses deux premiers segments pour une classe `util-*`
	 * (`.util-table`), son premier sinon (`.btn`). Un élément est sa propre famille.
	 */
	public static function getFamily(string $target): string {

		$segments = explode('-', $target);

		return implode('-', array_slice($segments, 0, $segments[0] === '.util' ? 2 : 1));

	}

	/**
	 * Les sources suivies par git qui changent les classes d'un élément dans le navigateur
	 * (`isStateSource()`).
	 *
	 * @return array<string, string>
	 */
	public static function getStateSources(): array {

		$sources = [];

		foreach(\dev\SentinelLib::getFiles('.js') + \dev\SentinelLib::getFiles('.php') as $file => $path) {

			if(self::isStateSource($file)) {
				$sources[$file] = file_get_contents($path);
			}

		}

		return $sources;

	}

	/**
	 * Une source qui change les classes d'un élément dans le navigateur : un script, hors des
	 * bibliothèques tierces de `static/lib/` ; une vue, dont les instructions ajax
	 * (`$t->qs(…)->removeClass(…)`, `framework/core/Instruction.php`) s'appliquent dans le navigateur ;
	 * une UI, dont les `onclick` écrits au rendu basculent une classe
	 * (`this.closest("tbody").classList.toggle("tbody-group-open")`, `accounting/loan/ui/Loan.u.php`).
	 */
	public static function isStateSource(string $file): bool {

		return (
			(str_ends_with($file, '.js') and str_contains($file, '/static/lib/') === FALSE) or
			(str_ends_with($file, '.php') and (str_contains($file, '/view/') or str_ends_with($file, '.u.php')))
		);

	}

	/**
	 * Les classes qu'une source retire ou bascule, nommées en toutes lettres, avec les fichiers qui le
	 * font : `classList.remove()`, `classList.replace()`, le premier argument de `classList.toggle()` et
	 * de `toggleClass()` (`framework/util/static/js/lime.js`), et `->removeClass()` d'une instruction
	 * ajax. `classList.add()` et `->addClass()` seuls ne font pas un état.
	 *
	 * @param array<string, string> $sources
	 * @return array<string, string[]>
	 */
	public static function readStates(array $sources): array {

		$states = [];

		foreach($sources as $file => $code) {

			preg_match_all('/classList\.(?:remove|replace)\(([^()]*)\)/', $code, $calls);
			preg_match_all('/([\'"])([A-Za-z0-9_-]+)\1/', implode(' ', $calls[1]), $classesRemoved);
			preg_match_all('/(?:classList\.toggle|\.toggleClass|->removeClass)\(\s*([\'"])([A-Za-z0-9_-]+)\1/', $code, $classesToggled);

			foreach(array_merge($classesRemoved[2], $classesToggled[2]) as $class) {
				$states[$class][$file] = $file;
			}

		}

		ksort($states);

		return array_map(fn(array $files) => array_values($files), $states);

	}

	/**
	 * Les classes qu'un sélecteur écarte par `:not()`, préfixées de leur point.
	 *
	 * @return string[]
	 */
	public static function getExcluded(string $selector): array {

		preg_match_all('/:not\(([^()]*)\)/', $selector, $arguments);
		preg_match_all('/\.([A-Za-z0-9_-]+)/', implode(' ', $arguments[1]), $matches);

		return array_values(array_unique(array_map(fn(string $class) => '.'.$class, $matches[1])));

	}

	/**
	 * Le sélecteur sans les arguments de ses pseudo-classes fonctionnelles : `:not(.btn-link)` ne borne
	 * rien, il exclut, et `:is()` ou `:has()` ne disent pas lequel de leurs termes est présent.
	 */
	public static function removeArguments(string $selector): string {

		do {
			$selector = preg_replace('/\(([^()]*)\)/', '', $selector, -1, $count);
		} while($count > 0);

		return $selector;

	}

	/**
	 * Le sélecteur où chaque `:is()` ou `:where()` à un seul argument est remplacé par cet argument :
	 * `:where(table.util-table-stack-same-size) > tbody > tr:where(.tr-title) > td` atteint les
	 * mêmes cellules que le même sélecteur sans `:where()`, qui n'en change que la spécificité. Un
	 * argument à plusieurs termes (`:is(thead, tbody)`) ne dit pas lequel est présent, et reste.
	 */
	public static function unwrapSingle(string $selector): string {

		do {
			$selector = preg_replace('/:(?:is|where)\(([^(),]*)\)/', '$1', $selector, -1, $count);
		} while($count > 0);

		return $selector;

	}

	/**
	 * Les sujets d'un sélecteur, chacun avec le terme de son composé sujet qui le porte (`expandSubject()`) :
	 * le sujet `a` de `.x :where(.btn, a:where(.util-quick))` vient avec `.x a.util-quick`, dont la classe le
	 * borne. Sans cela, `removeArguments()` efface avec le `:where()` tout ce qui borne ses termes, et la règle
	 * se lit comme posée sur tout lien. Les sujets restent ceux que `getSubject()` lit sur le sélecteur
	 * entier (l'angle mort en est déclaré en tête), et un sujet qu'aucun terme ne porte vient avec le
	 * sélecteur entier.
	 *
	 * @return array<int, array{0: string, 1: string}>
	 */
	public static function getTermTargets(string $selector): array {

		$targets = self::getTargets(self::getSubject($selector));
		$pairs = [];
		$carried = [];

		foreach(self::expandSubject($selector) as $term) {

			// getSubject() ne suit pas les parenthèses imbriquées : table:has(> :is(thead, tbody) > tr) se lirait tr
			foreach(array_intersect(self::getTargets(self::getSubject(self::removeArguments($term))), $targets) as $target) {
				$pairs[] = [$term, $target];
				$carried[$target] = TRUE;
			}

		}

		foreach($targets as $target) {

			if(isset($carried[$target]) === FALSE) {
				$pairs[] = [$selector, $target];
			}

		}

		return $pairs;

	}

	/**
	 * Le sélecteur déplié sur chaque terme d'un `:is()` ou d'un `:where()` de son composé sujet :
	 * `.x :where(.btn, a:where(.util-quick))` donne `.x .btn` et `.x a.util-quick`. Un `:is()` ou un `:where()`
	 * à un seul terme se déroule avant (`unwrapSingle()`), et un terme qui en porte un autre à plusieurs termes
	 * se déplie à son tour. Un terme qui nomme un élément le met devant les classes du composé
	 * (`.y:is(a, b)` donne `a.y` et `b.y`). Hors du sujet, rien ne se déplie : `:is(thead, tbody) td` reste
	 * un seul sélecteur, comme une liste dont un terme ne s'écrit pas dans le composé : un terme qui porte
	 * un combinateur (`label:where(input:checked ~ *)`), ou un élément sur un composé qui en nomme déjà un.
	 *
	 * @return string[]
	 */
	public static function expandSubject(string $selector): array {

		$selector = trim(self::unwrapSingle($selector));

		// Le composé sujet commence après le dernier combinateur écrit hors des parenthèses et des crochets
		$depth = 0;
		$start = 0;
		$open = NULL;

		foreach(str_split($selector) as $position => $character) {

			if($character === '(' or $character === '[') {

				if($depth === 0 and $character === '(' and preg_match('/:(?:is|where)$/', substr($selector, $start, $position - $start)) === 1) {
					$open ??= $position;
				}

				$depth++;

			} else if($character === ')' or $character === ']') {
				$depth--;
			} else if($depth === 0 and in_array($character, [' ', '>', '+', '~'], TRUE)) {
				$start = $position + 1;
				$open = NULL;
			}

		}

		if($open === NULL) {
			return [$selector];
		}

		// Les termes de la pseudo-classe, séparés par les virgules de son premier niveau
		$terms = [''];
		$depth = 0;
		$close = $open;

		foreach(str_split(substr($selector, $open + 1)) as $offset => $character) {

			$depth += match($character) {
				'(', '[' => 1,
				')', ']' => -1,
				default => 0
			};

			if($depth < 0) {
				$close = $open + 1 + $offset;
				break;
			}

			if($depth === 0 and $character === ',') {
				$terms[] = '';
			} else {
				$terms[array_key_last($terms)] .= $character;
			}

		}

		$before = substr($selector, 0, $start);
		$compound = substr($selector, $start, strrpos(substr($selector, 0, $open), ':') - $start);
		$after = substr($selector, $close + 1);

		$selectors = [];

		foreach($terms as $term) {

			$term = trim($term);
			$named = (preg_match('/^([a-z][a-z0-9]*)(.*)$/s', $term, $element) === 1);

			if(preg_match('/[\s>+~]/', self::removeArguments($term)) === 1 or ($named and preg_match('/^[a-z]/', $compound) === 1)) {
				return [$selector];
			}

			if($named) {
				$written = $element[1].$compound.$element[2];
			} else {
				$written = $compound.$term;
			}

			// Le terme, comme le reste du composé, peut porter à son tour un :is() ou un :where() à plusieurs termes
			array_push($selectors, ...self::expandSubject($before.$written.$after));

		}

		return $selectors;

	}

	/**
	 * Le composé le plus à droite d'un sélecteur, sans ses pseudo-éléments ni les pseudo-classes qui
	 * ne changent pas son sujet.
	 */
	public static function getSubject(string $selector): string {

		$selector = preg_replace_callback(
			'/::?[a-z-]+(\([^)]*\))?/',
			fn(array $match) => (str_starts_with($match[0], '::') or in_array(explode('(', $match[0])[0], self::PSEUDO_IGNORED, TRUE)) ? '' : $match[0],
			$selector
		);

		$compounds = preg_split('/\s*[>+~]\s*|\s+/', trim($selector));

		return end($compounds);

	}

	/**
	 * L'élément et les classes d'un composé, chaque classe préfixée de son point.
	 *
	 * @return string[]
	 */
	public static function getTargets(string $compound): array {

		$targets = [];

		if(preg_match('/^([a-z][a-z0-9]*)/', $compound, $element) === 1 and in_array($element[1], self::ELEMENTS, TRUE)) {
			$targets[] = $element[1];
		}

		preg_match_all('/\.([A-Za-z0-9_-]+)/', $compound, $classes);

		foreach($classes[1] as $class) {
			$targets[] = '.'.$class;
		}

		return array_values(array_unique($targets));

	}

	/**
	 * @param array<string, true> $classes
	 */
	public static function isComponent(string $class, array $classes): bool {

		if(isset($classes[$class]) === FALSE) {
			return FALSE;
		}

		foreach(self::COMPONENT_PREFIXES as $prefix) {

			if(str_starts_with($class, $prefix)) {
				return TRUE;
			}

		}

		return FALSE;

	}

	/**
	 * Le gabarit d'une page, tiré de son adresse. `/ferme/{id}/` sert la ferme et l'AMAP, que seule la
	 * page distingue : une page du package `amap` sous `/ferme/{id}/` est un écran de l'AMAP, comme
	 * `/amap/` et `/adherent/`, sauf `/ferme/{id}/amap`, le côté de la ferme qui livre.
	 */
	public static function getTemplate(string $route, string $page): string {

		if(preg_match('#^/(groupe|formation)/#', $route) === 1) {
			return 'groupe';
		} else if(preg_match('#^/ferme/\{id\}/amap(/|$)#', $route) === 1 or str_starts_with($route, '/website/manage')) {
			return 'ferme';
		} else if(preg_match('#^/(amap|adherent)/#', $route) === 1 or (str_starts_with($route, '/ferme/') and str_starts_with($page, 'commercialisation/amap/'))) {
			return 'amap';
		} else if(str_starts_with($route, '/ferme/') or str_starts_with($route, '/{id}/') or str_contains($route, '?structure={id}')) {
			// La comptabilité d'une structure est servie sous `/{id}/`, ou par une page qui reçoit sa structure en
			// paramètre (`/preaccounting/reconciliate`), dans le gabarit de la ferme
			return 'ferme';
		} else {
			return 'connecté';
		}

	}

	/**
	 * Les feuilles que chaque adresse de `PAGES` déclare, gabarit compris : ce que la sonde
	 * `.claude/recette/sheets.js` compare aux feuilles que la page charge.
	 *
	 * @return array<string, string[]>
	 */
	public static function getExpected(): array {

		$expected = [];

		foreach(self::PAGES as $route => ['page' => $page, 'sheets' => $sheets]) {
			$expected[$route] = array_values(array_unique([...self::TEMPLATES[self::getTemplate($route, $page)], ...$sheets]));
		}

		return $expected;

	}

	/**
	 * Les écarts de la liste des pages : une page ou une feuille que git ne suit pas, une feuille qui
	 * n'est pas de package ou que son gabarit charge déjà, un état inconnu, une page migrée dont une
	 * feuille reste déclarée.
	 *
	 * @param array<string, true>|null $tracked les chemins suivis par git, NULL quand git ne répond pas
	 * @return string[]
	 */
	public static function checkPages(array $pages, array $declared, ?array $tracked): array {

		$errors = [];

		foreach($pages as $route => ['page' => $page, 'sheets' => $sheets, 'state' => $state]) {

			if($tracked !== NULL and isset($tracked[$page]) === FALSE) {
				$errors[] = $route.' : la page '.$page.' n\'est pas suivie par git';
			}

			if(in_array($state, self::STATES, TRUE) === FALSE) {
				$errors[] = $route.' : état « '.$state.' » inconnu, écrire '.implode(' ou ', array_map(fn(string $state) => '« '.$state.' »', self::STATES));
			}

			$template = self::TEMPLATES[self::getTemplate($route, $page)];

			// Sans feuille, rien ne contredit le socle : « migrée » se prouve alors par la contre-recette de migrer-mobile, pas ici. Les feuilles du gabarit n'y entrent pas : partagées par toutes les pages du gabarit, elles tombent à zéro par leur propre lot, qu'aucune migration de page ne porte
			foreach($sheets as $sheet) {

				if(in_array($sheet, $template, TRUE)) {
					$errors[] = $route.' : '.$sheet.' est une feuille de son gabarit (TEMPLATES), la retirer de l\'entrée';
				} else if(self::isPackageSheet($sheet) === FALSE) {
					$errors[] = $route.' : '.$sheet.' n\'est pas une feuille de package';
				} else if($tracked !== NULL and isset($tracked[$sheet]) === FALSE) {
					$errors[] = $route.' : la feuille '.$sheet.' n\'est pas suivie par git';
				} else if($state === 'migrée' and ($declared[$sheet] ?? 0) > 0) {
					$errors[] = $route.' : migrée alors que '.$sheet.' porte encore '.$declared[$sheet].' règle(s) déclarée(s), la ramener à zéro ou laisser la page « à migrer »';
				}

			}

		}

		return $errors;

	}

	public function testDetectors(): void {

		$socle = self::readSocle([
			'socle.css' => <<<'CSS'
				.btn { padding: 0.5rem; color: var(--ink); }
				table td { padding: 0.25rem; }
				h2 { font-size: 1.5rem; }
				.btn-group { display: flex; }
				.mb-1 { margin-bottom: 0.25rem; }
				.btn-primary { --btn-padding: 0.5rem; }
				CSS,
		]);

		$css = <<<'CSS'
			.a .btn { color: red; }
			.b .btn { padding: 0.5rem !important; }
			.c .btn { border: 0; }
			.d p, .d td.mine { padding: 1rem; }
			.e .btn-primary { --btn-padding: 1rem; }
			.f .mb-1 { margin-bottom: 1rem; }
			.g {
				.btn:hover {
					@media (max-width: 767px) {
						border: 0;
						padding: 2rem;
					}
				}
			}
			.h h2, .h .btn-group,
			.h .mine {
				font-size: 1rem;
				display: block;
			}
			.i td::before { padding: 0; }
			CSS;

		$this->assertEquals([1, 4, 11, 17, 18], self::findContradictions($css, $socle));

		// Un jeton de la table qui s'ouvre a son repli pour valeur partout ailleurs : écrire ce repli redit le socle, une autre valeur le contredit ; un jeton de thème, qu'un package pose (shop.css), n'excuse pas son repli
		$socle = self::readSocle([
			'socle.css' => <<<'CSS'
				table td { border-radius: var(--table-open-radius, var(--radius)); }
				a { color: var(--secondary-on-light, var(--secondary)); }
				CSS,
		]);

		$css = <<<'CSS'
			.a td { border-radius: var(--radius); }
			.b td { border-radius: var(--space-xs); }
			.c a { color: var(--secondary); }
			CSS;

		$this->assertEquals([2, 3], self::findContradictions($css, $socle));
		$this->assertEquals(['var(--table-open-radius, var(--table-open-top-head, 1px))', 'var(--table-open-top-head, 1px)', '1px'], self::getFallbacks('var(--table-open-radius, var(--table-open-top-head, 1px))'));
		$this->assertEquals(['var(--table-open-radius, 1px) var(--table-open-top-head, 2px)'], self::getFallbacks('var(--table-open-radius, 1px) var(--table-open-top-head, 2px)'));

		// Une variante écrite dans un :where() à un seul terme borne comme écrite à nu ; un :is() à plusieurs termes ne borne pas
		$socle = self::readSocle([
			'socle.css' => <<<'CSS'
				table td { vertical-align: baseline; }
				:where(table.util-table-stack-same-size) > tbody > tr:where(.tr-title) > td { vertical-align: top; }
				:is(.util-table-stack-same-size, .util-list-cards) td { padding: 0; }
				CSS,
		]);

		$css = <<<'CSS'
			.a td { vertical-align: top; }
			.b td { padding: 1rem; }
			.c .util-table-stack-same-size .tr-title td { vertical-align: top; }
			CSS;

		$this->assertEquals([1, 2], self::findContradictions($css, $socle));

		// Un terme du :where() sujet borne le sien : la valeur que la liste ne pose que sur a:where(.x) n'excuse pas une
		// feuille qui retouche un a nu, et ne se confronte qu'à celle qui nomme .x
		$socle = self::readSocle([
			'socle.css' => <<<'CSS'
				a { position: static; }
				:where(tr, .util-table-row) :where(.btn:not(.btn-readonly), button, a:where(.x):not([href])) { position: relative; z-index: auto; }
				CSS,
		]);

		$css = <<<'CSS'
			.a a { position: relative; }
			.b a { z-index: 1; }
			.c a.x { position: relative; }
			.d a.x { z-index: 1; }
			CSS;

		$this->assertEquals([1, 4], self::findContradictions($css, $socle));
		$this->assertEquals(['.y .btn', '.y a.x:not([href])', 'a.z', 'b.z'], array_merge(self::expandSubject('.y :where(.btn, a:where(.x):not([href]))'), self::expandSubject('.z:is(a, b)')));
		$this->assertEquals([':is(thead, tbody) td', 'label:where(input:checked ~ *, .x)', 'td:is(a, .x)'], array_merge(self::expandSubject(':is(thead, tbody) td'), self::expandSubject('label:where(input:checked ~ *, .x)'), self::expandSubject('td:is(a, .x)')));

		// Une règle du socle bornée par une variante ou portée par un pseudo-élément ne se confronte qu'à ce qui vise le même élément
		$socle = self::readSocle([
			'socle.css' => <<<'CSS'
				td { padding: 0.25rem; }
				.util-table-row { display: flex; }
				.util-table-stack-compact > .util-table-row::before { content: ""; }
				.util-table-stack-line > .util-table-row { padding: 0.5rem; }
				.util-presentation-row > dt { font-weight: bold; }
				.util-presentation-row a.btn { background: none; }
				.btn:not(.btn-link) { margin: 0; }
				.util-table-head::after { content: ""; }
				CSS,
		]);

		$css = <<<'CSS'
			.a .util-table-row:hover::after { content: none; }
			.b .util-table-row { padding: 1rem; }
			.c dt { font-weight: normal; }
			.d a, .d .btn { background: red; }
			.e td::before { padding: 0; }
			.f .util-table-row { display: grid; }
			.util-table-stack-line .g > .util-table-row { padding: 1rem; }
			.util-table-stack-compact .h > .util-table-row:before { content: "-"; }
			.util-presentation-row .i a.btn { background: red; }
			.j .btn { margin: 1rem; }
			.k .util-table-head:after { content: none; }
			.util-table-stack-line .l > .util-table-row { padding: 0.5rem; }
			CSS;

		$this->assertEquals([6, 7, 8, 9, 10, 11], self::findContradictions($css, $socle));

		// Une classe d'état ou un conteneur toujours présent ne borne pas, une feuille qui écarte l'état par :not() n'est pas atteinte ; une classe qu'aucun script ne retire borne, quel que soit son nom
		$socle = self::readSocle([
			'socle.css' => <<<'CSS'
				.dropdown-list.dropdown-list-open { min-width: 66vw; }
				.util-bellows-item.util-bellows-open > .util-bellows-band { flex-basis: auto; }
				div.form-group > label.form-control-label { margin-bottom: 0.25rem; }
				.util-seed-features-open ul li { gap: 0.5rem; }
				.util-day.is-warning { background-color: orange; }
				CSS,
		], ['dropdown-list-open' => ['lime.js'], 'util-bellows-open' => ['bellows.js']]);

		$css = <<<'CSS'
			.a .dropdown-list { min-width: 0; }
			.b .util-bellows-item:not(.util-bellows-open) > .util-bellows-band { flex-basis: 100%; }
			.c .form-control-label { margin-bottom: 0; }
			.d .util-bellows-item > .util-bellows-band { flex-basis: 100%; }
			.e li { gap: 0; }
			.f .util-day { background-color: green; }
			CSS;

		$this->assertEquals([1, 3, 4], self::findContradictions($css, $socle));

		// La valeur d'une variante n'excuse que la feuille qui la nomme ; celle d'un état excuse toute feuille qui ne l'écarte pas
		$socle = self::readSocle([
			'socle.css' => <<<'CSS'
				.util-table-row { padding: 0; }
				.util-table-stack-line > .util-table-row { padding: 0.5rem; }
				.btn { background: white; color: black; }
				.util-presentation-row a.btn { background: none; }
				.btn.btn-selected { color: blue; }
				.util-figure { color: black; }
				.util-figure.util-figure-selected { color: green; }
				CSS,
		], ['btn-selected' => ['test.js']]);

		$css = <<<'CSS'
			.a .util-table-row { padding: 0.5rem; }
			.util-table-stack-line .b > .util-table-row { padding: 0.5rem; }
			.c .btn { background: none; }
			.util-presentation-row .d a.btn { background: none; }
			.e .btn { color: blue; }
			.f .btn:not(.btn-selected) { color: blue; }
			.g .util-figure { color: green; }
			.h .util-figure.util-figure-selected { color: green; }
			CSS;

		$this->assertEquals([1, 3, 6, 7], self::findContradictions($css, $socle));

		// Une classe du socle qu'un script retire ou bascule est un état : elle ne borne plus, et la feuille qui ne l'écarte pas la contredit
		$socle = self::readSocle([
			'socle.css' => <<<'CSS'
				.field-switch.field-switch-on .field-switch-circle { transform: translateX(1rem); }
				.util-deck-picked > .util-deck-item { padding: 0; }
				CSS,
		], ['field-switch-on' => ['lime.js']]);

		$css = <<<'CSS'
			.a .field-switch-circle { transform: none; }
			.b .util-deck-item { padding: 1rem; }
			.c .field-switch:not(.field-switch-on) .field-switch-circle { transform: none; }
			CSS;

		$this->assertEquals([1], self::findContradictions($css, $socle));

		// Le parcours de mise en route est un composant : une feuille qui aplatit son panneau le contredit
		$socle = self::readSocle([
			'socle.css' => <<<'CSS'
				.onboarding-panel { display: grid; }
				.onboarding-step { order: 0; }
				CSS,
		]);

		$css = <<<'CSS'
			.a > .onboarding-panel { display: contents; }
			.b .onboarding-step { order: 1; }
			.c .onboarding-panel { display: grid; }
			CSS;

		$this->assertEquals([1, 2], self::findContradictions($css, $socle));

		// La racine d'un composant compte comme ses parties, et les graphiques, les lignes cochées, la rangée mise en avant et l'annotation sont des composants, et `asset-icon`, hors du compte, n'en est pas un
		$socle = self::readSocle([
			'socle.css' => <<<'CSS'
				.onboarding { gap: 1rem; }
				.analyze-pie { width: 10rem; }
				.batch-item { color: var(--ink); }
				.row-highlight { font-weight: bold; }
				.annotation { font-size: 0.9rem; }
				.asset-icon { width: 1em; }
				CSS,
		]);

		$css = <<<'CSS'
			.a > .onboarding { gap: 0; }
			.b .analyze-pie { width: 100%; }
			.c .batch-item { color: red; }
			.d .row-highlight { font-weight: normal; }
			.e .annotation { font-size: 1rem; }
			.f .asset-icon { width: 2em; }
			CSS;

		$this->assertEquals([1, 2, 3, 4, 5], self::findContradictions($css, $socle));

		$sheets = [];

		foreach(self::SOCLE as $file) {
			$sheets[$file] = file_get_contents(\dev\SentinelLib::getRoot().'/'.$file);
		}

		$classes = self::readSocle($sheets)['classes'];

		foreach([
			'onboarding' => 'main/main/static/css/onboarding.css',
			'onboarding-panel' => 'main/main/static/css/onboarding.css',
			'analyze-pie' => 'main/main/static/css/chart.css',
			'util-steps-step' => 'framework/util/static/css/steps.css',
			'batch-item' => 'framework/util/static/css/batch.css',
			'row-highlight' => 'main/main/static/css/reboot.css',
			'annotation' => 'main/main/static/css/reboot.css',
			'util-flash' => 'main/main/static/css/juiciness.css',
		] as $class => $sheet) {
			$this->assertTrue(self::isComponent($class, $classes), $class.' n\'est plus lue comme un composant du socle : garder '.$sheet.' dans SOCLE et le préfixe de la classe dans COMPONENT_PREFIXES');
		}

		// Ce qu'une source retire ou bascule en toutes lettres, et rien de ce qu'elle ne fait qu'ajouter ou nomme par un calcul
		$states = self::readStates([
			'a.js' => <<<'JS'
				node.classList.remove('util-a-removed', "util-b-removed");
				node.classList.replace('util-c-from', 'util-c-to');
				node.classList.toggle('util-d-toggled', mode === 'util-e-compared');
				node.toggleClass('util-f-toggled');
				node.classList.add('util-g-added');
				node.classList.toggle(`util-h-${name}`);
				node.classList.remove(name);
				JS,
			'b.v.php' => <<<'PHP'
				$t->qs('#x')->removeClass('util-i-removed');
				$t->qs('#x')->addClass('util-j-added');
				PHP,
			'c.js' => "node.classList.toggle('util-d-toggled');",
		]);

		$this->assertEquals([
			'util-a-removed' => ['a.js'],
			'util-b-removed' => ['a.js'],
			'util-c-from' => ['a.js'],
			'util-c-to' => ['a.js'],
			'util-d-toggled' => ['a.js', 'c.js'],
			'util-f-toggled' => ['a.js'],
			'util-i-removed' => ['b.v.php'],
		], $states);

		$this->assertTrue(self::isStateSource('framework/util/static/js/lime.js'));
		$this->assertTrue(self::isStateSource('commercialisation/selling/view/index.v.php'));
		$this->assertTrue(self::isStateSource('accounting/loan/ui/Loan.u.php'));
		$this->assertFalse(self::isStateSource('framework/util/static/lib/sortable.js'));
		$this->assertFalse(self::isStateSource('accounting/loan/lib/Loan.l.php'));
		$this->assertFalse(self::isStateSource('main/design/test/SocleContradictionSentinel.t.php'));

		$this->assertTrue(self::isPackageSheet('base/structure/static/css/role.css'));
		$this->assertFalse(self::isPackageSheet('main/main/static/css/component.css'));
		$this->assertFalse(self::isPackageSheet('framework/util/static/css/batch.css'));
		$this->assertFalse(self::isPackageSheet('main/main/static/font-otf/otf.css'));

		$tracked = ['a/page/x.p.php' => TRUE, 'a/static/css/x.css' => TRUE];

		$this->assertEquals([], self::checkPages(['/x' => ['page' => 'a/page/x.p.php', 'sheets' => ['a/static/css/x.css'], 'state' => 'migrée']], [], $tracked));
		$this->assertEquals(1, count(self::checkPages(['/x' => ['page' => 'a/page/x.p.php', 'sheets' => ['a/static/css/x.css'], 'state' => 'migree']], [], $tracked)));
		$this->assertEquals(1, count(self::checkPages(['/x' => ['page' => 'a/page/x.p.php', 'sheets' => ['a/static/css/x.css'], 'state' => 'migrée']], ['a/static/css/x.css' => 1], $tracked)));
		$this->assertEquals([], self::checkPages(['/x' => ['page' => 'a/page/x.p.php', 'sheets' => ['a/static/css/x.css'], 'state' => 'à migrer']], ['a/static/css/x.css' => 1], $tracked));
		$this->assertEquals(2, count(self::checkPages(['/x' => ['page' => 'a/page/y.p.php', 'sheets' => ['a/static/css/y.css'], 'state' => 'à migrer']], [], $tracked)));
		$this->assertEquals(1, count(self::checkPages(['/x' => ['page' => 'a/page/x.p.php', 'sheets' => ['main/main/static/css/reboot.css'], 'state' => 'à migrer']], [], $tracked)));
		$this->assertEquals([], self::checkPages(['/x' => ['page' => 'a/page/x.p.php', 'sheets' => [], 'state' => 'à migrer']], [], $tracked));
		$this->assertEquals([], self::checkPages(['/x' => ['page' => 'a/page/x.p.php', 'sheets' => [], 'state' => 'migrée']], [], $tracked));
		$this->assertEquals(2, count(self::checkPages(['/x' => ['page' => 'a/page/y.p.php', 'sheets' => [], 'state' => 'migree']], [], $tracked)));

		// Le gabarit se tire de l'adresse, et de la page sous `/ferme/{id}/`, que la ferme et l'AMAP partagent
		$this->assertEquals('groupe', self::getTemplate('/groupe/{id}/formations', 'main/learning/page/community.p.php'));
		$this->assertEquals('groupe', self::getTemplate('/formation/{id}/edition', 'main/learning/page/course.p.php'));
		$this->assertEquals('ferme', self::getTemplate('/ferme/{id}/roles', 'base/structure/page/role.p.php'));
		$this->assertEquals('ferme', self::getTemplate('/website/manage?id={id}', 'main/website/page/manage.p.php'));
		$this->assertEquals('ferme', self::getTemplate('/ferme/{id}/amap/{amap}', 'commercialisation/amap/page/index.p.php'));
		$this->assertEquals('ferme', self::getTemplate('/ferme/{id}/amap', 'commercialisation/amap/page/index.p.php'));
		$this->assertEquals('amap', self::getTemplate('/ferme/{id}/adherents', 'commercialisation/amap/page/customer.p.php'));
		$this->assertEquals('amap', self::getTemplate('/adherent/{customer}', 'commercialisation/amap/page/customer.p.php'));
		$this->assertEquals('amap', self::getTemplate('/amap/{id}', 'commercialisation/amap/page/home.p.php'));
		$this->assertEquals('connecté', self::getTemplate('/reseau/{fqn}', 'base/structure/page/communityAddress.p.php'));

		// Une entrée ne recopie pas son gabarit, qui compte pour elle dans ce que la sonde attend, et n'entre pas dans son passage « migrée »
		$tracked['base/entry/static/css/entry.css'] = TRUE;

		$this->assertEquals(1, count(self::checkPages(['/ferme/{id}/x' => ['page' => 'a/page/x.p.php', 'sheets' => ['base/entry/static/css/entry.css'], 'state' => 'à migrer']], [], $tracked)));
		$this->assertEquals([], self::checkPages(['/reseau/{fqn}/x' => ['page' => 'a/page/x.p.php', 'sheets' => ['base/entry/static/css/entry.css'], 'state' => 'à migrer']], [], $tracked));
		$this->assertEquals([], self::checkPages(['/ferme/{id}/x' => ['page' => 'a/page/x.p.php', 'sheets' => ['a/static/css/x.css'], 'state' => 'migrée']], ['base/entry/static/css/entry.css' => 4], $tracked));

		foreach(self::getExpected() as $route => $sheets) {
			$this->assertEquals([], array_values(array_diff(self::TEMPLATES[self::getTemplate($route, self::PAGES[$route]['page'])], $sheets)), $route.' : getExpected() perd une feuille de son gabarit');
		}

	}

	public function testPages(): void {

		// Une page privée que l'export retire de la copie publiée, avec ses feuilles, n'y est plus à migrer.
		$pages = array_filter(self::PAGES, fn(array $page) => \dev\SentinelLib::isRemovedByExport($page['page']) === FALSE);

		$errors = self::checkPages($pages, self::DECLARED, \dev\SentinelLib::getTracked());

		$this->assertEquals([], $errors, 'liste des pages à migrer de PAGES ('.substr(__FILE__, strlen(\dev\SentinelLib::getRoot()) + 1).') : '.implode(' · ', $errors));

	}

	public function testSocleContradiction(): void {
		$this->assertRatchet(self::RULE, self::DECLARED, 'règle d\'une feuille de package qui contredit le socle sur le même sujet et la même propriété (la retirer pour laisser le composant dessiner, ou porter l\'écart par une variante du composant dans component.css présentée sur Design.u.php ; une feuille neuve ne se déclare pas, une feuille déclarée ne monte pas ; le compte suit aussi les classes que les scripts, les vues et les UI retirent ou basculent, `readStates()`, donc une feuille que le diff ne touche pas et qui bouge se cherche dans les scripts, les vues et les UI du diff)');
	}

}
?>
