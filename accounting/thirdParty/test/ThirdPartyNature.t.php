<?php
namespace thirdParty;

/**
 * La nature d'un tiers, son nom de famille et ses prénoms, tels que la fiche du tiers les écrit : chaque écriture y
 * construit une seule propriété puis l'enregistre par `ThirdPartyLib::update()`, comme le fait la modification rapide
 * (`ModulePage::quick()`, action `doQuick`).
 *
 * Une personne morale n'a ni nom de famille ni prénoms : passer en personne morale les efface dans la même écriture
 * (`ThirdPartyLib::update()`), et ils ne s'écrivent que sur une personne physique (`ThirdParty::properties()`, étape
 * `natural`). Une nature posée n'est jamais retirée, la fiche n'en offrant que les deux valeurs (étape `empty`).
 * Aucune de ces écritures n'interroge l'annuaire des entreprises, qui ne répond qu'à un SIREN ou un SIRET écrit :
 * l'annuaire répond par `ThirdPartyLib::$directoryRequest`, que chaque cas pose et que `tearDown()` retire.
 *
 * Qu'une nature posée à la main ne soit plus remplacée par l'annuaire est éprouvé par
 * `ThirdPartyDirectoryTest::testAThirdPartyWithItsNatureIsNotAskedAgain()`, et pour une nature choisie pendant que
 * l'annuaire répond, par `ThirdPartyDirectoryTest::testANatureChosenWhileTheDirectoryAnswersIsKept()`.
 *
 * Lancement : dev/test package=thirdParty file=ThirdPartyNature
 */
class ThirdPartyNatureTest extends \account\AccountingTest {

	const string SIREN = '000000018';

	private int $calls = 0;

	public function tearDown(): void {

		ThirdPartyLib::$directoryRequest = NULL;
		$this->calls = 0;

		parent::tearDown();

	}

	public function testALegalPersonLosesItsName(): void {

		$eThirdParty = $this->createNatural('MARTIN', 'JEANNE LOUISE');

		$this->assertTrue($this->write($eThirdParty, 'type', ThirdParty::LEGAL)->ok(), 'la nature personne morale est acceptée');

		$this->assertEquals(NULL, $eThirdParty['lastName'], 'le nom de famille quitte l\'élément écrit');
		$this->assertEquals(NULL, $eThirdParty['firstNames'], 'les prénoms aussi');

		$eThirdPartyRead = ThirdPartyLib::getById($eThirdParty['id']);

		$this->assertEquals(
			[ThirdParty::LEGAL, NULL, NULL],
			[$eThirdPartyRead['type'], $eThirdPartyRead['lastName'], $eThirdPartyRead['firstNames']],
			'en base, la nature change et le nom et les prénoms sont effacés'
		);

	}

	public function testANaturalPersonKeepsItsName(): void {

		$eThirdParty = $this->createNatural('MARTIN', 'JEANNE LOUISE');

		$this->write($eThirdParty, 'type', ThirdParty::NATURAL);

		$eThirdPartyRead = ThirdPartyLib::getById($eThirdParty['id']);

		$this->assertEquals(['MARTIN', 'JEANNE LOUISE'], [$eThirdPartyRead['lastName'], $eThirdPartyRead['firstNames']], 'une personne physique réenregistrée garde son nom et ses prénoms');

	}

	/**
	 * La fiche n'offre que les deux natures : une nature vide ou absente n'est écrite que par un envoi forgé, et elle
	 * aurait emporté le nom et les prénoms (`ThirdPartyLib::update()`).
	 */
	public function testAChosenNatureIsNeverRemoved(): void {

		$eThirdParty = $this->createNatural('MARTIN', 'JEANNE LOUISE');

		foreach(['vide' => ['type' => ''], 'absente' => []] as $case => $input) {

			$fw = new \FailWatch();

			$properties = new \PropertyList('update');
			$eThirdParty->build(['type'], $input, $properties);

			if($fw->ok()) {
				ThirdPartyLib::update($eThirdParty, $properties->getBuilt());
			}

			$this->assertTrue($fw->has('ThirdParty::type.empty'), 'une nature '.$case.' est refusée, lu : '.json_encode($fw->get()));

			$eThirdPartyRead = ThirdPartyLib::getById($eThirdParty['id']);

			$this->assertEquals(
				[ThirdParty::NATURAL, 'MARTIN', 'JEANNE LOUISE'],
				[$eThirdPartyRead['type'], $eThirdPartyRead['lastName'], $eThirdPartyRead['firstNames']],
				'une nature '.$case.', la base garde la nature, le nom et les prénoms'
			);

		}

		$fw = $this->write($eThirdParty, 'type', 'company');

		$this->assertTrue($fw->has('ThirdParty::type.check'), 'une nature hors des deux valeurs est refusée par le schéma, lu : '.json_encode($fw->get()));
		$this->assertEquals(ThirdParty::NATURAL, ThirdPartyLib::getById($eThirdParty['id'])['type'], 'et la base garde la nature');

	}

