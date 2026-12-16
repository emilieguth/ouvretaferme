<?php
namespace selling;

require_once __DIR__.'/../../../base/structure/test/StructureConnectionFixture.php';

/**
 * Le délai d'envoi de l'appareil (chantier caisse, lot L5b) : le serveur n'honore le jeton d'un ticket original que
 * dans `MarketDeviceLib::SEND_TIMEOUT`, et l'appareil le lit sur la page, la marque de la caisse comme le garde de la
 * déconnexion, qui envoie lui aussi la file. Une page qui ne le rend pas échoue à l'usage du délai, au lieu d'un délai
 * lu vide qui expirerait aussitôt et ferait passer chaque envoi pour une requête sans réponse.
 *
 * Le garde est rendu par `MarketDeviceUi::getLogoutGuard()` : l'attribut lu est un contrat entre le PHP et le JS.
 *
 * Lancement : dev/test package=selling file=MarketDeviceTimeout
 */
class MarketDeviceTimeoutTest extends \dev\TransactionTest {

	use \structure\StructureConnectionFixture;

	const SEND = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceSend.js';
	const LOGOUT = LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceLogout.js';

	protected function getTransactionModel(): \ModuleModel {
		return \structure\Feature::model();
	}

	public function tearDown(): void {

		parent::tearDown();

		// Le mémo de `conf()` est une propriété de processus : la transaction ne l'annule pas
		\structure\FeatureLib::forget(new \structure\Structure(['id' => \structure\FixtureLib::F1]));

	}

	/** `$scenario` joué avec le vrai SellingMarketDeviceSend et le vrai garde, sur le nœud `input.node`. */
	protected function evaluate(string $scenario, array $node): mixed {

		return MarketCalculationLib::evaluateByNode('
			const input = JSON.parse(readFileSync(0, "utf8"));
			const attempt = callback => {
				try {
					return callback();
				} catch(error) {
					return "levé : " + error.message;
				}
			};
			'.$scenario.'
		', json_encode(['node' => $node], JSON_THROW_ON_ERROR), module: self::SEND, class: 'SellingMarketDeviceSend', setup: '
			Object.assign(context, {window: {addEventListener() {}}});
			vm.runInContext(readFileSync('.json_encode(self::LOGOUT).', "utf8") + ";globalThis.SellingMarketDeviceLogout = SellingMarketDeviceLogout;", context);
		');

	}

	/** Le délai de la marque de la caisse est celui de son attribut, en secondes. */
	public function testMarkTimeoutComesFromTheAttribute(): void {

		$result = $this->evaluate('
			SellingMarketDeviceSend.readTimeout(input.node);
			emit(SellingMarketDeviceSend.timeout);
		', ['id' => 'market-device-mark', 'dataset' => ['sendTimeout' => '7']]);

		$this->assertEquals(7000, $result);

	}

	/** La page de déconnexion rend le délai du serveur, et son garde le lit en se posant. */
	public function testLogoutPageReadsTheServerTimeout(): void {

		$eStructure = \structure\StructureLib::getById(\structure\FixtureLib::F1);

		if($this->assertDecorPresent($eStructure->notEmpty(), 'la structure F1') === FALSE) {
			return;
		}

		// Le garde lit les fonctionnalités de la structure, comme la page de déconnexion qui la sert, et ne se rend
		// que pour une structure qui tient la caisse, que le décor n'allume pas
		$this->openStructure($eStructure);
		\structure\FeatureLib::updateFeature($eStructure, 'hasMarket', TRUE);

		$ccStructureUser = new \Collection([
			new \Collection([$eStructure]),
		]);

		$html = MarketDeviceUi::getLogoutGuard(new \user\User(['id' => 3]), $ccStructureUser);

		$document = new \DOMDocument();
		$document->loadHTML('<meta charset="utf-8">'.$html, LIBXML_NOERROR);

		$span = $document->getElementById('market-device-logout');

		if($this->assertTrue($span !== NULL, 'le garde est rendu') === FALSE) {
			return;
		}

		$result = $this->evaluate('
			context.SellingMarketDeviceLogout.touch(input.node);
			emit(SellingMarketDeviceSend.timeout);
		', ['id' => 'market-device-logout', 'dataset' => ['user' => $span->getAttribute('data-user'), 'sendTimeout' => $span->getAttribute('data-send-timeout')]]);

		$this->assertEquals(MarketDeviceLib::SEND_TIMEOUT * 1000, $result, 'le délai du serveur');

	}

	/**
	 * Sans l'attribut, le garde se pose sans lever, puisqu'une exception dans un `onrender` ferait tomber tous les
	 * suivants de la page, et c'est l'usage du délai qui lève : aucun envoi ne part avec un délai vide.
	 */
	public function testMissingTimeoutFailsWhereItIsUsed(): void {

		$result = $this->evaluate('
			emit({
				touch: attempt(() => { context.SellingMarketDeviceLogout.touch(input.node); return "posé"; }),
				timeout: attempt(() => SellingMarketDeviceSend.timeout)
			});
		', ['id' => 'market-device-logout', 'dataset' => ['user' => '3']]);

		$this->assertEquals([
			'touch' => 'posé',
			'timeout' => 'levé : SellingMarketDeviceSend : le délai d\'envoi n\'est pas lu (readTimeout())',
		], $result);

	}

}
?>
