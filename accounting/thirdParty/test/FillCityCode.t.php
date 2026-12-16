<?php
namespace thirdParty;

/**
 * L'adresse et le code INSEE de la commune d'un tiers, que la déclaration des honoraires transmet et que
 * `ThirdPartyLib::completeFromDirectory()` complète par l'annuaire, puis par geo.api.gouv.fr
 * (`\main\PlaceLib::getCityCode()`). Aucune requête ne part : l'annuaire répond par la closure `$directory` et
 * geo.api.gouv.fr par la closure `$place`, aux valeurs fictives.
 *
 * Lancement : dev/test package=thirdParty file=FillCityCode
 */
class FillCityCodeTest extends \account\AccountingTest {

	const string SIREN = '000000018';

	public function testTheDirectoryCodeWhenTheAddressIsTheSame(): void {

		$eThirdParty = $this->create(['legalPostcode' => '63450', 'legalCity' => 'Saint-Amant-Tallende']);

		$properties = ThirdPartyLib::completeFromDirectory($eThirdParty, $this->directory(), $this->place(NULL));

		$this->assertEquals(['legalCityCode'], $properties, 'seul le code manquait');
		$this->assertEquals('63315', $this->read($eThirdParty)['legalCityCode'], 'le code de l\'annuaire, la commune écrite autrement');

	}

	/** Un code de l'annuaire qui n'a pas la forme d'un code INSEE n'est pas écrit : la commune est demandée à geo.api.gouv.fr. */
	public function testMalformedDirectoryCodeIsNotKept(): void {

		$eThirdParty = $this->create(['legalPostcode' => '63450', 'legalCity' => 'Saint-Amant-Tallende']);

		$this->assertEquals([], ThirdPartyLib::completeFromDirectory($eThirdParty, $this->directory('6331<'), $this->place(NULL)), 'ni le code de l\'annuaire, ni réponse de geo.api.gouv.fr');
		$this->assertEquals(NULL, $this->read($eThirdParty)['legalCityCode'], 'rien d\'écrit');

		ThirdPartyLib::completeFromDirectory($eThirdParty, $this->directory('6331<'), $this->place([['code' => '63315', 'nom' => 'Saint-Amant-Tallende']]));

		$this->assertEquals('63315', $this->read($eThirdParty)['legalCityCode'], 'le code de geo.api.gouv.fr');

	}

	public function testGeoApiWhenTheAddressIsAnother(): void {

		$asked = [];

		$eThirdParty = $this->create(['legalPostcode' => '63000', 'legalCity' => 'Clermont-Ferrand']);

		ThirdPartyLib::completeFromDirectory($eThirdParty, $this->directory(), function(array $arguments) use(&$asked): ?array {
			$asked = $arguments;
			return [['code' => '63113', 'nom' => 'Clermont-Ferrand']];
		});

		$this->assertEquals('63000', $asked['codePostal'], 'geo.api interrogé sur le code postal du tiers');
		$this->assertEquals('63113', $this->read($eThirdParty)['legalCityCode'], 'une seule commune pour le code postal');

	}

	public function testSeveralCommunesForOnePostcode(): void {

		$communes = [['code' => '63315', 'nom' => 'Saint-Amant-Tallende'], ['code' => '63345', 'nom' => 'Saint-Saturnin'], ['code' => 'XX', 'nom' => 'Mal formé']];

		$this->assertEquals('63345', \main\PlaceLib::getCityCode('63450', 'SAINT SATURNIN', $this->place($communes)), 'la commune au nom normalisé');
		$this->assertEquals(NULL, \main\PlaceLib::getCityCode('63450', 'Tallende', $this->place($communes)), 'aucune commune de ce nom, aucun code');
		$this->assertEquals(NULL, \main\PlaceLib::getCityCode('6345', 'Tallende', $this->place($communes)), 'un code postal mal formé n\'est pas envoyé');
		$this->assertEquals(NULL, \main\PlaceLib::getCityCode('63450', 'Saint-Amant-Tallende', $this->place([['code' => 'XX', 'nom' => 'Saint-Amant-Tallende']])), 'un code INSEE mal formé n\'est pas gardé');

	}

	public function testGeoApiAnswersNothing(): void {

		$eThirdParty = $this->create(['siren' => NULL, 'legalPostcode' => '63450', 'legalCity' => 'Saint-Amant-Tallende']);

		$this->assertEquals([], ThirdPartyLib::completeFromDirectory($eThirdParty, $this->directory(), $this->place([])), 'une réponse vide');
		$this->assertEquals([], ThirdPartyLib::completeFromDirectory($eThirdParty, $this->directory(), $this->place(NULL)), 'pas de réponse');
		$this->assertEquals(NULL, $this->read($eThirdParty)['legalCityCode'], 'le code reste vide');

	}

