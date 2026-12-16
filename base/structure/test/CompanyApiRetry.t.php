<?php
namespace structure;

/**
 * L'annuaire des entreprises refuse par une réponse 429 le débit de l'adresse appelante : un envoi le redemande autant
 * de fois que `$retries` le permet, après une pause qui croît d'une seconde à chaque essai, puis rend NULL comme pour
 * toute réponse qui n'est pas 200 (`StructureLib::sendCompanyApi()`). Le script de reprise de la nature des tiers et
 * l'annuaire interrogé à l'enregistrement d'un tiers comptent un NULL comme « sans réponse », et un passage suivant
 * reprend le tiers.
 *
 * Test purement unitaire : aucune connexion à la base n'est ouverte, rien ne part sur le réseau et rien n'attend.
 *
 * Lancement : dev/test package=structure file=CompanyApiRetry
 */
class CompanyApiRetryTest extends \Test {

	private array $waits = [];

	public function setUp(): void {

		parent::setUp();

		$this->waits = [];

	}

	public function testATooManyRequestsIsAskedAgainUntilItIsAnswered(): void {

		$responses = [[429, NULL], [429, NULL], [200, '{"results":[]}']];

		$values = StructureLib::sendCompanyApi(function() use(&$responses): array {
			return array_shift($responses);
		}, 3, $this->wait(...));

		$this->assertEquals('{"results":[]}', $values, 'la réponse 200 qui suit deux refus est rendue');
		$this->assertEquals([1, 2], $this->waits, 'une seconde de pause, puis deux');

	}

	public function testATooManyRequestsBeyondTheRetriesGivesNoAnswer(): void {

		$sent = 0;

		$values = StructureLib::sendCompanyApi(function() use(&$sent): array {
			$sent++;
			return [429, NULL];
		}, 3, $this->wait(...));

		$this->assertEquals(NULL, $values, 'quatre refus de suite ne rendent rien : le tiers reste sans réponse');
		$this->assertEquals(4, $sent, 'le premier envoi et trois reprises');
		$this->assertEquals([1, 2, 3], $this->waits);

	}

	public function testWithoutRetriesATooManyRequestsIsNotAskedAgain(): void {

		$sent = 0;

		$values = StructureLib::sendCompanyApi(function() use(&$sent): array {
			$sent++;
			return [429, NULL];
		}, 0, $this->wait(...));

		$this->assertEquals(NULL, $values, 'un appel sans reprise, comme le remplissage d\'un champ, rend NULL sur le premier refus');
		$this->assertEquals(1, $sent);
		$this->assertEquals([], $this->waits, 'sans attendre');

	}

	public function testAnotherErrorIsNotAskedAgain(): void {

		$sent = 0;

		$values = StructureLib::sendCompanyApi(function() use(&$sent): array {
			$sent++;
			return [503, 'indisponible'];
		}, 3, $this->wait(...));

		$this->assertEquals(NULL, $values, 'une erreur qui n\'est pas un refus de débit ne rend pas son corps');
		$this->assertEquals(1, $sent, 'et ne se redemande pas');

	}

	public function testASendingThatCouldNotLeaveGivesNoAnswer(): void {

		$this->assertEquals(NULL, StructureLib::sendCompanyApi(fn(): ?array => NULL, 3, $this->wait(...)));
		$this->assertEquals([], $this->waits);

	}

	private function wait(int $seconds): void {
		$this->waits[] = $seconds;
	}

}
?>
