<?php
namespace structure;

/**
 * La structure sous laquelle un test lit et écrit, comme le produit une fois une page ouverte : un test n'en ouvre
 * aucune de lui-même.
 *
 * Un trait, pour les décors et les tests qui n'ont pas le même parent (`\Test`, `\dev\TransactionTest`,
 * `\dev\ApiTest`). Il vit hors d'un `.t.php` : le lanceur instancie la classe de chaque `.t.php`
 * (`TestLib::browse()`), et un trait ne s'instancie pas. Aucun chargement automatique ne le trouve sous ce nom,
 * donc chaque fichier qui en fait `use` le charge d'abord par `require_once`, sans quoi PHP lève « Trait not
 * found ».
 *
 * Les deux ouvertures se font sans migration, une écriture dans la base de la structure que le test n'éprouve pas.
 * Sous la transaction du test, `MigrateLib::live()` s'abstient de lui-même ; une ouverture en `init()`, hors de
 * toute transaction, la jouerait.
 */
trait StructureConnectionFixture {

	/**
	 * La structure du test ouverte, en `setUp()`. `connectDatabase()` s'arrête sur une structure de même id déjà
	 * ouverte, peut-être sous une sélection plus légère : `setConnected()` repose celle du test.
	 */
	protected function openStructure(Structure $eStructure): void {

		StructureLib::connectDatabase($eStructure, migrate: FALSE);
		Structure::setConnected($eStructure);

	}

	/**
	 * `$closure` jouée sous une autre structure que celle du test, celle dont elle lit ou écrit les lignes, puis la
	 * connexion rendue telle qu'elle était.
	 */
	protected function inStructure(Structure $eStructure, \Closure $closure): mixed {

		return StructureLib::keepConnection(function() use($eStructure, $closure) {

			StructureLib::connectDatabase($eStructure, migrate: FALSE);

			return $closure();

		});

	}

	/**
	 * `$closure` jouée sous `$eStructure` posée ouverte sans que sa base soit connectée, puis la connexion rendue
	 * telle qu'elle était. Pour une ligne de la base commune, que la base connectée ne borne pas, et pour une structure
	 * qui n'a pas de base, fictive ou absente de la dev : le produit qui lit `Structure::getConnected()` la trouve, et
	 * ce qu'un package de structure écrit va dans la base déjà connectée, que la transaction du test emporte.
	 * Sans structure ouverte avant l'appel, aucune ne l'est après : `keepConnection()` ne rend que celle qu'il a trouvée.
	 */
	protected function asConnected(Structure $eStructure, \Closure $closure): mixed {

		return StructureLib::keepConnection(function() use($eStructure, $closure) {

			Structure::setConnected($eStructure);

			return $closure();

		});

	}

}
?>
