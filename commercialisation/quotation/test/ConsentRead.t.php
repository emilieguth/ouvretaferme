<?php
namespace quotation;

/**
 * La case de consentement d'une réponse sans compte se lit par le lecteur booléen du cadriciel : le
 * cast de PHP rendait vrai « false », « non » ou « 0.0 », et un POST forgé enregistrait une réponse
 * sans consentement.
 *
 * Chaque envoi porte une adresse vide, que le schéma refuse : l'identité ne s'écrit jamais, et le
 * test ne lit que le refus de la case.
 *
 * Lancement : dev/test package=quotation file=ConsentRead
 */
class ConsentReadTest extends \Test {

	public function testRefused(): void {

		foreach([[], ['consent' => ''], ['consent' => '0'], ['consent' => 'false'], ['consent' => 'non'], ['consent' => '0.0'], ['consent' => ['1']]] as $input) {
			$this->assertTrue($this->isRefused($input), 'la case est refusée pour '.json_encode($input));
		}

		$this->assertFalse($this->isRefused(['consent' => '1']), 'la case cochée est acceptée');

	}

	private function isRefused(array $input): bool {

		$fw = new \FailWatch();

		try {
			ResponseLib::createIdentity(new Response(), $input + ['name' => 'zzTest consentement', 'legalCountry' => \user\UserSetting::FR, 'organic' => \structure\Structure::NO, 'email' => '', 'legalPostcode' => '']);
		} catch(\FailAction) {
		}

		$this->assertTrue($fw->has('Response::email.check'), 'l\'adresse vide est refusée, rien ne s\'écrit');

		return $fw->has('Response::consent.accepted');

	}

}
?>
