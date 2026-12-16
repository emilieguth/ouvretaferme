<?php
namespace quotation;

/**
 * Un code postal français qui ne désigne aucun département.
 *
 * Deux contrats :
 *
 * - `QuotationSetting::getDepartment()` ne rend qu'un code de `getDepartments()`, la liste que
 *   le périmètre d'une collecte exige (`Collect::departments.unknown`) : 99999 ne donne plus
 *   « 99 », et la Corse, dont le code postal porte 20, garde le sien ;
 * - la saisie d'un code postal français refuse celui qui ne désigne aucun département, sur les
 *   trois chemins qui l'écrivent : l'étape identité d'une ferme connectée, le tunnel public et
 *   la page d'un réseau. Un tel code ne situerait les prix qu'au pays. Déjà enregistré, il se
 *   redemande à l'étape identité comme un code vide.
 *
 * Aucune écriture : les refus tombent avant `StructureLib::update()` et `ResponseLib::create()`.
 *
 * Lancement : dev/test package=quotation file=PostcodeDepartment
 */
class PostcodeDepartmentTest extends \Test {

	/** Une ferme hors de toute numérotation réelle, jamais écrite. */
	const STRUCTURE = 999611;

	public function testDepartmentComesFromTheList(): void {

		foreach([
			'63450' => '63',
			'01000' => '01',
			'20137' => '20',
			'20250' => '20',
			'97400' => '974',
			'97600' => '976',
		] as $postcode => $department) {
			$this->assertEquals($department, QuotationSetting::getDepartment((string)$postcode), $postcode.' désigne le département '.$department);
		}

		$this->assertTrue(array_key_exists('20', QuotationSetting::getDepartments()), 'la liste porte 20, le département que le code postal corse donne');

		foreach(['99999', '00000', '98000', '96100', '97500', '[NON-DIFFUSIBLE]', 'zz', '-1', '<b>zz</b>'] as $postcode) {
			$this->assertEquals(NULL, QuotationSetting::getDepartment($postcode), $postcode.' ne désigne aucun département');
		}

		$this->assertEquals([Reference::COUNTRY => 'FR'], QuotationSetting::getAreas('FR', '99999'), '99999 ne situe les prix qu\'au pays');
		$this->assertEquals(NULL, QuotationSetting::getRegion('99999'), 'ni dans une région');

	}

	/**
	 * Le tunnel public et la page d'un réseau passent par `checkStructure()`.
	 */
	public function testContributionRefusesUnknownPostcode(): void {

		foreach([
			'tunnel public' => ['name', 'legalCountry', 'siret', 'legalPostcode'],
			'page d\'un réseau' => ['name', 'legalCountry', 'legalPostcode'],
		] as $tunnel => $properties) {

			foreach(['99999', 'zz'] as $postcode) {

				$fw = new \FailWatch();

				ContributeLib::checkStructure($this->getInput($postcode), $properties);

				$this->assertEquals([['Contribute::legalPostcode.unknown', 'legalPostcode']], $this->getRefusals($fw), $tunnel.' : '.$postcode.' est refusé sous le champ du code postal, et seul');
				$this->assertEquals(s("Vérifiez ce code postal, il ne correspond à aucun département français."), $fw->format()[0][1] ?? NULL, $tunnel.' : le refus a son message');

			}

			$fw = new \FailWatch();
			ContributeLib::checkStructure($this->getInput('20137'), $properties);
			$this->assertTrue($fw->ok(), $tunnel.' : un code postal corse est accepté');

		}

		// Le code postal reste facultatif au tunnel public : son absence n'est pas un code inconnu.
		$fw = new \FailWatch();
		ContributeLib::checkStructure($this->getInput(NULL));
		$this->assertTrue($fw->ok(), 'sans code postal, le tunnel public accepte encore');

	}

