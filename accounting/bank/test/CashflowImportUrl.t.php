<?php
namespace bank;

/**
 * « Importer en comptabilité », sur une opération bancaire en attente et rapprochée, ouvre l'écran
 * d'import du mois de l'opération dans l'exercice de sa date. La liste bancaire affiche des opérations
 * hors de l'exercice consulté, et l'écran des achats refuse un mois qui sort de son exercice : constat de
 * la production le 07/12/2026, neuf 404 sur `/import/achats` en une minute, le lien ne portant aucun
 * exercice. L'écran des ventes ne refusait pas, il ouvrait le dernier mois de l'exercice consulté.
 *
 * L'adresse est un contrat que l'œil ne voit pas : la route lit l'exercice dans l'adresse, à défaut
 * l'exercice consulté, puis le mois. Le test rejoue cette lecture sur l'adresse rendue.
 *
 * Les éléments se construisent en mémoire : l'adresse ne lit que les dates des exercices, le statut de
 * l'opération et son rapprochement.
 *
 * Lancement : dev/test package=bank file=CashflowImportUrl
 */
class CashflowImportUrlTest extends \Test {

	private const STRUCTURE = \structure\FixtureLib::F1;

	public function testThePurchaseLinkOpensTheFinancialYearOfTheDate(): void {

		[$eFinancialYear2025, $eFinancialYear2026, $cFinancialYear] = $this->getFinancialYears();

		$eCashflow = $this->getCashflow('2026-08-14', $eFinancialYear2026, Reconciliation::INVOICING, \invoicing\Invoicing::IN);
		$url = $this->getUrl($eCashflow);

		$this->assertTrue(str_contains($url, '/import/achats?'), 'une facture reçue s\'importe depuis l\'écran des achats');

		[$eFinancialYearRead, $from] = $this->readRoute($url, $eFinancialYear2025, $cFinancialYear);

		$this->assertTrue($eFinancialYearRead->is($eFinancialYear2026), 'depuis l\'exercice 2025, la route lit l\'exercice 2026 de l\'opération');
		$this->assertEquals(['2026-08-01', '2026-08-31'], \preaccounting\PurchaseLib::getMonthInFinancialYear($eFinancialYearRead, $from), 'l\'écran des achats ouvre août 2026 au lieu de répondre 404');

	}

	public function testTheSaleLinkOpensTheMonthOfTheOperation(): void {

		[$eFinancialYear2025, $eFinancialYear2026, $cFinancialYear] = $this->getFinancialYears();

		$eCashflow = $this->getCashflow('2025-03-20', $eFinancialYear2025, Reconciliation::INVOICE);
		$url = $this->getUrl($eCashflow);

		$this->assertTrue(str_contains($url, '/import/ventes?type=invoice&'), 'une facture émise s\'importe depuis l\'écran des ventes');

		[$eFinancialYearRead, $from] = $this->readRoute($url, $eFinancialYear2026, $cFinancialYear);

		$this->assertTrue($eFinancialYearRead->is($eFinancialYear2025), 'depuis l\'exercice 2026, la route lit l\'exercice 2025 de l\'opération');
		$this->assertEquals(['2025-03-01', '2025-12-31'], \preaccounting\PreaccountingLib::determineFromTo($eFinancialYearRead, $from, NULL), 'l\'écran des ventes part de mars 2025, pas de la fin de l\'exercice consulté');

	}

	/** Une date hors de tout exercice n'a pas d'écran d'import : le menu ne propose pas un lien qui répondrait 404. */
	public function testNoLinkWithoutFinancialYear(): void {

		$eCashflow = $this->getCashflow('2027-02-03', new \financialYear\FinancialYear(), Reconciliation::INVOICING, \invoicing\Invoicing::IN);

		$this->assertEquals(NULL, $this->getUrl($eCashflow), 'aucune adresse d\'import pour une opération hors de tout exercice');

	}

