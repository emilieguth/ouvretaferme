<?php
namespace bank;

/**
 * La lecture d'un relevé bancaire PDF déposé (`ImportLib::importStatement()`).
 *
 * bank ne nomme aucune lecture : celle de l'installation se déclare en répondant à l'événement
 * `getReader` par un observateur `lib/Bank.o.php` de son package, qui rend une closure par opération de
 * OPERATIONS. Une installation déclare au plus une lecture.
 *
 * Sans lecture, aucun relevé ne part à la file : il naît refusé pour lecture interrompue
 * (`ImportLib::importStatement()`). `read()` lève alors
 * ReaderMissingException, sous un code autre que 400 : c'est une installation mal câblée, jamais une donnée
 * refusée.
 *
 * Aucune opération ne rend ni ne prend un élément de la lecture : un scalaire, un tableau ou un élément de
 * bank.
 *
 * Le registre ne dépend d'aucune structure : ce sont des déclarations de code, identiques pour tous les
 * tenants, d'où la mémoïsation statique sans index.
 *
 * Tests : `bank/test/Reader.t.php`.
 */
class ReaderLib {

	use \Notifiable;

	const OPERATIONS = [
		'read',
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
			throw new \Exception('Only one bank statement reader can be declared, '.count($declarations).' are');
		}

		$reader = first($declarations);

		foreach($reader as $operation => $callback) {

			if(in_array($operation, self::OPERATIONS, TRUE) === FALSE) {
				throw new \Exception('Bank statement reader operation \''.$operation.'\' is unknown');
			}

			if($callback instanceof \Closure === FALSE) {
				throw new \Exception('Bank statement reader operation \''.$operation.'\' is not a closure');
			}

		}

		foreach(self::OPERATIONS as $operation) {

			if(array_key_exists($operation, $reader) === FALSE) {
				throw new \Exception('Bank statement reader operation \''.$operation.'\' is missing');
			}

		}

		return $reader;

	}

	public static function exists(): bool {

		return self::getReader() !== [];

	}

	/**
	 * Ce que le relevé imprime, au format que garde `Import.raw` et que lit `StatementReadLib::check()`, avec
	 * sa source, une valeur que choisit la lecture et que `Import.result` garde. `$text` est la couche de texte
	 * du PDF, NULL pour un scan. `$refusal(array $reading): ?string` rend le motif de refus d'une lecture, NULL
	 * pour une lecture acceptée. La lecture rend la main avant `$deadline`.
	 *
	 * @return array{array, string} la lecture et sa source
	 */
	public static function read(?string $text, string $pdf, \structure\Structure $eStructure, int $deadline, \Closure $refusal): array {

		$reader = self::getReader();

		if($reader === []) {
			throw new ReaderMissingException('read');
		}

		return $reader['read']($text, $pdf, $eStructure, $deadline, $refusal);

	}

}

/**
 * Une lecture de relevé bancaire sur une installation qui n'en déclare aucune.
 */
class ReaderMissingException extends \Exception {

	public function __construct(string $operation) {

		parent::__construct('No bank statement reader declared for \''.$operation.'\'', 500);

	}

}
?>
