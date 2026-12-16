<?php
namespace financialYear;

/**
 * Un exercice clos garde l'identité de la personne qui l'a tenu : raison sociale, SIRET, numéro de TVA et
 * adresse sont copiés dans l'exercice à sa clôture, à sa refermeture et à l'import d'un FEC clos
 * (`FinancialYearLib::prepareIdentity()`), et le nom du FEC, l'attestation et les documents de l'exercice
 * les lisent par `FinancialYearLib::getIdentity()`. Une structure qui change de SIRET, parce qu'une autre
 * personne reprend l'activité, ne réécrit donc pas les documents d'un exercice qu'elle n'a pas tenu.
 *
 * Le nom du FEC porte le SIREN de la personne qui tient la comptabilité (LPF, art. A47 A-1).
 *
 * Une structure sans SIRET ne fige rien : ses exercices lisent la structure du jour, et le SIRET saisi après
 * la clôture entre dans le nom du FEC. Un exercice qui porte déjà son identité la garde à la refermeture.
 *
 * L'identité ne dépend ni du mode de tenue ni de l'assujettissement : chaque cas les parcourt pour
 * l'établir. Sur F5, exercice 2025 clos, dont la transaction remet l'identité à vide, l'état d'un exercice
 * clos avant que l'identité ne s'y fige. Les SIRET sont fictifs, sur le modèle du décor.
 *
 * Lancement : dev/test package=financialYear file=IdentityFrozen
 */
