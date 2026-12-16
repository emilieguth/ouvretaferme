<?php
namespace journal;

/**
 * L'écart de règlement d'une recette du cahier de caisse au livre-journal des recettes (lot remise-ecart, verdict de
 * droit du 14/12/2026). Les recettes à retenir sont les sommes encaissées (article 64 bis du CGI, I) : une vente de
 * 16,50 € encaissée 16,00 € entre au livre pour 16,00 €, une vente de 16,00 € encaissée 16,50 € pour 16,50 €. Le cahier
 * écrit l'écart au débit du 658 ou au crédit du 758 (`\cash\SuggestionLib::importCreateGap()`), dans le groupe d'une
 * ligne de vente, de facture ou de cagnotte : c'est ce groupe qui la distingue d'une pénalité ou d'une indemnité
 * passées aux mêmes comptes, qui n'entrent pas.
 *
 * Attendus posés à la main : 16,50 - 0,50 + 16,00 + 0,50 + 0,30 + 0,20 = 33,00, dont aucune aide.
 *
 * Lancement : dev/test package=journal file=IncomeBookCashGap
 */
class IncomeBookCashGapTest extends MicroBookFixtureTest {

	const YEAR = 2025;
	const DESCRIPTION = 'Recette du décor de l\'écart de règlement';

	public function testTheMicroBaBookKeepsTheSumReceived(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.' / '.($hasVat ? 'assujettie' : 'non assujettie').' : ';

			$this->setMicroBa(self::YEAR);

			$this->assertReceived($regime, $accountingMode, IncomeBookLib::AGRICULTURAL);

		});

	}

	/** La micro-entreprise lit les mêmes comptes dans sa propre section, et l'écart ne compte pas dans la part hors des ventes. */
	public function testTheMicroEntrepriseBookKeepsTheSumReceived(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.' / '.($hasVat ? 'assujettie' : 'non assujettie').' : ';

			$this->updateFinancialYear($this->financialYearByYear((string)self::YEAR), [
				'legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL,
				'taxSystem' => \financialYear\FinancialYear::MICRO_ENTREPRISE,
			]);

			$this->assertReceived($regime, $accountingMode, IncomeBookLib::MICRO_ENTREPRISE);

		});

	}

	/**
	 * Les ventes, leurs écarts dans les deux sens, le pourboire d'une cagnotte et le trop-perçu d'une facture, puis ce qui
	 * passe aux mêmes comptes sans venir d'une recette du cahier : une pénalité et une indemnité saisies au journal, une
	 * indemnité saisie au cahier, un écart de comptage, et l'écart d'une facture électronique, dont le sens ne se lit pas
	 * sans elle.
	 */
	private function assertReceived(string $regime, string $accountingMode, string $category): void {

		$eFinancialYear = $this->financialYearByYear((string)self::YEAR);
		$this->updateFinancialYear($eFinancialYear, ['accountingMode' => $accountingMode]);

		$eRegister = $this->createRegister();

		$before = $this->getSection($category);

		$this->createReceipt($eRegister, \cash\Cash::SELL_SALE, '701', Operation::CREDIT, 16.50);
		$this->createReceipt($eRegister, \cash\Cash::SELL_SALE, '658', Operation::DEBIT, 0.50);
		$this->createReceipt($eRegister, \cash\Cash::SELL_SALE, '701', Operation::CREDIT, 16.00);
		$this->createReceipt($eRegister, \cash\Cash::SELL_SALE, '758', Operation::CREDIT, 0.50);
		$this->createReceipt($eRegister, \cash\Cash::WALLET, '758', Operation::CREDIT, 0.30);
		$this->createReceipt($eRegister, \cash\Cash::SELL_INVOICE, '758', Operation::CREDIT, 0.20);

		$this->createOperation($eFinancialYear, '658', Operation::DEBIT, 5.00);
		$this->createOperation($eFinancialYear, '758', Operation::CREDIT, 7.00);
		$this->createReceipt($eRegister, \cash\Cash::SELL_MANUAL, '758', Operation::CREDIT, 3.00);
		$this->createReceipt($eRegister, \cash\Cash::OTHER, '758', Operation::CREDIT, 2.00);
		$this->createReceipt($eRegister, \cash\Cash::BALANCE, '658', Operation::DEBIT, 1.00);
		$this->createReceipt($eRegister, \cash\Cash::INVOICING, '658', Operation::DEBIT, 4.00);

		$after = $this->getSection($category);

		$this->assertEquals(33.0, round($after['total'] - $before['total'], 2), $regime.'la section retient la somme encaissée, l\'écart en moins comme en plus, et rien des autres lignes au 658 ou au 758');
		$this->assertEquals(0.0, round($after['aid'] - $before['aid'], 2), $regime.'l\'écart ne compte pas dans la part hors des ventes');

		$idsBefore = $before['cOperation']->getIds();
		$cOperationGap = $after['cOperation']->find(fn(Operation $eOperation) => in_array($eOperation['id'], $idsBefore) === FALSE and $eOperation['isCashGap']);

		$this->assertEquals(
			[-0.50, 0.50, 0.30, 0.20],
			array_values($cOperationGap->getColumn('income')),
			$regime.'chaque écart entre avec son signe'
		);

	}

	/** Une ligne du cahier importée en comptabilité : son écriture porte l'empreinte que la ligne garde. */
	private function createReceipt(\cash\Register $eRegister, string $source, string $class, string $type, float $amount): void {

		$hash = OperationLib::generateHash(JournalSetting::HASH_LETTER_IMPORT_SELLING);

		$this->createCash($eRegister, '2025-06-01', ($type === Operation::CREDIT) ? \cash\Cash::CREDIT : \cash\Cash::DEBIT, $source, $amount, accountingHash: $hash, accountNumber: $class);
		$this->createOperation($this->financialYearByYear((string)self::YEAR), $class, $type, $amount, hash: $hash);

	}

	/** La section de l'année, vide si elle n'a pas de ligne. */
	private function getSection(string $category): array {

		$this->forget();

		return IncomeBookLib::getSections(IncomeBookLib::getStartDate(self::YEAR), IncomeBookLib::getEndDate(self::YEAR), IncomeBookLib::getFinancialYears(self::YEAR))[$category] ?? ['total' => 0.0, 'aid' => 0.0, 'cOperation' => new \Collection()];

	}

}
?>
