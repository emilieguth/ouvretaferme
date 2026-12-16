<?php
namespace main;

/**
 * Sur le bac à sable, l'API n'ouvre pas de session (`PageLib::isWithoutApiSession()`, décidé le 2026-11-21) : une
 * intégration qui rejoue ses appels sans cookie y laisserait une session neuve à chaque appel. Encore faut-il que
 * l'API serve sans elle : une lecture ou une écriture de session sur son chemin lève « No session initialized ».
 *
 * La ligne de commande passe pour une session ouverte (`\session\SessionLib::isInitialized()`) : le test joue donc
 * les appels comme une requête HTTP sans session, une lecture et une écriture, par `\ApiRoute::run()`. La ligne de
 * commande n'ouvrant jamais de session, poser la requête en HTTP suffit à la priver de la sienne.
 *
 * Non joué ici : `PageLib::common()`, que la ligne de commande quitte avant la branche sans session et que tient
 * SandboxAnonymous, et le démarrage sous l'environnement du bac à sable.
 *
 * Lancement : dev/test package=main file=SandboxApiSession
 */
class SandboxApiSessionTest extends \dev\ApiTest {

	protected function getTransactionModel(): \ModuleModel {
		return new \product\CategoryModel();
	}

	public function testReadAndWriteWithoutSession(): void {

		$requestedWith = new \ReflectionProperty(\Route::class, 'requestedWith');
		$requestedWithInitial = $requestedWith->getValue();
		$anonymousOpenInitial = MainSetting::$anonymousOpen;

		try {

			MainSetting::$anonymousOpen = FALSE;
			$requestedWith->setValue(NULL, 'http');

			// La ligne de commande n'ouvre jamais de session : en HTTP, la requête est sans session
			$this->assertEquals(FALSE, \session\SessionLib::isInitialized(), 'témoin : la requête n\'a pas de session');

			$list = $this->callApi('GET', 'productCategoryList', get: ['start' => 1, 'limit' => 20]);

			$this->assertEquals(200, $list['status'], 'une lecture sert sans session');

			$create = $this->callApi('POST', 'productCategory', body: [
				'name' => 'Catégorie sans session',
				'icon' => NULL
			]);

			$this->assertEquals(201, $create['status'], 'une écriture sert sans session');
			$this->assertEquals('Catégorie sans session', $create['body']['name'] ?? NULL, 'l\'écriture rend la ressource créée');

			$this->assertEquals(FALSE, \session\SessionLib::isInitialized(), 'aucun appel n\'a ouvert de session');

		} finally {

			MainSetting::$anonymousOpen = $anonymousOpenInitial;
			$requestedWith->setValue(NULL, $requestedWithInitial);

		}

	}

}
?>
