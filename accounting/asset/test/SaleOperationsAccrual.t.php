<?php
namespace asset;

/**
 * Les écritures du produit d'une vente d'immobilisation, que le panneau de cession montre sans les
 * créer (cadrage du 22/08/2026 : le produit de cession est saisi par l'utilisateur).
 *
 * En trésorerie, une pièce depuis l'opération bancaire : 512 contre le produit et la TVA. À
 * l'engagement, le produit se constate à la date de la cession contre le 462, et l'opération bancaire
 * solde le 462 : deux pièces. Arbitré sur la planche YNg5RDzCdayQZKVAsUnhzK le 20/09/2026 : deux
 * pièces montrées, 462 et non 411.
 *
 * La méthode ne lit que l'exercice qu'on lui passe : les exercices sont construits en mémoire, rien
 * n'est écrit en base. La porte, elle, lit la structure connectée, celle du décor.
 *
 * Tenue : chaque test pose la sienne sur l'exercice qu'il construit, celle du décor F1 n'y entre
 * pas.
 *
 * Lancement : dev/test package=asset file=SaleOperationsAccrual
 */
class SaleOperationsAccrualTest extends AssetFixtureTest {

	private const AMOUNT = 8000.0;
	private const VAT_RATE = 20.0;
	private const DESCRIPTION = 'Vente Tracteur';

