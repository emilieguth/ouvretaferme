<?php
namespace dev;

/**
 * Les deux bornes d'un `BETWEEN` se donnent en liste, `->whereDate('BETWEEN', [$from, $to])`
 * (`whereBuild()`, `framework/core/Module.php`), chacune préparée comme une valeur de la colonne.
 * Écrites en SQL, `new \Sql($m->format($from).' AND '.$m->format($to))`, elles laissent chaque appelant
 * échapper ses bornes lui-même, et une borne oubliée hors de format() part telle quelle dans la requête.
 * La même règle vaut pour une fonction qui rend l'intervalle en `Sql` et pour un `BETWEEN` écrit dans la
 * condition. Un intervalle calculé par le SQL lui-même (`CURRENT_DATE - INTERVAL …`) garde sa forme écrite.
 *
 * L'existant est déclaré par fichier, en nombre, et ne peut que baisser.
 *
 * Lancement : dev/test package=dev file=BetweenSentinel
 */
class BetweenSentinelTest extends SentinelTest {

	const RULE = 'betweenWritten';

	const WRITTEN = [
		'accounting/account/lib/AncillaryMove.l.php' => 1,
		'accounting/bank/lib/Cashflow.l.php' => 1,
		'accounting/bank/lib/Reconciliation.l.php' => 10,
		'accounting/cash/lib/Archive.l.php' => 1,
		'accounting/cash/lib/Csv.l.php' => 1,
		'accounting/cash/module/Archive.e.php' => 1,
		'accounting/financialYear/lib/ClosingAccrual.l.php' => 5,
		'accounting/financialYear/lib/ClosingDeferral.l.php' => 2,
		'accounting/financialYear/lib/ClosingSelfConsumption.l.php' => 1,
		'accounting/financialYear/lib/EntryBalance.l.php' => 1,
		'accounting/financialYear/lib/Rejeu.l.php' => 1,
		'accounting/financialYear/lib/Reprise.l.php' => 1,
		'accounting/journal/lib/CashReceiptsBook.l.php' => 1,
		'accounting/journal/lib/IncomeBook.l.php' => 2,
		'accounting/journal/lib/Operation.l.php' => 9,
		'accounting/journal/lib/PurchaseBook.l.php' => 1,
		'accounting/loan/lib/Due.l.php' => 1,
		'accounting/overview/lib/Threshold.l.php' => 4,
		'accounting/preaccounting/lib/Bank.l.php' => 3,
		'accounting/preaccounting/lib/Cash.l.php' => 1,
		'accounting/preaccounting/lib/Invoice.l.php' => 4,
		'accounting/preaccounting/lib/Invoicing.l.php' => 4,
		'accounting/preaccounting/lib/Item.l.php' => 2,
		'accounting/preaccounting/lib/Payment.l.php' => 1,
		'accounting/preaccounting/lib/Product.l.php' => 2,
		'accounting/preaccounting/lib/Resume.l.php' => 9,
		'accounting/preaccounting/lib/Sale.l.php' => 5,
		'accounting/preaccounting/lib/Wallet.l.php' => 2,
		'accounting/proof/lib/Cashflow.l.php' => 2,
		'accounting/proof/lib/Cash.l.php' => 1,
		'accounting/proof/lib/Operation.l.php' => 1,
		'accounting/taxReturn/lib/FixedAsset.l.php' => 1,
		'accounting/town/lib/Town.l.php' => 6,
		'accounting/vat/lib/DeclarationProof.l.php' => 1,
		'accounting/vat/lib/DeclarationPurchase.l.php' => 1,
		'base/entry/lib/DoneIntention.l.php' => 1,
		'base/entry/lib/HarvestIntention.l.php' => 1,
		'base/hr/lib/Overtime.l.php' => 2,
		'base/hr/lib/Recap.l.php' => 3,
		'base/hr/lib/WorkingTime.l.php' => 2,
		'base/structure/lib/ConfigurationHistory.l.php' => 1,
		'commercialisation/amap/lib/Distribution.l.php' => 1,
		'commercialisation/amap/lib/Review.l.php' => 1,
		'commercialisation/amap/lib/Sale.l.php' => 1,
		'commercialisation/amap/lib/SubscriptionDistribution.l.php' => 1,
		'commercialisation/external/lib/Preview.l.php' => 1,
		'commercialisation/payment/lib/PaymentMarket.l.php' => 1,
		'commercialisation/quotation/lib/Reference.l.php' => 1,
		'commercialisation/quotation/page/configure/quotationBackfill.p.php' => 1,
		'commercialisation/selling/lib/Analyze.l.php' => 6,
		'commercialisation/selling/lib/Archive.l.php' => 2,
		'commercialisation/selling/lib/Campaign.l.php' => 1,
		'commercialisation/selling/lib/Composition.l.php' => 1,
		'commercialisation/selling/lib/CompositionSeason.l.php' => 3,
		'commercialisation/selling/lib/Dashboard.l.php' => 6,
		'commercialisation/selling/lib/Item.l.php' => 3,
		'commercialisation/selling/lib/PriceProjection.l.php' => 1,
		'commercialisation/selling/lib/Sale.l.php' => 2,
		'commercialisation/selling/lib/SaleProjection.l.php' => 1,
		'commercialisation/shop/lib/Open.l.php' => 1,
		'connector/sumup/lib/CashPartner.l.php' => 1,
		'internal/aggregate/lib/CalendarProjection.l.php' => 1,
		'internal/aggregate/lib/VegetableProjection.l.php' => 1,
		'main/admin/lib/Statistic.l.php' => 5,
		'main/admin/lib/StatisticStructure.l.php' => 2,
		'main/subscription/lib/Subscription.l.php' => 2,
		'production/map/lib/Zone.l.php' => 1,
		'production/planning/lib/Dashboard.l.php' => 3,
		'production/planning/lib/Due.l.php' => 1,
		'production/planning/lib/TaskBatch.l.php' => 1,
		'production/planning/lib/TaskDay.l.php' => 4,
		'production/planning/lib/TaskYear.l.php' => 3,
		'production/planning/lib/TimeWeek.l.php' => 1,
		'production/series/lib/Analyze.l.php' => 2,
		'production/series/lib/Cultivation.l.php' => 1,
		'production/series/lib/Harvest.l.php' => 2,
		'production/series/lib/Task.l.php' => 1,
		'production/series/lib/Timesheet.l.php' => 3,
		'production/toolbox/lib/Treatment.l.php' => 1,
		'production/work/lib/Analyze.l.php' => 1,
	];

