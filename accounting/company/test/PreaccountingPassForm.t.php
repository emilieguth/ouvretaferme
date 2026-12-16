<?php
namespace company;

/**
 * Le compte des ventes d'abonnement (`Product::PASS`) dans le formulaire de précomptabilité.
 *
 * La ligne ne se montre qu'à une structure à qui les abonnements sont ouverts (`\pass\PassSetting::isActive()`). Les
 * autres gardent le formulaire d'avant, au champ près. L'enregistrement réécrit tous les profils : le compte choisi
 * avant une fermeture repart donc en champ caché, et survit, sauf s'il est refusé au réel agricole
 * (`\account\SaleBreakdownLib`) : il bloquerait un formulaire qui ne montre pas son champ.
 *
 * Le formulaire se lit et s'envoie comme le navigateur le fait, par ses champs nommés, sous l'auteur du décor.
 *
 * Lancement : dev/test package=company file=PreaccountingPassForm
 */
class PreaccountingPassFormTest extends \account\AccountingTest {

	/** Les champs de compte du formulaire avant la ligne des abonnements, que les autres structures gardent. */
	const PROFILES = [
		\product\Product::PLANT,
		\product\Product::ANIMAL,
		\product\Product::FOOD,
		\product\Product::PRODUCT,
		\product\Product::COMPOSITION,
		\product\Product::OTHER,
		\product\Product::SERVICE,
		\product\Product::SHIPPING,
	];

	/** Le compte des abonnements que la structure choisit, dans l'ordre où MySQL rend les clés du json. */
	const PASS = ['proAccountNumber' => '7012', 'privateAccountNumber' => '7011'];

	const PASS_POSTED = [
		'profileAccountNumber[pass][privateAccountNumber]' => self::PASS['privateAccountNumber'],
		'profileAccountNumber[pass][proAccountNumber]' => self::PASS['proAccountNumber'],
	];

	private array $structures;

	public function setUp(): void {

		parent::setUp();

		$this->structures = \pass\PassSetting::$structures;
		\pass\PassSetting::$structures = [];

		\account\ConfigurationLib::forgetAll();

	}

	public function tearDown(): void {

		\pass\PassSetting::$structures = $this->structures;

		parent::tearDown();

		\account\ConfigurationLib::forgetAll();

	}

	public function testTheFormIsUnchangedWithoutPass(): void {

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING, TRUE);
		$this->setProfiles([\product\Product::PLANT => ['privateAccountNumber' => '7011']]);

		$fields = $this->getFields();

