<?php
namespace taxReturn;

/**
 * La personne que déclare le cadre A de la liasse (FinancialYearLib::getDeclarant()) et son ancienne adresse
 * (TaxReturnLib::getOldAddress()) : la structure du jour tant que l'exercice a été tenu sous le même SIREN, l'identité
 * figée à la clôture sinon (CGI, art. 1649 quater B bis) ; puis ce que la 2139, la 2033 et la 2143 en écrivent, ce que la
 * photo d'un dépôt fige, l'en-tête du PDF d'une liasse déposée, et la lecture d'une photo qui précède l'ancienne
 * adresse.
 *
 * Tout s'écrit en mémoire sur les exercices 2025, clos et dont l'identité est figée, et 2026 de F5 (`FixtureLib`) :
 * la structure du jour et l'identité figée reçoivent des valeurs contraires, pour qu'un cadre A qui lirait l'une à la
 * place de l'autre se voie. Ni la tenue ni l'assujettissement n'entrent dans l'identité du cadre A, que getData*()
 * lisent avant tout calcul : les cas tournent sur la tenue de F5, et testEachRegime() vérifie que les quatre régimes
 * déclarent la même personne.
 *
 * Lancement : dev/test package=taxReturn file=DeclarantIdentity
 */
class DeclarantIdentityTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	/** SIREN fictifs dont la clé passe, sur la forme de TaxReturnMessage2065.t.php. */
	const SIRET_TODAY = '00000001800010';
	const SIRET_TODAY_OTHER_NIC = '00000001800028';
	const SIRET_OTHER = '00000002600017';

	/**
	 * Le calcul de la page 1 lit l'identité de la structure connectée : AccountingTest n'en connecte que l'identifiant,
	 * le test la connecte entière comme l'écran. Un dépôt porte son auteur, et le CLI n'a personne de connecté.
	 */
	public function setUp(): void {

		parent::setUp();

		\user\ConnectionLib::setOnline(\structure\Member::model()
			->select(['user'])
			->join(\structure\Role::model(), 'm1.role = m2.id AND m2.admin = 1')
			->where('m1.structure', $this->eStructure['id'])
			->where('m1.status', \structure\Member::IN)
			->sort(['m1.id' => SORT_ASC])
			->get()['user']);

		\structure\Structure::setConnected($this->getStructureToday());

	}

	public function tearDown(): void {

		\structure\Structure::setConnected($this->eStructure);
		\user\ConnectionLib::setOnline(new \user\User());

		parent::tearDown();

	}

	/** Exercice sans identité figée, ou figée sous le même SIREN : la structure du jour, la même instance. */
	public function testTheSamePerson(): void {

		$eStructure = $this->getStructureToday();

		$this->assertTrue(\financialYear\FinancialYearLib::getDeclarant($eStructure, new \financialYear\FinancialYear(['siret' => NULL])) === $eStructure, 'sans identité figée');
		$this->assertTrue(\financialYear\FinancialYearLib::getDeclarant($eStructure, $this->getFrozen(self::SIRET_TODAY_OTHER_NIC)) === $eStructure, 'même SIREN, autre établissement');

		$eStructureWithoutSiret = $this->getStructureToday(['siret' => NULL]);
		$this->assertTrue(\financialYear\FinancialYearLib::getDeclarant($eStructureWithoutSiret, $this->getFrozen(self::SIRET_TODAY)) !== $eStructureWithoutSiret, 'une structure sans SIRET n\'est pas la personne d\'un exercice figé');

	}

	/**
	 * Le déclarant d'un livre ou d'un relevé, lu sur l'exercice qui contient sa date : 2025 figé, 2026 ouvert, la
	 * frontière au 01/01/2026. Hors de tout exercice, la structure du jour.
	 */
	public function testTheDeclarantForADate(): void {

		$eStructure = $this->getStructureToday();

		$cFinancialYear = fn(string $siret) => new \Collection([
			1 => new \financialYear\FinancialYear(['id' => 1, 'startDate' => '2025-01-01', 'endDate' => '2025-12-31'] + $this->getFrozen($siret)->getArrayCopy()),
			2 => new \financialYear\FinancialYear(['id' => 2, 'startDate' => '2026-01-01', 'endDate' => '2026-12-31', 'siret' => NULL]),
		]);

		foreach(['2025-12-31', '2026-01-01', '2024-12-31'] as $date) {
			$this->assertTrue(\financialYear\FinancialYearLib::getDeclarantForDate($eStructure, $cFinancialYear(self::SIRET_TODAY_OTHER_NIC), $date) === $eStructure, 'même SIREN, '.$date);
		}

		$cFinancialYearOther = $cFinancialYear(self::SIRET_OTHER);

		$eStructureBefore = \financialYear\FinancialYearLib::getDeclarantForDate($eStructure, $cFinancialYearOther, '2025-12-31');
		$this->assertEquals(self::SIRET_OTHER, $eStructureBefore['siret'], 'autre SIREN, veille de la frontière : le SIRET figé');
		$this->assertEquals('Ancien nom', $eStructureBefore['legalName'], 'autre SIREN, veille de la frontière : le nom figé');

		$this->assertTrue(\financialYear\FinancialYearLib::getDeclarantForDate($eStructure, $cFinancialYearOther, '2026-01-01') === $eStructure, 'autre SIREN, jour de la frontière : la structure du jour');
		$this->assertTrue(\financialYear\FinancialYearLib::getDeclarantForDate($eStructure, $cFinancialYearOther, '2024-12-31') === $eStructure, 'hors de tout exercice : la structure du jour');

	}

	/** Exercice figé sous un autre SIREN : l'identité de sa clôture, sans toucher la structure du jour. */
	public function testAnotherSiren(): void {

		$eStructure = $this->getStructureToday();
		$eStructureDeclarant = \financialYear\FinancialYearLib::getDeclarant($eStructure, $this->getFrozen(self::SIRET_OTHER));

		$this->assertEquals(self::SIRET_OTHER, $eStructureDeclarant['siret'], 'le SIRET figé');
		$this->assertEquals('Ancien nom', $eStructureDeclarant['legalName'], 'le nom figé');
		$this->assertEquals('1 rue Ancienne', $eStructureDeclarant['legalStreet1'], 'l\'adresse figée');
		$this->assertEquals('ancien@example.org', $eStructureDeclarant['legalEmail'], 'l\'e-mail figé');
		$this->assertEquals(self::SIRET_TODAY, $eStructure['siret'], 'la structure du jour reste la sienne');

	}

	/**
	 * La 2139, la 2033 et la 2143 de l'exercice 2025 : le cadre A de la structure du jour sous le même SIREN, e-mail
	 * compris, et l'identité figée sous un autre.
	 */
	public function testTheFramesA(): void {

		foreach([TaxReturnLib::FORM_2139, TaxReturnLib::FORM_2065_2033, TaxReturnLib::FORM_2143] as $form) {

			$identity = $this->getIdentity($form, self::SIRET_TODAY_OTHER_NIC);

			$this->assertEquals('Nom du jour', $identity['name'], $form.', même SIREN : le nom du jour');
			$this->assertEquals(self::SIRET_TODAY, $identity['siret'], $form.', même SIREN : le SIRET du jour');
			$this->assertEquals('9 place Neuve, 15000 Aurillac', $identity['address'], $form.', même SIREN : l\'adresse du jour');

			if($form === TaxReturnLib::FORM_2065_2033) {
				$this->assertEquals('jour@example.org', $identity['email'], $form.', même SIREN : l\'e-mail du jour');
			}

			$identity = $this->getIdentity($form, self::SIRET_OTHER);

			$this->assertEquals('Ancien nom', $identity['name'], $form.', autre SIREN : le nom figé');
			$this->assertEquals(self::SIRET_OTHER, $identity['siret'], $form.', autre SIREN : le SIRET figé');
			$this->assertEquals('1 rue Ancienne, 15100 Saint-Flour', $identity['address'], $form.', autre SIREN : l\'adresse figée');

			if($form === TaxReturnLib::FORM_2065_2033) {
				$this->assertEquals('ancien@example.org', $identity['email'], $form.', autre SIREN : l\'e-mail figé');
			}

		}

	}

	/**
	 * La personne déclarée ne dépend ni de la tenue ni de l'assujettissement ; au livre des recettes, l'exercice n'a pas de
	 * liasse.
	 */
	public function testEachRegime(): void {

		$eStructure = $this->getStructureToday();

		$this->eachRegime(function(string $accountingMode, bool $hasVat) use($eStructure) {

			$eFinancialYear = $this->financialYearWithIdentity(self::SIRET_OTHER);
			$eFinancialYear['accountingMode'] = $accountingMode;
			$eFinancialYear['taxSystem'] = \financialYear\FinancialYear::BA_REEL_SIMPLIFIE;

			$label = $accountingMode.', '.($hasVat ? 'assujettie' : 'non assujettie');

			$this->assertEquals(self::SIRET_OTHER, \financialYear\FinancialYearLib::getDeclarant($eStructure, $eFinancialYear)['siret'], $label.' : autre SIREN, le SIRET figé');

			if($accountingMode === \financialYear\FinancialYear::CASH_RECEIPTS) {
				$this->assertFalse($eFinancialYear->acceptTaxReturn(), $label.' : pas de liasse au livre des recettes');
			}

		});

	}

	/**
	 * L'ancienne adresse de l'exercice 2026 : l'adresse figée de 2025 quand l'adresse du jour en diffère sous le même
	 * SIREN, rien quand elle n'a pas changé, ni quand 2025 a été tenu sous un autre SIREN. Elle remplit la case de la
	 * 2065 et de la 2143, recopiée.
	 */
	public function testTheOldAddress(): void {

		$eFinancialYear = $this->financialYearByYear('2026');
		$eFinancialYearPrevious = \financialYear\FinancialYearLib::getPreviousFinancialYear($eFinancialYear);

		$this->assertEquals(NULL, $eFinancialYear['siret'], 'l\'exercice 2026 de F5 n\'a pas d\'identité figée');
		$this->assertEquals(FALSE, $eFinancialYearPrevious['siret'] === NULL, 'l\'exercice 2025 de F5 a la sienne');

		$eStructure = $this->getStructureToday(['siret' => $eFinancialYearPrevious['siret']]);

		$oldAddress = TaxReturnLib::getOldAddress($eStructure, $eStructure, $eFinancialYearPrevious);

		$this->assertEquals([
			'street1' => $eFinancialYearPrevious['legalStreet1'],
			'street2' => $eFinancialYearPrevious['legalStreet2'],
			'postcode' => $eFinancialYearPrevious['legalPostcode'],
			'city' => $eFinancialYearPrevious['legalCity'],
		], $oldAddress['oldAddressParts'], 'l\'adresse figée de 2025, découpée');
		$this->assertEquals(FALSE, $oldAddress['oldAddress'] === NULL, 'et son texte');

		$eStructureUnchanged = $this->getStructureToday([
			'siret' => $eFinancialYearPrevious['siret'],
			'legalStreet1' => $eFinancialYearPrevious['legalStreet1'],
			'legalStreet2' => $eFinancialYearPrevious['legalStreet2'],
			'legalPostcode' => $eFinancialYearPrevious['legalPostcode'],
			'legalCity' => $eFinancialYearPrevious['legalCity'],
		]);

		$this->assertEquals(['oldAddress' => NULL, 'oldAddressParts' => NULL], TaxReturnLib::getOldAddress($eStructureUnchanged, $eStructureUnchanged, $eFinancialYearPrevious), 'sans changement, pas d\'ancienne adresse');

		$eStructureOther = $this->getStructureToday(['siret' => self::SIRET_OTHER]);
		$this->assertEquals(['oldAddress' => NULL, 'oldAddressParts' => NULL], TaxReturnLib::getOldAddress($eStructureOther, $eStructureOther, $eFinancialYearPrevious), '2025 tenu sous un autre SIREN : pas l\'adresse d\'une autre personne');

		$this->assertEquals(['oldAddress' => NULL, 'oldAddressParts' => NULL], TaxReturnLib::getOldAddress($eStructure, clone $eStructure, $eFinancialYearPrevious), 'un déclarant qui n\'est pas la structure du jour n\'a pas d\'ancienne adresse');

		$eFinancialYearAbroad = clone $eFinancialYearPrevious;
		$eFinancialYearAbroad['legalCountry'] = new \user\Country(['id' => \user\UserSetting::BE]);

		$oldAddressAbroad = TaxReturnLib::getOldAddress($eStructure, $eStructure, $eFinancialYearAbroad);

		$this->assertEquals(NULL, $oldAddressAbroad['oldAddressParts'], 'une ancienne adresse à l\'étranger ne se découpe pas pour l\'EDI');
		$this->assertEquals(FALSE, $oldAddressAbroad['oldAddress'] === NULL, 'mais remplit la case');

		\structure\Structure::setConnected($eStructure);

		$hasVat = \structure\ConfigurationLib::getConfigurationForDate($eStructure, 'hasVat', $eFinancialYear['startDate']);

		$data = TaxReturnLib::getData2033($eStructure, $eFinancialYear, $hasVat);
		$this->assertEquals($oldAddress['oldAddress'], $data['form2065']['cases'][Form2065_2026Lib::OLD_ADDRESS]['value'], 'la case de la 2065');
		$this->assertEquals(ResultLib::COPIED, $data['form2065']['cases'][Form2065_2026Lib::OLD_ADDRESS]['nature'], 'recopiée');

		$ancillary = TaxReturnLib::getAncillary($eFinancialYear, \overview\ThresholdLib::getArticle75($eStructure, $eFinancialYear));

		$data = TaxReturnLib::getData2143($eStructure, $eFinancialYear, $hasVat, $ancillary);
		$this->assertEquals($oldAddress['oldAddress'], $data['declaration']['cases'][Form2143_2026Lib::DECLARATION_OLD_ADDRESS]['value'], 'la case de la 2143');

	}

	/**
	 * Un dépôt fige son cadre A : une structure changée depuis ne réécrit ni la photo, ni le nom et le SIRET de
	 * l'en-tête du PDF ; sans dépôt montré, l'en-tête suit la personne déclarée.
	 */
	public function testADepositKeepsItsIdentity(): void {

		$eFinancialYear = $this->financialYearWithIdentity(self::SIRET_OTHER);

		$eDeposit = new Deposit([
			'form' => TaxReturnLib::FORM_2065_2033,
			'photo' => DepositLib::encodePhoto(DepositLib::getPhoto($this->getStructureToday(), $eFinancialYear, TaxReturnLib::FORM_2065_2033), TaxReturnLib::FORM_2065_2033),
		]);

		$eStructureLater = $this->getStructureToday(['legalName' => 'Nom de plus tard', 'siret' => self::SIRET_OTHER]);

		$this->assertEquals('Ancien nom', DepositLib::getFromPhoto($eDeposit)['taxReturnData']['identity']['name'], 'la photo garde le nom du dépôt');

		$eStructureHeader = DepositLib::getHeaderStructure($eStructureLater, $eFinancialYear, $eDeposit);

		$this->assertEquals('Ancien nom', $eStructureHeader['legalName'], 'l\'en-tête nomme la liasse déposée');
		$this->assertEquals(self::SIRET_OTHER, $eStructureHeader['siret'], 'avec son SIRET');
		$this->assertEquals('Nom de plus tard', $eStructureLater['legalName'], 'sans changer la structure reçue');

		$eStructureHeader = DepositLib::getHeaderStructure($this->getStructureToday(), $eFinancialYear, new Deposit());
		$this->assertEquals('Ancien nom', $eStructureHeader['legalName'], 'sans dépôt, l\'en-tête nomme la personne déclarée');

	}

	/** Une 2033 au format 4 et une 2143 au format 1 se lisent avec l'ancienne adresse vide. */
	public function testAPhotoBeforeTheOldAddress(): void {

		$eFinancialYear = $this->financialYearWithIdentity(self::SIRET_TODAY_OTHER_NIC);

		foreach([
			TaxReturnLib::FORM_2065_2033 => [4, 'form2065', Form2065_2026Lib::OLD_ADDRESS],
			TaxReturnLib::FORM_2143 => [1, 'declaration', Form2143_2026Lib::DECLARATION_OLD_ADDRESS],
		] as $form => [$version, $key, $case]) {

			$photo = DepositLib::getPhoto($this->getStructureToday(), $eFinancialYear, $form);
			unset($photo['taxReturnData']['identity']['oldAddress'], $photo['taxReturnData']['identity']['oldAddressParts'], $photo['taxReturnData'][$key]['cases'][$case]);

			$encoded = DepositLib::encodePhoto($photo, $form);
			$encoded['version'] = $version;

			$taxReturnData = DepositLib::getFromPhoto(new Deposit(['form' => $form, 'photo' => $encoded]))['taxReturnData'];

			$this->assertEquals(NULL, $taxReturnData['identity']['oldAddress'], $form.' : pas d\'ancienne adresse');
			$this->assertEquals(NULL, $taxReturnData[$key]['cases'][$case]['value'], $form.' : une case vide');

		}

	}

	/**
	 * La structure du jour, connectée comme l'écran, avec un nom, une adresse et un e-mail contraires à ceux figés.
	 */
	private function getStructureToday(array $values = []): \structure\Structure {

		$eStructure = \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId($this->eStructure['id'])
			->get();

		foreach($values + [
			'siret' => self::SIRET_TODAY,
			'legalName' => 'Nom du jour',
			'legalStreet1' => '9 place Neuve',
			'legalStreet2' => NULL,
			'legalPostcode' => '15000',
			'legalCity' => 'Aurillac',
			'legalCountry' => new \user\Country(),
			'legalEmail' => 'jour@example.org',
		] as $property => $value) {
			$eStructure[$property] = $value;
		}

		return $eStructure;

	}

	/** Une identité figée en mémoire sous un SIRET, contraire à la structure du jour sur tout le reste. */
	private function getFrozen(string $siret): \financialYear\FinancialYear {

		return new \financialYear\FinancialYear([
			'siret' => $siret,
			'legalName' => 'Ancien nom',
			'vatNumber' => NULL,
			'legalStreet1' => '1 rue Ancienne',
			'legalStreet2' => NULL,
			'legalPostcode' => '15100',
			'legalCity' => 'Saint-Flour',
			'legalCountry' => new \user\Country(),
			'legalEmail' => 'ancien@example.org',
		]);

	}

	/** L'exercice 2025 de F5, dont l'identité figée est remplacée en mémoire par celle de getFrozen(). */
	private function financialYearWithIdentity(string $siret): \financialYear\FinancialYear {

		$eFinancialYear = $this->financialYearByYear('2025');

		foreach($this->getFrozen($siret)->getArrayCopy() as $property => $value) {
			$eFinancialYear[$property] = $value;
		}

		return $eFinancialYear;

	}

	private function getIdentity(string $form, string $siret): array {

		$eStructure = $this->getStructureToday();
		\structure\Structure::setConnected($eStructure);

		return DepositLib::getPhoto($eStructure, $this->financialYearWithIdentity($siret), $form)['taxReturnData']['identity'];

	}

}
?>
