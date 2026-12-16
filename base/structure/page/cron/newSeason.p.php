<?php
/**
 * Le changement d'année : la dernière saison de chaque structure avance d'un an. Le réglage vit dans la
 * base de chaque structure, que le parcours ouvre l'une après l'autre, fermées et décor des tests
 * compris : une structure qui rouvre retrouve la saison de tout le monde.
 */
new Page()
	->cron('index', function($data) {

		$cStructure = \structure\Structure::model()
			->select('id')
			->sort('id')
			->getCollection();

		\structure\StructureLib::runByStructures($cStructure, fn() => \map\ConfigurationLib::createNextSeason());

	}, interval: '0 0 1 10 *');
?>
