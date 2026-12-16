<?php
namespace account;

/**
 * Un compte qui ne propose aucune règle de TVA ne propose pas davantage de taux ni de compte de TVA.
 *
 * Le 757 et le 775 portent la cession d'un bien immobilisé, exonérée ou taxable selon que le bien a ouvert droit
 * à déduction à son achat (article 261 du CGI, 3, 1° a) : seule la structure le sait, et
 * `AccountUi::getVatRuleByAccount()` ne propose aucune règle. Un plan copié avant cette décision relie pourtant
 * son 757 au 44571 : l'autocomplétion de la saisie proposait alors le 44571 et son taux, et une trame déduisait
 * le taux du 44571 pour une ligne qui n'en choisit aucun.
 *
 * Le décor relie, dans la transaction, le 757 et un 775 au 44571 à 20 % sur tous les plans de F1, et rattache
 * le 706 au même 44571 comme témoin : un compte qui propose une règle garde son compte de TVA et son taux.
 *
 * Lancement : dev/test package=account file=AutocompleteWithoutRule
 */
class AutocompleteWithoutRuleTest extends AccountingTest {

	private const DATE = '2026-03-12';

	private const ASSET_DISPOSAL = [AccountSetting::PRODUCT_ASSET_VALUE_CLASS, AccountSetting::PRODUCT_ASSET_VALUE_CLOSED_CLASS];

	private \financialYear\FinancialYear $eFinancialYear;

	public function setUp(): void {

		parent::setUp();

		$this->setClock(self::DATE.' 10:00:00');

		// Sans build() : le décor pose dans la transaction un plan copié avant que le 757 cesse d'être relié au
		// 44571, état que l'écran des comptes ne refuse pas et que le test veut tel quel sur tous les plans
		Account::model()
			->whereClass(AccountSetting::VAT_SELL_CLASS_ACCOUNT)
			->update(['vatRate' => 20.0]);

		Account::model()
			->whereClass('IN', [AccountSetting::PRODUCT_ASSET_VALUE_CLASS, '706'])
			->update(['vatClass' => AccountSetting::VAT_SELL_CLASS_ACCOUNT, 'vatRate' => NULL]);

		$cFinancialYear = \financialYear\FinancialYear::model()
			->select(['id'])
			->getCollection();

		foreach($cFinancialYear as $eFinancialYear) {

			if(Account::model()->whereClass(AccountSetting::PRODUCT_ASSET_VALUE_CLOSED_CLASS)->whereFinancialYear($eFinancialYear)->exists()) {
				continue;
			}

			// Sans build() ni AccountLib::create() : le 775 n'a plus cours depuis le règlement ANC 2022-06, et le
			// plan d'un exercice ouvert avant 2025 qui le porte encore se pose ici tel qu'il a été copié
			$eAccount = new Account([
				'class' => AccountSetting::PRODUCT_ASSET_VALUE_CLOSED_CLASS,
				'description' => 'Produits des cessions d\'éléments d\'actif',
				'vatClass' => AccountSetting::VAT_SELL_CLASS_ACCOUNT,
				'vatRate' => NULL,
				'financialYear' => $eFinancialYear,
				'createdBy' => \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get(),
			]);

			Account::model()->insert($eAccount);

		}

		$this->forgetPlan();

	}

	// Le rollback rend l'assujettissement d'avant, pas la configuration que setRegime() a fait mémoriser
	public function tearDown(): void {

		parent::tearDown();

		\structure\ConfigurationLib::forget($this->eStructure);

	}

