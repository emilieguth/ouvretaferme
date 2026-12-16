<?php
namespace law;

/**
 * Les règlements de l'ANC lus par `CitationLib` : chaque forme que le dépôt écrit se range sous
 * `ANC <numéro> <article>`, et le règlement n° 2014-03 sous `PCG`, pour que la veille compare
 * l'entrée aux arrêtés qui touchent son règlement.
 *
 * Lancement : dev/test package=law file=CitationAnc
 */
class CitationAncTest extends \Test {

	public function testRegulationForms(): void {

		$this->assertEquals(['ANC 2020-04 121-2'], CitationLib::extract('Modèle du règlement ANC n° 2020-04, art. 121-2.'), 'règlement, numéro, puis article');
		$this->assertEquals(['ANC 2020-04 121-2'], CitationLib::extract('ANC 2020-04 art. 121-2 au plan agricole'), 'forme courte');
		$this->assertEquals(['ANC 2020-04 131-1'], CitationLib::extract('(article 131-1 du règlement ANC 2020-04)'), 'article, puis règlement');
		$this->assertEquals(['ANC 2020-04 121-2'], CitationLib::extract('l\'article 121-2 du règlement ANC n°2020-04'), 'numéro collé au signe');

	}

	public function testPcgRegulation(): void {

		$this->assertEquals(['PCG 1214-44'], CitationLib::extract('(article 1214-44 du règlement ANC 2014-03)'), 'le règlement n° 2014-03 est le PCG');
		$this->assertEquals(['PCG 1214-44'], CitationLib::extract('article 1214-44 du PCG, puis règlement ANC n° 2014-03, art. 1214-44'), 'les deux façons de citer le PCG rendent la même clé');

	}

	public function testRegulationWithoutArticle(): void {

		$this->assertEquals([], CitationLib::extract('le résultat exceptionnel (règlement ANC 2022-06)'), 'un règlement cité sans article ne rend rien');
		$this->assertEquals([], CitationLib::extract('notice 2139, case EG ; règlement ANC 2020-04, 713553 et 713554'), 'un numéro de compte n\'est pas un article');

	}

	public function testAncRegulation(): void {

		$this->assertEquals('2014-03', ReferenceLib::getAncRegulation('PCG 822-1'));
		$this->assertEquals('2020-04', ReferenceLib::getAncRegulation('ANC 2020-04 121-2'));
		$this->assertEquals(ReferenceLib::ANC, ReferenceLib::getSource('ANC 2020-04 121-2'), 'un article d\'un règlement de l\'ANC se lit comme un article du PCG');

	}

}
?>
