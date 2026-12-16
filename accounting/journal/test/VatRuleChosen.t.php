<?php
namespace journal;

/**
 * La règle de TVA d'une écriture saisie (`Operation::properties()`, étape `vat` de `vatRule`). Une ligne écrite sans
 * règle reçoit celle de son compte (`AccountLib::getVatRule()`), comme à l'import ; « Aucune règle » choisie dans le
 * formulaire, qui poste une chaîne vide, tient à l'enregistrement. Sur une structure non assujettie, toute ligne est
 * exonérée, quoi qu'on poste.
 *
 * Le 757 ne reçoit aucune règle de son compte : sa cession est exonérée ou taxable selon que le bien a ouvert droit à
 * déduction (article 261 du CGI, 3, 1° a), ce que seule la structure sait. Le 775, qui porte les cessions des
 * exercices ouverts avant 2025 (règlement ANC 2022-06), non plus ; les autres comptes du 77 restent hors champ.
 *
 * Lancement : dev/test package=journal file=VatRuleChosen
 */
class VatRuleChosenTest extends \account\AccountingTest {

	private const DATE = '2026-03-12';

	private \financialYear\FinancialYear $eFinancialYear;

	// Le rollback rend l'assujettissement d'avant, pas la configuration que setRegime() a fait mémoriser
	public function tearDown(): void {

		parent::tearDown();

		\structure\ConfigurationLib::forget($this->eStructure);

	}

	public function testNoRuleChosenIsKept(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.' / '.($hasVat ? 'assujettie' : 'non assujettie');

			$this->setRegime($accountingMode, $hasVat);

			// Un achat, que son compte range en TVA déductible, et un salaire, hors champ
			foreach(['60611', '6411'] as $class) {

				$vatRule = $this->createByEntry($class, ['vatRule' => [0 => '']]);

				$this->assertEquals($hasVat ? NULL : Operation::VAT_0, $vatRule, $regime.', '.$class.' : « Aucune règle » choisie est enregistrée');

			}

		});

	}

	public function testNoRulePostedTakesTheAccountRule(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.' / '.($hasVat ? 'assujettie' : 'non assujettie');

			$this->setRegime($accountingMode, $hasVat);

			$expected = [
				'60611' => Operation::VAT_STD_DEDUCTIBLE,
				'6411' => Operation::VAT_HC,
			];

			foreach($expected as $class => $vatRule) {
				$this->assertEquals($hasVat ? $vatRule : Operation::VAT_0, $this->createByEntry($class, []), $regime.', '.$class.' : une ligne écrite sans règle reçoit celle du compte');
			}

		});

	}

	public function testAssetDisposalProposesNoRule(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.' / '.($hasVat ? 'assujettie' : 'non assujettie');

			$this->setRegime($accountingMode, $hasVat);

			foreach([\account\AccountSetting::PRODUCT_ASSET_VALUE_CLASS, '75710000'] as $class) {

				$eAccount = new \account\Account(['class' => $class, 'vatClass' => NULL]);

				$this->assertEquals($hasVat ? NULL : Operation::VAT_0, \account\AccountLib::getVatRule($this->eStructure, $eAccount, $this->eFinancialYear, self::DATE), $regime.', '.$class.' : le compte ne propose aucune règle');

			}

			$fw = new \FailWatch();

			$eOperation = new Operation([
				'manualFrom' => NULL,
				'accountNumberBefore' => NULL,
				'vatRuleBefore' => NULL,
			]);

			// La règle est dans la liste sans être postée, comme une ligne que buildIndex() lit sans son champ
			$eOperation->build(['financialYear', 'date', 'accountNumber', 'type', 'vatRule'], [
				'financialYear' => $this->eFinancialYear['id'],
				'date' => self::DATE,
				'accountNumber' => \account\AccountSetting::PRODUCT_ASSET_VALUE_CLASS,
				'type' => Operation::CREDIT,
			], new \PropertyList(origin: 'entry'));

			$this->assertTrue($fw->ok(), $regime.' : la ligne en 757 se construit, lu : '.json_encode($fw->get()));
			$this->assertEquals($hasVat ? NULL : Operation::VAT_0, $eOperation['vatRule'], $regime.' : une ligne en 757 écrite sans règle reste sans règle');

		});

	}

	public function testClosedAssetDisposalProposesNoRule(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.' / '.($hasVat ? 'assujettie' : 'non assujettie');

			$this->setRegime($accountingMode, $hasVat);

			$expected = [
				\account\AccountSetting::PRODUCT_ASSET_VALUE_CLOSED_CLASS => NULL,
				'77500000' => NULL,
				'771' => Operation::VAT_HC,
				'777' => Operation::VAT_HC,
			];

			foreach($expected as $class => $vatRule) {

				$eAccount = new \account\Account(['class' => (string)$class, 'vatClass' => NULL]);

				$this->assertEquals($hasVat ? $vatRule : Operation::VAT_0, \account\AccountLib::getVatRule($this->eStructure, $eAccount, $this->eFinancialYear, self::DATE), $regime.', '.$class.' : la règle proposée');

			}

		});

	}

	private function setRegime(string $accountingMode, bool $hasVat): void {

		$this->eFinancialYear = $this->financialYearByYear('2026');

		$this->setClock(self::DATE.' 10:00:00');

		// Sans build() : l'écran de l'exercice refuse de changer la tenue d'un exercice qui porte des écritures, et
		// l'assujettissement se choisit dans la configuration, que le cas ne fait que lire
		\financialYear\FinancialYear::model()
			->whereId($this->eFinancialYear['id'])
			->update([
				'accountingMode' => $accountingMode,
				'accountingType' => match($accountingMode) {
					\financialYear\FinancialYear::ACCOUNTING => \financialYear\FinancialYear::ACCRUAL,
					\financialYear\FinancialYear::CASH_RECEIPTS => \financialYear\FinancialYear::CASH,
				},
			]);

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\ConfigurationLib::forget($this->eStructure);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$this->eFinancialYear = $this->financialYearByYear('2026');

	}

	/**
	 * La ligne saisie au journal, sans TVA, que le POST du formulaire construirait, et la règle relue en base. La règle
	 * se poste dans `$vatRule` (`['vatRule' => [0 => '']]` pour « Aucune règle »), ou ne se poste pas.
	 */
	private function createByEntry(string $class, array $vatRule): ?string {

		$cOperation = OperationLib::prepareOperations($this->eStructure, [
			'financialYear' => $this->eFinancialYear['id'],
			'date' => [0 => self::DATE],
			'accountNumber' => [0 => $class],
			'accountLabel' => [0 => \account\AccountLabelLib::pad($class)],
			'description' => [0 => 'Règle de TVA choisie '.$class],
			'document' => [0 => ''],
			'thirdParty' => [0 => ''],
			'type' => [0 => Operation::DEBIT],
			'amount' => [0 => 100.00],
			'vatRate' => [0 => 0.0],
			'vatValue' => [0 => 0.0],
		] + $vatRule);

		return Operation::model()
			->select(['vatRule'])
			->whereId($cOperation->first()['id'])
			->get()['vatRule'];

	}

}
?>
