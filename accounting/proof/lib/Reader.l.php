<?php
namespace proof;

/**
 * La lecture d'un justificatif déposé, quand ce n'est pas un Factur-X, que `ReadLib` relève lui-même dans son
 * XML.
 *
 * proof ne nomme aucune lecture : celle de l'installation se déclare en répondant à l'événement `getReader`
 * par un observateur `lib/Proof.o.php` de son package, qui rend une closure par opération de OPERATIONS. Une
 * installation déclare au plus une lecture.
 *
 * Sans lecture, le Factur-X se relève encore. Tout autre justificatif devient illisible à sa première lecture,
 * et se complète à la main ; une relance de l'administration le laisse dans l'état qu'il avait
 * (`ReadLib::treatByTask()`, qui se garde par `exists()`). `read()` et `secure()` lèvent alors
 * ReaderMissingException, sous un code autre que 400 : c'est une installation mal câblée, jamais une donnée
 * refusée.
 *
 * Les valeurs rendues ont la forme de celles d'un Factur-X (`ReadLib::readFacturx()`), que `ReadLib::normalize()`
 * puis `ReadLib::write()` lisent. La lecture ne lit ni n'écrit en base : ce qui peut confirmer une valeur lue lui
 * est donné par proof (`ReadLib::getWitnesses()`), comme le nom que l'annuaire donne au SIREN lu
 * (`ReadLib::getNameOfficial()`). Aucune opération ne rend ni ne prend un élément de la lecture : un scalaire, un
 * tableau ou un élément du produit.
 *
 * Le registre ne dépend d'aucune structure : ce sont des déclarations de code, identiques pour tous les
 * tenants, d'où la mémoïsation statique sans index.
 *
 * Tests : `proof/test/Reader.t.php`.
 */
class ReaderLib {

	use \Notifiable;

	const OPERATIONS = [
		'read',
		'secure',
	];

	private static ?array $reader = NULL;

	/**
	 * @return array<string, \Closure> vide sans lecture
	 */
	public static function getReader(): array {

		return self::$reader ??= self::check(self::notify('getReader'));

	}

	/**
	 * Refuse deux lectures, une opération que OPERATIONS ne connaît pas et une opération manquante.
	 * Pure, pour être éprouvée sur des déclarations construites par un test sans toucher au registre
	 * chargé.
	 *
	 * @return array<string, \Closure>
	 */
	public static function check(array $declarations): array {

		if($declarations === []) {
			return [];
		}

		if(count($declarations) > 1) {
			throw new \Exception('Only one proof reader can be declared, '.count($declarations).' are');
		}

		$reader = first($declarations);

		foreach($reader as $operation => $callback) {

			if(in_array($operation, self::OPERATIONS, TRUE) === FALSE) {
				throw new \Exception('Proof reader operation \''.$operation.'\' is unknown');
			}

			if($callback instanceof \Closure === FALSE) {
				throw new \Exception('Proof reader operation \''.$operation.'\' is not a closure');
			}

		}

		foreach(self::OPERATIONS as $operation) {

			if(array_key_exists($operation, $reader) === FALSE) {
				throw new \Exception('Proof reader operation \''.$operation.'\' is missing');
			}

		}

		return $reader;

	}

	public static function exists(): bool {

		return self::getReader() !== [];

	}

	/**
	 * Le texte lu des fichiers et les valeurs du justificatif, NULL quand rien ne s'en lit. `$contents` donne
	 * chaque fichier gardé, dans l'ordre des pages : `[contenu, type MIME]`. `$textKept` est le texte d'une
	 * lecture précédente des mêmes pages, que l'administration fait relever de nouveau (`ReadLib::pushAgain()`).
	 * Les valeurs sont NULL pour un justificatif dont le texte ne dit rien. La lecture rend la main avant
	 * `$deadline`.
	 *
	 * @param array<array{0: string, 1: string}> $contents
	 * @return array{text: ?string, values: ?array}|null
	 */
	public static function read(array $contents, ?string $textKept, \structure\Structure $eStructure, int $deadline): ?array {

		$reader = self::getReader();

		if($reader === []) {
			throw new ReaderMissingException('read');
		}

		return $reader['read']($contents, $textKept, $eStructure, $deadline);

	}

	/**
	 * Ce que la lecture écrit de ses valeurs normalisées (`ReadLib::normalize()`), et les doutes qu'elle signale
	 * à la place de ce qu'elle n'écrit pas (`Proof::DOUBTED_EDITED`). `$text` est le texte lu, `$witnesses` ce qui
	 * peut confirmer une valeur (`ReadLib::getWitnesses()`), `$nameOfficial` le nom que l'annuaire donne au SIREN
	 * lu, `$today` le jour de la lecture et `$deposit` celui du dépôt (AAAA-MM-JJ), qui départage une date
	 * imprimée avec deux années.
	 *
	 * @param array{labels: array<?string>, amounts: float[]} $witnesses
	 * @return array{0: array, 1: int[]}
	 */
	public static function secure(array $values, string $text, array $witnesses, ?string $nameOfficial, string $today, string $deposit): array {

		$reader = self::getReader();

		if($reader === []) {
			throw new ReaderMissingException('secure');
		}

		return $reader['secure']($values, $text, $witnesses, $nameOfficial, $today, $deposit);

	}

}

/**
 * Une lecture de justificatif sur une installation qui n'en déclare aucune.
 */
class ReaderMissingException extends \Exception {

	public function __construct(string $operation) {

		parent::__construct('No proof reader declared for \''.$operation.'\'', 500);

	}

}
?>
