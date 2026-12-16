<?php
namespace journal;

/**
 * Un taux de TVA saisi ne dépasse pas le plus haut taux légal du pays.
 *
 * Le champ de saisie est borné, le serveur ne l'était pas (`journal.yml`, `vatRate` sans borne) : un
 * POST ou un appel d'API écrivait 242 %. Une déduction partielle s'écrit comme un taux et descend
 * sous le taux légal, elle reste donc acceptée. Seule la saisie est contrôlée : un document reçu ou
 * une écriture créée par une immobilisation n'ont aucun champ à corriger.
 *
 * Décor : F1, assujettie le temps du test, en France puis en Belgique et à la Réunion.
 *
 * Lancement : dev/test package=journal file=OperationVatRateMax
 */
class OperationVatRateMaxTest extends \account\AccountingTest {

	private ?bool $hasVatSaved = NULL;
	private \user\Country $eCountrySaved;
	private ?string $postcodeSaved = NULL;

	public function setUp(): void {

		parent::setUp();

		$this->hasVatSaved = \structure\Structure::getConnected()->conf()['hasVat'];
		$this->eCountrySaved = \structure\Structure::getConnected()['legalCountry'];
		$this->postcodeSaved = \structure\Structure::getConnected()['legalPostcode'];

		// La réponse du jour suffit, setUp() du socle ayant retiré l'historique qui primerait sur elle
		\structure\Structure::getConnected()->conf()['hasVat'] = TRUE;

		// Le plus haut taux suit le pays, et un cas le change : chacun part de la France
		\structure\Structure::getConnected()['legalCountry'] = new \user\Country(['id' => \user\UserSetting::FR]);
		\structure\Structure::getConnected()['legalPostcode'] = '75001';

	}

	public function tearDown(): void {

		\structure\Structure::getConnected()->conf()['hasVat'] = $this->hasVatSaved;
		\structure\Structure::getConnected()['legalCountry'] = $this->eCountrySaved;
		\structure\Structure::getConnected()['legalPostcode'] = $this->postcodeSaved;

		parent::tearDown();

	}

	public function testEntryAboveTheHighestRateIsRefused(): void {

		$this->assertTrue($this->build(21.0, 'entry')->has('Operation::vatRate.max'), 'France : 21 % dépasse 20 %');
		$this->assertFalse($this->build(20.0, 'entry')->has('Operation::vatRate.max'), 'France : 20 % est le plus haut taux');
		$this->assertFalse($this->build(16.0, 'entry')->has('Operation::vatRate.max'), 'France : 16 %, une déduction de 80 % sur 20 %');

	}

	public function testHighestRateFollowsTheCountry(): void {

		\structure\Structure::getConnected()['legalCountry'] = new \user\Country(['id' => \user\UserSetting::BE]);

		$this->assertFalse($this->build(21.0, 'entry')->has('Operation::vatRate.max'), 'Belgique : 21 % est le plus haut taux');
		$this->assertTrue($this->build(22.0, 'entry')->has('Operation::vatRate.max'), 'Belgique : 22 % dépasse 21 %');

	}

	/**
	 * Le plafond se lit sur la grille de la zone, que le code postal décide aussi (CGI, art. 296).
	 * Le régime ne se parcourt pas : l'étape `max` ne lit ni l'exercice ni l'assujettissement.
	 */
	public function testHighestRateFollowsTheOverseasDepartment(): void {

		foreach([[\user\UserSetting::RE, NULL], [\user\UserSetting::FR, '97400']] as [$country, $postcode]) {

			\structure\Structure::getConnected()['legalCountry'] = new \user\Country(['id' => $country]);
			\structure\Structure::getConnected()['legalPostcode'] = $postcode;

			$label = 'Réunion ('.$country.', '.($postcode ?? 'sans code postal').')';

			$this->assertTrue($this->build(20.0, 'entry')->has('Operation::vatRate.max'), $label.' : 20 % dépasse 8,5 %');
			$this->assertFalse($this->build(8.5, 'entry')->has('Operation::vatRate.max'), $label.' : 8,5 % est le plus haut taux');

		}

	}

	public function testOtherOriginsAreNeverRefused(): void {

		foreach(['document', 'create'] as $origin) {
			$this->assertFalse($this->build(24.0, $origin)->has('Operation::vatRate.max'), 'origine '.$origin.' : aucun champ à corriger, rien ne se refuse');
		}

	}

	private function build(float $vatRate, string $origin): \FailWatch {

		$fw = new \FailWatch();

		$eOperation = new Operation();
		$eOperation->build(['date', 'vatRate'], ['date' => \Clock::date(), 'vatRate' => $vatRate], new \PropertyList(origin: $origin));

		return $fw;

	}

}
?>
