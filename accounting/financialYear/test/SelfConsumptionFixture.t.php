<?php
namespace financialYear;

/**
 * Le décor commun des valeurs d'autoconsommation et de la TVA à rendre, monté sur F2 dans la transaction de
 * la méthode.
 *
 * F2 est une entreprise individuelle au livre des recettes, non assujettie, dont l'exercice 2026 est ouvert
 * et dont le plan porte le 108, le 73, le 44571 et le 44552. Chaque cas en fait la structure qu'il lui faut :
 * forme juridique, tenue, choix du GAEC et assujettissement se posent par `setRegime()`, les comptes
 * courants d'associés et les clients en autoconsommation par `openAssociateAccount()` et `createCustomer()`.
 * `setRegime()` reçoit la tenue et l'assujettissement que `eachRegime()` donne au cas qui l'appelle.
 */
abstract class SelfConsumptionFixtureTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F2;

	const ADMIN = 'decor.f2.admin@example.org';

	/** Une EARL, société au sens de R14 : ni entreprise individuelle ni GAEC. */
	const LEGAL_CATEGORY_COMPANY = 6598;

	protected FinancialYear $eFinancialYear;

	private \user\User $eUserInitial;

	public function setUp(): void {

		parent::setUp();

		$this->eUserInitial = \user\ConnectionLib::getOnline();

		// createdBy est un SPECIAL(user), lu sur l'utilisateur connecté
		\user\ConnectionLib::setOnline(\user\User::model()
			->select(\user\User::getSelection())
			->whereEmail(self::ADMIN)
			->get());

		$this->eFinancialYear = $this->financialYearByYear('2026');

	}

	public function tearDown(): void {

		\user\ConnectionLib::setOnline($this->eUserInitial);

		parent::tearDown();

		// Le rollback a rendu l'assujettissement du décor, le mémo garderait celui du cas
		\structure\ConfigurationLib::forget($this->eStructure);

	}

	/**
	 * Pose la tenue, la forme juridique et le choix du GAEC sur l'exercice 2026, et l'assujettissement sur la
	 * structure, puis relit l'exercice.
	 */
	protected function setRegime(string $accountingMode, bool $hasVat, int $legalCategory, ?string $selfConsumptionVat = NULL): void {

		// Sans build() : le cas pose le régime d'un exercice ouvert que l'écran ne laisse pas changer d'un geste,
		// la forme juridique se lisant sur la structure et le choix du GAEC n'ayant pas encore d'écran (lot 3)
		FinancialYear::model()
			->whereId($this->eFinancialYear['id'])
			->update([
				'accountingMode' => $accountingMode,
				'accountingType' => match($accountingMode) {
					FinancialYear::ACCOUNTING => FinancialYear::ACCRUAL,
					FinancialYear::CASH_RECEIPTS => FinancialYear::CASH,
				},
				'legalCategory' => $legalCategory,
				'selfConsumptionVat' => $selfConsumptionVat,
				'status' => FinancialYear::OPEN,
				'closeDate' => NULL,
			]);

		// Sans build() : le cas pose l'assujettissement, que le formulaire de la configuration n'a pas à valider ici
		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\structure\ConfigurationLib::forget($this->eStructure);
		FinancialYearLib::deleteCache($this->eStructure);

		$this->eFinancialYear = FinancialYearLib::getById($this->eFinancialYear['id']);

	}

	/** Clôture l'exercice 2026 ; le cas suivant de la boucle le rouvre par `setRegime()`. */
	protected function closeFinancialYear(): void {

		// Sans le Lib : la clôture passe par ses contrôles et ses écritures, le cas n'éprouve que l'état clos
		FinancialYear::model()
			->whereId($this->eFinancialYear['id'])
			->update(['status' => FinancialYear::CLOSE, 'closeDate' => '2027-01-15']);

		FinancialYearLib::deleteCache($this->eStructure);

	}

	/** Ouvre un compte courant d'associé sur l'exercice 2026, rattaché à un tiers neuf. */
	protected function openAssociateAccount(string $class): void {

		$eThirdParty = new \thirdParty\ThirdParty();

		$fw = new \FailWatch();

		$eThirdParty->build(\thirdParty\ThirdPartyLib::getPropertiesCreate(), ['name' => 'Associé du décor '.$class.' '.uniqid()]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('tiers du décor refusé : '.json_encode($fw->get())));

		\thirdParty\ThirdPartyLib::create($eThirdParty);

		// build() est écarté : le numéro est imposé, quand le formulaire d'un compte d'associé prend le
		// suivant libre, et c'est ce numéro que les fiches client désignent
		\account\AccountLib::create(new \account\Account([
			'financialYear' => $this->eFinancialYear,
			'class' => $class,
			'description' => 'Compte courant '.$eThirdParty['name'],
			'thirdParty' => $eThirdParty,
			'visible' => TRUE,
			'status' => \account\Account::ACTIVE,
		]));

		\account\AccountLib::emptyCache($this->eStructure, $this->eFinancialYear);

	}

	/** Un client en autoconsommation, dont la fiche désigne `$accountNumber` comme compte débité. */
	protected function createCustomer(string $name, ?string $accountNumber, int $structure = self::STRUCTURE): \selling\Customer {

		$eCustomer = new \selling\Customer([
			'structure' => \structure\StructureLib::getById($structure),
			'type' => \selling\Customer::PRIVATE,
			'destination' => \selling\Customer::INDIVIDUAL,
			'name' => 'Autoconsommation '.$name.' '.uniqid(),
			'firstName' => 'Décor',
			'lastName' => $name,
			'email' => 'self-consumption-'.uniqid().'@example.org',
			'invoiceCountry' => \user\CountryLib::getByCode('FR'),
			'deliveryCountry' => \user\CountryLib::getByCode('FR'),
			'accountingNature' => \selling\Customer::SELF_CONSUMPTION,
			'accountingAccountNumber' => $accountNumber,
		]);

		// build() est écarté : la nature et le compte se posent sur la fiche par l'écran comptable du client,
		// que ce décor n'a pas à traverser
		\selling\CustomerLib::create($eCustomer);

		return $eCustomer;

	}

	/** Enregistre une valeur par build(), comme le fera l'écran, et rend la valeur et les refus levés. */
	protected function createSelfConsumption(\selling\Customer $eCustomer, float $value, float $vatRate = 5.5, string $periodEnd = '2026-12-31'): array {

		$e = new SelfConsumption([
			'financialYear' => $this->eFinancialYear,
		]);

		$fw = new \FailWatch();

		$e->build(SelfConsumptionLib::getPropertiesCreate(), [
			'customer' => $eCustomer['id'],
			'vatRate' => $vatRate,
			'periodEnd' => $periodEnd,
			'value' => $value,
		]);

		if($fw->ok()) {
			SelfConsumptionLib::create($e);
		}

		return [$e, $fw];

	}

	/** Les lignes d'un groupe, [compte, sens, montant] dans l'ordre d'écriture. */
	protected function readGroup(?string $hash): array {

		if($hash === NULL) {
			return [];
		}

		$cOperation = \journal\Operation::model()
			->select(['accountNumber', 'type', 'amount'])
			->whereHash($hash)
			->sort(['id' => SORT_ASC])
			->getCollection();

		$lines = [];

		foreach($cOperation as $eOperation) {
			$lines[] = [$eOperation['accountNumber'], $eOperation['type'], $eOperation['amount']];
		}

		return $lines;

	}

	protected static function label(string $accountingMode, bool $hasVat): string {
		return $accountingMode.($hasVat ? ', assujettie' : ', non assujettie');
	}

}
?>
