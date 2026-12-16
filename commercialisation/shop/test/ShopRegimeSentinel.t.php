<?php
namespace shop;

/**
 * Test-sentinelle : toute méthode qui choisit un chemin d'après `Shop::isShared()` et interroge
 * `selling\Sale` est déclarée, avec la raison qui la rend juste face à une commande d'avant la
 * bascule.
 *
 * Une boutique change de régime — `ShopLib::share()` la rend collective, et le lot 9 lui rendra la
 * marche arrière — alors que des commandes y ont déjà été passées. Ces commandes gardent le régime
 * sous lequel elles l'ont été : `Sale::isSharedRegime()` le lit sur la commande, `hasShopRegime()`
 * dit si c'est encore celui de sa boutique. Une méthode qui décide par `$eShop->isShared()` décide
 * donc pour toutes les commandes de la boutique, y compris celles que ce choix ne décrit plus : elle
 * cherche une mère à une commande qui n'en a pas, ou recalcule une mère absente.
 *
 * Le contrat ne peut pas se rappeler tout seul. Rien, sur la ligne `if($eShop->isShared())`, ne dit
 * que la boutique a pu être personnelle la veille, et celui qui l'écrira travaillera dans un autre
 * package, des mois plus tard. Ce test, lui, l'atteint : il refuse une méthode de plus sans une
 * phrase qui dit ce qu'elle fait de ces commandes-là.
 *
 * Il ne juge pas le code, il tient un inventaire. Une entrée peut dire « borné par X », « la
 * commande n'est volontairement pas trouvée », ou décrire un écart assumé : ce qui compte est que
 * la question ait été posée et que la réponse se lise.
 *
 * Les deux sens sont vérifiés : une méthode trouvée mais non déclarée échoue en se nommant, une
 * déclaration qui ne correspond plus à rien échoue aussi.
 *
 * Lancement : dev/test package=shop file=ShopRegimeSentinel
 */
class ShopRegimeSentinelTest extends \Test {

	/**
	 * Les méthodes qui pèsent le régime de la boutique pour lire ou écrire des commandes, par
	 * fichier puis par nom, avec ce qu'elles font d'une commande d'avant la bascule.
	 */
	const DECLARED = [
		'commercialisation/selling/lib/Sale.l.php' => [
			// Le régime ne choisit ici ni le filtre ni le jeu de lignes — la requête borne sur
			// `profile = SALE` et la livraison —, seulement le regroupement et le tri. Une commande
			// d'avant la bascule y figure donc bien, sans client de boutique, et le tri la place en
			// tête du groupe vide.
			'getByDate' => 'regroupe et trie par sharedCustomer sans restreindre les lignes lues',
		],
		'commercialisation/shop/lib/Sale.l.php' => [
			// Ne pas la trouver est le comportement voulu : son client ne la modifie plus
			// (`Sale::acceptUpdateByCustomer()` depuis le lot 9b), la boutique lui en propose une
			// neuve sous le régime du jour.
			'existsCurrentSaleForDate' => 'cherche sous le régime du jour, une commande d\'avant la bascule n\'est volontairement pas trouvée',
			'createForShop' => 'création : une commande neuve prend le régime du jour, il n\'y a pas d\'autre régime à peser',
			'updateForShop' => 'borné par hasShopRegime() en tête, éprouvé par ShareShopTest::testFrozenSaleIsRefusedByUpdate()',
			'cancelForShop' => 'borné par validate(\'acceptUpdateByCustomer\') en tête, que hasShopRegime() fait échouer',
			// Le régime se lit sur la commande expirée (`Sale::isSharedRegime()`), pas sur sa boutique : une commande
			// d'avant la bascule expire sous le régime où elle a été passée
			'cancelExpiredSale' => 'lit le régime sur la commande par isSharedRegime(), la boutique n\'est pas lue',
		],
		'commercialisation/shop/lib/SharedPayment.l.php' => [
			// `Sale::isShared()` sépare la commande commune de ses ventes parmi les lignes verrouillées, toutes nées
			// sous le régime collectif ; la boutique n'est pas lue
			'lock' => 'Sale::isShared() sur les lignes verrouillées d\'une commande collective, la boutique n\'est pas lue',
		],
	];

	/** Le nombre de fichiers lus par le dernier balayage, qui sert de plancher. */
	private int $files = 0;

	/** Les fichiers PHP du dépôt où le contrat peut se jouer, par leur chemin depuis la racine. */
	private function getFiles(): array {

		$files = [];

		foreach(\Package::getList() as $package => $app) {

			$path = \Package::getPath($package);

			if(is_dir($path) === FALSE) {
				continue;
			}

			$iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS));

