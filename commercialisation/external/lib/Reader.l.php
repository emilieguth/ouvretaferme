<?php
namespace external;

/**
 * La lecture d'un document de vente déposé (`DocumentLib::create()`), quand ce n'est ni une feuille AmapJ ni
 * une facture Factur-X, que `ReadLib` relève lui-même.
 *
 * external ne nomme aucune lecture : celle de l'installation se déclare en répondant à l'événement
 * `getReader` par un observateur `lib/External.o.php` de son package, qui rend une closure par opération de
 * OPERATIONS. Une installation déclare au plus une lecture.
 *
 * Sans lecture, la feuille AmapJ et le Factur-X se relèvent encore, et tout autre document passe en lecture
 * interrompue sans que la file le rejoue (`ReadLib::treatByTask()`, qui se garde par `exists()`). `read()` et
 * `readWhole()` lèvent alors ReaderMissingException, sous un code autre que 400 : c'est une installation mal
 * câblée, jamais une donnée refusée.
 *
 * Le relevé rendu a la forme de celui de `ReadFacturxLib` et de `ReadAmapjLib`, que `ReadLib::write()` lit :
 * les clés de `ReadLib::KEYS`, chaque article sous celles de `ReadLib::ARTICLE_KEYS`, les parties sous `nom`,
 * `siren`, `tva`, `adresse`, `code_postal`, `ville` et `email`. Un document qu'aucun des quatre types ne relève
 * (`ReadLib::isOther()`) porte en plus `autre`, la vente proposée ligne à ligne, ou NULL : `base`, `total`,
 * `tva`, `date_document`, `remarques` et `lignes`, chaque ligne sous `libelle`, `produit` (un produit du
 * catalogue, vide sans produit), `quantite`, `montant`, `prix_unitaire` et `taux`.
 *
 * La lecture ne lit ni n'écrit en base : ce qu'elle doit savoir de la structure lui vient de deux closures
 * d'external, qu'elle n'appelle que si elle en a besoin. `$catalog()` rend les produits que la structure
 * vend et les correspondances qu'elle a retenues (`[\Collection<\product\Product>, \Collection<Mapping>]`),
 * `$gap(array $reading)` l'écart d'un relevé à son total imprimé, tel que `ReadLib::write()` en écrirait les
 * lignes, NULL sans total. Aucune opération ne rend ni ne prend un élément de la lecture : un scalaire, un
 * tableau, une closure ou un élément du produit.
 *
 * Le registre ne dépend d'aucune structure : ce sont des déclarations de code, identiques pour tous les
 * tenants, d'où la mémoïsation statique sans index.
 *
 * Tests : `external/test/Reader.t.php`.
 */
class ReaderLib {

	use \Notifiable;

	const OPERATIONS = [
		'read',
		'readWhole',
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
			throw new \Exception('Only one sales document reader can be declared, '.count($declarations).' are');
		}

		$reader = first($declarations);

		foreach($reader as $operation => $callback) {

			if(in_array($operation, self::OPERATIONS, TRUE) === FALSE) {
				throw new \Exception('Sales document reader operation \''.$operation.'\' is unknown');
			}

			if($callback instanceof \Closure === FALSE) {
				throw new \Exception('Sales document reader operation \''.$operation.'\' is not a closure');
			}

		}

		foreach(self::OPERATIONS as $operation) {

			if(array_key_exists($operation, $reader) === FALSE) {
				throw new \Exception('Sales document reader operation \''.$operation.'\' is missing');
			}

		}

		return $reader;

	}

	public static function exists(): bool {

		return self::getReader() !== [];

	}

	/**
	 * Le relevé des fichiers déposés `$cFile`, contenus compris, ou NULL pour un document illisible.
	 * `$deposited` est le jour du dépôt (AAAA-MM-JJ), `$single` dit que l'utilisateur a désigné le document
	 * comme une seule vente (`DocumentLib::rereadAsSingle()`). La lecture rend la main avant `$deadline`.
	 */
	public static function read(\structure\Structure $eStructure, \Collection $cFile, string $deposited, bool $single, \Closure $catalog, \Closure $gap, int $deadline): ?array {

		$reader = self::getReader();

		if($reader === []) {
			throw new ReaderMissingException('read');
		}

		return $reader['read']($eStructure, $cFile, $deposited, $single, $catalog, $gap, $deadline);

	}

	/**
	 * Le relevé des photos déposées relues entières, en dernier recours d'une première lecture illisible ou
	 * refusée pour spécimen, ou NULL quand la relecture n'a rien donné : la première lecture s'écrit alors.
	 * Mêmes arguments que `read()`.
	 */
	public static function readWhole(\structure\Structure $eStructure, \Collection $cFile, string $deposited, bool $single, \Closure $catalog, \Closure $gap, int $deadline): ?array {

		$reader = self::getReader();

		if($reader === []) {
			throw new ReaderMissingException('readWhole');
		}

		return $reader['readWhole']($eStructure, $cFile, $deposited, $single, $catalog, $gap, $deadline);

	}

}

/**
 * Une lecture de document de vente sur une installation qui n'en déclare aucune.
 */
class ReaderMissingException extends \Exception {

	public function __construct(string $operation) {

		parent::__construct('No sales document reader declared for \''.$operation.'\'', 500);

	}

}
?>
