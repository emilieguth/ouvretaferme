<?php
namespace design;

/**
 * Test-sentinelle : une feuille de package ne stylise que ses propres classes.
 *
 * Une règle d'une feuille de package compte quand son sujet, le composé le plus à droite du
 * sélecteur, vise un élément que le socle stylise ou une classe du socle qui nomme un composant,
 * et qu'elle y pose au moins une déclaration qui n'est pas une propriété personnalisée. Le sujet, le
 * socle et le composant se lisent comme dans `SocleContradictionSentinel`, dont ce test reprend les
 * fonctions : un état (`:hover`) ou un pseudo-élément (`::before`) ne change pas le sujet, la borne
 * du sélecteur non plus (`.role-list-header .btn` vise `.btn`). Une règle qui ne pose que des
 * propriétés personnalisées (`--btn-height`) passe : c'est un réglage que le composant expose et lit.
 * Une entrée par sélecteur déplié, à la ligne de sa première déclaration comptée.
 *
 * La règle vient de la décision du 2026-11-08 sur la méthode CSS générique (piste B de la planche
 * M2-css-generique) : quand une feuille de package retouche un composant, c'est que le composant est
 * incomplet, et l'écart se porte par une variante dans `component.css`, présentée sur `Design.u.php`.
 * L'existant est gelé feuille par feuille dans `DECLARED`, qui ne peut que baisser : une règle de plus
 * échoue en nommant sa ligne, une de moins demande de baisser la déclaration. La raison est la même
 * pour toutes les entrées, une dette relevée et non une tolérance. `DECLARED` est pris sur
 * `origin/main` à `06325c2ebf` le 2026-11-09 : 2 383 règles dans 174 feuilles. Le socle de
 * `SocleContradictionSentinel` a reçu `onboarding.css` et le préfixe `onboarding-` le 2026-11-10, sur
 * `origin/main` à `128e429731` : dix règles entrent dans cinq feuilles, six dans
 * `main/learning/static/css/learning.css`.
 * `chart.css`, `steps.css` et `batch.css` y sont entrées le 2026-11-10, sur `origin/main` à
 * `c293bc77e8`, avec les préfixes `analyze-`, `batch-`, `row-highlight`, `annotation`, et
 * `onboarding` à la place d'`onboarding-` : le compte passe de 2 285 à 2 322 règles, dont 22 dans
 * `accounting/overview/static/css/analyze.css`, qui retouchait les `analyze-*` de `chart.css`, et 9
 * dans trois feuilles de `production/series` et `production/sequence` sur les `batch-*`. Cette
 * feuille, dont `25cf5b5929` avait retiré les derniers chargements, est retirée le même jour avec
 * les 30 règles qu'elle portait au compte, qui tombe à 2 292. Le même jour, la tête du tableau public de
 * `commercialisation/quotation/static/css/quotation.css`, qui redisait le collage de `reboot.css`,
 * est retirée : le compte tombe à 2 291.
 * `juiciness.css` y est entrée le 2026-11-10, sur `446aa60405` : le compte passe à 2 295, par quatre
 * règles de `main/design/static/css/design.css` qui rejouent sur la page du design system le vrai
 * mouvement du socle. Deux placent le voile de `.util-flash` et la copie de `.util-vanish` dans leur
 * démonstration, la copie en absolu comme le script la place dans le produit, et deux leur donnent un
 * second nom de keyframes pour les rejouer, `!important` pour `.util-vanish` comme le composant.
 *
 * La règle tient l'écran du produit. Une feuille dont le support est autre en sort, déclarée une à
 * une dans `EXEMPT` par son rôle, jamais par un motif de nom :
 * - `THEME`, un gabarit que la structure choisit pour sa boutique ou son site (`design-*.css`) : il
 *   restyle le socle par construction ;
 * - `PRINT`, une feuille qui ne met en page qu'un document imprimé (`pdf.css`, les `*Pdf.css` de
 *   toolbox chargés par `EquipmentPdf.u.php` et `TreatmentPdf.u.php`).
 * Ces feuilles restent comptées par `SocleContradictionSentinel`, pour qu'elles ne contredisent pas
 * davantage le socle pendant qu'elles attendent leur tour.
 *
 * Toute règle qui contredit le socle compte aussi ici. `SocleContradictionSentinel` garde son compte,
 * qui juge une page migrée, et la règle `CHASSIS` de `framework/dev/test/CssSentinel.t.php` recoupe
 * les deux sur les `util-*` et sur `th` : un lot qui retire une telle règle baisse au moins les trois
 * déclarations.
 *
 * Ce qu'elle ne voit pas, et qui reste à la relecture :
 * - une classe du package posée sur un composant dans le balisage
 *   (`class="util-deck <classe du package>"`) : la règle sur la classe du package passe et
 *   redessine le composant, ce que seule une lecture du PHP verrait ;
 * - la même retouche d'un composant dans deux feuilles, qui demande d'entrer la variante dans
 *   `component.css` (skill `ui`, « Règles CSS ») ;
 * - une règle sous `@media print` dans une feuille d'écran, comptée comme les autres ;
 * - le rôle d'une entrée d'`EXEMPT` face à sa feuille : seule sa valeur se vérifie, et une feuille
 *   d'écran déclarée `PRINT` sortirait de la règle sans échec. Une entrée neuve d'`EXEMPT` se juge à
 *   la relecture sur ce qui charge la feuille.
 *
 * Lancement : dev/test package=design file=PackageSubjectSentinel
 */