	public function testAValueIsNeverReplaced(): void {

		$eThirdParty = $this->create(['legalPostcode' => '63450', 'legalCity' => 'Saint-Amant-Tallende', 'legalCityCode' => '63999']);

		$this->assertEquals([], ThirdPartyLib::completeFromDirectory($eThirdParty, $this->directory(), $this->place([['code' => '63315', 'nom' => 'Saint-Amant-Tallende']])), 'rien à écrire');
		$this->assertEquals('63999', $this->read($eThirdParty)['legalCityCode'], 'le code saisi reste');

	}

	public function testTheAddressIsFilledOnlyWhenEmpty(): void {

		$eThirdParty = $this->create([]);

		$properties = ThirdPartyLib::completeFromDirectory($eThirdParty, $this->directory(), $this->place(NULL));

		$eThirdPartyRead = $this->read($eThirdParty);

		$this->assertEquals(['legalStreet1', 'legalPostcode', 'legalCity', 'legalCityCode'], $properties, 'l\'adresse entière et son code');
		$this->assertEquals('12 RUE DES TILLEULS', $eThirdPartyRead['legalStreet1'], 'la voie recomposée');
		$this->assertEquals('63315', $eThirdPartyRead['legalCityCode'], 'le code de l\'annuaire');

		$eThirdParty = $this->create(['legalCity' => 'Tallende']);

		$this->assertEquals([], ThirdPartyLib::completeFromDirectory($eThirdParty, $this->directory(), $this->place(NULL)), 'une adresse saisie en partie n\'est pas complétée par celle de l\'annuaire');
		$this->assertEquals(NULL, $this->read($eThirdParty)['legalStreet1'], 'la voie reste vide');

	}

	public function testAValueEnteredMeanwhileWins(): void {

		$eThirdParty = $this->create([]);

		$eThirdParty['legalCity'] = 'Saint-Amant-Tallende';
		$eThirdParty['legalCityCode'] = '63315';

		// La fiche saisie entre la lecture et l'écriture
		$eThirdPartyEntered = new ThirdParty(['id' => $eThirdParty['id'], 'legalCity' => 'Tallende']);
		ThirdPartyLib::update($eThirdPartyEntered, ['legalCity']);

		$this->assertEquals(['legalCityCode'], ThirdPartyLib::updateFilledIfEmpty($eThirdParty, ['legalCity', 'legalCityCode']), 'seule la valeur encore vide est écrite');
		$this->assertEquals('Tallende', $this->read($eThirdParty)['legalCity'], 'la saisie prime');

	}

	public function testAbroadNothingIsFilled(): void {

		$eThirdParty = $this->create(['legalPostcode' => '1000', 'legalCity' => 'Bruxelles', 'country' => new \user\Country(['id' => \user\UserSetting::BE])]);

		$this->assertEquals([], ThirdPartyLib::completeFromDirectory($eThirdParty, $this->directory(), $this->place([['code' => '63315', 'nom' => 'Bruxelles']])), 'le code INSEE n\'est demandé qu\'en France');

	}

	/** Un tiers personne morale, pour que l'annuaire ne soit lu que pour son adresse. */
	private function create(array $values): ThirdParty {

		$eThirdParty = new ThirdParty($values + [
			'name' => 'Cabinet '.uniqid(),
			'siren' => self::SIREN,
			'type' => ThirdParty::LEGAL,
		]);

		ThirdPartyLib::create($eThirdParty);

		return $eThirdParty;

	}

	private function read(ThirdParty $e): ThirdParty {
		return ThirdPartyLib::getById($e['id'], ['legalStreet1', 'legalStreet2', 'legalPostcode', 'legalCity', 'legalCityCode']);
	}

	private function place(?array $communes): \Closure {
		return fn(array $arguments): ?array => $communes;
	}

	private function directory(string $cityCode = '63315'): \Closure {

		return fn(array $params): string => json_encode(['results' => [[
			'siren' => self::SIREN,
			'nom_complet' => 'CABINET FICTIF',
			'nom_raison_sociale' => 'CABINET FICTIF',
			'nature_juridique' => '5499',
			'statut_diffusion' => 'O',
			'activite_principale' => '69.10Z',
			'nombre_etablissements_ouverts' => 1,
			'siege' => [
				'siret' => '00000001800010',
				'numero_voie' => '12',
				'indice_repetition' => NULL,
				'type_voie' => 'RUE',
				'libelle_voie' => 'DES TILLEULS',
				'complement_adresse' => NULL,
				'code_postal' => '63450',
				'libelle_commune' => 'SAINT-AMANT-TALLENDE',
				'commune' => $cityCode,
				'activite_principale' => '69.10Z',
			],
			'dirigeants' => [],
		]], 'total_results' => 1, 'page' => 1, 'per_page' => 1, 'total_pages' => 1]);

	}

}
?>
