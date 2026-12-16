<?php
namespace api;

/**
 * Le client des clés personnelles naît de `ClientLib::ensurePersonalClient()`, que jouent le script de configuration
 * de l'API et le décor des tests. Une installation tirée de la copie publique n'a reçu ni l'un ni l'autre :
 * le cas efface dans sa transaction ce que la base porte déjà, puis éprouve que la méthode le repose, sans
 * rien écrire au second passage.
 *
 * Lancement : dev/test package=api file=PersonalClient
 */
class PersonalClientTest extends \dev\TransactionTest {

	protected function getTransactionModel(): \ModuleModel {
		return new ClientModel();
	}

	public function testEnsureOnEmptyBase(): void {

		$this->erase();

		$this->assertTrue(ClientLib::getPersonalClient()->empty(), 'la base n\'a plus de client des clés personnelles');
		$this->assertEquals(
			[
				'le client réservé aux clés personnelles ('.ApiSetting::PERSONAL_CLIENT_ID.') n\'existe pas',
				'le scope '.ApiSetting::PERSONAL_SCOPE_NAMES[0].' n\'existe pas'
			],
			ClientLib::checkPersonalClient()
		);

		$writes = ClientLib::ensurePersonalClient();

		$eClient = ClientLib::getPersonalClient();

		$this->assertTrue($eClient->notEmpty(), 'le client est posé');
		$this->assertTrue($eClient['isPersonal'], 'il est réservé aux clés personnelles');
		$this->assertEquals(
			ApiSetting::PERSONAL_SCOPE_NAMES,
			array_values(array_intersect(ApiSetting::PERSONAL_SCOPE_NAMES, ClientScopeLib::getScopesByClient($eClient)->getColumn('name'))),
			'chaque scope personnel lui est rattaché'
		);
		$this->assertEquals([], array_values(array_intersect(ApiSetting::OAUTH_SCOPE_NAMES, ClientScopeLib::getScopesByClient($eClient)->getColumn('name'))), 'aucun scope OAuth ne lui est rattaché');
		$this->assertEquals(1 + 1 + count(ApiSetting::PERSONAL_SCOPE_NAMES), count($writes), 'le client, le scope effacé et chaque rattachement');

		$this->assertEquals([], ClientLib::checkPersonalClient(), 'plus rien ne manque');
		$this->assertEquals([], ClientLib::ensurePersonalClient(), 'le second passage n\'écrit rien');

	}

	public function testCheckNamesDetachedScope(): void {

		ClientLib::ensurePersonalClient();

		$eClient = ClientLib::getPersonalClient();
		$eScope = ScopeLib::getByNames([ApiSetting::PERSONAL_SCOPE_NAMES[0]])->first();

		// Un rattachement qui manque, comme sur une base où le scope est né après le script : rien ne l'efface dans le produit
		ClientScope::model()
			->whereClient($eClient)
			->whereScope($eScope)
			->delete();

		$this->assertEquals(['le scope '.$eScope['name'].' n\'est pas rattaché au client réservé'], ClientLib::checkPersonalClient());
		$this->assertEquals(['scope rattaché au client réservé : '.$eScope['name']], ClientLib::ensurePersonalClient());
		$this->assertEquals([], ClientLib::checkPersonalClient());

	}

	/**
	 * Le client renommé plutôt qu'effacé : des jetons de la base le désignent. Un scope personnel effacé avec
	 * ses rattachements. Écritures directes, aucun geste du produit ne retirant l'un ou l'autre.
	 */
	private function erase(): void {

		$eClient = ClientLib::getPersonalClient();

		if($eClient->notEmpty()) {

			ClientScope::model()
				->whereClient($eClient)
				->delete();

			Client::model()->update($eClient, ['clientId' => 'essai-'.bin2hex(random_bytes(4))]);

		}

		$eScope = ScopeLib::getByNames([ApiSetting::PERSONAL_SCOPE_NAMES[0]])->first();

		if($eScope !== NULL) {

			ClientScope::model()
				->whereScope($eScope)
				->delete();

			Scope::model()->delete($eScope);

		}

	}

}
?>
