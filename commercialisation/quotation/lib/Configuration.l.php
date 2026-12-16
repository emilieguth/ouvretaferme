<?php
namespace quotation;

/**
 * Le réglage des relevés de prix d'une structure, une ligne par structure : sa réponse sur les
 * filières, l'e-mail des prix du moment et le panneau d'explication d'un prix suivi.
 */
class ConfigurationLib extends ConfigurationCrud {

	use \structure\ConfLib;

	public static function createForStructure(\structure\Structure $eStructure): void {

		$eConfiguration = new Configuration([
			'structure' => $eStructure,
		]);

		Configuration::model()->insert($eConfiguration);

		self::forget($eStructure);

	}

	/**
	 * Écrit des valeurs connues d'avance dans la ligne d'une structure, sans `build()` : réservé aux
	 * scripts qui posent un réglage recopié (reprise, test).
	 */
	public static function updateProperties(\structure\Structure $eStructure, array $values): void {

		// La ligne se désigne par sa structure, unique : l'appelant n'a pas l'identifiant de la ligne.
		Configuration::model()
			->whereStructure($eStructure)
			->update($values);

		self::forget($eStructure);

	}

}
?>