	/**
	 * Hors de France, le code postal ne se découpe pas en départements : il n'est pas jugé.
	 */
	public function testForeignPostcodeIsNotJudged(): void {

		$eCountry = \user\Country::model()
			->select(['id'])
			->whereCode('BE')
			->get();

		if($this->assertDecorPresent($eCountry->notEmpty(), 'la Belgique existe dans la table des pays') === FALSE) {
			return;
		}

		$fw = new \FailWatch();

		ContributeLib::checkStructure(['legalCountry' => $eCountry['id'], 'legalPostcode' => '1000'] + $this->getInput(NULL), ['name', 'legalCountry', 'legalPostcode']);

		$this->assertTrue($fw->ok(), 'un code postal belge est accepté');

	}

	/**
	 * L'étape identité d'une ferme connectée, où le glaçon du 17/11 a enregistré 99999.
	 */
	public function testIdentityRefusesUnknownPostcode(): void {

		$eStructure = new \structure\Structure([
			'id' => self::STRUCTURE,
			'type' => \structure\Structure::PRODUCER,
			'legalCountry' => new \user\Country(['id' => \user\UserSetting::FR]),
			'legalPostcode' => NULL,
			'siret' => '12345678901234',
		]);

		$this->assertEquals(['legalPostcode'], SuggestionLib::getIdentity($eStructure), 'l\'étape demande le code postal, et lui seul');

		foreach(['99999', 'zz'] as $postcode) {

			$fw = new \FailWatch();
			$refused = FALSE;

			try {
				SuggestionLib::updateIdentity(clone $eStructure, ['legalPostcode' => $postcode]);
			} catch(\FailAction) {
				$refused = TRUE;
			}

			$this->assertTrue($refused, $postcode.' : l\'étape refuse');
			$this->assertEquals([['Suggestion::postcodeUnknown', 'legalPostcode']], $this->getRefusals($fw), $postcode.' : sous le champ du code postal, et seul');
			$this->assertEquals(s("Vérifiez ce code postal, il ne correspond à aucun département français."), $fw->format()[0][1] ?? NULL, $postcode.' : le refus a son message');

		}

	}

	/**
	 * Un code postal déjà enregistré qui ne désigne aucun département se redemande comme un code vide,
	 * en France seulement.
	 */
	public function testIdentityAsksAgainForUnknownPostcode(): void {

		$getStructure = fn(int $country, ?string $postcode) => new \structure\Structure([
			'id' => self::STRUCTURE,
			'type' => \structure\Structure::PRODUCER,
			'legalCountry' => new \user\Country(['id' => $country]),
			'legalPostcode' => $postcode,
			'siret' => '12345678901234',
		]);

		foreach([NULL, '', '99999', '[NON-DIFFUSIBLE]', '97500'] as $postcode) {
			$this->assertEquals(['legalPostcode'], SuggestionLib::getIdentity($getStructure(\user\UserSetting::FR, $postcode)), var_export($postcode, TRUE).' : l\'étape redemande le code postal');
		}

		foreach(['63450', '20137', '97400'] as $postcode) {
			$this->assertEquals([], SuggestionLib::getIdentity($getStructure(\user\UserSetting::FR, $postcode)), $postcode.' : l\'étape ne redemande rien');
		}

		$eCountry = \user\Country::model()
			->select(['id'])
			->whereCode('BE')
			->get();

		if($this->assertDecorPresent($eCountry->notEmpty(), 'la Belgique existe dans la table des pays') === FALSE) {
			return;
		}

		$this->assertEquals([], SuggestionLib::getIdentity($getStructure($eCountry['id'], '1000')), 'un code postal belge ne se redemande pas');

	}

	private function getInput(?string $postcode): array {

		return [
			'name' => 'zzTest code postal',
			'legalCountry' => \user\UserSetting::FR,
			'siret' => '12345678901234',
			'legalPostcode' => $postcode,
			'organic' => \structure\Structure::NO,
		];

	}

	private function getRefusals(\FailWatch $fw): array {
		return array_map(fn(array $fail) => [$fail[0], $fail[2]], $fw->format());
	}

}
?>
