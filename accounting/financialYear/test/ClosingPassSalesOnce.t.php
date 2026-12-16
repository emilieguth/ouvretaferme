<?php
namespace financialYear;

/**
 * L'écran de clôture lit les souscriptions d'abonnement une fois pour ses deux étapes, les créances et dettes
 * (`ClosingAccrualLib`) et les reports (`ClosingDeferralLib`) : `ClosingLib::getChecksData()` les lit et les leur
 * passe, et une étape appelée seule les lit elle-même (`ClosingAccrualLib::getPassSales()`).
 *
 * - l'écran rejoue une fois la première requête de `getPassSales()` en comptabilité complète, à l'engagement comme en
 *   trésorerie, et jamais au livre des recettes, où aucune étape ne lit de souscription ;
 * - ses requêtes ne croissent pas avec le nombre de souscriptions ;
 * - chaque étape appelée seule coûte les requêtes de la même étape qui reçoit la lecture, plus celles de la lecture, et
 *   propose les mêmes lignes, dans le même ordre, aux mêmes montants.
 *
 * Le décor pose deux souscriptions par régime : l'une facturée, réglée et importée, 3 livraisons faites sur 6, qui se
 * reporte au 487 ; l'autre sans facture ni règlement, 2 livraisons faites sur 6, qui se constate au 4181. Le décor des
 * abonnements est celui de `ClosingDeferralPassCashTest`.
 *
 * Lancement : dev/test package=financialYear file=ClosingPassSalesOnce
 */