class PackageSubjectSentinelTest extends \dev\SentinelTest {

	const RULE = 'packageSubject';

	const THEME = 'gabarit que la structure choisit pour sa boutique, son site ou ses formations, qui restyle le socle par construction';

	const PRINT = 'feuille d\'un document imprimé, hors de l\'écran du produit';

	const EXEMPT = [
		'accounting/company/static/css/pdf.css' => self::PRINT,
		'accounting/financialYear/static/css/pdf.css' => self::PRINT,
		'accounting/invoicing/static/css/pdf.css' => self::PRINT,
		'accounting/proof/static/css/pdf.css' => self::PRINT,
		'accounting/taxReturn/static/css/pdf.css' => self::PRINT,
		'base/note/static/css/pdf.css' => self::PRINT,
		'commercialisation/selling/static/css/pdf.css' => self::PRINT,
		'commercialisation/shop/static/css/design-ami.css' => self::THEME,
		'commercialisation/shop/static/css/design-bucolique.css' => self::THEME,
		'commercialisation/shop/static/css/design-bulles.css' => self::THEME,
		'commercialisation/shop/static/css/design-carnet.css' => self::THEME,
		'commercialisation/shop/static/css/design-classique.css' => self::THEME,
		'commercialisation/shop/static/css/design-collage.css' => self::THEME,
		'commercialisation/shop/static/css/design-contour.css' => self::THEME,
		'commercialisation/shop/static/css/design-epure.css' => self::THEME,
		'commercialisation/shop/static/css/design-futur.css' => self::THEME,
		'commercialisation/shop/static/css/design-guinguette.css' => self::THEME,
		'commercialisation/shop/static/css/design-halo.css' => self::THEME,
		'commercialisation/shop/static/css/design-joyeux.css' => self::THEME,
		'commercialisation/shop/static/css/design-kraft.css' => self::THEME,
		'commercialisation/shop/static/css/design-medaillon.css' => self::THEME,
		'commercialisation/shop/static/css/design-origami.css' => self::THEME,
		'commercialisation/shop/static/css/design-profil.css' => self::THEME,
		'commercialisation/shop/static/css/design-psychedelique.css' => self::THEME,
		'commercialisation/shop/static/css/design-reportage.css' => self::THEME,
		'commercialisation/shop/static/css/design-splash.css' => self::THEME,
		'commercialisation/shop/static/css/design-vintage.css' => self::THEME,
		'main/website/static/css/design-arche.css' => self::THEME,
		'main/website/static/css/design-atelier.css' => self::THEME,
		'main/website/static/css/design-classique.css' => self::THEME,
		'main/website/static/css/design-content.css' => self::THEME,
		'main/website/static/css/design-etal.css' => self::THEME,
		'main/website/static/css/design-gazette.css' => self::THEME,
		'main/website/static/css/design-geek.css' => self::THEME,
		'main/website/static/css/design-horizon.css' => self::THEME,
		'main/website/static/css/design-kermesse.css' => self::THEME,
		'main/website/static/css/design-left.css' => self::THEME,
		'main/website/static/css/design-medaillon.css' => self::THEME,
		'main/website/static/css/design-pele-mele.css' => self::THEME,
		'main/website/static/css/design-simple.css' => self::THEME,
		'main/website/static/css/design-sommaire.css' => self::THEME,
		'main/website/static/css/design-submenu.css' => self::THEME,
		'production/toolbox/static/css/equipmentPdf.css' => self::PRINT,
		'production/plant/static/css/pdf.css' => self::PRINT,
		'production/toolbox/static/css/pdf.css' => self::PRINT,
		'production/toolbox/static/css/pdfTable.css' => self::PRINT,
		'production/toolbox/static/css/treatmentPdf.css' => self::PRINT,
	];

