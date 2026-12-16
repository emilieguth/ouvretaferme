<?php
namespace util;

class UtilSetting extends \Settings {

	/* le champ d'une modification rapide, quand l'application le rend elle-même à la place de `FormUi::quick()` */
	private static ?\Closure $quickFieldResolver = NULL;

	/**
	 * L'application rend elle-même le champ d'une modification rapide. La closure reçoit l'élément, la propriété, son
	 * describer (NULL sans classe Ui), l'action qui enregistre et les champs cachés que `FormUi::quick()` poste, dans
	 * leur ordre. Elle rend son HTML, ou NULL pour garder le formulaire de `FormUi::quick()`. NULL retire la closure.
	 *
	 * Un rendu dont la racine porte `data-quick-own` s'ouvre lui-même : `Lime.Quick` (lime.js) le pose dans la page, sans
	 * liste déroulante.
	 */
	public static function setQuickFieldResolver(?\Closure $resolver): void {
		self::$quickFieldResolver = $resolver;
	}

	public static function getQuickField(\Element $e, string $property, ?\PropertyDescriber $d, string $url, array $hidden): ?string {

		if(self::$quickFieldResolver === NULL) {
			return NULL;
		}

		return (self::$quickFieldResolver)($e, $property, $d, $url, $hidden);

	}

}
?>
