<?php
namespace bank;

/**
 * Le service qui relie un compte bancaire à sa banque pour en importer les opérations chaque jour.
 *
 * bank ne nomme aucun service : celui de l'installation se déclare en répondant à l'événement
 * `getAggregator` par un observateur `lib/Bank.o.php` de son package, qui rend une closure par
 * opération de OPERATIONS. Une installation déclare au plus un service.
 *
 * Sans service, la banque tient par l'import de relevés : une lecture rend le vide (FALSE ou `[]`),
 * et une écriture lève AggregatorMissingException, sous un code autre que 400. C'est une installation
 * mal câblée, jamais une donnée refusée, et chaque appelant d'une écriture se garde d'abord par
 * `exists()`.
 *
 * Aucune opération ne rend ni ne prend un élément du service : un scalaire, un tableau ou un élément
 * de bank.
 *
 * Le registre ne dépend d'aucune structure : ce sont des déclarations de code, identiques pour tous les
 * tenants, d'où la mémoïsation statique sans index.
 *
 * Tests : `bank/test/Aggregator.t.php`.
 */
class AggregatorLib {

	use \Notifiable;

	const OPERATIONS = [
		'getAspspNames',
		'importForAccount',
	];

	private static ?array $aggregator = NULL;

	/**
	 * @return array<string, \Closure> vide sans service
	 */
	public static function getAggregator(): array {

		return self::$aggregator ??= self::check(self::notify('getAggregator'));

	}

	/**
	 * Refuse deux services, une opération que OPERATIONS ne connaît pas et une opération manquante.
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
			throw new \Exception('Only one bank aggregator can be declared, '.count($declarations).' are');
		}

		$aggregator = first($declarations);

		foreach($aggregator as $operation => $callback) {

			if(in_array($operation, self::OPERATIONS, TRUE) === FALSE) {
				throw new \Exception('Bank aggregator operation \''.$operation.'\' is unknown');
			}

			if($callback instanceof \Closure === FALSE) {
				throw new \Exception('Bank aggregator operation \''.$operation.'\' is not a closure');
			}

		}

		foreach(self::OPERATIONS as $operation) {

			if(array_key_exists($operation, $aggregator) === FALSE) {
				throw new \Exception('Bank aggregator operation \''.$operation.'\' is missing');
			}

		}

		return $aggregator;

	}

	public static function exists(): bool {

		return self::getAggregator() !== [];

	}

	/**
	 * Les noms des banques que le service relie dans un pays, par son code ISO. Sans service, aucune.
	 *
	 * @return string[]
	 */
	public static function getAspspNames(string $country): array {

		$aggregator = self::getAggregator();

		return $aggregator === [] ? [] : $aggregator['getAspspNames']($country);

	}

	/**
	 * Importe les opérations du compte depuis sa banque.
	 */
	public static function importForAccount(\structure\Structure $eStructure, BankAccount $eBankAccount, bool $automatic): void {

		$aggregator = self::getAggregator();

		if($aggregator === []) {
			throw new AggregatorMissingException('importForAccount');
		}

		$aggregator['importForAccount']($eStructure, $eBankAccount, $automatic);

	}

}

/**
 * Une écriture vers le service bancaire sur une installation qui n'en déclare aucun.
 */
class AggregatorMissingException extends \Exception {

	public function __construct(string $operation) {

		parent::__construct('No bank aggregator declared for \''.$operation.'\'', 500);

	}

}
?>