	const DECLARED = [
		'accounting/account/static/css/account.css' => 2,
		'accounting/asset/static/css/asset.css' => 2,
		'accounting/bank/static/css/cashflow.css' => 8,
		'accounting/bank/static/css/reconciliation.css' => 4,
		'accounting/cash/static/css/cash.css' => 11,
		'accounting/cash/static/css/transaction.css' => 1,
		'accounting/company/static/css/company.css' => 35,
		'accounting/company/static/css/onboarding.css' => 6,
		'accounting/financialYear/static/css/archive.css' => 2,
		// 18 à 15 le 2026-11-29 : la synthèse de l'exercice reprend la disposition de la facture, et les règles de son ancienne carte partent
		'accounting/financialYear/static/css/financialYear.css' => 15,
		'accounting/invoicing/static/css/invoicing.css' => 3,
		'accounting/journal/static/css/incomeBook.css' => 1,
		'accounting/journal/static/css/journal-code.css' => 4,
		'accounting/journal/static/css/journal.css' => 14,
		'accounting/journal/static/css/operation.css' => 15,
		'accounting/journal/static/css/pattern.css' => 11,
		'accounting/journal/static/css/thirdPartyBalance.css' => 1,
		'accounting/loan/static/css/loan.css' => 2,
		'accounting/overview/static/css/analysis.css' => 6,
		'accounting/overview/static/css/balance.css' => 17,
		'accounting/overview/static/css/incomeStatement.css' => 12,
		'accounting/overview/static/css/sig.css' => 8,
		'accounting/preaccounting/static/css/import.css' => 12,
		'accounting/preaccounting/static/css/invoicing.css' => 5,
		'accounting/preaccounting/static/css/preaccounting.css' => 40,
		// 12 à 11 le 2026-11-29 : la liste des rapprochements prend les cartes du socle
		'accounting/preaccounting/static/css/reconciliate.css' => 11,
		'accounting/preaccounting/static/css/step.css' => 2,
		// 12 à 9 le 2026-12-02 : les flèches du champ nombre sortent, form.css les retire pour tout le site
		// 9 à 8 le 2026-12-04 : le plancher des montants saisis sur place passe au socle, util-quick-inline-amount
		'accounting/projection/static/css/projection.css' => 8,
		// 25 à 18 le 2026-11-29 : la liste des justificatifs prend les cartes du socle, et le lien du dossier qu'elle garde
		// porte la classe du package. 17 à 16 le 2026-12-01 : la liste prend la table des factures du socle
		'accounting/proof/static/css/proof.css' => 16,
		'accounting/taxReturn/static/css/taxReturn.css' => 38,
		'accounting/town/static/css/town.css' => 27,
		'accounting/training/static/css/training.css' => 8,
		'accounting/vat/static/css/vat.css' => 20,
		// 29 à 26 le 2026-12-06 : la liste du « / » passe au socle (util-caret-list)
		// 26 à 25 le 2026-12-07 : la pastille du bloc ouvert et sa croix passent au socle (badge-removable)
		'base/block/static/css/block.css' => 25,
		'base/block/static/css/read.css' => 10,
		// 12 à 11 le 2026-12-01 : le souligné retiré au survol de a.util-row passe au socle (util-row-survol)
		'base/dashboard/static/css/dashboard.css' => 11,
		// 12 à 10 le 2026-12-02 : le ticket replié au clavier levé part avec la feuille du panier (sa tête et son chevron)
		// 10 à 9 le 2026-12-02 : le menu de création prend le fond du socle, ses trois règles réunies en une (lot menu-clair)
		'base/entry/static/css/entry.css' => 9,
		'base/hr/static/css/recap.css' => 3,
		'base/hr/static/css/teammate.css' => 4,
		'base/mail/static/css/mail.css' => 1,
		'base/media/static/css/upload.css' => 4,
		'base/note/static/css/note.css' => 3,
		'base/notification/static/css/notification.css' => 23,
		'base/product/static/css/category.css' => 4,
		'base/product/static/css/product.css' => 12,
		'base/product/static/css/stock.css' => 6,
		'base/scene/static/css/scene.css' => 1,
		'base/structure/static/css/admin.css' => 5,
		'base/structure/static/css/apiKey.css' => 4,
		'base/structure/static/css/profile.css' => 7,
		'base/structure/static/css/section.css' => 1,
		'base/structure/static/css/share.css' => 1,
		'base/structure/static/css/survey.css' => 3,
		'base/structure/static/css/system.css' => 2,
		'base/structure/static/css/tool.css' => 1,
		'base/structure/static/css/weather.css' => 4,
		'base/user/static/css/admin.css' => 3,
		'base/user/static/css/avatar.css' => 5,
		'base/user/static/css/tos.css' => 7,
		'base/user/static/css/user.css' => 6,
		'commercialisation/amap/static/css/contract.css' => 1,
		'commercialisation/amap/static/css/duty.css' => 1,
		'commercialisation/amap/static/css/engagement.css' => 2,
		'commercialisation/amap/static/css/sheet.css' => 3,
		'commercialisation/amap/static/css/subscription.css' => 2,
		'commercialisation/catalog/static/css/offer.css' => 16,
		'commercialisation/catalog/static/css/offerVariant.css' => 2,
		'commercialisation/catalog/static/css/shopVariant.css' => 3,
		'commercialisation/external/static/css/document.css' => 5,
		'commercialisation/local/static/css/listing.css' => 1,
		// 21 à 20 le 2026-12-01 : la feuille du bas des cartes Mapbox pose util-sheet-open du socle (L7b-carte-navigable)
		'commercialisation/local/static/css/local.css' => 20,
		'commercialisation/local/static/css/place.css' => 1,
		'commercialisation/payment/static/css/payment.css' => 4,
		'commercialisation/payment/static/css/wallet.css' => 10,
		'commercialisation/quotation/static/css/panel.css' => 6,
		'commercialisation/quotation/static/css/quotation.css' => 65,
		'commercialisation/selling/static/css/analyzeVariant.css' => 8,
		'commercialisation/selling/static/css/campaign.css' => 2,
		'commercialisation/selling/static/css/composition.css' => 4,
		'commercialisation/selling/static/css/customer.css' => 4,
		'commercialisation/selling/static/css/invoice.css' => 1,
		// 22 à 21 le 2026-11-29 : la quantité d'un ingrédient passe sur un span du package
		'commercialisation/selling/static/css/item.css' => 21,
		// 76 à 74 le 2026-12-02 : les menus de la caisse prennent le fond et le survol du socle (lot menu-clair)
		// 74 à 72 le 2026-12-02 : les flèches du champ nombre sortent, form.css les retire pour tout le site
		// 72 à 70 le 2026-12-07 : le cachet « Bêta » a quitté la tête de la caisse, ses règles sortent (lot market-stamp-mort)
		'commercialisation/selling/static/css/market.css' => 70,
		// 22 à 19 le 2026-12-02 : les flèches du champ nombre sortent, form.css les retire pour tout le site
		'commercialisation/selling/static/css/merchant.css' => 19,
		'commercialisation/selling/static/css/order.css' => 3,
		'commercialisation/selling/static/css/preparation.css' => 8,
		'commercialisation/selling/static/css/sale.css' => 26,
		'commercialisation/shop/static/css/audit.css' => 4,
		'commercialisation/shop/static/css/basket.css' => 10,
		'commercialisation/shop/static/css/date.css' => 5,
		'commercialisation/shop/static/css/manage.css' => 15,
		'commercialisation/shop/static/css/menu.css' => 16,
		'commercialisation/shop/static/css/point.css' => 5,
		'commercialisation/shop/static/css/shop.css' => 61,
		// 1 le 2026-12-01 : dès 768 px, la fenêtre du forum éteint le voile que lime.css pose à tout panneau ; elle garde
		// son propre voile, et son clic passe par le test de saisie du cadriciel (window.js)
		'community/forum/static/css/forum.css' => 1,
		'framework/api/static/css/authorize.css' => 1,
		'framework/dev/static/css/dev.css' => 5,
		'framework/dev/static/css/doc.css' => 2,
		'framework/dev/static/css/monitoring.css' => 1,
		'framework/editor/static/css/editor.css' => 9,
		'internal/communication/static/css/note.css' => 3,
		'main/admin/static/css/statistic.css' => 41,
		'main/analyze/static/css/report.css' => 13,
		'main/design/static/css/design.css' => 37,
		'main/learning/static/css/learning.css' => 33,
		'main/presentation/static/css/aides.css' => 5,
		'main/presentation/static/css/conformite.css' => 2,
		'main/presentation/static/css/data.css' => 3,
		'main/presentation/static/css/landing-objects.css' => 8,
		'main/presentation/static/css/landing.css' => 19,
		'main/presentation/static/css/obligations.css' => 1,
		'main/presentation/static/css/pricing.css' => 2,
		'main/presentation/static/css/restitution.css' => 1,
		'main/website/static/css/customize.css' => 3,
		'main/website/static/css/manage.css' => 1,
		'main/website/static/css/widget.css' => 9,
		'production/aid/static/css/admin.css' => 3,
		'production/aid/static/css/aid.css' => 4,
		'production/gallery/static/css/photo.css' => 3,
		'production/map/static/css/bed.css' => 5,
		'production/map/static/css/cartography.css' => 1,
		'production/map/static/css/decorUpload.css' => 1,
		'production/map/static/css/onboarding.css' => 11,
		'production/map/static/css/plan.css' => 29,
		'production/map/static/css/plot.css' => 2,
		'production/map/static/css/scene.css' => 54,
		'production/map/static/css/scenePublic.css' => 4,
		'production/map/static/css/zone.css' => 10,
		// 211 à 205 le 2026-12-02 : les flèches du champ nombre sortent, form.css les retire pour tout le site. 204 à 203
		// le 2026-12-06 : le chevron de l'équipe du jour tourne par le socle (util-fold-chevron-deep). 203 à 202 le
		// 2026-12-08 : « Uniquement assigné à moi » passe dans le jeton Affichage, son interrupteur avec lui. 202 à 201
		// le 2026-12-08 : la ligne du temps sous la quantité des Récoltes part (retour 38), sa colonne util-quick avec. 201
		// à 183 le 2026-12-08 : le tiroir et la feuille des Récoltes partent, le pavé les remplace. 183 à 179
		// le 2026-12-11 : la bulle du temps passe à util-days-muted, et les jours d'un rappel de l'accueil rejoignent
		// ceux de la Semaine. 179 à 174 le 2026-12-12 : la saisie du temps d'une intervention prend la case et les
		// durées de la saisie d'une récolte, ses six pas autour de la durée partent. 174 à 173 le 2026-12-13 : les plis du jour
		// de l'intertitre des Récoltes, au téléphone, descendent par leur classe du package (planning-harvest-day) et non
		// plus par util-bellows-item. 173 à 165 le 2026-12-15 : le panneau de durée passe dans duration.css
		'production/planning/static/css/planning.css' => 165,
		'production/plant/static/css/analyze.css' => 13,
		'production/plant/static/css/community.css' => 19,
		'production/plant/static/css/communityMonth.css' => 1,
		'production/plant/static/css/criterion.css' => 2,
		'production/plant/static/css/plant.css' => 1,
		'production/plant/static/css/varietyRating.css' => 5,
		'production/sequence/static/css/crop.css' => 6,
		'production/sequence/static/css/flow.css' => 20,
		'production/sequence/static/css/sequence.css' => 3,
		'production/sequence/static/css/slice.css' => 1,
		'production/series/static/css/analyze.css' => 1,
		'production/series/static/css/compare.css' => 2,
		'production/series/static/css/cultivation.css' => 1,
		// 4 à 3 le 2026-12-06 : le chevron du pli d'une action tourne par le socle (util-fold-chevron-deep)
		'production/series/static/css/dashboard.css' => 3,
		'production/series/static/css/gardenChairs.css' => 6,
		'production/series/static/css/place.css' => 28,
		'production/series/static/css/placeGarden.css' => 6,
		'production/series/static/css/planning.css' => 5,
		'production/series/static/css/series.css' => 38,
		'production/series/static/css/seriesSheet.css' => 1,
		'production/series/static/css/task.css' => 22,
		'production/series/static/css/timesheet.css' => 4,
		'production/series/static/css/vegetableDashboard.css' => 1,
		'production/toolbox/static/css/calculator.css' => 9,
		'production/toolbox/static/css/composition.css' => 93,
		'production/toolbox/static/css/fertilization.css' => 6,
		'production/toolbox/static/css/maintenance.css' => 12,
		'production/toolbox/static/css/toolbox.css' => 10,
		'production/toolbox/static/css/treatment.css' => 9,
		'production/work/static/css/routine.css' => 4,
	];

