<?php
namespace amap;

/**
 * Le moyen par défaut d'un contrat, tel que `ContractLib::getPaymentMethodDefault()` le lit parmi
 * les moyens qu'une échéance accepte : le moyen choisi s'il y est encore, sinon le chèque, sinon le
 * premier, et rien quand aucun moyen ne se note à la main.
 *
 * Les moyens sont ceux de la structure productrice du décor, lus comme le pointage des échéances les
 * lit (`SubscriptionPaymentLib::getMethods()`, puis `getMethodsByContract()`). Le contrat est posé en
 * mémoire : la règle ne lit que `paymentMethods` et `paymentMethodDefault`, et ce qui l'écrit se juge
 * dans `ContractSettingsForm`.
 *
 * Lancement : dev/test package=amap file=ContractPaymentMethodDefault
 */
class ContractPaymentMethodDefaultTest extends DistributionFixtureTest {

	/**
	 * Chaque cas de la règle, sur les moyens chèque, espèces et virement de la structure productrice.
	 */
	public function testTheDefaultFollowsTheAcceptedMethods(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->structureFirst);

		$eMethodCheck = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CHECK);
		$eMethodCash = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CASH);
		$eMethodTransfer = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::TRANSFER);

		if($this->assertDecorPresent($eMethodCheck->notEmpty() and $eMethodCash->notEmpty() and $eMethodTransfer->notEmpty(), 'le chèque, les espèces et le virement de la structure productrice') === FALSE) {
			return;
		}

		$cMethod = SubscriptionPaymentLib::getMethods($eStructure);

		$read = function(array $paymentMethods, \payment\Method $eMethodDefault) use($cMethod): \payment\Method {

			$eContract = new Contract([
				'paymentMethods' => $paymentMethods,
				'paymentMethodDefault' => $eMethodDefault
			]);

			return ContractLib::getPaymentMethodDefault($eContract, SubscriptionPaymentLib::getMethodsByContract($cMethod, $eContract));

		};

		$this->assertTrue($read([$eMethodCheck['id'], $eMethodCash['id'], $eMethodTransfer['id']], $eMethodCash)->is($eMethodCash), 'le moyen choisi et accepté n\'est pas celui que la règle rend');

		$this->assertTrue($read([$eMethodCash['id'], $eMethodCheck['id']], new \payment\Method())->is($eMethodCheck), 'sans choix, la règle ne rend pas le chèque accepté');

		$this->assertTrue($read([$eMethodCash['id'], $eMethodTransfer['id']], new \payment\Method())->is($cMethod->find(fn(\payment\Method $eMethod) => in_array($eMethod['id'], [$eMethodCash['id'], $eMethodTransfer['id']], TRUE), limit: 1)), 'sans choix ni chèque, la règle ne rend pas le premier moyen accepté, dans l\'ordre de la structure');

		$this->assertTrue($read([$eMethodCheck['id'], $eMethodCash['id']], $eMethodTransfer)->is($eMethodCheck), 'le moyen choisi puis retiré du contrat ne retombe pas sur le chèque');

		$this->assertTrue($read([$eMethodCash['id']], $eMethodTransfer)->is($eMethodCash), 'le moyen choisi puis retiré, sans chèque, ne retombe pas sur le moyen restant');

		// Un contrat passé à l'échéancier sans moyen nommé les accepte tous (`getMethodsByContract()`).
		$this->assertTrue($read([], new \payment\Method())->is($eMethodCheck), 'un contrat qui ne nomme aucun moyen ne rend pas le chèque');

		// Un moyen que la structure a désactivé sort de `getMethods()` : la règle ne le rend plus.
		$cMethodWithoutCash = $cMethod->find(fn(\payment\Method $eMethod) => $eMethod->is($eMethodCash) === FALSE);
		$eContract = new Contract(['paymentMethods' => [$eMethodCash['id'], $eMethodTransfer['id']], 'paymentMethodDefault' => $eMethodCash]);

		$this->assertTrue(ContractLib::getPaymentMethodDefault($eContract, SubscriptionPaymentLib::getMethodsByContract($cMethodWithoutCash, $eContract))->is($eMethodTransfer), 'le moyen choisi puis désactivé par la structure reste rendu');

	}

	/**
	 * Un contrat qui n'accepte que des moyens en ligne n'a rien à noter à la main : la règle rend un
	 * moyen vide, et non le chèque qu'il n'accepte pas.
	 */
	public function testNoDefaultWithOnlineMethodsOnly(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->getStructure($this->structureFirst);

		$eMethodOnline = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::ONLINE_CARD);
		$eMethodCheck = \payment\MethodLib::getByFqn($eStructure, \payment\MethodLib::CHECK);

		if($this->assertDecorPresent($eMethodOnline->notEmpty() and $eMethodCheck->notEmpty(), 'la carte en ligne et le chèque de la structure productrice') === FALSE) {
			return;
		}

		$eContract = new Contract([
			'paymentMethods' => [$eMethodOnline['id']],
			'paymentMethodDefault' => $eMethodCheck
		]);

		$cMethod = SubscriptionPaymentLib::getMethodsByContract(SubscriptionPaymentLib::getMethods($eStructure), $eContract);

		$this->assertTrue($cMethod->empty(), 'témoin : la carte en ligne se note à la main');
		$this->assertTrue(ContractLib::getPaymentMethodDefault($eContract, $cMethod)->empty(), 'un contrat aux seuls moyens en ligne rend un moyen par défaut');

	}

}
?>
