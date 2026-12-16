<?php
namespace aggregate;

/**
 * Des structures d'un climat donné, posées dans la transaction du test pour les tableaux qui se comptent par climat.
 *
 * Le climat se lit sur la structure et sur son système (`CalendarLib::getClimateByStructures()`), et les tableaux
 * de l'agrégat ne demandent rien d'autre à la structure. Les tests prenaient les premières structures de la base, et
 * leur posaient un climat : la base de dev, copie de la production, en porte des milliers, la copie publique n'en
 * porte que le décor et la démonstration, une vingtaine. Chaque structure se pose donc ici, avec son système, et
 * part avec la transaction.
 *
 * Elles se posent hors du décor, par le modèle et non par `StructureLib::create()` : la création ouvrirait la base de
 * la structure, un DDL qui validerait la transaction, et les lignes n'ont que les colonnes que les tableaux lisent.
 *
 * Un trait, pour les tests de l'agrégat qui comptent par climat. Il vit hors d'un `.t.php` pour la raison que donne
 * `structure\StructureConnectionFixture`, et chaque fichier qui en fait `use` le charge d'abord par `require_once`.
 */
trait ClimateStructuresFixture {

	/**
	 * `$number` structures neuves du climat `$climate`, par identifiants croissants : l'ordre suit celui des appels,
	 * qu'un test découpe par `array_slice()`.
	 */
	private function getStructuresOfClimate(string $climate, int $number): array {

		$structures = [];

		for($index = 0; $index < $number; $index++) {

			$eStructure = new \structure\Structure([
				'name' => 'zzTest climat '.$climate.' '.$index,
				'legalEmail' => 'decor.climat@example.org',
				'type' => \structure\Structure::PRODUCER,
				'producerType' => \structure\Structure::REAL,
				'status' => \structure\Structure::ACTIVE,
				'consentData' => TRUE,
			]);

			// Sans build(), qui vérifierait la saisie de la création (nom, courriel, type) : les valeurs sont celles du test,
			// et seul le climat compte.
			\structure\Structure::model()->insert($eStructure);

			$eSystem = new \structure\System([
				'structure' => $eStructure,
				'climate' => $climate,
			]);

			\structure\System::model()->insert($eSystem);

			$structures[] = $eStructure['id'];

		}

		return $structures;

	}

}
?>
