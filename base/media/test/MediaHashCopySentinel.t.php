<?php
namespace media;

/**
 * Où le hash d'une image passe-t-il d'un élément à un autre sans que le fichier soit copié ?
 *
 * **Pourquoi une sentinelle.** Deux éléments qui partagent un hash partagent un fichier. Un remplacement prend
 * un hash neuf (`ApiLib::putFile()`, la page de dépôt `base/media/page/index.p.php`), mais le recadrage et la
 * rotation réécrivent le fichier en place, donc l'image de l'autre élément avec, d'une structure à l'autre s'ils
 * n'ont pas la même. `MediaLib::delete()` passe de même le média en `DELETED` par son hash, pour les deux. Une copie d'élément prend un hash neuf, en copiant le fichier
 * (`ProductLib::copyVignette()`, `LearningCourseLib::duplicate()`, `BlockLib::duplicateMedia()`) ou en vidant
 * l'image (`SchoolLib::PROPERTIES_BLANK`). Rien ne l'impose au chemin qui s'écrira demain.
 *
 * **De quoi c'est l'inventaire.** Les affectations, hors des tests et des `.u.php` et `.v.php`, d'un champ d'image d'un élément depuis le
 * même champ d'une autre variable, telle quelle : `$eCopy['vignette'] = $eSource['vignette']`, avec `??=` ou un
 * `?? NULL` à droite, et la même valeur posée dans `new Element([…, 'vignette' => $eSource['vignette']])`. Les
 * champs d'image sont ceux de `MediaSetting::$types`, types des packages compris, rangés par le nom court de la
 * classe de leur élément. La variable de gauche se rattache à une classe par son nom (`$eCourseCopy` à `Course`,
 * le plus long nom de classe qui la commence), `$e` à la classe que nomme le fichier, et une variable suivie d'une
 * clé (`$eAvatar['user']['vignette']`) à la classe que nomme sa dernière clé. Une valeur passée par une fonction
 * (`self::copyVignette($eSource['vignette'])`) n'est pas une copie de hash et passe.
 *
 * **Ce qu'elle ne voit pas.** Une copie par une clé calculée (`$e[$property] = $eSource[$property]` sur une liste
 * qui porte le champ, comme `Product::VARIANT_COPIED`, rattrapée ensuite par `ProductLib::create()`), par
 * `merge()`, `clone` ou `getClone()`, par un `INSERT … SELECT` ou une écriture SQL à la main ; une variable dont le
 * nom ne dit pas la classe (`$done['logo']`) ; le hash d'un document privé partagé exprès, que seule sa raison dit.
 * Le chiffre en base, lui, se lit à part : en dev le 2026-12-11, 2 hashes partagés par 5 produits de trois
 * structures, posés hors du dépôt par un décor de recette.
 *
 * Chaque cas se déclare dans `COPIES`, `'<fichier>:<fonction>:<gauche> <- <droite>' => '<raison>'` : le même
 * élément relu sous verrou, ou une copie qui prend un hash neuf aussitôt après. Une copie qui garde le hash ne se
 * déclare pas : elle se corrige, en copiant le fichier (`MediaLib::copy()` ou `duplicate()`) ou en vidant le champ.
 *
 * Lecture seule, rien n'est écrit en base.
 *
 * Lancement : dev/test package=media file=MediaHashCopySentinel
 */
class MediaHashCopySentinelTest extends \dev\SentinelTest {

	const COPIES = [
		'base/block/lib/Block.l.php:deleteMedia:new Block[media] <- $e' => 'le bloc d\'avant, gardé en mémoire pour retirer son image, jamais écrit',
		'base/user/lib/UserAvatar.l.php:save:$eUser[vignette] <- $eUserAvatarSaved' => 'la vignette du même compte, relue sous verrou avec son avatar',
		'base/user/lib/UserAvatarUpload.l.php:smooth:$e[hash] <- $eUserAvatarUploadLocked' => 'le même modèle téléversé, relu sous verrou',
		'commercialisation/amap/lib/Configuration.l.php:updateFormField:$eConfiguration[charterFile] <- $eConfigurationLocked' => 'la même configuration, relue sous verrou',
		'connector/pdp/lib/SuperpdpSynchronizer.l.php:resolveEventAttachment:$eEvent[attachmentHash] <- $eOutgoingEvent' => 'l\'événement reçu cite la pièce que l\'événement envoyé du même partenaire a déposée, un document privé que InvoicingEventLib::send() écrit une fois sous un hash neuf et que rien ne réécrit en place',
		'main/learning/lib/Course.l.php:duplicate:$eCourseCopy[vignette] <- $eCourse' => 'LearningCourseLib::duplicate() copie aussitôt le fichier sous un hash neuf, avant d\'écrire la vignette de la copie',
	];

