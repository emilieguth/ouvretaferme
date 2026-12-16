<?php
namespace journal;

/**
 * Le compte qu'une ligne d'écriture reçoit par `journal/operation:selectAccount` garde son taux de TVA quand la
 * requête n'en poste pas. Un lecteur `float` rend 0.0 pour un champ absent, jamais NULL : le taux posté par-dessus
 * celui du compte doit se lire en `?float`, sans quoi tout compte repartait à 0 %.
 *
 * Décor : F1, son premier compte qui porte un taux.
 *
 * Lancement : dev/test package=journal file=SelectAccountVatRate
 */
class SelectAccountVatRateTest extends \account\AccountingTest {

	public function testVatRateOfTheAccountIsKeptWhenNoneIsPosted(): void {

		$eAccount = \account\Account::model()
			->select(['id', 'vatRate'])
			->where('vatRate > 0')
			->sort(['id' => SORT_ASC])
			->get();

		$this->assertTrue($eAccount->notEmpty(), 'F1 a un compte qui porte un taux de TVA');

		$this->assertEquals((float)$eAccount['vatRate'], $this->selectAccount(['index' => '0', 'account' => $eAccount['id']]), 'sans taux posté, le compte garde le sien');
		$this->assertEquals(0.0, $this->selectAccount(['index' => '0', 'account' => $eAccount['id'], 'vatRate' => '0']), 'un taux de 0 posté remplace celui du compte');
		$this->assertEquals(10.0, $this->selectAccount(['index' => '0', 'account' => $eAccount['id'], 'vatRate' => '10']), 'un taux posté remplace celui du compte');

	}

	/** La route exécutée pour de vrai (\Page::execute), et le taux du compte que la page passe à la vue. */
	private function selectAccount(array $input): ?float {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$eUserInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline(\user\User::model()->select(\user\User::getSelection())->whereEmail(\structure\FixtureLib::AUTHOR)->get());

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'POST');

		$input = array_map(fn($value) => (string)$value, $input);

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];

		// StructureLib::load() lit REQUEST('structure'), la route lit POST()
		[$_GET, $_POST, $_REQUEST] = [[], $input, $input + ['structure' => (string)static::STRUCTURE]];

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, 'journal/operation:selectAccount'), new \stdClass());
		} catch(\ViewAction $action) {
			$eAccount = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action)->eAccount;
			return ($eAccount['vatRate'] === NULL) ? NULL : (float)$eAccount['vatRate'];
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
			\user\ConnectionLib::setOnline($eUserInitial);
		}

		throw new \Exception('journal/operation:selectAccount n\'a pas rendu sa vue');

	}

}
