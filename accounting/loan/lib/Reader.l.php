<?php
namespace loan;

/**
 * La lecture du document de la banque déposé à la saisie d'un emprunt ou à son recalage.
 *
 * loan ne nomme aucune lecture : celle de l'installation se déclare en répondant à l'événement
 * `getReader` par un observateur `lib/Loan.o.php` de son package, qui rend une closure par opération de
 * OPERATIONS. Une installation déclare au plus une lecture.
 *
 * Sans lecture, aucun document ne part à la file : il naît interrompu, et la saisie se fait à la main
 * (`ReadingLib::deposit()`, `depositFromProof()`). `read()` lève alors ReaderMissingException, sous un code
 * autre que 400 : c'est une installation mal câblée, jamais une donnée refusée.
 *
 * Aucune opération ne rend ni ne prend un élément de la lecture : un scalaire, un tableau ou un élément de
 * loan.
 *
 * Le registre ne dépend d'aucune structure : ce sont des déclarations de code, identiques pour tous les
 * tenants, d'où la mémoïsation statique sans index.
 *
 * Tests : `loan/test/Reader.t.php`.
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
			throw new \Exception('Only one loan reader can be declared, '.count($declarations).' are');
		}

		$reader = first($declarations);

		foreach($reader as $operation => $callback) {

			if(in_array($operation, self::OPERATIONS, TRUE) === FALSE) {
				throw new \Exception('Loan reader operation \''.$operation.'\' is unknown');
			}

			if($callback instanceof \Closure === FALSE) {
				throw new \Exception('Loan reader operation \''.$operation.'\' is not a closure');
			}

		}

		foreach(self::OPERATIONS as $operation) {

			if(array_key_exists($operation, $reader) === FALSE) {
				throw new \Exception('Loan reader operation \''.$operation.'\' is missing');
			}

		}

		return $reader;

	}

	public static function exists(): bool {

		return self::getReader() !== [];

	}

	/**
	 * Ce que le PDF imprime, pour `$purpose` (`Reading::CREATE` ou `Reading::REALIGN`) : les valeurs de
	 * l'emprunt ou du recalage, chacune dans le type de sa propriété, et pour un emprunt l'IBAN et le nom de
	 * la banque lus, bruts, sous `iban` et `banque`. NULL quand le document n'est pas un document de prêt ou
	 * n'imprime pas ce que la saisie attend d'abord. La lecture rend la main avant `$deadline`.
	 */
	public static function read(string $pdf, string $purpose, \structure\Structure $eStructure, int $deadline): ?array {

		$reader = self::getReader();

		if($reader === []) {
			throw new ReaderMissingException('read');
		}

		return $reader['read']($pdf, $purpose, $eStructure, $deadline);

	}

}

/**
 * Une lecture de document d'emprunt sur une installation qui n'en déclare aucune.
 */
class ReaderMissingException extends \Exception {

	public function __construct(string $operation) {

		parent::__construct('No loan reader declared for \''.$operation.'\'', 500);

	}

}
?>