	public function init() {

		$sheets = [];

		foreach(SocleContradictionSentinelTest::SOCLE as $file) {
			$sheets[$file] = file_get_contents(\dev\SentinelLib::getRoot().'/'.$file);
		}

		$socle = SocleContradictionSentinelTest::readSocle($sheets);

		foreach(\dev\SentinelLib::getFiles('.css') as $file => $path) {

			if(SocleContradictionSentinelTest::isPackageSheet($file) and array_key_exists($file, self::EXEMPT) === FALSE) {
				$this->addFound(self::RULE, $file, self::findSubjects(file_get_contents($path), $socle));
			}

		}

	}

	/**
	 * Les lignes des règles dont le sujet est un élément ou un composant du socle, une par sélecteur
	 * déplié.
	 *
	 * @param array{properties: array<string, array<string, array<string, true>>>, classes: array<string, true>} $socle
	 * @return int[]
	 */
	public static function findSubjects(string $css, array $socle): array {

		$found = [];

		foreach(\dev\CssLib::parseRules($css) as $rule) {

			$declarations = array_values(array_filter($rule['declarations'], fn(array $declaration) => str_starts_with($declaration[0], '--') === FALSE));

			if($declarations === []) {
				continue;
			}

			foreach($rule['selectors'] as $selector) {

				$targets = array_filter(
					SocleContradictionSentinelTest::getTargets(SocleContradictionSentinelTest::getSubject($selector)),
					fn(string $target) => str_starts_with($target, '.') ?
						SocleContradictionSentinelTest::isComponent(substr($target, 1), $socle['classes']) :
						isset($socle['properties'][$target])
				);

				if($targets !== []) {
					$found[] = $declarations[0][2];
				}

			}

		}

		return $found;

	}