		$this->assertEquals($this->getAccountFields(self::PROFILES), $fields['accounts'], 'les comptes à choisir sont ceux d\'avant la ligne des abonnements');
		$this->assertEquals([
			'structure', 'origin', 'originType', 'originFrom',
			'profileAccountNumber[plant][privateAccountNumber]',
			'profileAccountNumber[shipping][privateAccountNumber]',
			'reconciliationDifferenceAmountMax',
		], array_keys($fields['posted']), 'et ce que le formulaire envoie aussi');

	}

	public function testTheFormOffersThePassAccount(): void {

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING, TRUE);
		$this->setProfiles([]);

		\pass\PassSetting::$structures = [$this->eStructure['id']];

		$fields = $this->getFields();

		$this->assertEquals($this->getAccountFields([\product\Product::PASS]), array_values(array_diff($fields['accounts'], $this->getAccountFields(self::PROFILES))), 'la structure choisit le compte des abonnements, aux particuliers et aux professionnels');
		$this->assertEquals([], $this->getPassPosted($fields['posted']), 'aucun compte n\'est proposé tant qu\'elle n\'a rien choisi');

		$this->send(self::PASS_POSTED + $fields['posted']);

		$this->assertEquals(self::PASS, $this->getProfiles()[\product\Product::PASS] ?? NULL, 'le compte choisi s\'enregistre');
		$this->assertEquals(self::PASS_POSTED, $this->getPassPosted($this->getFields()['posted']), 'et le formulaire le montre à la visite suivante');

	}

	/**
	 * Le champ vide annonce le compte que l'export prend d'office au plan de l'exercice du jour, et ne l'envoie pas :
	 * enregistré comme un choix, il vaudrait aussi pour un exercice au plan agricole, qui n'en a pas. Au réel agricole,
	 * la ventilation des ventes refuse 701 (`\account\SaleBreakdownLib`) : il ne s'y annonce jamais.
	 */
	public function testTheEmptyFieldAnnouncesTheDefaultAccount(): void {

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING, TRUE);
		$this->setProfiles([]);

		\pass\PassSetting::$structures = [$this->eStructure['id']];

		foreach([
			[\financialYear\FinancialYear::AGRICULTURAL, \financialYear\FinancialYear::MICRO_BA, []],
			[\financialYear\FinancialYear::AGRICULTURAL, \financialYear\FinancialYear::BA_REEL_SIMPLIFIE, []],
			[\financialYear\FinancialYear::AGRICULTURAL, \financialYear\FinancialYear::BA_REEL_NORMAL, []],
			[\financialYear\FinancialYear::GENERAL, \financialYear\FinancialYear::BA_REEL_NORMAL, ['profileAccountNumber[pass][privateAccountNumber]']],
			[\financialYear\FinancialYear::ASSOCIATION, \financialYear\FinancialYear::BA_REEL_NORMAL, ['profileAccountNumber[pass][privateAccountNumber]']],
		] as [$plan, $taxSystem, $expected]) {

			$label = $plan.' / '.$taxSystem;

			$this->setTaxSystem($taxSystem, $plan);

			$fields = $this->getFields();

			$this->assertEquals($expected, $fields['defaults'], $label.' : les champs qui annoncent 701');
			$this->assertEquals([], $this->getPassPosted($fields['posted']), $label.' : aucun ne l\'envoie');

			$this->send($fields['posted']);

			$this->assertEquals(NULL, $this->getProfiles()[\product\Product::PASS] ?? NULL, $label.' : l\'enregistrement n\'en fait pas un choix');

		}

		// Sans le Lib : `FinancialYear::acceptDelete()` refuse un exercice qui porte des écritures
		\financialYear\FinancialYear::model()
			->whereEndDate('>=', \Clock::date())
			->delete();

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		$this->assertEquals([], $this->getFields()['defaults'], 'sans exercice au jour, aucun compte d\'office ne s\'annonce');

	}

	/** Le compte choisi reste en base dans les quatre régimes, que la structure ait les abonnements ou ne les ait plus. */
	public function testSavingKeepsThePassAccountEachRegime(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat) {

			$this->setRegime($accountingMode, $hasVat);

			foreach([TRUE, FALSE] as $isActive) {

				$label = $accountingMode.' / '.($hasVat ? 'TVA' : 'sans TVA').' / '.($isActive ? 'abonnements ouverts' : 'abonnements fermés');

				\pass\PassSetting::$structures = $isActive ? [$this->eStructure['id']] : [];

				$profiles = [
					\product\Product::PLANT => ['privateAccountNumber' => '7011'],
					\product\Product::PASS => self::PASS,
				];

				$this->setProfiles($profiles);

				$fields = $this->getFields();

				$this->assertEquals(
					$accountingMode === \financialYear\FinancialYear::ACCOUNTING and $isActive,
					array_intersect($this->getAccountFields([\product\Product::PASS]), $fields['accounts']) !== [],
					$label.' : le compte ne se choisit qu\'en comptabilité, abonnements ouverts'
				);

				$this->send($fields['posted']);

				$saved = $this->getProfiles();

				$this->assertEquals(self::PASS, $saved[\product\Product::PASS] ?? NULL, $label.' : l\'enregistrement garde le compte des abonnements');
				$this->assertEquals($profiles[\product\Product::PLANT], $saved[\product\Product::PLANT] ?? NULL, $label.' : et celui des autres profils');

			}

		});

	}

	public function testARefusedPassAccountIsNotSaved(): void {

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING, TRUE);
		$this->setTaxSystem(\financialYear\FinancialYear::BA_REEL_SIMPLIFIE);
		$this->setProfiles([\product\Product::PASS => self::PASS]);

		\pass\PassSetting::$structures = [$this->eStructure['id']];

		$posted = $this->getFields()['posted'];

		foreach([
			'privateAccountNumber' => 'passPrivateAccountNumber',
			'proAccountNumber' => 'passProAccountNumber',
		] as $type => $property) {

			foreach(['606' => 'class', '701' => 'breakdown'] as $accountNumber => $check) {

				$this->sendRefused(['profileAccountNumber[pass]['.$type.']' => (string)$accountNumber] + $posted, $property.'.'.$check);
				$this->assertEquals(self::PASS, $this->getProfiles()[\product\Product::PASS] ?? NULL, $accountNumber.' en '.$type.' : le compte d\'avant reste');

			}

		}

	}

	/** 701, choisi au micro, est refusé une fois l'exercice au réel : le champ visible le dit, et la structure le corrige. */
	public function testAnAccountRefusedSinceIsCorrectedInItsField(): void {

		$this->setRefusedSince(['privateAccountNumber' => '701']);

		\pass\PassSetting::$structures = [$this->eStructure['id']];

		$fields = $this->getFields();

		$this->assertEquals(['passPrivateAccountNumber'], $fields['refused'], 'le refus se rattache au champ du compte');
		$this->assertEquals(['profileAccountNumber[pass][privateAccountNumber]' => '701'], $this->getPassPosted($fields['posted']), 'que le formulaire montre');

		$this->sendRefused($fields['posted'], 'passPrivateAccountNumber.breakdown');
		$this->send(['profileAccountNumber[pass][privateAccountNumber]' => '7011'] + $fields['posted']);

		$this->assertEquals(['privateAccountNumber' => '7011'], $this->getProfiles()[\product\Product::PASS] ?? NULL, 'la structure le corrige');

	}

	/**
	 * Une structure qui n'a plus les abonnements enregistre le reste du formulaire : le compte refusé s'efface, comme
	 * avant la ligne des abonnements, et le compte admis reste, aux particuliers et aux professionnels séparément.
	 */
	public function testARefusedAccountDoesNotBlockWithoutPass(): void {

		foreach([
			[['privateAccountNumber' => '701'], NULL],
			[['proAccountNumber' => '701', 'privateAccountNumber' => '701'], NULL],
			[['proAccountNumber' => '7012', 'privateAccountNumber' => '701'], ['proAccountNumber' => '7012']],
			[['proAccountNumber' => '701', 'privateAccountNumber' => '7011'], ['privateAccountNumber' => '7011']],
			[self::PASS, self::PASS],
		] as [$accounts, $expected]) {

			$label = json_encode($accounts);

			$this->setRefusedSince($accounts);

			$this->send(['profileAccountNumber[plant][privateAccountNumber]' => '7011'] + $this->getFields()['posted']);

			$saved = $this->getProfiles();

			$this->assertEquals('7011', $saved[\product\Product::PLANT]['privateAccountNumber'] ?? NULL, $label.' : le formulaire s\'enregistre');
			$this->assertEquals($expected, $saved[\product\Product::PASS] ?? NULL, $label.' : seul le compte admis reste');

		}

	}

	private function getAccountFields(array $profiles): array {

		$fields = [];

		foreach($profiles as $profile) {
			$fields[] = 'profileAccountNumber['.$profile.'][privateAccountNumber]';
			$fields[] = 'profileAccountNumber['.$profile.'][proAccountNumber]';
		}

		return $fields;

	}

	private function getPassPosted(array $posted): array {
		return array_filter($posted, fn(string $name) => str_starts_with($name, 'profileAccountNumber['.\product\Product::PASS.']'), ARRAY_FILTER_USE_KEY);
	}

	/**
	 * Les champs du formulaire : `accounts`, les comptes que la personne peut choisir, et `posted`, ce que le navigateur
	 * envoie sans qu'elle touche à rien, hors cases décochées et texte de recherche d'un compte, que l'action ne lit pas.
	 * `refused` nomme les comptes que la page dit refusés et dont le formulaire porte le champ où l'erreur s'affiche,
	 * `defaults` les champs qui annoncent 701 tant qu'ils sont vides.
	 */
	private function getFields(): array {

		$data = new \stdClass();

		$this->assertEquals(\ViewAction::class, $this->execute('company/configuration:updatePreaccounting', ['id' => (string)$this->eStructure['id']], 'GET', $data), 'le formulaire s\'ouvre');

		$document = new \DOMDocument();
		$document->loadHTML('<?xml encoding="utf-8"?>'.new \account\ConfigurationUi()->updatePreaccounting($data->e, $data->eConfiguration, $data->cAccount, $data->eFinancialYearCurrent), LIBXML_NOERROR);

		$wrappers = [];

		foreach(new \DOMXPath($document)->query('//*[@data-wrapper]') as $node) {
			$wrappers[] = $node->getAttribute('data-wrapper');
		}

		$fields = ['accounts' => [], 'defaults' => [], 'posted' => [], 'refused' => array_values(array_intersect($data->eConfiguration['propertiesBreakdown'], $wrappers))];

		foreach($document->getElementsByTagName('input') as $input) {

			if($input->hasAttribute('data-autocomplete-field')) {

				$fields['accounts'][] = $input->getAttribute('data-autocomplete-field');

				if(preg_match('/\b701\b/', $input->getAttribute('placeholder')) === 1) {
					$fields['defaults'][] = $input->getAttribute('data-autocomplete-field');
				}

			} else if($input->hasAttribute('name') and ($input->getAttribute('type') !== 'checkbox' or $input->hasAttribute('checked'))) {
				$fields['posted'][$input->getAttribute('name')] = $input->getAttribute('value');
			}

		}

		return $fields;

	}

	private function send(array $posted): void {

		parse_str(http_build_query($posted), $input);

		$this->assertEquals(\ReloadAction::class, $this->execute('company/configuration:doUpdatePreaccounting', $input, 'POST'), 'le formulaire s\'enregistre');

		\account\ConfigurationLib::forgetAll();

	}

	private function sendRefused(array $posted, string $fail): void {

		parse_str(http_build_query($posted), $input);

		$fw = new \FailWatch();

		$this->assertEquals(\FailAction::class, $this->execute('company/configuration:doUpdatePreaccounting', $input, 'POST'), $fail.' : l\'enregistrement est refusé');
		$this->assertTrue($fw->has('Configuration::'.$fail), $fail.' : et le refus nomme son compte');

		\account\ConfigurationLib::forgetAll();

	}

	private function getProfiles(): array {

		return \account\Configuration::model()
			->select('profileAccountNumber')
			->get()['profileAccountNumber'];

	}

	private function setRegime(string $accountingMode, bool $hasVat): void {

		// Sans build() : l'écran de l'exercice refuserait de changer la tenue d'un exercice qui porte des écritures
		\financialYear\FinancialYear::model()
			->whereStartDate('<=', \Clock::date())
			->whereEndDate('>=', \Clock::date())
			->update(['accountingMode' => $accountingMode]);

		// Sans build() : le décor écrit l'assujettissement d'emblée, sans date d'effet ni historique à remplacer
		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	private function setTaxSystem(string $taxSystem, string $plan = \financialYear\FinancialYear::AGRICULTURAL): void {

		// Sans build() : l'écran de l'exercice refuserait de changer le régime d'un exercice qui porte des écritures
		\financialYear\FinancialYear::model()
			->whereStatus(\financialYear\FinancialYear::OPEN)
			->update(['plan' => $plan, 'taxSystem' => $taxSystem]);

		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

	}

	/** Le compte des abonnements choisi au micro, l'exercice passé ensuite au réel. */
	private function setRefusedSince(array $accounts): void {

		$this->setRegime(\financialYear\FinancialYear::ACCOUNTING, TRUE);
		$this->setTaxSystem(\financialYear\FinancialYear::MICRO_BA);
		$this->setProfiles([\product\Product::PASS => $accounts]);
		$this->setTaxSystem(\financialYear\FinancialYear::BA_REEL_SIMPLIFIE);

	}

	private function setProfiles(array $profileAccountNumber): void {

		$eConfiguration = \account\ConfigurationLib::readByStructure(\structure\StructureLib::getById($this->eStructure['id']));

		$fw = new \FailWatch();

		$eConfiguration->build(['profileAccountNumber'], ['profileAccountNumber' => $profileAccountNumber], new \PropertyList('update'));
		\account\ConfigurationLib::update($eConfiguration, ['profileAccountNumber']);

		$fw->validate();

		\account\ConfigurationLib::forgetAll();

	}

	/** Exécute une action de la page comme le navigateur, sous l'auteur du décor, et rend la classe de ce qu'elle lève. */
	private function execute(string $path, array $input, string $method, \stdClass $data = new \stdClass()): string {

		$eUserInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline(\user\User::model()
			->select(\user\User::getSelection())
			->whereEmail(\structure\FixtureLib::AUTHOR)
			->get());

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, $method);

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = ($method === 'GET') ? [$input, [], $input] : [[], $input, $input];

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $path), $data);
			return 'aucune action';
		} catch(\Action $action) {
			return get_class($action);
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
			\user\ConnectionLib::setOnline($eUserInitial);
			\structure\StructureLib::connectDatabase($this->eStructure);
		}

	}

}
?>
