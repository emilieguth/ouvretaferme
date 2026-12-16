<?php
namespace selling;

/**
 * Le script du service worker de la caisse tel que `/caisse/service-worker.js` le sert (chantier caisse, lot L3d).
 *
 * Ce qui est éprouvé : sous drapeau, il porte la version de la caisse et l'adresse de sa coquille, rien d'un compte,
 * et n'écoute que `install`, `activate` et `fetch` (H4) ; hors drapeau, il ne fait que se désinscrire ; l'interrupteur
 * de coupure n'existe qu'en dev (H6), et son test ne crée pas son cache ; la version est un entier, la même pour le script, la coquille et la page (D2).
 *
 * Lancement : dev/test package=selling file=MarketDeviceWorkerScript
 */
class MarketDeviceWorkerScriptTest extends \Test {

	protected function getListeners(string $script): array {

		preg_match_all('/self\.addEventListener\(\'([a-z]+)\'/', $script, $matches);

		$listeners = array_unique($matches[1]);
		sort($listeners);

		return $listeners;

	}

	public function testScriptUnderTheFlag(): void {

		$version = MarketDeviceLib::getVersion();
		$script = MarketDeviceLib::getWorker(ENV_PROD, TRUE);

		$this->assertTrue(ctype_digit($version), 'la version est un entier : '.$version);
		$this->assertTrue(str_contains($script, 'SellingMarketDeviceWorker.start('.json_encode($version).', '.json_encode(MarketDeviceUi::urlShell($version)).');'), 'le script porte la version et l\'adresse de la coquille');
		$this->assertEquals('/caisse/coquille?v='.$version, MarketDeviceUi::urlShell($version));
		$this->assertEquals(['activate', 'fetch', 'install'], $this->getListeners($script));

		foreach(['sync', 'periodicsync', 'push', 'message'] as $event) {
			$this->assertFalse(str_contains($script, 'addEventListener(\''.$event.'\''), 'le script n\'écoute pas '.$event);
		}

	}

	/**
	 * Le test de l'interrupteur ne crée pas son cache : sans lui, aucune ouverture, donc aucun cache vide recréé à
	 * chaque requête ; posé, il coupe, et levé, il laisse passer.
	 */
	public function testCutDoesNotCreateItsCache(): void {

		$setup = '
			const input = JSON.parse(readFileSync(0, "utf8"));
			const opened = [];
			const caches = new Map(Object.entries(input.caches).map(([name, keys]) => [name, new Set(keys)]));

			context.caches = {
				has: name => Promise.resolve(caches.has(name)),
				open: name => {
					opened.push(name);
					caches.set(name, caches.get(name) ?? new Set());
					return Promise.resolve({match: key => Promise.resolve(caches.get(name).has(key) ? "1" : undefined)});
				}
			};

			context.result = () => ({opened: opened, caches: Array.from(caches.keys())});
		';

		$cut = fn(array $caches) => MarketCalculationLib::evaluateByNode('
			SellingMarketDeviceWorkerDev.isCut().then(cut => emit({cut: cut, ...context.result()}));
		', json_encode(['caches' => (object)$caches], JSON_THROW_ON_ERROR), module: LIME_DIRECTORY.'/commercialisation/selling/static/js/marketDeviceWorkerDev.js', class: 'SellingMarketDeviceWorkerDev', setup: $setup);

		$this->assertEquals(['cut' => FALSE, 'opened' => [], 'caches' => []], $cut([]), 'sans interrupteur, aucun cache ouvert ni créé');
		$this->assertEquals(['cut' => TRUE, 'opened' => ['selling-coupure-dev'], 'caches' => ['selling-coupure-dev']], $cut(['selling-coupure-dev' => ['/coupure']]), 'posé, il coupe');
		$this->assertEquals(FALSE, $cut(['selling-coupure-dev' => []])['cut'], 'levé, il laisse passer');

	}

	/** H6 : l'interrupteur de coupure n'est servi qu'en dev, ni son code ni le nom de son cache ailleurs. */
	public function testCutOnlyInDev(): void {

		$production = MarketDeviceLib::getWorker(ENV_PROD, TRUE);
		$development = MarketDeviceLib::getWorker(ENV_DEV, TRUE);

		$this->assertFalse(str_contains($production, 'SellingMarketDeviceWorkerDev'), 'en production, pas d\'interrupteur');
		$this->assertFalse(str_contains($production, 'selling-coupure-dev'), 'en production, pas de cache de coupure');

		$this->assertTrue(str_contains($development, 'SellingMarketDeviceWorkerDev.start();'), 'en dev, l\'interrupteur démarre');
		$this->assertTrue(str_contains($development, 'selling-coupure-dev'));
		$this->assertTrue(strpos($development, 'SellingMarketDeviceWorkerDev.start();') < strpos($development, 'SellingMarketDeviceWorker.start('), 'son écouteur passe avant celui de la caisse');

	}

	/** S2.5 : la caisse coupée partout, le script retire la coquille et l'inscription, et rien d'autre. */
	public function testScriptOutsideTheFlag(): void {

		$script = MarketDeviceLib::getWorker(ENV_DEV, FALSE);

		$this->assertEquals(['activate', 'install'], $this->getListeners($script));
		$this->assertTrue(str_contains($script, 'self.registration.unregister()'));
		$this->assertFalse(str_contains($script, 'SellingMarketDeviceStore'), 'la base de l\'appareil n\'est pas touchée');
		$this->assertFalse(str_contains($script, 'deleteDatabase'));

	}

}
?>
