<?php
namespace user;

/**
 * La case des conditions d'utilisation se lit par le lecteur booléen du cadriciel : le cast de PHP
 * rendait vrai « false », « non » ou « 0.0 », et un POST forgé créait un compte sans les accepter.
 * La copie publique du dépôt reçoit `UserSetting::TOS_URL` vide (`#[\ClosedSource]`) : l'inscription n'y
 * demande pas la case et ne refuse aucune réponse.
 *
 * Aucune écriture en base.
 *
 * Lancement : dev/test package=user file=CheckTos
 */
class CheckTosTest extends \Test {

	public function testRefused(): void {

		foreach([[], ['tos' => ''], ['tos' => '0'], ['tos' => 'false'], ['tos' => 'non'], ['tos' => '0.0'], ['tos' => ['1']]] as $input) {

			if(UserSetting::TOS_URL === NULL) {
				$this->assertFalse($this->isRefused($input), 'sans conditions d\'utilisation, la case n\'est pas demandée : '.json_encode($input).' passe');
			} else {
				$this->assertTrue($this->isRefused($input), 'la case est refusée pour '.json_encode($input));
			}

		}

		$this->assertFalse($this->isRefused(['tos' => '1']), 'la case cochée est acceptée');

	}

	private function isRefused(array $input): bool {

		$fw = new \FailWatch();

		SignUpLib::checkTos($input);

		return $fw->has('User::tos.accepted');

	}

}
?>