	public function testAutocompleteProposesNoVat(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.' / '.($hasVat ? 'assujettie' : 'non assujettie');

			$this->setRegime($accountingMode, $hasVat);

			foreach(self::ASSET_DISPOSAL as $class) {

				$autocomplete = $this->autocomplete($class);

				$this->assertEquals($hasVat ? NULL : \journal\Operation::VAT_0, $autocomplete['vatRule'], $regime.', '.$class.' : aucune règle proposée');
				$this->assertEquals(0.0, (float)$autocomplete['vatRate'], $regime.', '.$class.' : aucun taux proposé');
				$this->assertEquals('', $autocomplete['vatClass'], $regime.', '.$class.' : aucun compte de TVA proposé');
				$this->assertEquals(AccountSetting::VAT_SELL_CLASS_ACCOUNT, $autocomplete['vatClassStd'], $regime.', '.$class.' : le compte de TVA que la règle « Avec TVA » lirait, pour l\'éditeur de trame');

			}

			// Le témoin, relié au même 44571 : sa règle propose le compte de TVA, et son taux sur une structure assujettie
			$autocomplete = $this->autocomplete('706');

			$this->assertEquals(AccountSetting::VAT_SELL_CLASS_ACCOUNT, $autocomplete['vatClass'], $regime.', 706 : le compte de TVA reste proposé');
			$this->assertEquals($hasVat ? 20.0 : 0.0, (float)$autocomplete['vatRate'], $regime.', 706 : le taux de son compte de TVA reste proposé');
			$this->assertEquals('', $autocomplete['vatClassStd'], $regime.', 706 : son compte de TVA est proposé, rien ne dépend de la règle');

		});

	}

	public function testPatternDeducesNoRate(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.' / '.($hasVat ? 'assujettie' : 'non assujettie');

			$this->setRegime($accountingMode, $hasVat);

			foreach(self::ASSET_DISPOSAL as $class) {
				$this->assertEquals(NULL, \journal\PatternLine::getAccountVatRate($class), $regime.', '.$class.' : une trame ne déduit aucun taux du compte');
				// L'éditeur de trame ouvre ou ferme le taux sur le compte de TVA que l'autocomplétion propose, et une trame rechargée sur acceptsVat() : les deux disent la même chose
				$this->assertFalse(\journal\PatternLine::acceptsVat($class), $regime.', '.$class.' : le compte seul n\'ouvre pas la TVA d\'une ligne de trame');
				$this->assertTrue(\journal\PatternLine::acceptsVat($class, \journal\PatternLine::VAT_STD_COLLECTED), $regime.', '.$class.' : la règle « TVA collectée » choisie l\'ouvre');
				// Comme à la saisie (OperationLib::manageVat()), la règle « Avec TVA » choisie lit le compte de TVA du plan
				$this->assertTrue(\journal\PatternLine::acceptsVat($class, \journal\PatternLine::VAT_STD), $regime.', '.$class.' : la règle « Avec TVA » choisie l\'ouvre');
			}

			$this->assertEquals(20.0, \journal\PatternLine::getAccountVatRate('706'), $regime.', 706 : une trame déduit toujours le taux du compte de TVA');
			$this->assertTrue(\journal\PatternLine::acceptsVat('706'), $regime.', 706 : le compte seul ouvre toujours la TVA d\'une ligne de trame');

		});

	}

	/** La ligne saisie sans règle ni taux, comme un 757 choisi sans rien d'autre : ni règle, ni taux, ni ligne de TVA. */
	public function testEntryWritesNoVat(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$regime = $accountingMode.' / '.($hasVat ? 'assujettie' : 'non assujettie');

			$this->setRegime($accountingMode, $hasVat);

			$cOperation = \journal\OperationLib::prepareOperations($this->eStructure, [
				'financialYear' => $this->eFinancialYear['id'],
				'date' => [0 => self::DATE],
				'accountNumber' => [0 => AccountSetting::PRODUCT_ASSET_VALUE_CLASS],
				'accountLabel' => [0 => AccountLabelLib::pad(AccountSetting::PRODUCT_ASSET_VALUE_CLASS)],
				'description' => [0 => 'Cession sans règle proposée'],
				'document' => [0 => ''],
				'thirdParty' => [0 => ''],
				'type' => [0 => \journal\Operation::CREDIT],
				'amount' => [0 => 1000.00],
			]);

			$this->assertEquals(1, $cOperation->count(), $regime.' : la seule ligne du 757, sans ligne de TVA');

			$eOperation = \journal\Operation::model()
				->select(['vatRule', 'vatRate', 'vatAccountNumber'])
				->whereId($cOperation->first()['id'])
				->get();

			$this->assertEquals($hasVat ? NULL : \journal\Operation::VAT_0, $eOperation['vatRule'], $regime.' : aucune règle enregistrée');
			$this->assertEquals(0.0, (float)$eOperation['vatRate'], $regime.' : aucun taux enregistré');
			$this->assertEquals(NULL, $eOperation['vatAccountNumber'], $regime.' : aucun compte de TVA enregistré');

		});

	}

	private function autocomplete(string $class): array {

		$eAccount = AccountLib::askByClass($class, $this->eFinancialYear);

		AccountLib::applyVatRule($this->eStructure, new \Collection([$eAccount]), $this->eFinancialYear, self::DATE);

		return AccountUi::getAutocomplete($this->eStructure, $eAccount, new \Search(['withVat' => TRUE]));

	}

	private function setRegime(string $accountingMode, bool $hasVat): void {

		$this->eFinancialYear = $this->financialYearByYear('2026');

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
		$this->forgetPlan();

	}

	// Le plan mémoïsé par AccountLib::deferred() garderait les comptes lus avant le décor
	private function forgetPlan(): void {

		foreach(['cAccountByKey', 'usedByStructure'] as $property) {
			new \ReflectionProperty(AccountLib::class, $property)->setValue(NULL, []);
		}

	}

}
?>