	public function init() {

		$classes = self::getFieldsByClass();
		$fields = array_unique(array_merge(...array_values($classes)));

		foreach(\dev\SentinelLib::getFiles('.php') as $file => $path) {

			// Une présentation n'écrit rien : un élément qu'elle construit ne sert qu'à rendre une adresse
			if(str_ends_with($file, '.t.php') or self::isPresentation($file)) {
				continue;
			}

			$code = file_get_contents($path);

			if(preg_match('/\[\s*\'(?:'.implode('|', $fields).')\'\s*\]/', $code) !== 1) {
				continue;
			}

			foreach(self::find($code, self::getFileClass($file), $classes) as $key => $line) {
				$this->addFoundKey('copy', $file, $key, $line);
			}

		}

	}

	public function testCopiesDeclared(): void {

		$this->assertDeclared('copy', self::COPIES, 'hash d\'image recopié d\'un élément à un autre sans son fichier : remplacer l\'image de l\'un, par l\'API ou par le web, réécrit en place celle de l\'autre, d\'une structure à l\'autre s\'il le faut. Copier le fichier sous un hash neuf (MediaLib::copy() ou duplicate()) ou vider le champ, et ne déclarer dans COPIES que le même élément relu ou une copie que la ligne suivante remplace par un hash neuf');

	}

	/** Le détecteur sur un code en ligne : il trouve les formes visées et laisse passer leurs voisines. */
	public function testDetector(): void {

		$classes = [
			'Product' => ['vignette'],
			'Course' => ['vignette'],
			'User' => ['vignette'],
			'Structure' => ['logo', 'banner'],
		];

		$code = <<<'PHP'
<?php
class ProductLib {
	function copyBad(Product $e, Product $eSource) {
		$eCopy['name'] = $eSource['name'];
		$eProductCopy['vignette'] = $eSource['vignette'];
		$e['vignette'] ??= $eSource['vignette'];
		$eStructure['logo'] = $eOther['logo'] ?? NULL;
		$eAvatar['user']['vignette'] = $eOther['vignette'];
		new Product(['name' => 'x', 'vignette' => $eSource['vignette']]);
	}
	function copyGood(Product $e, Product $eSource) {
		$e['vignette'] = self::copyVignette($eSource['vignette']);
		$e['vignette'] = $e['vignette'];
		$eProductCopy['vignette'] = NULL;
		$ePlant['vignette'] = $eSource['vignette'];
		$eStructure['name'] = $eOther['logo'];
		$eStructure['logo'] = $eOther['banner'];
		$eProduct['vignette'] === $eSource['vignette'];
		$data = ['vignette' => $eSource['vignette']];
		new Sale(['vignette' => $eSource['vignette']]);
	}
}
PHP;

		$this->assertEquals([
			'copyBad:$eProductCopy[vignette] <- $eSource' => 5,
			'copyBad:$e[vignette] <- $eSource' => 6,
			'copyBad:$eStructure[logo] <- $eOther' => 7,
			'copyBad:$eAvatar[vignette] <- $eOther' => 8,
			'copyBad:new Product[vignette] <- $eSource' => 9,
		], self::find($code, 'Product', $classes), 'le détecteur de hash recopié ne trouve pas exactement les formes visées');

	}

	/**
	 * Les champs d'image de `MediaSetting::$types`, par nom court de la classe de leur élément. Deux classes de même
	 * nom dans deux packages (`structure\Configuration`, `amap\Configuration`) mettent leurs champs en commun : le
	 * nom d'une variable ne dit pas son package.
	 *
	 * @return array<string, string[]>
	 */
	private static function getFieldsByClass(): array {

		$classes = [];

		foreach(MediaSetting::$types as $setting) {

			if(($setting['element'] ?? NULL) === NULL or ($setting['field'] ?? NULL) === NULL) {
				continue;
			}

			$class = substr($setting['element'], strrpos($setting['element'], '\\') + 1);
			$classes[$class][] = $setting['field'];

		}

		return array_map(array_unique(...), $classes);

	}

	/** La classe que nomme un fichier de package (`Course.l.php` nomme `Course`), à qui se rattache `$e`. */
	private static function getFileClass(string $file): string {
		return strstr(basename($file), '.', TRUE);
	}

