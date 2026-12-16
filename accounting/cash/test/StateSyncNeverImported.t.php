<?php
namespace cash;

/**
 * La rangée de la synchronisation d'un cahier relié qui porte des opérations mais n'a encore jamais été
 * synchronisé : `ImportLib::getLastAttempt()` rend alors un import vide, et la rangée dit « Jamais » sans
 * lire le résultat d'un import qui n'existe pas.
 *
 * Le cahier est posé en mémoire comme `accounting/cash/page/index.p.php` le prépare : aucune lecture ni
 * écriture en base, aucun appel au prestataire.
 *
 * Lancement : dev/test package=cash file=StateSyncNeverImported
 */
class StateSyncNeverImportedTest extends \Test {

	public function setUp(): void {
		\structure\Structure::setConnected(new \structure\Structure(['id' => \structure\FixtureLib::F1]));
	}

	public function testNeverImported(): void {

		foreach([
			\payment\MethodLib::SUMUP_CARD => ['stripe' => NULL, 'sumup' => 1],
			\payment\MethodLib::ONLINE_CARD => ['stripe' => 1, 'sumup' => NULL],
		] as $fqn => $partner) {

			$eRegister = new Register([
				'id' => 900001,
				'paymentMethod' => new \payment\Method(['id' => 1, 'fqn' => $fqn]),
				'status' => Register::ACTIVE,
				'operations' => 3,
				'stripeGap' => NULL,
				'sumupGap' => NULL,
				'eImportLast' => new Import(),
			] + $partner);

			$value = new \ReflectionMethod(HeaderUi::class, 'getStateSync')->invoke(NULL, $eRegister);

			$this->assertTrue(str_contains($value, s("Jamais")), $fqn.' : la rangée dit que le cahier n\'a jamais été synchronisé, lu : '.$value);

		}

	}

}
?>
