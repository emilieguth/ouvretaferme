<?php
namespace design;

/**
 * Test-sentinelle : un tableau qui défile de côté (`util-overflow`, `util-overflow-sm`, `util-overflow-xs`) ne
 * s'ajoute plus dans un fichier de présentation.
 *
 * Au téléphone, un tableau qu'on fait défiler de côté cache ses colonnes à droite, et la ligne qu'on lit n'y
 * tient jamais entière. Un écran s'y lit en rangs (`util-table-stack`, présenté sur /design). L'existant est
 * déclaré fichier par fichier, en nombre de lignes, et ne peut que baisser.
 *
 * La déclaration est prise sur `origin/main` à `58d1665991` le 2026-11-03 : `git grep -n -P
 * '(?<![\w-])util-overflow' origin/main -- '*.php'` rend 313 lignes dans 156 fichiers, dont 20 lignes de
 * commentaire et une de test, qui ne comptent pas ; les trois lignes de l'onglet Personnes et de la fiche d'une
 * personne (`base/hr/ui/Teammate.u.php`, `base/hr/ui/Absence.u.php`) partent avec le lot qui pose cette
 * sentinelle. Restent 290 lignes dans 151 fichiers. Seuls les fichiers que git suit sont lus
 * (`\dev\SentinelLib::getFiles()`).
 *
 * Ce qu'elle ne voit pas, et qui reste à la relecture :
 * - une classe rendue par une méthode, sans son nom écrit dans le fichier qui l'emploie ;
 * - une ligne de commentaire qui ne commence pas par `//`, `*` ou `/*` ;
 * - un défilement posé hors du composant (`overflow-x: auto` dans une feuille de package) ;
 * - un suffixe changé sur une ligne déjà déclarée (`util-overflow-md` devenu `util-overflow`), qui étend le
 *   défilement à d'autres largeurs : la déclaration compte des lignes, pas des largeurs.
 *
 * Lancement : dev/test package=design file=OverflowSentinel
 */
class OverflowSentinelTest extends \dev\SentinelTest {

	const RULE = 'overflow';