			foreach($iterator as $file) {

				if(
					str_ends_with($file->getFilename(), '.php') === FALSE or
					str_contains($file->getPathname(), '/nodejs/') or
					str_contains($file->getPathname(), '/perso/') or
					// Un décor a le droit de fabriquer l'état que le produit refuse, et les modèles
					// générés portent le Crud du cadriciel, qui ne connaît pas les boutiques.
					str_contains($file->getPathname(), '/test/') or
					str_ends_with($file->getFilename(), '.m.php')
				) {
					continue;
				}

				$files[substr($file->getPathname(), strlen(LIME_DIRECTORY) + 1)] = $file->getPathname();

			}

		}

		ksort($files);

		return $files;

	}

	/**
	 * Les méthodes d'un code source qui pèsent `isShared()` et interrogent `selling\Sale`.
	 *
	 * Les bornes d'une méthode sont lues à l'analyseur lexical : une accolade dans une chaîne ou un
	 * commentaire ferait dériver un comptage d'accolades sur le texte brut.
	 *
	 * @return string[] le nom de chaque méthode trouvée
	 */
	private function scan(string $code): array {

		$tokens = token_get_all($code);
		$found = [];

		$namespace = $this->getNamespace($tokens);

		foreach($tokens as $index => $token) {

			if(is_array($token) === FALSE or $token[0] !== T_FUNCTION) {
				continue;
			}

			$name = $this->getNext($tokens, $index);

			if($name === NULL or is_array($tokens[$name]) === FALSE or $tokens[$name][0] !== T_STRING) {
				continue;
			}

			$body = $this->getBody($tokens, $name);

			if($body === NULL) {
				continue;
			}

			if(
				str_contains($body, 'isShared()') and
				$this->readsSale($body, $namespace)
			) {
				$found[] = $tokens[$name][1];
			}

		}

		return $found;

	}

	/**
	 * Une lecture ou une écriture qui part du module `selling\Sale`.
	 *
	 * Le nom nu ne compte que dans le package qui le porte : d'autres packages déclarent un module
	 * `Sale`, et le balayage les prendrait pour celui-ci.
	 */
	private function readsSale(string $body, string $namespace): bool {

		if(
			str_contains($body, '\selling\Sale::model()') or
			str_contains($body, 'new \selling\SaleModel(')
		) {
			return TRUE;
		}

		return (
			$namespace === 'selling' and
			(str_contains($body, 'Sale::model()') or str_contains($body, 'new SaleModel('))
		);

	}

	/** Le corps d'une méthode, de son accolade ouvrante à sa fermante, ou NULL si elle n'en a pas. */
	private function getBody(array $tokens, int $index): ?string {

		$depth = 0;
		$body = '';

		for($i = $index; $i < count($tokens); $i++) {

			$token = $tokens[$i];

			if($token === ';' and $depth === 0) {
				return NULL;
			}

			if($token === '{') {
				$depth++;
			}

			if($depth > 0) {
				$body .= is_array($token) ? $token[1] : $token;
			}

			if($token === '}') {

				$depth--;

				if($depth === 0) {
					return $body;
				}

			}

		}

		return NULL;

	}

	/** Le namespace déclaré par le fichier, ou la chaîne vide. */
	private function getNamespace(array $tokens): string {

		foreach($tokens as $index => $token) {

			if(is_array($token) === FALSE or $token[0] !== T_NAMESPACE) {
				continue;
			}

			$next = $this->getNext($tokens, $index);

			return ($next !== NULL and is_array($tokens[$next])) ? $tokens[$next][1] : '';

		}

		return '';

	}

	private function getNext(array $tokens, int $index): ?int {

		for($i = $index + 1; $i < count($tokens); $i++) {

			if(is_array($tokens[$i]) and in_array($tokens[$i][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], TRUE)) {
				continue;
			}

			return $i;

		}

		return NULL;

	}

	/** Toutes les méthodes du dépôt, indexées par fichier. */
	private function getFound(): array {

		$found = [];
		$this->files = 0;

		foreach($this->getFiles() as $relative => $path) {

			$this->files++;

			$methods = $this->scan(file_get_contents($path));

			if($methods !== []) {
				$found[$relative] = $methods;
			}

		}

		return $found;

	}

	public function testEveryShopRegimeReadIsDeclared(): void {

		$found = $this->getFound();
		$undeclared = [];

		foreach($found as $relative => $methods) {

			foreach($methods as $method) {

				if(array_key_exists($method, self::DECLARED[$relative] ?? []) === FALSE) {
					$undeclared[] = $relative.' · '.$method.'()';
				}

			}

		}

		// Un plancher, sans quoi une analyse qui ne lirait plus rien rendrait une liste vide et un
		// test vert : le dépôt porte plus de 500 fichiers PHP et au moins les cinq méthodes déclarées.
		$this->assertTrue($this->files > 500, 'le balayage a lu '.$this->files.' fichiers, il en lisait plus de 500');
		$this->assertTrue(count($found, COUNT_RECURSIVE) - count($found) >= 5, 'le balayage ne trouve plus les méthodes qu\'il lisait');

		$this->assertEquals([], $undeclared, 'méthode qui décide par Shop::isShared() sur des commandes, sans dire ce qu\'elle fait d\'une commande d\'avant la bascule : '.implode(', ', $undeclared));

	}

	public function testEveryDeclarationStillMatches(): void {

		$found = $this->getFound();
		$stale = [];

		foreach(self::DECLARED as $relative => $methods) {

			foreach($methods as $method => $reason) {

				if(in_array($method, $found[$relative] ?? [], TRUE) === FALSE) {
					$stale[] = $relative.' · '.$method.'()';
				}

			}

		}

		$this->assertEquals([], $stale, 'déclaration devenue fausse, la méthode ne pèse plus le régime de la boutique ou a disparu : '.implode(', ', $stale));

	}

}
?>
