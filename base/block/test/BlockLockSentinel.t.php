<?php
namespace block;

/**
 * Toute transaction du moteur des blocs commence par tenir les lignes de son objet
 * (`BlockLib::lockObject()`) : deux écritures sur un même objet prennent alors les mêmes lignes dans le
 * même ordre, et se suivent au lieu de s'interbloquer. Une transaction ajoutée sans ce verrou en premier
 * rouvre l'interblocage pour toutes les autres, sans qu'aucun test de comportement le voie : il ne
 * paraît que sous deux écritures simultanées.
 *
 * L'inventaire est celui des méthodes de `base/block/lib/Block.l.php` qui ouvrent une transaction, lu
 * comme toute sentinelle lit le dépôt (`SentinelLib::getFiles()`), et comparé à `TRANSACTIONS` dans
 * les deux sens. Le code fait foi : une méthode apparue se déclare, une
 * méthode disparue se retire de la déclaration.
 *
 * Lancement : dev/test package=block file=BlockLockSentinel
 */
class BlockLockSentinelTest extends \Test {

	const string FILE = 'base/block/lib/Block.l.php';

	const array TRANSACTIONS = [
		'create' => 'pose un bloc, et l\'enfant avec lequel un parent naît',
		'update' => 'écrit un bloc et retire la variante unique à ses frères',
		'delete' => 'retire un bloc, sa descendance, et un parent vidé',
		'incrementPosition' => 'échange un bloc avec son voisin',
		'updatePositions' => 'range le premier niveau entier',
		'duplicate' => 'copie un bloc et sa descendance après lui',
		'duplicateByOwnerAndReference' => 'recopie un objet entier, sous le verrou de l\'objet cible',
		'deleteMedia' => 'retire l\'image d\'un bloc',
		'putMedia' => 'pose l\'image d\'un bloc, relu sous le verrou',
		'touchMedia' => 'date le bloc dont l\'image vient d\'être posée',
		'split' => 'coupe un texte en deux',
		'move' => 'déplace un bloc vers le corps d\'un conteneur ou le premier niveau',
		'updateTree' => 'range l\'objet depuis le plan, corps des conteneurs compris',
		'convertToContainers' => 'reprend les blocs d\'un objet en conteneurs, une fois, par le script de migration/',
	];

	public function testEveryTransactionLocksItsObjectFirst(): void {

		$files = \dev\SentinelLib::getFiles('Block.l.php');

		$this->assertTrue(isset($files[self::FILE]), self::FILE.' n\'est pas suivi par git, ou a quitté le dépôt : la sentinelle n\'a rien lu');

		[$found, $unlocked] = self::getTransactions(file_get_contents($files[self::FILE]));

		$this->assertEquals([], $unlocked, 'Ces transactions de '.self::FILE.' ne commencent pas par self::lockObject(), à poser comme première instruction après beginTransaction() : '.implode(' ; ', $unlocked));

		$undeclared = array_values(array_diff($found, array_keys(self::TRANSACTIONS)));
		$this->assertEquals([], $undeclared, 'Ces méthodes de '.self::FILE.' ouvrent une transaction sans être déclarées dans TRANSACTIONS, à y ajouter avec ce qu\'elles écrivent : '.implode(', ', $undeclared));

		$vanished = array_values(array_diff(array_keys(self::TRANSACTIONS), $found));
		$this->assertEquals([], $vanished, 'Ces méthodes déclarées dans TRANSACTIONS n\'ouvrent plus de transaction dans '.self::FILE.', à retirer de la déclaration : '.implode(', ', $vanished));

	}

	/**
	 * Le contrôle sait-il encore trouver ? Le témoin porte une transaction verrouillée sous chacune des
	 * trois formes admises, une méthode sans transaction, et deux transactions qui ne commencent pas par
	 * le verrou, dont la seconde d'une méthode qui en ouvre deux.
	 */
	public function testDetectors(): void {

		$source = <<<'PHP'
		<?php
		class BlockLib {

			public static function locked(Block $e): void {
				Block::model()->beginTransaction();
					$cBlockLocked = self::lockObject($e['owner'], $e['reference']);
				Block::model()->commit();
			}

			public static function lockedIf(Block $e): void {
				Block::model()->beginTransaction();
					if(self::lockObject($e['owner'], $e['reference'])->offsetExists($e['id']) === FALSE) {
						return;
					}
				Block::model()->commit();
			}

			private static function lockedAlone(string $owner, int $reference): void {
				Block::model()->beginTransaction();
					self::lockObject($owner, $reference);
				Block::model()->commit();
			}

			public static function read(Block $e): Block {
				return self::getById($e['id']);
			}

			public static function unlocked(Block $e): void {
				Block::model()->beginTransaction();
					Block::model()->update($e);
				Block::model()->commit();
			}

			protected static function twice(Block $e): void {
				Block::model()->beginTransaction();
					self::lockObject($e['owner'], $e['reference']);
				Block::model()->commit();
				Block::model()->beginTransaction();
					self::touch($e);
				Block::model()->commit();
			}

		}
		PHP;

		[$found, $unlocked] = self::getTransactions($source);

		$this->assertEquals(['locked', 'lockedIf', 'lockedAlone', 'unlocked', 'twice'], $found, 'chaque méthode qui ouvre une transaction se trouve, et seulement elle');
		$this->assertEquals(['unlocked() : Block::model()->update($e);', 'twice() : self::touch($e);'], $unlocked, 'une transaction qui ne commence pas par le verrou se nomme, avec sa première instruction');

	}

	/**
	 * Les méthodes de `$source` qui ouvrent une transaction, et la première instruction de chaque
	 * transaction qui ne commence pas par `self::lockObject()`.
	 *
	 * @return array{0: list<string>, 1: list<string>}
	 */
	private static function getTransactions(string $source): array {

		$found = [];
		$unlocked = [];

		foreach(self::getMethods($source) as $method => $body) {

			if(preg_match_all('/beginTransaction\(\);\s*(\S[^\n]*)/', $body, $matches) === 0) {
				continue;
			}

			$found[] = $method;

			foreach($matches[1] as $next) {

				if(preg_match('/^(\$[a-zA-Z]+ = )?self::lockObject\(|^if\(self::lockObject\(/', $next) !== 1) {
					$unlocked[] = $method.'() : '.trim($next);
				}

			}

		}

		return [$found, $unlocked];

	}

	/**
	 * Le corps de chaque méthode du source, de sa signature à la suivante.
	 */
	private static function getMethods(string $source): array {

		$parts = preg_split('/\n\t(?:public|private|protected) static function ([a-zA-Z]+)\(/', $source, -1, PREG_SPLIT_DELIM_CAPTURE);

		$methods = [];

		for($i = 1; $i < count($parts); $i += 2) {
			$methods[$parts[$i]] = $parts[$i + 1];
		}

		return $methods;

	}

}
?>
