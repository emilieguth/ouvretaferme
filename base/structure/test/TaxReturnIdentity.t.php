<?php
namespace structure;

/**
 * La lecture de l'annuaire des entreprises (recherche-entreprises.api.gouv.fr) pour la liasse fiscale, et celle de la
 * saisie qui partage son code : la réponse se pose par la closure `$request`, aucune requête ne part. Le corps reprend
 * la forme d'une réponse réelle de l'annuaire, relevée le 2026-11-02 sur une société publique, aux valeurs remplacées.
 *
 * Test purement unitaire : aucune connexion à la base n'est ouverte.
 *
 * Lancement : dev/test package=structure file=TaxReturnIdentity
 */
class TaxReturnIdentityTest extends \Test {

	/* SIREN de la série fictive, clé de Luhn juste, et le SIRET de son siège */
	const string SIREN = '000000018';
	const string SIRET = '00000001800010';

	public function testReadsTheIdentityOfTheSiege(): void {

		$this->assertEquals([
			'naf' => '01.50Z',
			'number' => '3',
			'repetition' => 'B',
			'type' => 'CHE',
			'street' => 'DES VIGNES',
			'complement' => 'LIEU DIT LE PRE',
			'postcode' => '63450',
			'city' => 'SAINT-AMANT-TALLENDE',
			'cityCode' => '63315',
		], StructureLib::getTaxReturnIdentity(self::SIREN, $this->request($this->company())));

	}

	public function testAsksTheDirectoryForTheSirenOnly(): void {

		$asked = [];

		StructureLib::getTaxReturnIdentity(self::SIREN, function(array $params) use(&$asked): ?string {
			$asked = $params;
			return $this->body($this->company());
		});

		$this->assertEquals(['q' => self::SIREN, 'page' => 1, 'per_page' => 1], $asked, 'une page d\'un résultat');

	}

	public function testAnotherCompanyIsNeverTaken(): void {

		$company = $this->company();
		$company['siren'] = '000000026';

		$this->assertEquals(NULL, StructureLib::getTaxReturnIdentity(self::SIREN, $this->request($company)), 'une autre société');

	}

	public function testASilentDirectoryGivesNothing(): void {

		$this->assertEquals(NULL, StructureLib::getTaxReturnIdentity(self::SIREN, fn(array $params) => NULL), 'pas de réponse');
		$this->assertEquals(NULL, StructureLib::getTaxReturnIdentity(self::SIREN, fn(array $params) => json_encode(['results' => []])), 'aucun résultat');
		$this->assertEquals(NULL, StructureLib::getTaxReturnIdentity('12345678', fn(array $params) => throw new \Exception('No request for an invalid SIREN')), 'SIREN sur huit chiffres');

	}

	public function testANonDiffusibleValueIsEmpty(): void {

		$company = $this->company();
		$company['siege']['activite_principale'] = '[NON-DIFFUSIBLE]';
		$company['activite_principale'] = '[NON-DIFFUSIBLE]';
		$company['siege']['indice_repetition'] = '[ND]';
		$company['siege']['libelle_voie'] = '[NON-DIFFUSIBLE]';

		$identity = StructureLib::getTaxReturnIdentity(self::SIREN, $this->request($company));

		$this->assertEquals(NULL, $identity['naf'], 'activité');
		$this->assertEquals(NULL, $identity['repetition'], 'indice de répétition');
		$this->assertEquals(NULL, $identity['street'], 'voie');
		$this->assertEquals('63450', $identity['postcode'], 'le reste est rendu');

	}

	public function testTheActivityOfTheCompanyStandsInForThatOfTheSiege(): void {

		$company = $this->company();
		unset($company['siege']['activite_principale']);

		$this->assertEquals('01.50Z', StructureLib::getTaxReturnIdentity(self::SIREN, $this->request($company))['naf']);

	}

	/**
	 * La saisie lit la même réponse qu'avant que l'appel devienne une closure : les valeurs attendues se lisent dans
	 * le corps de la réponse, mises en forme comme `requestCompanyApi()` le fait.
	 */
	public function testTheEntryReadsTheSameCompany(): void {

		$expected = [
			'siren' => self::SIREN,
			'siret' => self::SIRET,
			'legalName' => 'Earl Du Pre',
			'legalCity' => 'Saint-Amant-Tallende',
			'legalPostcode' => '63450',
			'legalStreet1' => '3 Che Des Vignes',
			'legalStreet2' => 'Lieu Dit Le Pre',
			'isOrganic' => TRUE,
			'legalCategory' => 6598,
		];

		$this->assertEquals($expected, StructureLib::getSirenApi(self::SIREN, $this->request($this->company())), 'par le SIREN');
		$this->assertEquals($expected, StructureLib::getSiretApi(self::SIRET, $this->request($this->company())), 'par le SIRET');

	}

	private function request(array $company): \Closure {
		return fn(array $params): ?string => $this->body($company);
	}

	private function body(array $company): string {
		return json_encode(['results' => [$company], 'total_results' => 1, 'page' => 1, 'per_page' => 1, 'total_pages' => 1]);
	}

	private function company(): array {

		return [
			'siren' => self::SIREN,
			'nom_complet' => 'EARL DU PRE',
			'nom_raison_sociale' => 'EARL DU PRE',
			'nature_juridique' => '6598',
			'activite_principale' => '01.50Z',
			'nombre_etablissements_ouverts' => 1,
			'complements' => ['est_bio' => TRUE],
			'siege' => [
				'siret' => self::SIRET,
				'activite_principale' => '01.50Z',
				'numero_voie' => '3',
				'indice_repetition' => 'B',
				'type_voie' => 'CHE',
				'libelle_voie' => 'DES VIGNES',
				'complement_adresse' => 'LIEU DIT LE PRE',
				'code_postal' => '63450',
				'libelle_commune' => 'SAINT-AMANT-TALLENDE',
				'commune' => '63315',
			],
			'matching_etablissements' => [
				['siret' => self::SIRET, 'adresse' => '3 B CHE DES VIGNES 63450 SAINT-AMANT-TALLENDE', 'code_postal' => '63450', 'libelle_commune' => 'SAINT-AMANT-TALLENDE'],
			],
		];

	}

}
?>
