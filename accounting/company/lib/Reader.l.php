<?php
namespace company;

/**
 * Le classement des articles du dictionnaire (`DictionaryItemLib`), et la nature que leurs réponses
 * proposent.
 *
 * company ne nomme aucune lecture : celle de l'installation se déclare en répondant à l'événement
 * `getReader` par un observateur `lib/Company.o.php` de son package, qui rend une closure par opération de
 * OPERATIONS. Une installation déclare au plus une lecture.
 *
 * Sans lecture, aucun article ne part au classement : une lecture rend le vide, aucun article n'étant
 * classé, et une écriture lève ReaderMissingException, sous un code autre que 400. C'est une installation
 * mal câblée, jamais une donnée refusée, et la file se garde d'abord par `exists()`
 * (`DictionaryItemLib::push()`).
 *
 * Aucune opération ne rend ni ne prend un élément de la lecture : un scalaire, un tableau ou un élément de
 * company.
 *
 * Le registre ne dépend d'aucune structure : ce sont des déclarations de code, identiques pour tous les
 * tenants, d'où la mémoïsation statique sans index.
 *
 * Tests : `company/test/Reader.t.php`.
 */
class ReaderLib {

	use \Notifiable;

	const OPERATIONS = [
		'suppliers',
		'classify',
		'arbitrate',
		'disagrees',
		'arbitrateSql',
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
			throw new \Exception('Only one dictionary reader can be declared, '.count($declarations).' are');
		}

		$reader = first($declarations);

		foreach($reader as $operation => $callback) {

			if(in_array($operation, self::OPERATIONS, TRUE) === FALSE) {
				throw new \Exception('Dictionary reader operation \''.$operation.'\' is unknown');
			}

			if($callback instanceof \Closure === FALSE) {
				throw new \Exception('Dictionary reader operation \''.$operation.'\' is not a closure');
			}

		}

		foreach(self::OPERATIONS as $operation) {

			if(array_key_exists($operation, $reader) === FALSE) {
				throw new \Exception('Dictionary reader operation \''.$operation.'\' is missing');
			}

		}

		return $reader;

	}

	public static function exists(): bool {

		return self::getReader() !== [];

	}

	/**
	 * Les fournisseurs qui classent chaque article, dans l'ordre où ils sont appelés : les valeurs de
	 * `supplier` dans `DictionaryItem::ranking`. Vide sans lecture.
	 *
	 * @return string[]
	 */
	public static function getSuppliers(): array {

		$reader = self::getReader();

		if($reader === []) {
			return [];
		}

		return $reader['suppliers']();

	}

	/**
	 * La nature et la confiance que `$supplier` donne à chaque article de `$items`, avant `$deadline`.
	 *
	 * `$supplier` est une valeur de `getSuppliers()`. Seuls partent le nom du vendeur et le libellé, sous l'id
	 * de l'article. La confiance rendue est `DictionaryItem::HIGH`, `MEDIUM` ou `LOW`, ou la réponse brute
	 * quand elle n'en est aucune, que `build()` refuse. Un article sans réponse n'est pas rendu.
	 *
	 * Lève sur un appel qui échoue ou une réponse qui ne porte pas de liste.
	 *
	 * @param array<int, array{sellerName: string, itemName: string}> $items par id d'article
	 * @return list<array{id: int, nature: string, confidence: string}>
	 */
	public static function classify(string $supplier, array $items, int $deadline): array {

		$reader = self::getReader();

		if($reader === []) {
			throw new ReaderMissingException('classify');
		}

		return $reader['classify']($supplier, $items, $deadline);

	}

	/**
	 * La nature que les réponses des modèles proposent pour l'article, ou les natures entre lesquelles elles
	 * hésitent, quand ni la structure, ni l'équipe, ni le parc n'en donnent une. Lit `ranking` et
	 * `natureRemoved`.
	 *
	 * @return array{nature: ?string, natures: string[]}
	 */
	public static function arbitrate(DictionaryItem $eDictionaryItem): array {

		$reader = self::getReader();

		if($reader === []) {
			return ['nature' => NULL, 'natures' => []];
		}

		return $reader['arbitrate']($eDictionaryItem);

	}

	/**
	 * Les réponses de `$ranking` ne s'accordent pas : l'article passe `DictionaryItem::DISAGREED`, et l'équipe
	 * le tranche. FALSE sans lecture.
	 */
	public static function disagrees(array $ranking): bool {

		$reader = self::getReader();

		if($reader === []) {
			return FALSE;
		}

		return $reader['disagrees']($ranking);

	}

	/**
	 * La traduction SQL de `arbitrate()` pour la nature seule, sur une ligne de `DictionaryItem` : la nature
	 * proposée, ou NULL.
	 */
	public static function arbitrateSql(): string {

		$reader = self::getReader();

		if($reader === []) {
			return 'NULL';
		}

		return $reader['arbitrateSql']();

	}

}

/**
 * Un classement d'articles sur une installation qui n'en déclare aucun.
 */
class ReaderMissingException extends \Exception {

	public function __construct(string $operation) {

		parent::__construct('No dictionary reader declared for \''.$operation.'\'', 500);

	}

}
?>
