<?php
namespace journal;

/**
 * Le décor commun des éditions du micro (livre-journal des recettes, registre des achats) : une entreprise
 * individuelle au micro-BA montée sur F1 dans la transaction de la méthode, avec ses comptes rangés par
 * catégorie, ses écritures, son cahier de caisse et l'appel de la route distante du PDF.
 *
 * F1 est une EARL au réel, sans activité annexe ni cahier de caisse : chaque cas en fait l'entreprise
 * individuelle au micro-BA qu'il lui faut. Les écritures du décor portent `DESCRIPTION`, propre à chaque
 * test, pour que ses sommes ne lisent que ce que le cas a posé.
 */
abstract class MicroBookFixtureTest extends \account\AccountingTest {

	const DESCRIPTION = 'Écriture du décor des éditions du micro';

	public function tearDown(): void {

		$this->setAncillaryActivity(FALSE);

		parent::tearDown();

	}

	/**
	 * Appelle la route du PDF d'une édition par sa seule clé distante, sans utilisateur ni structure
	 * connectée : seule la route peut connecter la structure dont la porte décide.
	 */
	protected function callPdf(string $route, \financialYear\FinancialYear $eFinancialYear, string $type): \stdClass {

		$url = \Lime::signRemote('accounting', '/'.$route.'?'.http_build_query([
			'structure' => $this->eStructure['id'],
			'financialYear' => $eFinancialYear['id'],
			'type' => $type,
		]));

		parse_str(parse_url($url, PHP_URL_QUERY), $get);

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		$requestUriInitial = $_SERVER['REQUEST_URI'] ?? NULL;
		$_SERVER['REQUEST_URI'] = $url;

		[$getInitial, $requestInitial] = [$_GET, $_REQUEST];
		[$_GET, $_REQUEST] = [$get, $get];

		$eUserInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline(new \user\User());

		// Sans structure connectée : seule la route peut connecter celle dont la porte décide
		\structure\Structure::resetConnected();

		$data = new \stdClass();

		try {
			\Page::execute([new \ReflectionMethod(\Page::class, 'getIndexPages')->invoke(NULL, $route)], $data);
			$data->action = 'aucune action';
		} catch(\ViewAction $action) {
			$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);
			$data->action = \ViewAction::class;
		} catch(\Action $action) {
			$data->action = get_class($action);
		} finally {
			[$_GET, $_REQUEST] = [$getInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
			\user\ConnectionLib::setOnline($eUserInitial);

			if($requestUriInitial === NULL) {
				unset($_SERVER['REQUEST_URI']);
			} else {
				$_SERVER['REQUEST_URI'] = $requestUriInitial;
			}

			\structure\StructureLib::connectDatabase($this->eStructure);
		}

		return $data;

	}

	protected function setMicroBa(int $year): void {

		$this->updateFinancialYear($this->financialYearByYear((string)$year), [
			'legalCategory' => \structure\StructureSetting::CATEGORIE_JURIDIQUE_ENTREPRENEUR_INDIVIDUEL,
			'taxSystem' => \financialYear\FinancialYear::MICRO_BA,
		]);

	}

	/**
	 * Sans build() : le régime fiscal et la forme juridique d'un exercice ne se changent pas par un formulaire
	 * une fois l'exercice clos, ni ses dates une fois des écritures passées, et le décor a besoin de ces états
	 * que `FinancialYear::properties()` refuserait. Les mémos des exercices et des plans suivent.
	 */
	protected function updateFinancialYear(\financialYear\FinancialYear $eFinancialYear, array $values): void {

		\financialYear\FinancialYear::model()->update($eFinancialYear, $values);

		$this->forget();

	}

	protected function forget(): void {

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		foreach(\financialYear\FinancialYearLib::getAll() as $eFinancialYear) {
			\account\AccountLib::emptyCache($this->eStructure, $eFinancialYear);
		}

	}

	protected function setAncillaryActivity(bool $hasAncillaryActivity): void {
		\structure\Structure::getConnected()->conf(\account\Configuration::class)['hasAncillaryActivity'] = $hasAncillaryActivity;
	}

