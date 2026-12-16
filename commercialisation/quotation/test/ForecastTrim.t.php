<?php
namespace quotation;

/**
 * Sonde de mesure de l'écrêtage des prévisionnels : combien de valeurs il écarte,
 * et lesquelles.
 *
 * Lancement : dev/test package=quotation file=ForecastTrim
 */
class ForecastTrimTest extends \Test {

	private function call(string $method, array $arguments) {
		return new \ReflectionMethod(ReferenceLib::class, $method)->invokeArgs(NULL, $arguments);
	}

	public function testMeasure(): void {

		$date = '2026-08-21';

		// Les deux nombres viennent du même axe : des couples structure|cotation|circuit,
		// sur la même population, à la seule différence de l'écrêtage. C'est la seule
		// façon d'en tirer un taux. Une version antérieure comptait à gauche des lignes
		// de plantForecast, dont 57 % ne portent aucun prix et ne peuvent pas atteindre
		// la droite : l'écrêtage s'y lisait 25,8 % contre 3,5 % en réalité.
		$reflection = new \ReflectionMethod(ReferenceLib::class, 'trimForecasts');

		// L'écrêtage est appliqué ici et non relu par getForecasts() : une seule
		// lecture des 32 057 prévisionnels, et surtout les deux nombres portent alors
		// sur le même tableau par construction, non parce qu'on l'a constaté.
		$built = $this->call('buildForecasts', [$date]);
		$trimmed = $reflection->invokeArgs(NULL, [$built]);

		echo "Couples avant écrêtage : ".count($built)."\n";
		echo "Couples après écrêtage : ".count($trimmed)."\n";
		echo "Écartés par l'écrêtage : ".(count($built) - count($trimmed))." (".round((count($built) - count($trimmed)) / max(1, count($built)) * 100, 1)." %)\n";

		$this->assertTrue(count($trimmed) <= count($built), "l'écrêtage ne peut que retrancher");

		// Pas d'assertion d'idempotence : rejouer l'écrêtage sur son propre résultat
		// déplace la médiane et coupe un peu plus (84 valeurs de plus, mesuré). Ce
		// n'est pas un défaut — la fonction s'applique une fois, sur la population
		// brute — mais c'est une propriété qu'on pourrait croire acquise à tort.
		$this->assertTrue(count($reflection->invokeArgs(NULL, [$trimmed])) <= count($trimmed), "un second passage ne peut que retrancher");

		// Le contrôle qui prouve que la sonde sait trouver : une série où une valeur
		// est manifestement hors bande doit être coupée, et une série trop courte
		// doit passer entière.
		$serie = [];

		for($index = 1; $index <= 20; $index++) {
			$serie[$index.'|1|private'] = 4.00;
		}

		$serie['999|1|private'] = 128.00;

		$result = $reflection->invokeArgs(NULL, [$serie]);

		$this->assertEquals(20, count($result), "la valeur aberrante est écartée sur une série fournie");
		$this->assertFalse(array_key_exists('999|1|private', $result), "c'est bien elle qui saute");

		$court = ['1|2|private' => 4.00, '2|2|private' => 4.00, '3|2|private' => 128.00];

		$this->assertEquals(3, count($reflection->invokeArgs(NULL, [$court])), "sous le minimum, rien n'est écarté");

		// Les bornes elles-mêmes : à la médiane près, ce qui est juste dedans reste.
		$bande = [];

		for($index = 1; $index <= 20; $index++) {
			$bande[$index.'|3|private'] = 10.00;
		}

		$bande['101|3|private'] = 15.00;
		$bande['102|3|private'] = 5.00;
		$bande['103|3|private'] = 15.01;
		$bande['104|3|private'] = 4.99;

		$result = $reflection->invokeArgs(NULL, [$bande]);

		$this->assertTrue(array_key_exists('101|3|private', $result), "la borne haute exacte est conservée");
		$this->assertTrue(array_key_exists('102|3|private', $result), "la borne basse exacte est conservée");
		$this->assertFalse(array_key_exists('103|3|private', $result), "un centime au-dessus est écarté");
		$this->assertFalse(array_key_exists('104|3|private', $result), "un centime en dessous est écarté");

	}

}
?>