	/**
	 * Les écarts de `EXEMPT` : une feuille que git ne suit pas, qui n'est pas de package, qui est
	 * aussi déclarée en dette, ou dont le rôle n'est ni `THEME` ni `PRINT`.
	 *
	 * @param array<string, string> $exempt
	 * @param array<string, int> $declared
	 * @param array<string, true>|null $tracked les chemins suivis par git, NULL quand git ne répond pas
	 * @return string[]
	 */
	public static function checkExempt(array $exempt, array $declared, ?array $tracked): array {

		$errors = [];

		foreach($exempt as $sheet => $role) {

			if(in_array($role, [self::THEME, self::PRINT], TRUE) === FALSE) {
				$errors[] = $sheet.' : rôle « '.$role.' » inconnu, écrire self::THEME ou self::PRINT';
			}

			if(SocleContradictionSentinelTest::isPackageSheet($sheet) === FALSE) {
				$errors[] = $sheet.' n\'est pas une feuille de package, la retirer';
			} else if($tracked !== NULL and isset($tracked[$sheet]) === FALSE) {
				$errors[] = $sheet.' n\'est pas suivie par git, la retirer';
			}

			if(array_key_exists($sheet, $declared)) {
				$errors[] = $sheet.' est sortie de la règle et déclarée en dette, la retirer de DECLARED';
			}

		}

		return $errors;

	}

