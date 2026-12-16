<?php
namespace company;

class CompanyLib {

	// La structure des captures de la documentation, qui n'existe qu'en dev. Elle se recrée après chaque
	// réimport de la production, sous un numéro qui change chaque fois : on la reconnaît donc à un SIRET
	// fictif qui lui est réservé, distinct de celui que portent les structures de recette, qu'aucun
	// registre ne doit écarter. Hors du dev, aucun SIRET ne désigne de structure à écarter.
	const SIRET_CAPTURE = (LIME_ENV === ENV_DEV) ? '99999999900028' : NULL;

	private static ?array $captureIds = NULL;

	const PRODUCER_TYPES_EXCLUDED_FROM_REGISTER = [\structure\Structure::TEST, \structure\Structure::SCHOOL, \structure\Structure::TRAINING, \structure\Structure::LEARNER];

	public static function load(\stdClass $data): void {

		$data->eStructure = \structure\StructureLib::getById(REQUEST('structure'));

		if(str_ends_with(LIME_REQUEST_PATH, '/account/account:query')) {
			return;
		}

		if($data->__page['type'] === 'remote') {
			$data->eStructure->validate();
		} else {
			$data->eStructure->validate('canAccounting');
		}

		if(
			str_starts_with(LIME_REQUEST, '/comptabilite/decouvrir') or
			str_starts_with(LIME_REQUEST, '/company/public:doInitialize') or
			str_contains(LIME_REQUEST, '/historique')
		) {
			return;
		}

		\structure\StructureLib::connectDatabase($data->eStructure);

		// Pages de accounting/ accessibles sans abonnement
		if(
			\invoicing\PlatformLib::isRequest(LIME_REQUEST) === FALSE and
			str_contains(LIME_REQUEST, '/facturation-electronique/') === FALSE and
			str_contains(LIME_REQUEST, '/invoicing/') === FALSE and
			str_contains(LIME_REQUEST, '/configuration/accounting') === FALSE and
			str_contains(LIME_REQUEST, '/thirdParty') === FALSE
		) {
			self::discoverAccounting($data->eStructure);
		}

		if($data->eStructure->usesAccounting()) {
			$cFinancialYear = \financialYear\FinancialYearLib::getAll();
		} else {
			$cFinancialYear = new \Collection();
		}

		$eFinancialYear = \financialYear\FinancialYearLib::loadFinancialYear($data->eStructure, TRUE);

		$data->eStructure['cFinancialYear'] = $cFinancialYear;
		$data->eStructure['eFinancialYear'] = $eFinancialYear;

	}

	public static function discoverAccounting(\structure\Structure $eStructure): void {

		if($eStructure->conf(\structure\Feature::class)['hasAccounting'] === FALSE) {
			throw new \RedirectAction('/comptabilite/decouvrir?structure='.$eStructure['id'], 'replace');
		}

	}

	public static function enableAccounting(\structure\Structure $eStructure): void {

		if($eStructure->conf(\structure\Feature::class)['hasAccounting'] === TRUE) {
			throw new \NotExistsAction();
		}

		if(CompanySetting::isAccountingAvailable($eStructure) === FALSE) {
			\Fail::log('company\Onboarding::notInstalled', ['producerType' => $eStructure->producerType()]);
			return;
		}

		if(OTF_DEMO === FALSE) {

			if(self::hasAccountingTables($eStructure)) {
				\Fail::log('company\Onboarding::accountingTables');
				return;
			}

			self::initializeAccounting($eStructure);

		}

		\structure\FeatureLib::updateFeature($eStructure, 'hasAccounting', TRUE);

		// Après la fonctionnalité allumée, que la garde du dictionnaire lit
		DictionaryItemLib::pushByStructure($eStructure);

	}

	/**
	 * La base de la structure porte-t-elle déjà une table de la comptabilité, sur laquelle `initializeAccounting()`
	 * lèverait ? C'est le cas d'une structure qui a reçu une copie refusée : elle garde les tables que l'import a
	 * posées avant le refus. L'activation les refuse plutôt que de les reprendre,
	 * parce qu'elle ne sait pas ce que ces tables portent, et que les migrations qui créent une table comptable
	 * sautent une structure sans la comptabilité : une table née depuis y manquerait. Le refus n'écrit rien.
	 */
	private static function hasAccountingTables(\structure\Structure $eStructure): bool {

		$base = \structure\StructureSetting::getDatabaseName($eStructure);

		if(\data\SchemaLib::hasDatabase($base) === FALSE) {
			return FALSE;
		}

		foreach(\structure\StructureLib::getModuleNames() as $class) {

			[$package] = explode('\\', $class);

			if(
				in_array($package, \structure\StructureSetting::getAccountingPackages()) and
				\data\SchemaLib::hasTable($base, ('\\'.$class)::model()->getTable())
			) {
				return TRUE;
			}

		}

		return FALSE;

	}

	public static function initializeAccounting(\structure\Structure $eStructure): void {

		// Connect database
		\structure\StructureLib::connectDatabase($eStructure);

		foreach(\structure\StructureLib::getModuleNames() as $class) {

			[$package] = explode('\\', $class);
			if(in_array($package, \structure\StructureSetting::getAccountingPackages())) {
				new \ModuleAdministration($class)->init();
			}

		}

		self::copyJournalCodes();

	}