class ClosingPassSalesOnceTest extends \preaccounting\FecFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	/** La première requête de `ClosingAccrualLib::getPassSales()`, la seule qu'elle joue quand rien n'est vendu. */
	const PASS_SALES_STATEMENT = '/m1\.pass IS NOT NULL.*m1\.preparationStatus/s';

	/**
	 * Les exécutions de la première requête de `getPassSales()` pendant un affichage de l'écran : une en comptabilité
	 * complète, aucune au livre des recettes. Le relevé des requêtes (`Database::getStatements()`) ne garde une requête
	 * qu'à sa seconde exécution dans le processus, et la compte alors deux fois : elle est jouée deux fois avant l'écran,
	 * et l'écran se mesure par l'écart des exécutions.
	 */
	public function testChecksDataReadsPassSalesOnce(): void {

		if($this->requireYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			foreach($this->setDecor($accountingMode, $hasVat) as $accountingType) {

				$label = $accountingMode.' / '.$accountingType.' / '.($hasVat ? 'TVA' : 'sans TVA');

				$this->setAccountingType($accountingType);

				$eStructure = $this->getStructureAccounting();
				$eFinancialYear = $this->getFinancialYear();

				\Database::setServerTiming(TRUE);

				try {

					// Deux fois : la seconde exécution porte la requête au relevé, avec la première
					ClosingAccrualLib::getPassSales($eStructure, $eFinancialYear);
					ClosingAccrualLib::getPassSales($eStructure, $eFinancialYear);

					$before = $this->countPassSalesExecutions();
					ClosingLib::getChecksData($eStructure, $eFinancialYear);
					$after = $this->countPassSalesExecutions();

				} finally {
					\Database::setServerTiming(FALSE);
				}

				$this->assertEquals(
					($accountingMode === FinancialYear::ACCOUNTING) ? 1 : 0,
					$after - $before,
					$label.' : les souscriptions lues '.(($accountingMode === FinancialYear::ACCOUNTING) ? 'une fois pour les deux étapes' : 'par aucune étape')
				);

			}

		});

	}

	/**
	 * Les requêtes de l'écran avec deux souscriptions de plus : autant, à l'engagement comme en trésorerie, la lecture
	 * portant sur toutes à la fois.
	 */
	public function testChecksDataQueriesDoNotGrowWithPasses(): void {

		if($this->requireYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$accountingTypes = $this->setDecor($accountingMode, $hasVat);

			$count = function(string $accountingType): int {

				$this->setAccountingType($accountingType);

				$eStructure = $this->getStructureAccounting();
				$eFinancialYear = $this->getFinancialYear();

				// Une première lecture à vide remplit les caches que les deux mesures liraient sinon une fois de moins
				ClosingLib::getChecksData($eStructure, $eFinancialYear);

				return $this->countQueries(fn() => ClosingLib::getChecksData($eStructure, $eFinancialYear));

			};

			$queries = [];

			foreach($accountingTypes as $accountingType) {
				$queries[$accountingType] = $count($accountingType);
			}

			$this->setDecor($accountingMode, $hasVat);

			foreach($accountingTypes as $accountingType) {
				$this->assertEquals($queries[$accountingType], $count($accountingType), $accountingMode.' / '.$accountingType.' / '.($hasVat ? 'TVA' : 'sans TVA').' : autant de requêtes avec deux souscriptions de plus');
			}

		});

	}

	/**
	 * Chaque étape appelée seule lit les souscriptions elle-même : elle coûte la même étape qui les reçoit, plus la
	 * lecture, sauf au livre des recettes, où elle n'en lit aucune. Elle propose les mêmes lignes, dans le même ordre, aux
	 * mêmes montants.
	 */
	public function testStepAloneReadsPassSales(): void {

		if($this->requireYear() === FALSE) {
			return;
		}

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			foreach($this->setDecor($accountingMode, $hasVat) as $accountingType) {

				$label = $accountingMode.' / '.$accountingType.' / '.($hasVat ? 'TVA' : 'sans TVA');

				$this->setAccountingType($accountingType);

				$eStructure = $this->getStructureAccounting();
				$eFinancialYear = $this->getFinancialYear();
				$cAccount = \account\AccountLib::deferred($eStructure, $eFinancialYear);

				$passSales = ClosingAccrualLib::getPassSales($eStructure, $eFinancialYear);
				$queriesPassSales = ($accountingMode === FinancialYear::ACCOUNTING) ? $this->countQueries(fn() => ClosingAccrualLib::getPassSales($eStructure, $eFinancialYear)) : 0;

				$steps = [
					'créances et dettes' => fn(?array $passSales) => ClosingAccrualLib::getCandidatesWithExcluded($eStructure, $eFinancialYear, $cAccount, $passSales),
					'reports' => fn(?array $passSales) => ClosingDeferralLib::getCandidatesWithExcluded($eStructure, $eFinancialYear, $cAccount, $passSales),
				];

				foreach($steps as $step => $run) {

					// Une première lecture à vide remplit les caches que les deux mesures liraient sinon une fois de moins
					$run(NULL);

					$alone = NULL;
					$shared = NULL;

					$queriesAlone = $this->countQueries(function() use($run, &$alone) {
						$alone = $run(NULL);
					});

					$queriesShared = $this->countQueries(function() use($run, $passSales, &$shared) {
						$shared = $run($passSales);
					});

					$this->assertEquals($queriesShared + $queriesPassSales, $queriesAlone, $label.', '.$step.' : seule, l\'étape lit les souscriptions elle-même');
					$this->assertEquals($this->getLines($alone['candidates']), $this->getLines($shared['candidates']), $label.', '.$step.' : les mêmes lignes, seule ou avec la lecture reçue');
					$this->assertEquals($this->getExcluded($alone['excluded']), $this->getExcluded($shared['excluded']), $label.', '.$step.' : les mêmes écartées, seule ou avec la lecture reçue');

				}

				if($accountingMode === FinancialYear::ACCOUNTING) {
					$this->assertDecorPresent(
						count($this->getLines(ClosingAccrualLib::getCandidates($eStructure, $eFinancialYear, $cAccount), ClosingAccrualLib::SOURCE_PASS)) > 0 and
						count($this->getLines(ClosingDeferralLib::getCandidates($eStructure, $eFinancialYear, $cAccount), ClosingDeferralLib::SOURCE_PASS)) > 0,
						$label.' : une souscription proposée par chaque étape'
					);
				}

			}

		});

	}

	/** L'exercice 2026 de la structure, le jour posé en 2026. */
	private function requireYear(): bool {

		$this->setClock('2026-11-16 10:00:00');

		return $this->requireFinancialYear();

	}

	/**
	 * Le régime, puis deux souscriptions en trésorerie, la première facturée, réglée et importée, la seconde sans rien :
	 * l'import fait entrer le règlement en produit à sa date. Rend les tenues que le régime autorise.
	 *
	 * @return list<string>
	 */
	private function setDecor(string $accountingMode, bool $hasVat): array {

		$this->setAccountingMode($accountingMode);
		$this->setAccountingType(FinancialYear::CASH);
		$this->setHasVat($hasVat);

		$eSale = $this->createPassSale(6, 3, $hasVat, [[63.30, 5.5]]);
		$eInvoice = $this->createInvoice($eSale);

		$this->addPaymentReconciled($eInvoice, 63.30);
		$this->import();

		$this->createPassSale(6, 2, $hasVat, [[63.30, 5.5]]);

		return match($accountingMode) {
			FinancialYear::ACCOUNTING => [FinancialYear::ACCRUAL, FinancialYear::CASH],
			FinancialYear::CASH_RECEIPTS => [FinancialYear::CASH],
		};

	}

	private function countPassSalesExecutions(): int {

		$executions = 0;

		foreach(\Database::getStatements() as $statement) {
			if(preg_match(self::PASS_SALES_STATEMENT, $statement['statement']) === 1) {
				$executions += $statement['executions'];
			}
		}

		return $executions;

	}

	/** Ce qu'une ligne proposée dit : sa clé, sa source, ses montants et ses comptes, dans l'ordre de la liste. */
	private function getLines(array $candidates, ?string $source = NULL): array {

		$lines = [];

		foreach($candidates as $candidate) {

			if($source !== NULL and $candidate['source'] !== $source) {
				continue;
			}

			$lines[] = $this->getLine($candidate);

		}

		return $lines;

	}

	/** Ce qu'une ligne proposée dit : sa clé, sa source, son montant HT et ses comptes. */
	private function getLine(array $candidate): array {
		return [$candidate['key'], $candidate['source'], $candidate['amountExcludingVat'], $candidate['accounts']];
	}

	/**
	 * Ce que l'étape écarte, comparable d'un appel à l'autre : un exercice par son identifiant, une ligne écartée par ce
	 * qu'elle dit, le reste tel quel. Un élément relu est un autre objet.
	 */
	private function getExcluded(array $excluded): array {

		$values = [];

		foreach($excluded as $key => $value) {

			if($value instanceof \Element) {
				$values[$key] = $value->empty() ? NULL : $value['id'];
			} else if(is_array($value) and isset($value['source'])) {
				$values[$key] = $this->getLine($value);
			} else if(is_array($value)) {
				$values[$key] = $this->getExcluded($value);
			} else {
				$values[$key] = $value;
			}

		}

		return $values;

	}

	/** L'import des règlements de factures du mois, qui fait entrer en produit le règlement rapproché. */
	private function import(): void {

		$this->setAdminOnline();

		\preaccounting\ImportLib::do($this->getStructureAccounting(), 'invoice', substr(\Clock::date(), 0, 7).'-01', $this->getRegister(), \invoicing\Invoicing::OUT);

	}

	/** L'assujettissement de la structure, écrit en base et relu par la structure connectée, qui le mémoïse. */
	private function setHasVat(bool $hasVat): void {

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\Structure::getConnected()->conf()['hasVat'] = $hasVat;

	}

}
?>
