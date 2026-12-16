<?php
namespace product;

/**
 * Le réglage des produits d'une structure, une ligne par structure : la base de saisie des prix pro et les
 * notes de la page des stocks.
 */
class ConfigurationLib extends ConfigurationCrud {

	use \structure\ConfLib;

	// Ce qu'une copie de structure (ferme école, duplication) reprend de sa source : la façon de saisir les
	// prix va avec les prix copiés. Les notes de stock sont du texte libre de la ferme réelle et restent.
	const PROPERTIES_ALIGN = ['proPriceInput'];

	public static function createForStructure(\structure\Structure $eStructure): void {

		$eConfiguration = new Configuration([
			'structure' => $eStructure,
		]);

		Configuration::model()->insert($eConfiguration);

		self::forget($eStructure);

	}

	public static function update(Configuration $e, array $properties): void {

		// Des notes laissées vides restent actives : '' les montre vides, NULL les désactiverait.
		if(in_array('stockNotes', $properties)) {

			if($e['stockNotes'] === NULL) {
				$e['stockNotes'] = '';
			}

			$e['stockNotesUpdatedAt'] = new \Sql('NOW()');
			$e['stockNotesUpdatedBy'] = \user\ConnectionLib::getOnline();

			$properties[] = 'stockNotesUpdatedAt';
			$properties[] = 'stockNotesUpdatedBy';

		}

		parent::update($e, $properties);

		self::forget($e['structure']);

	}

	/**
	 * Écrit des valeurs connues d'avance dans la ligne d'une structure, sans `build()` : réservé aux
	 * scripts qui posent un réglage recopié (ferme école, test).
	 */
	public static function updateProperties(\structure\Structure $eStructure, array $values): void {

		// La ligne se désigne par sa structure, unique : l'appelant n'a pas l'identifiant de la ligne.
		Configuration::model()
			->whereStructure($eStructure)
			->update($values);

		self::forget($eStructure);

	}

	public static function updateStockNotesStatus(Configuration $e, bool $enable): void {

		Configuration::model()
			->update($e, [
				'stockNotes' => $enable ? '' : NULL,
				'stockNotesUpdatedAt' => NULL,
				'stockNotesUpdatedBy' => new \user\User()
			]);

		self::forget($e['structure']);

	}

	/**
	 * Aligne `PROPERTIES_ALIGN` sur la source, et rend les valeurs changées.
	 */
	public static function alignOnSource(\structure\Structure $eStructureSource, \structure\Structure $eStructure): array {

		$changed = array_map(fn(array $values) => $values[0], self::getAlignDifferences($eStructureSource, $eStructure));

		if($changed !== []) {
			self::updateProperties($eStructure, $changed);
		}

		return $changed;

	}

	/**
	 * Les écarts de `PROPERTIES_ALIGN` avec la source, dans la forme de
	 * `structure\SchoolLib::checkConfigurationAligned()`, vide quand les deux concordent.
	 */
	public static function checkAlignedOnSource(\structure\Structure $eStructureSource, \structure\Structure $eStructure): array {

		$errors = [];

		foreach(self::getAlignDifferences($eStructureSource, $eStructure) as $property => [$valueSource, $value]) {
			$errors[] = $property.' : source '.var_export($valueSource, TRUE).', ecole '.var_export($value, TRUE);
		}

		return $errors;

	}

	/**
	 * Les propriétés de `PROPERTIES_ALIGN` qui diffèrent de la source, chacune en [valeur de la source,
	 * valeur de la copie]. Une structure sans ligne se lit à ses défauts, comme `conf()` la lit.
	 */
	private static function getAlignDifferences(\structure\Structure $eStructureSource, \structure\Structure $eStructure): array {

		$eConfigurationSource = self::readByStructure($eStructureSource);
		$eConfiguration = self::readByStructure($eStructure);

		$differences = [];

		foreach(self::PROPERTIES_ALIGN as $property) {

			if($eConfigurationSource[$property] !== $eConfiguration[$property]) {
				$differences[$property] = [$eConfigurationSource[$property], $eConfiguration[$property]];
			}

		}

		return $differences;

	}

}
?>
