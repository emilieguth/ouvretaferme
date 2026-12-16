<?php
namespace main;

/**
 * Une carte de France ne recopie pas le tracé : chaque département est un `<use>` qui vise `france-trace.svg`, tiré de
 * `france.svg` par `.claude/design/france-trace.py`. Le fichier ne porte aucun titre, car le nom du département se pose
 * sur le `<use>` et un chemin titré montrerait l'autre au survol.
 */
class FranceTraceTest extends \Test {

	public function testTraceFile() {

		$source = file_get_contents(\Package::getPath('main').'/static/image/france.svg');
		$trace = file_get_contents(\Package::getPath('main').'/static/image/france-trace.svg');

		$this->assertTrue(str_contains($trace, '<title') === FALSE, 'france-trace.svg porte un titre');

		// La même dérivation que le script : sans les titres, avec le style qui rend le vector-effect au chemin.
		$expected = str_replace('</svg>', '<style>path{vector-effect:inherit}</style></svg>', preg_replace('/<title>.*?<\/title>/s', '', $source));

		$this->assertEquals($expected, $trace, 'france-trace.svg n\'est plus celui que produit france-trace.py');

	}

	public function testMapUsesTrace() {

		$h = FranceUi::getMap(['63' => '#123456'], [], '', ['links' => ['63' => '/ferme'], 'titles' => ['63' => 'Titre propre']]);

		$this->assertEquals(count(FranceUi::getCodes()), substr_count($h, '<use '), 'un <use> par département');
		$this->assertTrue(str_contains($h, '<path id="fr-') === FALSE, 'la carte recopie un chemin du tracé');
		$this->assertTrue(str_contains($h, 'france-trace.svg'), 'la carte ne vise pas le fichier partagé');
		$this->assertTrue(preg_match('/\.fr-63\{fill:#123456\}/', $h) === 1, 'la couleur ne se pose pas sur le <use>');
		$this->assertTrue(preg_match('/<a href="\/ferme"><use class="fr-63" href="[^"]*#fr-63"><title>Titre propre<\/title><\/use><\/a>/', $h) === 1, 'le lien ou le titre de l\'appelant manque');
		$this->assertTrue(preg_match('/<use class="fr-29" href="[^"]*#fr-29"><title>[^<]+<\/title><\/use>/', $h) === 1, 'un département sans titre d\'appelant perd son nom');

	}

}
