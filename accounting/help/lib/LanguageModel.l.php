<?php
namespace help;

/**
 * Le remplacement des modèles de langue pour un test, et le masquage de ce qui leur part.
 *
 * help ne nomme aucun modèle : la lecture fermée se déclare en répondant à l'événement `getRelay` par un
 * observateur `lib/Help.o.php` de son package, qui rend une closure par opération de OPERATIONS. Une
 * installation déclare au plus une lecture. Sans elle, rien ne peut partir et `setModels()` n'a rien à
 * remplacer : il ne fait rien.
 *
 * Le masquage reste ici : `mask()` rend la consigne et le contenu masqués des valeurs de la structure
 * (`MaskLib`), et la lecture fermée l'appelle avant tout envoi.
 *
 * Le registre ne dépend d'aucune structure : ce sont des déclarations de code, identiques pour tous les
 * tenants, d'où la mémoïsation statique sans index.
 *
 * Tests : `help/test/LanguageModelRelay.t.php`.
 */
class LanguageModelLib {

	use \Notifiable;

	const OPERATIONS = [
		'setModels',
	];

	private static ?array $relay = NULL;

	/**
	 * Privée, à la différence des autres registres de ce type : elle rend les closures de la lecture, dont
	 * `setModels`, et un appel de l'extérieur remplacerait les modèles sans passer par
	 * `LanguageModelLib::setModels()`, la seule forme que `MaskSentinel` relève.
	 *
	 * @return array<string, \Closure> vide sans lecture déclarée
	 */
	private static function getRelay(): array {

		return self::$relay ??= self::check(self::notify('getRelay'));

	}

	/**
	 * Refuse deux lectures, une opération que OPERATIONS ne connaît pas, une opération qui n'est pas une
	 * closure et une opération manquante. Pure, pour être éprouvée sur des déclarations construites par un
	 * test sans toucher au registre chargé.
	 *
	 * @return array<string, \Closure>
	 */
	public static function check(array $declarations): array {

		if($declarations === []) {
			return [];
		}

		if(count($declarations) > 1) {
			throw new \Exception('Only one language model relay can be declared, '.count($declarations).' are');
		}

		$relay = first($declarations);

		foreach($relay as $operation => $callback) {

			if(in_array($operation, self::OPERATIONS, TRUE) === FALSE) {
				throw new \Exception('Language model relay operation \''.$operation.'\' is unknown');
			}

			if($callback instanceof \Closure === FALSE) {
				throw new \Exception('Language model relay operation \''.$operation.'\' is not a closure');
			}

		}

		foreach(self::OPERATIONS as $operation) {

			if(array_key_exists($operation, $relay) === FALSE) {
				throw new \Exception('Language model relay operation \''.$operation.'\' is missing');
			}

		}

		return $relay;

	}

	public static function exists(): bool {

		return self::getRelay() !== [];

	}

	/**
	 * La consigne et le contenu tels qu'ils partent au modèle, et les marqueurs posés, valeur d'origine
	 * par marqueur : la consigne et le contenu partagent leurs marqueurs, une même valeur garde le sien.
	 *
	 * @return array{0: string, 1: string, 2: array<string, string>}
	 */
	public static function mask(\structure\Structure $eStructure, string $instruction, string $content): array {

		$values = MaskLib::getValues($eStructure);
		$markers = [];

		$instructionMasked = MaskLib::mask($instruction, $values, $markers);
		$contentMasked = MaskLib::mask($content, $values, $markers);

		if($markers !== []) {
			$instructionMasked .= "\n\n".MaskLib::INSTRUCTION;
		}

		return [$instructionMasked, $contentMasked, $markers];

	}

	/**
	 * Remplace les modèles de la lecture pour un test, par des déclarations de la forme de celles des
	 * connecteurs. `NULL` rétablit celles des connecteurs. Sans lecture déclarée, rien ne peut partir et
	 * il n'y a rien à remplacer.
	 */
	public static function setModels(?array $declarations): void {

		if(self::exists()) {
			self::getRelay()['setModels']($declarations);
		}

	}

}
?>