	/**
	 * Les quatre régimes en trésorerie : une seule pièce, contre la banque. Exigible sur les encaissements,
	 * la TVA va tout de même au 44571, la banque ayant encaissé le prix.
	 */
	public function testCashAccountingProposesOnePieceFromTheBank(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.' / '.($hasVat ? 'assujettie' : 'non assujettie');

			$operations = $this->withVatChargeability(\structure\Configuration::CASH, fn() => AssetLib::getSaleOperations(
				$this->getFinancialYearInMemory($accountingMode, \financialYear\FinancialYear::CASH),
				self::AMOUNT,
				$hasVat ? self::VAT_RATE : NULL,
				self::DESCRIPTION,
				FALSE
			));

			// Au 757 au livre des recettes aussi : le prix de cession est exclu des recettes (article 64 bis du CGI)
			$productClass = \account\AccountSetting::PRODUCT_ASSET_VALUE_CLASS;

			$expected = $hasVat
				? [['512', 'debit', 9600.0], [$productClass, 'credit', 8000.0], ['44571', 'credit', 1600.0]]
				: [['512', 'debit', 8000.0], [$productClass, 'credit', 8000.0]];

			$this->assertEquals($expected, $this->flatten($operations['sale']), $regime.' : la pièce de vente');
			$this->assertTrue($operations['settlement']->empty(), $regime.' : aucune pièce de règlement en trésorerie');
			$this->assertBalanced($operations['sale'], $regime);

		});

	}

	/**
	 * À l'engagement : le produit contre le 462 à la date de la cession, puis la banque solde le 462. Une
	 * cession que le dernier argument ne dit pas exigible à la livraison l'est à l'encaissement : sa TVA
	 * attend au 44588, sur les débits comme sur les encaissements. Aux débits, c'est le bien corporel cédé à
	 * partir du 1er janvier 2027 (`AssetSetting::SALE_DEBITS_OPTION_CLOSED_FROM`).
	 */
	public function testAccrualProposesTheReceivableThenItsSettlement(): void {

		$eFinancialYear = $this->getFinancialYearInMemory(\financialYear\FinancialYear::ACCOUNTING, \financialYear\FinancialYear::ACCRUAL);

		if($this->assertTrue($eFinancialYear->isAccrualEnabled(), 'la porte de l\'engagement est ouverte sur la structure '.static::STRUCTURE) === FALSE) {
			return;
		}

		foreach([[TRUE, \structure\Configuration::DEBIT], [TRUE, \structure\Configuration::CASH], [FALSE, \structure\Configuration::DEBIT]] as [$hasVat, $vatChargeability]) {

			$case = ($hasVat ? 'avec TVA' : 'sans TVA').', exigible '.$vatChargeability;

			$operations = $this->withVatChargeability($vatChargeability, fn() => AssetLib::getSaleOperations($eFinancialYear, self::AMOUNT, $hasVat ? self::VAT_RATE : NULL, self::DESCRIPTION, FALSE));

			$total = $hasVat ? 9600.0 : 8000.0;

			$expectedSale = $hasVat
				? [['462', 'debit', 9600.0], ['757', 'credit', 8000.0], ['44588', 'credit', 1600.0]]
				: [['462', 'debit', 8000.0], ['757', 'credit', 8000.0]];

			$this->assertEquals($expectedSale, $this->flatten($operations['sale']), $case.' : le produit contre la créance');
			$this->assertEquals([['512', 'debit', $total], ['462', 'credit', $total]], $this->flatten($operations['settlement']), $case.' : la banque solde la créance');

			$this->assertBalanced($operations['sale'], $case.', vente');
			$this->assertBalanced($operations['settlement'], $case.', règlement');

			// Le 462 débité par la vente est exactement celui que le règlement crédite : la créance revient à zéro.
			$this->assertEquals($operations['sale']->first()['amount'], $operations['settlement']->last()['amount'], $case.' : le 462 revient à zéro');

		}

		foreach($operations['sale'] as $eOperation) {
			$this->assertEquals(NULL, $eOperation['date'], 'aucune date : le tableau du panneau n\'en montre pas');
			$this->assertEquals(self::DESCRIPTION, $eOperation['description'], 'le libellé passé est repris');
		}

	}

	/**
	 * Exigible à la livraison (option pour les débits, ou bien affecté au non agricole), la vente s'écrit à la
	 * cession contre le 462, en trésorerie comme à l'engagement, et sa TVA va au 44571 : elle n'attend ni
	 * l'opération bancaire ni le 44588, même chez une structure exigible sur les encaissements (cadrage L2 § 9).
	 */
	public function testChargeableOnDeliveryWritesTheReceivableAndCollectedVat(): void {

		foreach([\financialYear\FinancialYear::CASH, \financialYear\FinancialYear::ACCRUAL] as $accountingType) {

			$operations = $this->withVatChargeability(\structure\Configuration::CASH, fn() => AssetLib::getSaleOperations(
				$this->getFinancialYearInMemory(\financialYear\FinancialYear::ACCOUNTING, $accountingType),
				self::AMOUNT,
				self::VAT_RATE,
				self::DESCRIPTION,
				TRUE
			));

			$this->assertEquals([['462', 'debit', 9600.0], ['757', 'credit', 8000.0], ['44571', 'credit', 1600.0]], $this->flatten($operations['sale']), $accountingType.' : le produit contre la créance, TVA collectée');
			$this->assertEquals([['512', 'debit', 9600.0], ['462', 'credit', 9600.0]], $this->flatten($operations['settlement']), $accountingType.' : la banque solde la créance, sans TVA');

		}

	}

	/** Un exercice de type engagement sans la porte reste sur la consigne de trésorerie. */
	public function testGateClosedKeepsTheBankPiece(): void {

		// La copie publique du dépôt reçoit la liste vide (`#[\ClosedSource]`) : sans structure exclue, la porte n'a pas de côté fermé
		if(\financialYear\FinancialYearSetting::ACCRUAL_STRUCTURE_EXCLUDED === []) {
			$this->assertTrue(new \structure\Structure(['id' => \structure\Structure::getConnected()['id'] + 1])->acceptAccrual(), 'sans structure exclue, toute structure passe la porte');
			return;
		}

		$eStructureConnected = \structure\Structure::getConnected();

		$eStructureOutside = new \structure\Structure(['id' => \financialYear\FinancialYearSetting::ACCRUAL_STRUCTURE_EXCLUDED[0]]);
		\structure\Structure::setConnected($eStructureOutside);

		try {

			$operations = AssetLib::getSaleOperations(
				$this->getFinancialYearInMemory(\financialYear\FinancialYear::ACCOUNTING, \financialYear\FinancialYear::ACCRUAL),
				self::AMOUNT,
				self::VAT_RATE,
				self::DESCRIPTION,
				FALSE
			);

		} finally {
			\structure\Structure::setConnected($eStructureConnected);
		}

		$this->assertEquals('512', $operations['sale']->first()['accountNumber'], 'porte close : la contrepartie reste la banque');
		$this->assertTrue($operations['settlement']->empty(), 'porte close : aucune pièce de règlement');

	}

	/** Un arrondi au centime qui ne déséquilibre pas la pièce. */
	public function testRoundingKeepsThePieceBalanced(): void {

		$operations = AssetLib::getSaleOperations(
			$this->getFinancialYearInMemory(\financialYear\FinancialYear::ACCOUNTING, \financialYear\FinancialYear::ACCRUAL),
			1234.57,
			5.5,
			self::DESCRIPTION,
			FALSE
		);

		$this->assertEquals(67.9, $operations['sale']->last()['amount'], 'TVA de 5,5 % arrondie au centime');
		$this->assertBalanced($operations['sale'], 'arrondi, vente');

	}

	/** Un taux nul est une vente non taxée : la règle vit ici seulement, pour l'aperçu comme pour l'écriture. */
	public function testZeroRateWritesNoVatOperation(): void {

		$operations = AssetLib::getSaleOperations(
			$this->getFinancialYearInMemory(\financialYear\FinancialYear::ACCOUNTING, \financialYear\FinancialYear::ACCRUAL),
			self::AMOUNT,
			0.0,
			self::DESCRIPTION,
			FALSE
		);

		$this->assertEquals([['462', 'debit', 8000.0], ['757', 'credit', 8000.0]], $this->flatten($operations['sale']), 'à 0 %, aucune ligne 44571');

	}

	/** L'aperçu montre les numéros que writeSale() écrira, et non les classes. */
	public function testPreviewShowsCompleteAccountLabels(): void {

		$operations = $this->withVatChargeability(\structure\Configuration::DEBIT, fn() => AssetLib::getSaleOperations(
			$this->getFinancialYearInMemory(\financialYear\FinancialYear::ACCOUNTING, \financialYear\FinancialYear::ACCRUAL),
			self::AMOUNT,
			self::VAT_RATE,
			self::DESCRIPTION,
			TRUE
		));

		$this->assertEquals(['46200000', '75700000', '44571000'], array_values($operations['sale']->makeArray(fn($eOperation) => $eOperation['accountLabel'])), 'vente');
		$this->assertEquals(['51200000', '46200000'], array_values($operations['settlement']->makeArray(fn($eOperation) => $eOperation['accountLabel'])), 'règlement');

	}

	/**
	 * Pose l'exigibilité de la structure connectée sur la configuration qu'elle mémoïse (`Structure::conf()`),
	 * sans rien écrire en base, et la remet en sortant. La pièce n'en dépend pas, seul le dernier argument de
	 * `getSaleOperations()` en décide : le cas qui la fait varier prouve qu'elle n'y entre pas.
	 */
	private function withVatChargeability(string $vatChargeability, \Closure $read): array {

		$eStructure = \structure\Structure::getConnected();
		$vatChargeabilityDecor = $eStructure->conf()['vatChargeability'];

		$eStructure->conf()['vatChargeability'] = $vatChargeability;

		try {
			return $read();
		} finally {
			$eStructure->conf()['vatChargeability'] = $vatChargeabilityDecor;
		}

	}

	private function getFinancialYearInMemory(string $accountingMode, string $accountingType): \financialYear\FinancialYear {

		return new \financialYear\FinancialYear([
			'id' => 1,
			'accountingMode' => $accountingMode,
			'accountingType' => $accountingType,
		]);

	}

	private function flatten(\Collection $cOperation): array {

		return array_values($cOperation->makeArray(fn($eOperation) => [(string)$eOperation['accountNumber'], $eOperation['type'], $eOperation['amount']]));

	}

	private function assertBalanced(\Collection $cOperation, string $case): void {

		$balance = 0.0;

		foreach($cOperation as $eOperation) {
			$balance += ($eOperation['type'] === \journal\Operation::DEBIT) ? $eOperation['amount'] : -$eOperation['amount'];
		}

		$this->assertEquals(0.0, round($balance, 2), $case.' : pièce équilibrée');

	}

}
?>