	const DECLARED = [
		'accounting/account/ui/Account.u.php' => 1,
		'accounting/account/ui/Ancillary.u.php' => 1,
		'accounting/asset/ui/Allocation.u.php' => 1,
		'accounting/asset/ui/Amortization.u.php' => 2,
		'accounting/asset/ui/Asset.u.php' => 2,
		'accounting/asset/ui/Csv.u.php' => 1,
		'accounting/asset/ui/Register.u.php' => 3,
		'accounting/bank/ui/Cashflow.u.php' => 1,
		'accounting/bank/ui/Import.u.php' => 2,
		'accounting/cash/ui/Archive.u.php' => 1,
		'accounting/cash/ui/Transaction.u.php' => 2,
		'accounting/company/ui/AccountingHelp.u.php' => 1,
		'accounting/company/ui/NatureAdmin.u.php' => 1,
		'connector/edi/ui/Transmission.u.php' => 1,
		'accounting/financialYear/ui/Archive.u.php' => 1,
		'accounting/financialYear/ui/ClosingAccrual.u.php' => 1,
		'accounting/financialYear/ui/ClosingDeferral.u.php' => 1,
		'accounting/financialYear/ui/ClosingPrivateShare.u.php' => 1,
		'accounting/financialYear/ui/ClosingSaleBreakdown.u.php' => 2,
		'accounting/financialYear/ui/ClosingSelection.u.php' => 1,
		'accounting/financialYear/ui/FinancialYear.u.php' => 23,
		'accounting/financialYear/ui/Inventory.u.php' => 1,
		'accounting/invoicing/ui/Admin.u.php' => 2,
		'accounting/invoicing/ui/Invoicing.u.php' => 1,
		'accounting/journal/ui/IncomeBook.u.php' => 1,
		'accounting/journal/ui/JournalCode.u.php' => 1,
		'accounting/journal/ui/OperationRead.u.php' => 2,
		'accounting/journal/ui/OperationWrite.u.php' => 1,
		'accounting/journal/ui/Pattern.u.php' => 1,
		'accounting/journal/ui/Vat.u.php' => 1,
		'connector/lawWatch/ui/Obligation.u.php' => 1,
		'accounting/overview/ui/BalanceSheet.u.php' => 1,
		'accounting/overview/ui/IncomeStatement.u.php' => 2,
		'accounting/overview/ui/ManagementFile.u.php' => 1,
		'accounting/overview/ui/Sig.u.php' => 1,
		'connector/pdp/ui/Address.u.php' => 1,
		'accounting/preaccounting/ui/Preaccounting.u.php' => 4,
		'accounting/preaccounting/ui/Purchase.u.php' => 3,
		'accounting/preaccounting/ui/SaleAccount.u.php' => 1,
		'accounting/preaccounting/view/index.v.php' => 2,
		'accounting/projection/ui/Projection.u.php' => 1,
		'accounting/projection/ui/Treasury.u.php' => 1,
		'accounting/taxReturn/ui/Credit.u.php' => 1,
		'accounting/taxReturn/ui/Form2033.u.php' => 1,
		'accounting/taxReturn/ui/Line.u.php' => 1,
		'accounting/taxReturn/ui/TaxReturn.u.php' => 2,
		'accounting/thirdParty/ui/Csv.u.php' => 1,
		'accounting/thirdParty/ui/ThirdParty.u.php' => 1,
		'accounting/training/ui/BlockType.u.php' => 4,
		'accounting/vat/ui/Cerfa.u.php' => 2,
		'accounting/vat/ui/DeclarationHistory.u.php' => 1,
		'accounting/vat/ui/Declaration.u.php' => 1,
		'accounting/vat/ui/Vat.u.php' => 1,
		'base/block/ui/BlockType.u.php' => 2,
		'base/mail/ui/Contact.u.php' => 1,
		'base/product/ui/Csv.u.php' => 1,
		'base/product/ui/Product.u.php' => 1,
		'base/product/ui/Stock.u.php' => 1,
		'base/product/ui/Unit.u.php' => 1,
		'base/product/ui/Variant.u.php' => 2,
		'base/structure/ui/Admin.u.php' => 1,
		'base/structure/ui/Member.u.php' => 1,
		'base/structure/ui/Section.u.php' => 1,
		// Treize jours de prévisions en colonnes, pas un tableau : leurs courbes ne se lisent pas en rangs, et le défilement au téléphone a été retenu sur planche le 2026-11-08.
		'base/structure/ui/Weather.u.php' => 1,
		'base/user/ui/AdminLog.u.php' => 1,
		'base/user/ui/Admin.u.php' => 1,
		'base/user/ui/Ban.u.php' => 1,
		'base/user/ui/ConnectionLog.u.php' => 2,
		'base/user/ui/LoginAttempt.u.php' => 1,
		'base/user/ui/Tab.u.php' => 1,
		'commercialisation/amap/ui/Contract.u.php' => 1,
		'commercialisation/amap/ui/Subscription.u.php' => 1,
		'commercialisation/catalog/ui/Offer.u.php' => 3,
		'commercialisation/payment/ui/Admin.u.php' => 1,
		'commercialisation/payment/ui/Method.u.php' => 1,
		'commercialisation/payment/ui/Wallet.u.php' => 2,
		'commercialisation/quotation/ui/Region.u.php' => 2,
		'commercialisation/selling/ui/Analyze.u.php' => 6,
		'commercialisation/selling/ui/Archive.u.php' => 1,
		'commercialisation/selling/ui/CompositionSeason.u.php' => 1, // la grille des 52 semaines, rendue au-dessus de 768 px seulement (hide-sm-down) : le téléphone lit celle des douze mois, sans défilement
		'commercialisation/selling/ui/Csv.u.php' => 2,
		'commercialisation/selling/ui/History.u.php' => 1,
		'commercialisation/selling/ui/Market.u.php' => 1,
		'commercialisation/selling/ui/Order.u.php' => 2,
		'commercialisation/selling/ui/Sale.u.php' => 4,
		'commercialisation/selling/ui/Stock.u.php' => 1,
		'framework/api/ui/Admin.u.php' => 2,
		'framework/dev/ui/ErrorMonitoring.u.php' => 1,
		'internal/communication/ui/WebinaireSubscription.u.php' => 3,
		'internal/securing/ui/Admin.u.php' => 1,
		'internal/security/ui/AccessEvent.u.php' => 1,
		'main/admin/ui/AccountingStructure.u.php' => 1,
		'main/admin/ui/Statistic.u.php' => 17,
		'main/analyze/ui/Report.u.php' => 5,
		'main/design/ui/Design.u.php' => 29,
		'main/learning/ui/Course.u.php' => 1,
		'main/learning/ui/Progress.u.php' => 1,
		'main/learning/ui/Usage.u.php' => 1,
		'main/main/ui/Csv.u.php' => 1,
		'main/subscription/ui/Admin.u.php' => 1,
		'production/map/ui/Plan.u.php' => 1,
		'production/planning/ui/HarvestWeek.u.php' => 1,
		'production/planning/ui/TaskDay.u.php' => 1,
		'production/planning/ui/TaskDetail.u.php' => 1,
		'production/planning/ui/TaskYear.u.php' => 1,
		'production/plant/ui/Analyze.u.php' => 6,
		'production/plant/ui/Plant.u.php' => 2,
		'production/plant/ui/Variety.u.php' => 1,
		'production/sequence/ui/Sequence.u.php' => 1,
		'production/series/ui/Analyze.u.php' => 6,
		'production/series/ui/Compare.u.php' => 1,
		'production/series/ui/Csv.u.php' => 1,
		'production/series/ui/Cultivation.u.php' => 3,
		'production/series/ui/Task.u.php' => 4,
		'production/toolbox/ui/Composition.u.php' => 1,
		'production/toolbox/ui/Fertilization.u.php' => 2,
		'production/toolbox/ui/Gauge.u.php' => 1,
		'production/work/ui/Analyze.u.php' => 1,
		'production/work/ui/Supplier.u.php' => 1,
	];