	/**
	 * Hors de tout exercice, le menu propose de créer l'exercice, comme sur une opération non rapprochée : c'est la
	 * suite d'un exercice que la structure n'a pas encore ouvert, et l'import viendra après lui.
	 */
	public function testTheMenuOffersToCreateTheFinancialYear(): void {

		[, $eFinancialYear2026] = $this->getFinancialYears();

		$eCashflow = $this->getCashflow('2027-02-03', new \financialYear\FinancialYear(), Reconciliation::INVOICING, \invoicing\Invoicing::IN);
		$eCashflow['type'] = Cashflow::DEBIT;
		$eCashflow['amount'] = -120.0;
		$eCashflow['reconciliationStatus'] = Cashflow::TOTAL;
		$eCashflow['cOperationCashflow'] = new \Collection();
		$eCashflow['isFinancialYearMissing'] = TRUE;
		$eCashflow['isFinancialYearCreatable'] = TRUE;

		$eStructure = new \structure\Structure(['id' => self::STRUCTURE, 'eFinancialYear' => $eFinancialYear2026, 'canCreateFinancialYear' => TRUE]);

		$ui = new class extends CashflowUi {

			public function renderMenu(\structure\Structure $eStructure, Cashflow $eCashflow): string {
				return $this->getAccounting($eStructure, $eCashflow, new \Collection())['menu'];
			}

		};

		$menu = $ui->renderMenu($eStructure, $eCashflow);

		$this->assertTrue(str_contains($menu, '/financialYear/:create?'), 'le menu mène à la création de l\'exercice');
		$this->assertFalse(str_contains($menu, '/import/'), 'et à aucun écran d\'import');

	}

	/** Deux exercices civils : 2025 clos, 2026 ouvert. */
	private function getFinancialYears(): array {

		$eFinancialYear2025 = new \financialYear\FinancialYear(['id' => 2, 'startDate' => '2025-01-01', 'endDate' => '2025-12-31', 'status' => \financialYear\FinancialYear::CLOSE]);
		$eFinancialYear2026 = new \financialYear\FinancialYear(['id' => 5, 'startDate' => '2026-01-01', 'endDate' => '2026-12-31', 'status' => \financialYear\FinancialYear::OPEN, 'accountingMode' => \financialYear\FinancialYear::ACCOUNTING]);

		return [$eFinancialYear2025, $eFinancialYear2026, new \Collection([2 => $eFinancialYear2025, 5 => $eFinancialYear2026])];

	}

	/** Une opération en attente, rapprochée d'un document, avec l'exercice de sa date que `CashflowLib::prepareList()` lui pose. */
	private function getCashflow(string $date, \financialYear\FinancialYear $eFinancialYearDate, string $source, string $direction = \invoicing\Invoicing::OUT): Cashflow {

		$eReconciliation = new Reconciliation([
			'id' => 1,
			'source' => $source,
			'amount' => -120.0,
			'accountingHash' => NULL,
			'invoicing' => $source === Reconciliation::INVOICING ? new \invoicing\Invoicing(['id' => 1, 'type' => 380, 'direction' => $direction]) : new \invoicing\Invoicing(),
		]);

		return new Cashflow([
			'id' => 1,
			'date' => $date,
			'status' => Cashflow::WAITING,
			'cReconciliation' => new \Collection([1 => $eReconciliation]),
			'eFinancialYearDate' => $eFinancialYearDate,
		]);

	}

	private function getUrl(Cashflow $eCashflow): ?string {

		$ui = new class extends CashflowUi {

			public function renderImportUrl(\structure\Structure $eStructure, Cashflow $eCashflow): ?string {
				return $this->getImportUrl($eStructure, $eCashflow);
			}

		};

		return $ui->renderImportUrl(new \structure\Structure(['id' => self::STRUCTURE]), $eCashflow);

	}

	/**
	 * Ce que la route fait de l'adresse : l'exercice qu'elle nomme (`/exercice/<id>`), sinon l'exercice consulté,
	 * et le paramètre `from`.
	 */
	private function readRoute(string $url, \financialYear\FinancialYear $eFinancialYearViewed, \Collection $cFinancialYear): array {

		$this->assertTrue(str_starts_with($url, '/'.self::STRUCTURE.'/'), 'l\'adresse part de la structure');

		$eFinancialYear = preg_match('#^/[0-9]+/exercice/([0-9]+)/#', $url, $match) ?
			$cFinancialYear[(int)$match[1]] :
			$eFinancialYearViewed;

		parse_str(parse_url($url, PHP_URL_QUERY), $query);

		return [$eFinancialYear, $query['from']];

	}

}
?>