	/** La classe d'élément qu'une variable désigne par son nom, ou NULL. */
	private static function getVariableClass(string $variable, ?string $lastKey, string $fileClass, array $classes): ?string {

		if($lastKey !== NULL) {
			$class = ucfirst($lastKey);
			return isset($classes[$class]) ? $class : NULL;
		}

		if($variable === 'e') {
			return isset($classes[$fileClass]) ? $fileClass : NULL;
		}

		$found = NULL;

		foreach(array_keys($classes) as $class) {

			if(
				str_starts_with($variable, 'e'.$class) and
				preg_match('/^[A-Z0-9]?$/', substr($variable, strlen($class) + 1, 1)) === 1 and
				strlen($class) > strlen((string)$found)
			) {
				$found = $class;
			}

		}

		return $found;

	}

	/**
	 * Les copies de hash d'un source, `'<fonction>:<gauche> <- <droite>' => ligne`.
	 *
	 * @return array<string, int>
	 */
	private static function find(string $code, string $fileClass, array $classes): array {

		$found = [];
		$fields = implode('|', array_unique(array_merge(...array_values($classes))));
		// Une affectation dont toute la droite est le même champ d'une autre variable
		$assign = '/\$(\w+)((?:\[\s*\'\w+\'\s*\])*)\[\s*\'('.$fields.')\'\s*\]\s*(?:\?\?)?=(?![=>])\s*\$(\w+)(?:\[[^\]\[;]*\])*\[\s*\'\3\'\s*\]\s*(?:\?\?\s*NULL\s*)?;/';

		if(preg_match_all($assign, $code, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) > 0) {

			foreach($matches as $match) {

				[$variable, $path, $field, $other] = [$match[1][0], $match[2][0], $match[3][0], $match[4][0]];

				if($variable === $other) {
					continue;
				}

				$lastKey = preg_match_all('/\'(\w+)\'/', $path, $keys) > 0 ? end($keys[1]) : NULL;
				$class = self::getVariableClass($variable, $lastKey, $fileClass, $classes);

				if($class === NULL or in_array($field, $classes[$class], TRUE) === FALSE) {
					continue;
				}

				$key = self::getFunction($code, $match[0][1]).':$'.$variable.'['.$field.'] <- $'.$other;
				$found[$key] ??= substr_count($code, "\n", 0, $match[0][1]) + 1;

			}

		}

		// La même valeur posée dans la construction d'un élément
		if(preg_match_all('/new\s+\\\\?(?:\w+\\\\)*(\w+)\(\s*\[/', $code, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) > 0) {

			foreach($matches as $match) {

				$class = $match[1][0];

				if(isset($classes[$class]) === FALSE) {
					continue;
				}

				$start = $match[0][1] + strlen($match[0][0]);
				$literal = self::getBracketed($code, $start);

				if(preg_match_all('/\'(?:'.implode('|', $classes[$class]).')\'\s*=>\s*\$\w+(?:\[[^\]\[;]*\])*\[\s*\'\w+\'\s*\]\s*(?:\?\?\s*NULL\s*)?(?=[,\]]|$)/', $literal, $arrows, PREG_OFFSET_CAPTURE) === 0) {
					continue;
				}

				foreach($arrows[0] as [$text, $offset]) {

					if(preg_match('/^\'(\w+)\'\s*=>\s*\$(\w+)(?:\[[^\]\[;]*\])*\[\s*\'(\w+)\'\s*\]/', $text, $parts) !== 1 or $parts[1] !== $parts[3]) {
						continue;
					}

					$position = $start + $offset;
					$key = self::getFunction($code, $position).':new '.$class.'['.$parts[1].'] <- $'.$parts[2];
					$found[$key] ??= substr_count($code, "\n", 0, $position) + 1;

				}

			}

		}

		asort($found);

		return $found;

	}

	/** Le contenu du tableau littéral qui s'ouvre juste avant `$start`, jusqu'à son crochet fermant. */
	private static function getBracketed(string $code, int $start): string {

		$depth = 1;
		$length = strlen($code);

		for($position = $start; $position < $length and $depth > 0; $position++) {

			if($code[$position] === '[') {
				$depth++;
			} else if($code[$position] === ']') {
				$depth--;
			}

		}

		return substr($code, $start, $position - $start - 1);

	}

	/** La dernière fonction nommée ouverte avant cette position, ou `{fichier}` hors de toute fonction. */
	private static function getFunction(string $code, int $offset): string {

		if(preg_match_all('/\bfunction\s+(\w+)\s*\(/', substr($code, 0, $offset), $matches) > 0) {
			return end($matches[1]);
		}

		return '{fichier}';

	}

}
?>