	/**
	 * Les journaux de départ, recopiés de la base commune dans celle de la structure connectée, à
	 * l'activation comme à la réinitialisation.
	 */
	public static function copyJournalCodes(): void {

		$cJournalCode = JournalCode::model()
			->select(\company\JournalCode::getSelection())
			->getCollection();

		foreach($cJournalCode as $eJournalCode) {
			\journal\JournalCode::model()->insert($eJournalCode);
		}

	}

	public static function rebuildTables(\structure\Structure $eStructure): void {

		\structure\StructureLib::connectDatabase($eStructure);

		// Recrée les modules puis crée ou recrée toutes les tables
		$class = GET('module');

		if(in_array($class, \structure\StructureLib::getModuleNames()) === FALSE) {
			echo "Module not found.\n";
			return;
		}

		[$package, $module] = explode('\\', $class);

		if(in_array($package, \structure\StructureSetting::getPackages()) === FALSE) {
			return;
		}

		echo $class."\n";

		try {
			new \ModuleAdministration($class)->rebuild([]);
		} catch (\Exception $e) {
				new \ModuleAdministration($class)->init();
		}

	}

	public static function getAccountingStructures(?int $id = NULL): \Collection {

		return \structure\Feature::model()
			->select(['structure' => ['id', 'version', 'producerType']])
			->whereHasAccounting(TRUE)
			->whereStructure($id, if: $id !== NULL)
			->getCollection()
			->getColumnCollection('structure');

	}

	/**
	 * Ouvre la base de la structure sans la migrer pour un registre de l'administration, et dit si elle se
	 * lit. Une base absente, ou en retard sur les tables que lit le registre (`$migration`, le dernier doNN
	 * qui les change), ne se lit pas : la migrer ici jouerait du DDL depuis une passe ou un écran de
	 * l'administration.
	 *
	 * `$bases` vient de `StructureLib::getDatabasesWithTable()`, lu une fois par l'appelant.
	 */
	public static function connectRegister(\structure\Structure $eStructure, array $bases, int $migration): bool {

		$eStructure->expects(['id', 'version']);

		$readable = (
			array_key_exists($eStructure['id'], $bases) and
			$eStructure['version'] >= $migration * 10
		);

		if($readable === FALSE) {
			return FALSE;
		}

		// Une structure posée comme connectée ne prouve pas que sa base est ouverte, et connectDatabase()
		// s'arrêterait alors sans rien faire
		\structure\Structure::resetConnected();
		\structure\StructureLib::connectDatabase($eStructure, migrate: FALSE);

		return TRUE;

	}

	/**
	 * Les structures des captures, lues une fois par processus : la base commune ne dépend pas de la
	 * structure connectée. La lecture part d'un model neuf, parce qu'une méthode appelée en argument
	 * d'une requête ne doit pas toucher au singleton sur lequel cette requête se construit.
	 */
	public static function getCaptureIds(): array {

		if(self::SIRET_CAPTURE === NULL) {
			return [];
		}

		self::$captureIds ??= new \structure\StructureModel()
			->select('id')
			->whereSiret(self::SIRET_CAPTURE)
			->getColumn('id');

		return self::$captureIds;

	}

	/**
	 * Le décor des tests, les structures de test, de formation et celles des captures restent hors des
	 * registres de l'administration et de leurs chiffres (R-146) : aucune n'est un usage du produit.
	 */
	public static function isExcludedFromRegister(\structure\Structure $eStructure): bool {

		return (
			$eStructure->isFixture() or
			in_array($eStructure['id'], self::getCaptureIds()) or
			in_array($eStructure->producerType(), self::PRODUCER_TYPES_EXCLUDED_FROM_REGISTER)
		);

	}

	/**
	 * Les mêmes structures, en sous-requête pour une table de la base commune qui porte une structure :
	 * une veille sur tout le parc ne les lit pas une à une.
	 */
	public static function getExcludedFromRegisterSql(): \Sql {

		return new \structure\StructureModel()
			->select('id')
			->or(
				fn() => $this->whereId('IN', [...\structure\StructureSetting::FIXTURE_STRUCTURES, ...CompanyLib::getCaptureIds()]),
				fn() => $this->whereProducerType('IN', CompanyLib::PRODUCER_TYPES_EXCLUDED_FROM_REGISTER),
			)
			->getSql();

	}

	public static function hasOwnedStructureWithoutHistory(\Collection $cStructure): bool {
		return self::getOwnedStructureWithoutHistory($cStructure)->notEmpty();
	}

	public static function getOwnedStructureWithoutHistory(\Collection $cStructure): \structure\Structure {

		$cStructureOwned = $cStructure->find(fn(\structure\Structure $eStructure) => (
			in_array($eStructure['producerType'], \structure\StructureSetting::PRODUCER_TYPES_COLLECTIVE) === FALSE and
			$eStructure->canManage()
		));

		$cStructureWithoutFinancialYears = $cStructureOwned->find(fn(\structure\Structure $eStructure) => $eStructure->conf(\structure\Feature::class)['hasFinancialYears'] === FALSE);

		if($cStructureWithoutFinancialYears->notEmpty()) {
			return $cStructureWithoutFinancialYears->first();
		}

		foreach($cStructureOwned as $eStructure) {

			\structure\StructureLib::connectDatabase($eStructure);

			if(\financialYear\FinancialYearLib::getAll()->count() <= 1) {
				return $eStructure;
			}

		}

		return new \structure\Structure();

	}

}
