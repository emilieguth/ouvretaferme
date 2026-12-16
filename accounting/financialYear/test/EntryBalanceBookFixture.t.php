<?php
namespace financialYear;

/**
 * Le décor des tests du bilan d'entrée qui suit un livre des recettes (`EntryBalanceBookTest`,
 * `EntryBalanceBookRollBackTest`) : un exercice au livre et le premier exercice au réel qui le suit, sur F5,
 * un compte bancaire, des fiches saisies au livre et la clôture du livre.
 *
 * Abstraite, donc ignorée par `TestLib::run()`.
 */
abstract class EntryBalanceBookFixtureTest extends \preaccounting\FecFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	const INDIVIDUAL = \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL;

	/**
	 * Les deux exercices, et un compte bancaire actif que la structure du décor n'a pas forcément, créé à chaque
	 * méthode : celui de getBankAccount() est mémorisé d'une méthode à l'autre, et la transaction l'efface.
	 */
	protected function createYears(int $year): array {

		\bank\BankAccountLib::create(new \bank\BankAccount([
			'description' => 'Compte bancaire du décor '.$year,
			'accountNumber' => \account\AccountSetting::BANK_ACCOUNT_CLASS,
		]));

		$financialYears = [];

		foreach([[$year, FinancialYear::MICRO_BA, FinancialYear::CASH_RECEIPTS], [$year + 1, FinancialYear::BA_REEL_SIMPLIFIE, FinancialYear::ACCOUNTING]] as [$yearCreated, $taxSystem, $accountingMode]) {

			$eFinancialYear = FinancialYearLib::initializeFirst($this->eStructure, [
				'startDate' => $yearCreated.'-01-01',
				'endDate' => $yearCreated.'-12-31',
				'taxSystem' => $taxSystem,
				'accountingMode' => $accountingMode,
				'accountingType' => FinancialYear::CASH,
				'plan' => FinancialYear::AGRICULTURAL,
				'legalCategory' => self::INDIVIDUAL,
			], origin: 'onboarding');

			$financialYears[] = FinancialYear::model()->select(FinancialYear::getSelection())->whereId($eFinancialYear['id'])->get();

		}

		FinancialYearLib::deleteCache($this->eStructure);

		return $financialYears;

	}

	/**
	 * Une fiche saisie au livre, sans dotation : un livre n'en écrit pas. Sans build() : le décor veut une fiche
	 * mise en service des années avant l'exercice ouvert, ce que le formulaire borne à l'exercice de la saisie.
	 * Sans durée, la fiche n'a pas de plan fiscal ; une durée passée au décor la pose au linéaire, seul mode où
	 * elle se garde (`fiscalDuration.months`).
	 */
	protected function createAsset(string $accountClass, float $value, string $date, float $residualValue = 0.0, ?int $fiscalDuration = NULL): \asset\Asset {

		$eAsset = new \asset\Asset([
			'accountNumber' => $accountClass,
			'accountLabel' => \account\AccountLabelLib::pad($accountClass),
			'value' => $value,
			'residualValue' => $residualValue,
			'description' => 'Bien du décor '.$accountClass,
			'economicMode' => \asset\Asset::WITHOUT,
			'economicDuration' => NULL,
			'fiscalMode' => ($fiscalDuration === NULL) ? \asset\Asset::WITHOUT : \asset\Asset::LINEAR,
			'fiscalDuration' => $fiscalDuration,
			'isExcess' => FALSE,
			'excessAmortization' => 0.0,
			'excessRecovery' => 0.0,
			'economicAmortization' => 0.0,
			'isGrant' => FALSE,
			'acquisitionVat' => FALSE,
			'acquisitionDate' => $date,
			'startDate' => $date,
			'status' => \asset\Asset::ONGOING,
			'createdBy' => \user\ConnectionLib::getOnline(),
		]);

		\asset\Asset::model()->insert($eAsset);

		return \asset\AssetLib::getById($eAsset['id']);

	}

	/** La réponse à la porte de l'assujettissement (`financialYear/page/hasVat.p.php`), pour l'année du livre. */
	protected function setHasVat(FinancialYear $eFinancialYearPrevious): void {

		$eConfiguration = $this->eStructure->conf();

		$fw = new \FailWatch();

		$eConfiguration->build(['hasVat'], ['hasVat' => '1']);

		$fw->validate();

		\structure\ConfigurationLib::updateHasVatForPeriod($eConfiguration, $eFinancialYearPrevious['startDate'], $eFinancialYearPrevious['endDate']);

	}

	/**
	 * L'ouverture telle que la page la lance, l'exercice ouvert posé sur la structure connectée comme
	 * StructureLib::load() le pose : la reprise des fiches le lit.
	 */
	protected function openFinancialYear(FinancialYear $eFinancialYearPrevious, FinancialYear $eFinancialYearNext, array $corrections): void {

		\structure\Structure::getConnected()['eFinancialYear'] = $eFinancialYearNext;

		OpeningLib::open($eFinancialYearPrevious, $eFinancialYearNext, [], $corrections);

	}

	protected function findByAsset(\Collection $cOperation, \asset\Asset $eAsset): \journal\Operation {

		return $cOperation->find(fn($eOperation) => $eOperation['eAsset']->is($eAsset))->first() ?? new \journal\Operation();

	}

	/** Chaque compte bancaire saisi à zéro. */
	protected function getBankInput(\Collection $cOperation): array {

		$input = ['amount' => [], 'type' => []];

		foreach($cOperation as $eOperation) {
			if($eOperation['entryRule'] === EntryBalanceLib::RULE_TREASURY and $eOperation['eBankAccount']->notEmpty()) {
				$input['amount'][$eOperation['entryKey']] = '0';
				$input['type'][$eOperation['entryKey']] = \journal\Operation::DEBIT;
			}
		}

		return $input;

	}

	/** Le livre clos, comme ClosingLib le laisse : la clôture d'un livre n'écrit rien que l'ouverture lise. */
	protected function closePreviousYear(FinancialYear $eFinancialYearPrevious): void {

		FinancialYear::model()->update($eFinancialYearPrevious, ['status' => FinancialYear::CLOSE, 'closeDate' => \Clock::date()]);
		$eFinancialYearPrevious['status'] = FinancialYear::CLOSE;
		$eFinancialYearPrevious['closeDate'] = \Clock::date();

		FinancialYearLib::deleteCache($this->eStructure);

	}

}
?>