class IdentityFrozenTest extends \account\AccountingTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	const SIRET_OTHER = '00000009900015';

	private \structure\Structure $eStructureConnected;

	private array $fecAttestation;

	public function setUp(): void {

		parent::setUp();

		$this->eStructureConnected = \structure\Structure::getConnected();
		$this->fecAttestation = FinancialYearSetting::$fecAttestation;

		FinancialYearSetting::$fecAttestation = ['legalName' => 'la société du décor', 'signatory' => 'Alice Décor', 'quality' => 'gérante', 'city' => 'Décorville'];

		\structure\Structure::setConnected($this->getStructure());

	}

	public function tearDown(): void {

		\structure\Structure::setConnected($this->eStructureConnected);
		FinancialYearSetting::$fecAttestation = $this->fecAttestation;

		parent::tearDown();

	}

	/**
	 * Clos, puis la structure change de SIRET et de raison sociale : l'exercice garde l'ancienne identité,
	 * dans le nom du FEC comme dans l'attestation, et la garde encore après réouverture et refermeture.
	 */
	public function testClosingFreezesTheIdentity(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie').' : ';

			$eFinancialYear = $this->prepareFinancialYear($accountingMode, $hasVat);

			$eStructure = $this->getStructure();

			if($this->assertDecorPresent($eStructure['siret'] !== NULL, 'F5 porte un SIRET') === FALSE) {
				return;
			}

			$siret = $eStructure['siret'];
			$legalName = $eStructure['legalName'];

			$this->callClosing('updateClosed', $eFinancialYear);

			$eFinancialYear = $this->getFinancialYear();

			$this->assertEquals($siret, $eFinancialYear['siret'], $label.'la clôture fige le SIRET');
			$this->assertEquals($legalName, $eFinancialYear['legalName'], $label.'la clôture fige la raison sociale');
			$this->assertEquals($eStructure->conf()['vatNumber'], $eFinancialYear['vatNumber'], $label.'la clôture fige le numéro de TVA des réglages');
			$this->assertEquals($eStructure['legalCountry']['id'], $eFinancialYear['legalCountry']['id'], $label.'la clôture fige le pays');

			$this->changeStructure(self::SIRET_OTHER, 'GAEC du Décor');

			$eStructureIdentity = FinancialYearLib::getIdentity($this->getStructure(), $eFinancialYear);

			$this->assertEquals(mb_substr($siret, 0, 9).'FEC20251231', FecLib::getFilename($eStructureIdentity, $eFinancialYear), $label.'le nom du FEC garde le SIREN de la clôture');

			$eStructureIdentity['eFinancialYear'] = $eFinancialYear;
			$attestation = new FecUi()->getAttestation($eStructureIdentity);

			$this->assertEquals(1, substr_count($attestation, 'Raison sociale : '.$legalName), $label.'l\'attestation garde la raison sociale de la clôture');
			$this->assertEquals(0, substr_count($attestation, 'GAEC du Décor'), $label.'l\'attestation ne prend pas la raison sociale du jour');

			FinancialYearLib::reopen($eFinancialYear);
			$this->callClosing('updateReclosed', $this->getFinancialYear());

			$eFinancialYear = $this->getFinancialYear();

			$this->assertEquals(FinancialYear::CLOSE, $eFinancialYear['status'], $label.'l\'exercice est refermé');
			$this->assertEquals($siret, $eFinancialYear['siret'], $label.'la refermeture garde le SIRET de la première clôture');
			$this->assertEquals($legalName, $eFinancialYear['legalName'], $label.'la refermeture garde la raison sociale de la première clôture');

			$this->changeStructure($siret, $legalName);

		});

	}

	/**
	 * Une structure sans SIRET ne fige rien : le SIRET saisi après la clôture entre dans le nom du FEC.
	 */
	public function testStructureWithoutSiretReadsTheStructureOfTheDay(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie').' : ';

			$eFinancialYear = $this->prepareFinancialYear($accountingMode, $hasVat);

			$eStructure = $this->getStructure();
			$siret = $eStructure['siret'];
			$legalName = $eStructure['legalName'];

			$this->changeStructure(NULL, $legalName);

			$this->callClosing('updateClosed', $eFinancialYear);

			$eFinancialYear = $this->getFinancialYear();

			$this->assertEquals(NULL, $eFinancialYear['siret'], $label.'sans SIRET, rien n\'est figé');
			$this->assertEquals(NULL, $eFinancialYear['legalName'], $label.'sans SIRET, la raison sociale n\'est pas figée non plus');
			$this->assertEquals('FEC20251231', FecLib::getFilename(FinancialYearLib::getIdentity($this->getStructure(), $eFinancialYear), $eFinancialYear), $label.'le nom du FEC sans SIREN');

			$this->changeStructure(self::SIRET_OTHER, $legalName);

			$this->assertEquals(mb_substr(self::SIRET_OTHER, 0, 9).'FEC20251231', FecLib::getFilename(FinancialYearLib::getIdentity($this->getStructure(), $eFinancialYear), $eFinancialYear), $label.'le SIRET saisi après la clôture entre dans le nom du FEC');

			$this->changeStructure($siret, $legalName);

		});

	}

	/**
	 * L'import d'un FEC clos fige l'identité comme la clôture.
	 */
	public function testImportOfAClosedFecFreezesTheIdentity(): void {

		$this->eachRegime(function(string $accountingMode, bool $hasVat): void {

			$label = $accountingMode.($hasVat ? ', assujettie' : ', non assujettie').' : ';

			$eFinancialYear = $this->prepareFinancialYear($accountingMode, $hasVat);

			if($this->assertDecorPresent(\journal\TrialBalanceLib::isBalanced($eFinancialYear), 'l\'exercice 2025 de F5 est équilibré, sans quoi l\'import le laisse ouvert') === FALSE) {
				return;
			}

			$eImport = new Import(['id' => NULL, 'financialYearStatus' => Import::CLOSED]);

			$method = new \ReflectionMethod(ImportLib::class, 'updateFinancialYearStatus');
			$method->invoke(NULL, $eImport, $eFinancialYear);

			$eFinancialYear = $this->getFinancialYear();

			$this->assertEquals(FinancialYear::CLOSE, $eFinancialYear['status'], $label.'l\'exercice importé est clos');
			$this->assertEquals($this->getStructure()['siret'], $eFinancialYear['siret'], $label.'l\'import fige le SIRET');

		});

	}

	/**
	 * L'identité est rendue sur une copie : la structure reçue, et celle de la session, gardent la leur.
	 */
	public function testGetIdentityLeavesTheStructureUntouched(): void {

		$eFinancialYear = $this->prepareFinancialYear(FinancialYear::ACCOUNTING, TRUE);

		$this->callClosing('updateClosed', $eFinancialYear);

		$eFinancialYear = $this->getFinancialYear();
		$eFinancialYear['siret'] = self::SIRET_OTHER;

		$eStructure = \structure\Structure::getConnected();
		$siret = $eStructure['siret'];

		$eStructureIdentity = FinancialYearLib::getIdentity($eStructure, $eFinancialYear);

		$this->assertEquals(self::SIRET_OTHER, $eStructureIdentity['siret'], 'l\'identité rendue est celle de l\'exercice');
		$this->assertEquals($siret, $eStructure['siret'], 'la structure reçue garde son SIRET');
		$this->assertEquals($siret, \structure\Structure::getConnected()['siret'], 'la structure de la session garde son SIRET');

		$this->assertEquals(TRUE, FinancialYearLib::getIdentity($eStructure, new FinancialYear()) === $eStructure, 'sans exercice, la structure est rendue telle quelle');

	}

	/**
	 * Une raison sociale figée ne se corrige plus depuis la structure : l'attestation la rend échappée.
	 */
	public function testAttestationEncodesTheFrozenLegalName(): void {

		$eFinancialYear = $this->prepareFinancialYear(FinancialYear::ACCOUNTING, TRUE);
		$eFinancialYear['siret'] = self::SIRET_OTHER;
		$eFinancialYear['legalName'] = '<b>Décor</b>';

		$eStructureIdentity = FinancialYearLib::getIdentity($this->getStructure(), $eFinancialYear);
		$eStructureIdentity['eFinancialYear'] = $eFinancialYear;

		$attestation = new FecUi()->getAttestation($eStructureIdentity);

		$this->assertEquals(1, substr_count($attestation, 'Raison sociale : &lt;b&gt;Décor&lt;/b&gt;'), 'la raison sociale sort échappée');
		$this->assertEquals(0, substr_count($attestation, '<b>Décor</b>'), 'aucune balise de la raison sociale ne passe');

	}

	/**
	 * La démonstration est publique : la copie de nuit vide chaque colonne de l'identité figée, qui
	 * porterait sinon la raison sociale, le SIRET et l'adresse réels de la structure copiée. Un exercice
	 * dont le siret est vide lit la structure de la démonstration, déjà anonymisée.
	 */
	public function testDemoCopyClearsTheIdentity(): void {

		$m = FinancialYear::model();
		$module = $m->getModule();

		if($this->assertDecorPresent(\structure\DemoLib::canCopyModule($m), 'l\'exercice part dans la démonstration') === FALSE) {
			return;
		}

		$rulesCopy = \structure\DemoLib::getCopyRules(
			$m,
			\data\AnonymizeLib::getRules()[$module] ?? [],
			\structure\DemoLib::getPropertiesShow()[$module] ?? [],
			\structure\DemoLib::getPropertiesExclude()[$module] ?? []
		);

		foreach(FinancialYearLib::IDENTITY as $property) {
			$this->assertEquals(\data\AnonymizeSetting::CLEAR, $rulesCopy[$property][0] ?? NULL, $property.' est vidée dans la copie de la démonstration');
		}

	}

	/**
	 * L'exercice 2025 de F5, au régime demandé et sans identité figée. Écrit sans `build()` : l'identité ne
	 * s'écrit que par `prepareIdentity()`, et c'est l'état d'avant elle que le cas pose.
	 */
	private function prepareFinancialYear(string $accountingMode, bool $hasVat): FinancialYear {

		$eFinancialYear = $this->financialYearByYear('2025');

		FinancialYear::model()->update($eFinancialYear, ['accountingMode' => $accountingMode] + array_fill_keys(FinancialYearLib::IDENTITY, NULL));

		\structure\Configuration::model()
			->whereStructure($this->eStructure)
			->update(['hasVat' => $hasVat]);

		FinancialYearLib::deleteCache($this->eStructure);

		return $this->getFinancialYear();

	}

	/**
	 * Relu en base, sans la mémoïsation de `FinancialYearLib::getAll()`. L'exercice se cherche avant la requête :
	 * `getAll()` passe par le même model que la lecture, et sa requête effacerait la sélection posée.
	 */
	private function getFinancialYear(): FinancialYear {

		$eFinancialYear = $this->financialYearByYear('2025');

		return FinancialYear::model()
			->select(FinancialYear::getSelection())
			->whereId($eFinancialYear)
			->get();

	}

	private function getStructure(): \structure\Structure {

		return \structure\Structure::model()
			->select(\structure\Structure::getSelection())
			->whereId($this->eStructure)
			->get();

	}

	/**
	 * Écrit sans `build()` : le cas ne change que deux colonnes de l'identité, que l'écran des données légales
	 * poste avec toutes les autres (`StructureLib::getPropertiesLegal()`), et ne juge pas cette saisie.
	 */
	private function changeStructure(?string $siret, ?string $legalName): void {

		\structure\Structure::model()->update($this->eStructure, ['siret' => $siret, 'legalName' => $legalName]);

	}

	private function callClosing(string $name, FinancialYear $eFinancialYear): void {

		$method = new \ReflectionMethod(ClosingLib::class, $name);
		$method->invoke(NULL, $eFinancialYear);

	}

}
?>