	public static function find(string $line): bool {

		// Les bornes écrites sur la ligne du where, puis deux valeurs format()ées jointes par « AND » dans
		// un Sql ou derrière un « BETWEEN » écrit : c'est la forme des fonctions qui rendent l'intervalle
		// hors de la ligne du where.
		return (
			preg_match("/BETWEEN',\\s*new \\\\?Sql\\(.*\\.\\s*' AND '\\s*\\./", $line) === 1 or
			preg_match("/(BETWEEN '\\s*\\.|new \\\\?Sql\\()\\s*[^ ;']*format\\(.*\\)\\s*\\.\\s*' AND '\\s*\\.\\s*[^ ;']*format\\(/", $line) === 1
		);

	}

	public function init() {

		foreach(SentinelLib::getFiles('.php') as $file => $path) {

			if(str_ends_with($file, '.t.php')) {
				continue;
			}

			$lines = [];

			foreach(file($path) as $number => $line) {
				if(self::find($line)) {
					$lines[] = $number + 1;
				}
			}

			$this->addFound(self::RULE, $file, $lines);

		}

	}

	public function testBoundsAreGivenAsList(): void {
		$this->assertRatchet(self::RULE, self::WRITTEN, 'les bornes d\'un BETWEEN se donnent en liste, ->whereXxx(\'BETWEEN\', [$from, $to]), pas en SQL écrit');
	}

	public function testDetector(): void {

		$this->assertTrue(self::find("->whereDate('BETWEEN', new \\Sql(Cash::model()->format(\$from).' AND '.Cash::model()->format(\$to)))"));
		$this->assertTrue(self::find("->whereSeason('BETWEEN', new \\Sql(\$first.' AND '.\$last))"));
		$this->assertTrue(self::find("->where('m1.date', 'NOT BETWEEN', new Sql(\$a.' AND '.\$b))"));
		$this->assertTrue(self::find("return new \\Sql(\$mItem->format(\$from).' AND '.\$mItem->format(\$to));"), 'une fonction qui rend l\'intervalle');
		$this->assertTrue(self::find("->where('m1.date BETWEEN '.Cashflow::model()->format(\$a).' AND '.Cashflow::model()->format(\$b))"), 'un BETWEEN écrit dans la condition');
		$this->assertFalse(self::find("'accountLabel = '.Operation::model()->format(\$label).' AND '."), 'deux conditions jointes');
		$this->assertFalse(self::find("->whereDate('BETWEEN', [\$from, \$to])"), 'la forme juste');
		$this->assertFalse(self::find("->whereDeliveryDate('BETWEEN', new \\Sql('CURRENT_DATE - INTERVAL 12 MONTH AND CURRENT_DATE'))"), 'un intervalle calculé par le SQL');

	}

}
?>
