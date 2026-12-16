<?php
namespace website;

/**
 * Les nouvelles du blog de la page « Les nouveautés » (L40, L50, L210) : ce que la contribution `website-news`
 * garde d'un article, et le chapeau qu'elle y lit.
 *
 * Les articles sont construits à la main, sans base : `DashboardLib::getNews()` ne lit que ce qu'on lui
 * passe, et le blog réel change chaque semaine, ce qui rendrait tout attendu daté.
 *
 * Lancement : dev/test package=website file=Dashboard
 */
class DashboardTest extends \Test {

	private const CONTENT = '<main><header size="2">Un en-tête</header><p> </p><p>Le chapeau de l\'article.</p><figure><image xyz="abcdefghijklmnopqrst" xyz-version="3" width="1200" height="800"/></figure><p>La suite.</p></main>';

	/** Chaque nouvelle porte son image et son chapeau, dans l'ordre où le blog les rend. */
	public function testEveryNewsHasItsCover(): void {

		$news = DashboardLib::getNews($this->getCollection([
			558 => '2026-10-11 14:00:00',
			555 => '2026-10-10 15:35:00',
			550 => '2025-01-09 23:00:00'
		]));

		$this->assertEquals([558, 555, 550], array_column($news, 'id'));

		foreach($news as $item) {
			$this->assertEquals('abcdefghijklmnopqrst', $item['xyz']);
			$this->assertEquals(3, $item['xyzVersion']);
			$this->assertEquals("Le chapeau de l'article.", $item['intro'], "la plus ancienne aussi");
		}

	}

	public function testNoNewsMeansNoBand(): void {

		$this->assertEquals(NULL, DashboardLib::getNews(new \Collection()));

	}

	/**
	 * Un article sans image ni texte garde sa carte sans rien y mettre, et un contenu illisible ne fait
	 * pas tomber l'accueil.
	 */
	public function testCoverMayBeMissing(): void {

		$empty = ['xyz' => NULL, 'xyzVersion' => NULL, 'intro' => NULL];

		$this->assertEquals($empty, DashboardLib::getCover('<main><p></p></main>'));
		$this->assertEquals($empty, DashboardLib::getCover('<main><p>non fermé</main>'));
		$this->assertEquals($empty, DashboardLib::getCover(''));

		// Une figure sans média de l'éditeur ne compte pas : c'est la suivante qui donne l'image.
		$cover = DashboardLib::getCover('<main><figure><image url="/photo/a.jpg"/></figure><figure><image xyz="zyxwvutsrqponmlkjihg" xyz-version="1"/></figure></main>');
		$this->assertEquals('zyxwvutsrqponmlkjihg', $cover['xyz']);
		$this->assertEquals(NULL, $cover['intro']);

	}

	/**
	 * Le chapeau saute ce qui ouvre un article sans se lire seul, cas relevés sur le blog le 2026-11-19 :
	 * une adresse, l'amorce d'une liste, un lien seul. Un lien dans une phrase la laisse chapeau.
	 */
	public function testTheIntroSkipsWhatDoesNotReadAlone(): void {

		$intro = fn(string $first) => DashboardLib::getCover('<main>'.$first.'<p>La phrase qui suit.</p></main>')['intro'];

		$this->assertEquals('La phrase qui suit.', $intro('<p>Le détail complet : https://www.ouvretaferme.org/restitution/adherents</p>'), "une adresse");
		$this->assertEquals('La phrase qui suit.', $intro('<p>Voici ce qui change :</p>'), "une amorce de liste");
		$this->assertEquals('La phrase qui suit.', $intro('<p> <a url="https://www.ouvretaferme.org/ferme/x/plan-3d/2026">Découvrir le plan 3D</a> </p>'), "un lien seul");
		$this->assertEquals('Lisez notre guide avant de commencer.', $intro('<p>Lisez notre <a url="https://blog.ouvretaferme.org/">guide</a> avant de commencer.</p>'), "un lien dans une phrase");

	}

	/** Seuls des scalaires partent au cache de l'accueil. */
	public function testNewsAreScalars(): void {

		$news = DashboardLib::getNews($this->getCollection([1 => '2026-10-11 14:00:00', 2 => '2026-10-01 14:00:00']));

		array_walk_recursive($news, fn($value) => $this->assertFalse(is_object($value)));

	}

	private function getCollection(array $dates): \Collection {

		$cNews = new \Collection();

		foreach($dates as $id => $publishedAt) {
			$cNews[$id] = new News([
				'id' => $id,
				'title' => 'Article '.$id,
				'content' => self::CONTENT,
				'publishedAt' => $publishedAt
			]);
		}

		return $cNews;

	}

}
?>
