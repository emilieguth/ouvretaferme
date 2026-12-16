<?php
namespace law;

/**
 * Les numéros d'article à lettres que lit `CitationLib` : une lettre, un suffixe, puis une seconde lettre
 * (« 302 septies A ter A ») se rangent sous une seule clé, sans changer celle des formes plus courtes.
 *
 * Lancement : dev/test package=law file=CitationLetters
 */
class CitationLettersTest extends \Test {

	public function testLetterAfterSuffix(): void {

		$this->assertEquals(['CGI 302 septies A ter A'], CitationLib::extract('(CGI art. 302 septies A ter A)'), 'lettre, suffixe, puis seconde lettre');
		$this->assertEquals(['CGI 302 septies A ter A'], CitationLib::extract('l\'article 302 septies A ter A du CGI'), 'article, puis code');

	}

	public function testShorterFormsKeepTheirKey(): void {

		$this->assertEquals(['CGI 302 septies A bis'], CitationLib::extract('(CGI art. 302 septies A bis)'), 'lettre puis suffixe');
		$this->assertEquals(['CGI 302 bis ZO'], CitationLib::extract('(CGI art. 302 bis ZO)'), 'suffixe puis lettres');
		$this->assertEquals(['CGI 1693 bis'], CitationLib::extract('(CGI art. 1693 bis)'), 'suffixe seul');

	}

}
?>