	/** Une fois par méthode : `eachRegime()` repasse par le même décor, et un compte est unique par exercice. */
	protected function createAccount(string $class, \financialYear\FinancialYear $eFinancialYear, string $incomeCategory): void {

		if(\account\Account::model()->whereFinancialYear($eFinancialYear)->whereClass($class)->exists()) {
			return;
		}

		// Sans build() : la catégorie d'un compte se pose au formulaire du plan, que le bout 1 éprouve ; le
		// décor la fixe d'emblée, sur un numéro et un libellé que le test choisit lui-même
		\account\AccountLib::create(new \account\Account([
			'financialYear' => $eFinancialYear,
			'class' => $class,
			'description' => 'Compte du décor des éditions du micro',
			'visible' => TRUE,
			'status' => \account\Account::ACTIVE,
			'incomeCategory' => $incomeCategory,
			// SPECIAL(user) ne se peuple pas hors session web
			'createdBy' => \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get(),
		]));

		$this->forget();

	}

	/**
	 * Une écriture posée par le modèle, avec ce que `OperationLib` aurait calculé (libellé de compte
	 * complété, empreinte) : une édition ne lit que les écritures, et une saisie complète demanderait
	 * sa contrepartie, qui n'est pas l'objet du cas.
	 */
	protected function createOperation(\financialYear\FinancialYear $eFinancialYear, string $class, string $type, float $amount, string $date = '2025-06-01', bool $isOpening = FALSE, \thirdParty\ThirdParty $eThirdParty = new \thirdParty\ThirdParty(), \payment\Method $eMethod = new \payment\Method(), float $vatRate = 0.0, ?string $hash = NULL): void {

		$eOperation = new Operation([
			'financialYear' => $eFinancialYear,
			'date' => $date,
			'accountNumber' => $class,
			'accountLabel' => \account\AccountLabelLib::pad($class),
			'journalCode' => JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_OD),
			'hash' => $hash ?? OperationLib::generateHash(JournalSetting::HASH_LETTER_WRITE),
			'description' => static::DESCRIPTION,
			'type' => $type,
			'amount' => $amount,
			'vatRate' => $vatRate,
			'isOpening' => $isOpening,
			'thirdParty' => $eThirdParty,
			'paymentMethod' => $eMethod,
		]);

		$eOperation['occurredAt'] ??= $eOperation['date'];
		Operation::model()->insert($eOperation);

	}

	/** Le mode Espèces de la structure : unique par (structure, fqn), il se lit s'il existe, sinon se pose. */
	protected function getMethodCash(): \payment\Method {

		$eMethod = \payment\MethodLib::getByFqn($this->eStructure, \payment\MethodLib::CASH);

		if($eMethod->notEmpty()) {
			return $eMethod;
		}

		$eMethod = new \payment\Method([
			'structure' => $this->eStructure,
			'fqn' => \payment\MethodLib::CASH,
			'name' => 'Espèces',
			'online' => FALSE,
			'status' => \payment\Method::ACTIVE,
		]);

		\payment\MethodLib::create($eMethod);

		return $eMethod;

	}

	protected function createThirdParty(): \thirdParty\ThirdParty {

		$eThirdParty = new \thirdParty\ThirdParty([
			'name' => 'Tiers du décor des éditions du micro '.uniqid(),
		]);

		\thirdParty\ThirdPartyLib::create($eThirdParty);

		return $eThirdParty;

	}

	protected function createRegister(): \cash\Register {

		$eMethod = new \payment\Method([
			'structure' => $this->eStructure,
			'fqn' => NULL,
			'name' => 'Mode du décor des éditions du micro '.uniqid(),
			'online' => FALSE,
			'status' => \payment\Method::ACTIVE,
		]);

		\payment\MethodLib::create($eMethod);

		$eRegister = new \cash\Register([
			'paymentMethod' => $eMethod,
			'hasAccounts' => FALSE,
		]);

		\cash\RegisterLib::create($eRegister);

		return $eRegister;

	}

	/**
	 * Sans `CashLib::create()` : il refuse une ligne sur un cahier sans solde initial, recalcule les soldes
	 * et ne pose ni brouillon importé ni empreinte d'import. Les éditions ne lisent que le statut, la
	 * source, l'empreinte, le compte, la date, le sens et le montant hors taxe : la ligne porte ceux-là.
	 */
	protected function createCash(\cash\Register $eRegister, string $date, string $type, string $source, float $amount, string $status = \cash\Cash::VALID, ?string $accountingHash = NULL, ?string $accountNumber = NULL): void {

		$eCash = new \cash\Cash([
			'register' => $eRegister,
			'date' => $date,
			'type' => $type,
			'source' => $source,
			'amountIncludingVat' => $amount,
			'amountExcludingVat' => $amount,
			'status' => $status,
			'accountingHash' => $accountingHash,
			'accountNumber' => $accountNumber,
			'createdAt' => \cash\Cash::model()->now(),
		]);

		\cash\Cash::model()->insert($eCash);

	}

}
?>