	public function testTheNameIsWrittenOnANaturalPersonOnly(): void {

		foreach([[ThirdParty::LEGAL, 'une personne morale'], [NULL, 'un tiers sans nature']] as [$type, $case]) {

			$eThirdParty = $this->createThirdParty();

			if($type !== NULL) {
				$this->write($eThirdParty, 'type', $type);
			}

			foreach(['lastName' => 'DUPONT', 'firstNames' => 'PAUL'] as $property => $value) {

				$fw = $this->write($eThirdParty, $property, $value);

				$this->assertTrue($fw->has('ThirdParty::'.$property.'.natural'), $case.', '.$property.' refusé, lu : '.json_encode($fw->get()));
				$this->assertEquals(NULL, ThirdPartyLib::getById($eThirdParty['id'])[$property], $case.', '.$property.' reste vide en base');

				$this->assertTrue($this->write($eThirdParty, $property, NULL)->ok(), $case.', '.$property.' vidé reste accepté');

			}

		}

		$eThirdParty = $this->createNatural(NULL, NULL);

		$this->assertTrue($this->write($eThirdParty, 'lastName', 'DUPONT')->ok(), 'une personne physique reçoit son nom de famille');
		$this->assertTrue($this->write($eThirdParty, 'firstNames', 'PAUL')->ok(), 'et ses prénoms');

		$eThirdPartyRead = ThirdPartyLib::getById($eThirdParty['id']);

		$this->assertEquals(['DUPONT', 'PAUL'], [$eThirdPartyRead['lastName'], $eThirdPartyRead['firstNames']], 'écrits en base');

	}

	public function testTheNatureAndTheNameAskNothingOfTheDirectory(): void {

		ThirdPartyLib::$directoryRequest = function(array $params): ?string {
			$this->calls++;
			return NULL;
		};

		$eThirdParty = $this->createThirdParty(self::SIREN);

		if($this->assertDecorPresent($this->calls === 1, 'le tiers à SIREN du décor, créé sans réponse de l\'annuaire') === FALSE) {
			return;
		}

		$this->calls = 0;

		// Une nature laissée vide est refusée, et le tiers reste sans nature, celui que l'annuaire relirait
		$this->write($eThirdParty, 'type', NULL);
		$this->assertEquals(0, $this->calls, 'une nature laissée vide ne demande rien');

		$this->write($eThirdParty, 'type', ThirdParty::NATURAL);
		$this->write($eThirdParty, 'lastName', 'DUPONT');
		$this->write($eThirdParty, 'firstNames', 'PAUL');
		$this->write($eThirdParty, 'type', ThirdParty::LEGAL);

		$this->assertEquals(0, $this->calls, 'la nature, le nom et les prénoms ne demandent rien');

	}

	/**
	 * Une écriture de la fiche : une propriété construite puis enregistrée, rien si elle est refusée.
	 */
	private function write(ThirdParty $eThirdParty, string $property, ?string $value): \FailWatch {

		$fw = new \FailWatch();

		$properties = new \PropertyList('update');
		$eThirdParty->build([$property], [$property => $value], $properties);

		if($fw->ok()) {
			ThirdPartyLib::update($eThirdParty, $properties->getBuilt());
		}

		return $fw;

	}

	private function createThirdParty(?string $siren = NULL): ThirdParty {

		$eThirdParty = new ThirdParty();

		$fw = new \FailWatch();

		$eThirdParty->build(['name', 'siren', 'country'], [
			'name' => 'Tiers de nature '.uniqid(),
			'siren' => $siren,
			'country' => $this->eStructure['legalCountry']['id'],
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('tiers du décor refusé : '.json_encode($fw->get())));

		ThirdPartyLib::create($eThirdParty);

		return ThirdPartyLib::getById($eThirdParty['id']);

	}

	private function createNatural(?string $lastName, ?string $firstNames): ThirdParty {

		$eThirdParty = $this->createThirdParty();

		$this->write($eThirdParty, 'type', ThirdParty::NATURAL);

		// Sans build() : le décor pose le nom et les prénoms que l'annuaire aurait écrits
		$eThirdParty['lastName'] = $lastName;
		$eThirdParty['firstNames'] = $firstNames;
		ThirdPartyLib::update($eThirdParty, ['lastName', 'firstNames']);

		return $eThirdParty;

	}

}
?>