	public function init() {

		foreach(\dev\SentinelLib::getFiles('.php') as $file => $path) {

			if(str_ends_with($file, '.t.php')) {
				continue;
			}

			$this->addFound(self::RULE, $file, self::findOverflow(explode("\n", file_get_contents($path))));

		}

	}

	/**
	 * Une ligne est relevée une fois, quel que soit le nombre de classes qu'elle porte : la déclaration compte
	 * les lignes de `git grep`. Une ligne de commentaire ne pose aucune classe ; une classe assemblée en
	 * morceaux (`'util-overflow-'.$size`) compte.
	 *
	 * @param string[] $lines
	 * @return int[]
	 */
	private static function findOverflow(array $lines): array {

		$found = [];

		foreach($lines as $position => $line) {

			if(preg_match('/^\s*(\/\/|\*|\/\*)/', $line) === 1) {
				continue;
			}

			if(preg_match('/(?<![\w-])util-overflow/', $line) === 1) {
				$found[] = $position + 1;
			}

		}

		return $found;

	}

	public function testDetectors(): void {

		$lines = explode("\n", <<<'PHP'
			$h .= '<div class="util-overflow-sm">';
			$h .= '<div class="util-overflow-xs stick-xs util-overflow">';
			// Sous 576 px, le tableau défile dans son cadre (`util-overflow-sm`).
			 * `util-overflow-sm` garde la frise lisible.
			$h .= '<div class="my-util-overflow">';
			$h .= '<div class="util-overflow-'.$size.'">';
			PHP);

		$this->assertEquals([1, 2, 6], self::findOverflow($lines));

	}

	public function testOverflow(): void {
		$this->assertRatchet(self::RULE, self::DECLARED, 'un tableau qui défile de côté (util-overflow) ne s\'ajoute pas : sous 768 px, l\'écran se lit en rangs (util-table-stack, /design)');
	}

}
?>
