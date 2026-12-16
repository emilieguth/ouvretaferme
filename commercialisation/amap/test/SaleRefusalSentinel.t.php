<?php
namespace amap;

/**
 * Les motifs de refus d'une ligne de vente se décident dans `selling` et se nomment ici.
 *
 * `\selling\Sale::getCreateItemsRefusal()` rend une constante, et `DistributionUi::getSaleRefusal()`
 * la traduit pour le tableau des adhérents d'une distribution. Les deux listes vivent dans deux
 * packages : celui qui ajoutera un cinquième refus travaillera dans `selling`, sans raison d'ouvrir
 * une UI d'AMAP, et son refus arriverait à l'écran sans libellé, dans une cellule muette que seul un
 * `\UnhandledMatchError` signalerait, au milieu d'un pli déjà affiché.
 *
 * La sentinelle compare donc les deux inventaires, dans les deux sens, et **le code de `selling` fait
 * foi** : c'est lui qui décide des refus, l'UI qui les nomme.
 *
 * Lancement : dev/test package=amap file=SaleRefusalSentinel
 */
class SaleRefusalSentinelTest extends \Test {

	const PREFIX = 'CREATE_ITEMS_REFUSED_';

	public function testEveryRefusalHasALabel(): void {

		$refusals = [];

		foreach(new \ReflectionClass(\selling\Sale::class)->getConstants() as $name => $value) {

			if(str_starts_with($name, self::PREFIX)) {
				$refusals[] = $name;
			}

		}

		$this->assertTrue($refusals !== [], 'aucune constante '.self::PREFIX.'* sur \selling\Sale : si le contrat a changé de nom, c\'est cette sentinelle qui suit le code, et non le code qui garde l\'ancien nom pour elle');

		$translated = $this->getTranslatedRefusals();

		$missing = array_diff($refusals, $translated);
		$stale = array_diff($translated, $refusals);

		$this->assertEquals([], array_values($missing), 'refus que \selling\Sale nomme et que DistributionUi::getSaleRefusal() ne traduit pas, donc une cellule du tableau des adhérents resterait muette. Le code de selling fait foi : ajouter la branche dans l\'UI : '.implode(', ', $missing));
		$this->assertEquals([], array_values($stale), 'branches de DistributionUi::getSaleRefusal() dont \selling\Sale ne porte plus la constante. Le code de selling fait foi : retirer la branche de l\'UI : '.implode(', ', $stale));

	}

	/**
	 * Les constantes que la méthode de traduction cite, lues dans son source.
	 *
	 * Le source et non un appel : la méthode est un `match` sans défaut sur la constante, donc
	 * l'appeler pour une valeur inconnue lèverait au lieu de rendre une liste, et c'est précisément ce
	 * qu'on cherche à empêcher.
	 */
	protected function getTranslatedRefusals(): array {

		$method = new \ReflectionMethod(DistributionUi::class, 'getSaleRefusal');

		$lines = file($method->getFileName());
		$body = implode('', array_slice($lines, $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));

		preg_match_all('/'.self::PREFIX.'[A-Z_]+/', $body, $matches);

		return array_values(array_unique($matches[0]));

	}

}
?>