	public function testDetectors(): void {

		$socle = SocleContradictionSentinelTest::readSocle([
			'socle.css' => <<<'CSS'
				.btn { padding: 0.5rem; color: var(--ink); }
				table td { padding: 0.25rem; }
				h2 { font-size: 1.5rem; }
				.mb-1 { margin-bottom: 0.25rem; }
				.btn-primary { --btn-padding: 0.5rem; }
				input { font: inherit; }
				CSS,
		]);

		// Lignes 23 et 24 : la règle de form.css qui masquait tout champ de fichier, retirée par
		// 73a074609, et le contournement qu'elle imposait à une feuille de package
		$css = <<<'CSS'
			.a .btn { color: red; }
			.b td { padding: 1rem; }
			.c .btn:hover { border: 0; }
			.d td::before { content: ''; }
			.e .btn {
				--btn-padding: 1rem;
				color: red;
			}
			.f .btn.mine { gap: 1rem; }
			.g {
				.btn {
					@media (max-width: 767px) {
						padding: 2rem;
					}
				}
			}
			.h h2, .h .mine { font-size: 1rem; }
			.i .btn-primary { --btn-padding: 1rem; }
			.btn .mine { color: red; }
			.j .mine { color: red; }
			.k .mb-1 { margin-bottom: 1rem; }
			.l .util-inconnu { color: red; }
			input[type="file"] { display: none; }
			#accounting-help input[type="file"] { display: inherit; }
			CSS;

		$this->assertEquals([1, 2, 3, 4, 7, 9, 13, 17, 23, 24], self::findSubjects($css, $socle));

		$tracked = ['a/static/css/design-x.css' => TRUE, 'a/static/css/pdf.css' => TRUE];

		$this->assertEquals([], self::checkExempt(['a/static/css/design-x.css' => self::THEME, 'a/static/css/pdf.css' => self::PRINT], [], $tracked));
		$this->assertEquals(1, count(self::checkExempt(['a/static/css/design-x.css' => 'theme'], [], $tracked)));
		$this->assertEquals(1, count(self::checkExempt(['a/static/css/design-y.css' => self::THEME], [], $tracked)));
		$this->assertEquals(1, count(self::checkExempt(['main/main/static/css/pdf.css' => self::PRINT], [], NULL)));
		$this->assertEquals(1, count(self::checkExempt(['a/static/css/pdf.css' => self::PRINT], ['a/static/css/pdf.css' => 1], $tracked)));

	}

	public function testExempt(): void {

		$errors = self::checkExempt(self::EXEMPT, self::DECLARED, \dev\SentinelLib::getTracked());

		$this->assertEquals([], $errors, 'feuilles sorties de la règle dans EXEMPT ('.substr(__FILE__, strlen(\dev\SentinelLib::getRoot()) + 1).') : '.implode(' · ', $errors));

	}

	public function testPackageSubject(): void {
		$this->assertRatchet(self::RULE, self::DECLARED, 'règle d\'une feuille de package dont le sujet est un élément ou un composant du socle (la porter par une classe du package, ou par une variante du composant dans component.css présentée sur Design.u.php ; une règle qui ne pose que des propriétés personnalisées passe ; une feuille neuve ne se déclare pas, une feuille déclarée ne monte pas ; un gabarit choisi par la structure ou une feuille d\'impression se déclare dans EXEMPT avec son rôle)');
	}

}
?>
