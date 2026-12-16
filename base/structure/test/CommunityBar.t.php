<?php
namespace structure;

/**
 * Les jetons de la barre du bas d'un réseau, d'une AMAP et d'un groupe de formation au téléphone
 * (`StructureCommunityUi::getBarTabs()`), sur des rubriques écrites ici : cinq jetons au plus, quatre et
 * « Plus » au-delà, Fermes qui réunit les fermes des étudiants et les fermes école, et la rubrique de
 * l'écran marquée sur son jeton comme sur son rang. Le rendu se regarde dans Chrome.
 *
 * Aucune lecture ni écriture en base.
 *
 * Lancement : dev/test package=structure file=CommunityBar
 */
class CommunityBarTest extends \Test {

	public function testAmap(): void {

		$tabs = $this->getTabs([
			'amap-dashboard' => [],
			'amap-distribution' => ['distribution'],
			'amap-producer' => [],
			'amap-customer' => ['customer', 'membership', 'duty'],
			'amap-website' => [],
			'amap-mailing' => [],
			'settings' => [],
		]);

		$tokens = StructureCommunityUi::getBarTabs($tabs, 'amap-customer', 'membership');

		$this->assertEquals(['amap-dashboard', 'amap-distribution', 'amap-producer', 'amap-customer', 'more'], array_keys($tokens), 'sept rubriques : quatre jetons puis Plus');
		$this->assertEquals(['customer', 'membership', 'duty'], array_keys($tokens['amap-customer']['rows']), 'une rubrique de plusieurs pages ouvre une feuille sur ses pages');
		$this->assertEquals([], $tokens['amap-distribution']['rows'], 'une rubrique d\'une seule page mène à elle, sans feuille');
		$this->assertTrue($tokens['amap-customer']['selected'], 'la rubrique de l\'écran est marquée');
		$this->assertEquals('membership', $tokens['amap-customer']['row'], 'la page de l\'écran est marquée dans la feuille');
		$this->assertFalse($tokens['more']['selected'], 'Plus n\'est pas marqué quand l\'écran est hors de ses rangs');
		$this->assertEquals(['amap-website', 'amap-mailing', 'settings'], array_keys($tokens['more']['rows']), 'Plus range les rubriques qui ne tiennent pas dans la barre, dans leur ordre');
		$this->assertEquals('icon-settings', $tokens['more']['rows']['settings']['icon'], 'un rang de Plus est une rubrique, qui garde son icône');

		$tokens = StructureCommunityUi::getBarTabs($tabs, 'settings');

		$this->assertTrue($tokens['more']['selected'], 'un écran rangé sous Plus marque Plus');
		$this->assertEquals('settings', $tokens['more']['row'], 'et son rang dans la feuille');

	}

	public function testNetwork(): void {

		$tokens = StructureCommunityUi::getBarTabs($this->getTabs([
			'home' => [],
			'members' => [],
			'learning' => [],
			'aid' => [],
			'profile' => [],
			'settings' => [],
			'sections' => [],
		]), 'home');

		$this->assertEquals(['home', 'members', 'learning', 'aid', 'more'], array_keys($tokens), 'sept rubriques : quatre jetons puis Plus');
		$this->assertEquals(['profile', 'settings', 'sections'], array_keys($tokens['more']['rows']), 'Plus porte les trois dernières');
		$this->assertEquals('', $tokens['home']['row'], 'une rubrique sans feuille ne marque aucun rang');

	}

	public function testEducation(): void {

		$tabs = $this->getTabs([
			'home' => [],
			'members' => [],
			'structures' => [],
			'schools' => [],
			'learning' => [],
			'settings' => [],
		]);

		$tokens = StructureCommunityUi::getBarTabs($tabs, 'schools');

		$this->assertEquals(['home', 'members', 'farms', 'learning', 'settings'], array_keys($tokens), 'six rubriques, dont deux réunies sous Fermes : cinq jetons, sans Plus');
		$this->assertEquals(['structures', 'schools'], array_keys($tokens['farms']['rows']), 'Fermes ouvre une feuille sur les fermes des étudiants et les fermes école');
		$this->assertEquals('/structures', $tokens['farms']['href'], 'Fermes mène aux fermes des étudiants');
		$this->assertEquals('icon-schools', $tokens['farms']['rows']['schools']['icon'], 'un rang de Fermes est une rubrique, qui garde son icône');
		$this->assertTrue($tokens['farms']['selected'], 'l\'écran des fermes école marque Fermes');
		$this->assertEquals('schools', $tokens['farms']['row'], 'et le rang des fermes école');

		$tokens = StructureCommunityUi::getBarTabs($this->getTabs([
			'home' => [],
			'members' => [],
			'schools' => [],
			'learning' => [],
		]), 'schools');

		$this->assertEquals(['home', 'members', 'schools', 'learning'], array_keys($tokens), 'sans promotions, pas de fermes des étudiants : les fermes école gardent leur jeton');

	}

	public function testFew(): void {

		$this->assertEquals([], StructureCommunityUi::getBarTabs([], ''), 'un adhérent sans rubrique n\'a pas de barre');

		$tokens = StructureCommunityUi::getBarTabs($this->getTabs([
			'amap-space' => [],
			'amap-referent-space' => ['list', 'referent'],
		]), 'amap-space');

		$this->assertEquals(['amap-space', 'amap-referent-space'], array_keys($tokens), 'deux rubriques, deux jetons, sans Plus');
		$this->assertTrue($tokens['amap-space']['selected'], 'la rubrique de l\'écran est marquée');
		$this->assertFalse($tokens['amap-referent-space']['selected'], 'l\'autre ne l\'est pas');

	}

	/**
	 * Des rubriques `[clé => [pages]]` dans la forme que les gabarits passent à `getBarTabs()`, chaque adresse
	 * et chaque icône nommée d'après sa clé pour que les assertions les reconnaissent.
	 */
	private function getTabs(array $rubrics): array {

		$tabs = [];

		foreach($rubrics as $key => $pages) {

			$tabs[$key] = [
				'href' => '/'.$key,
				'navigation' => '',
				'label' => 'Rubrique '.$key,
				'icon' => 'icon-'.$key,
				'pages' => [],
			];

			foreach($pages as $page) {
				$tabs[$key]['pages'][$page] = ['href' => '/'.$key.'/'.$page, 'navigation' => '', 'label' => 'Page '.$page];
			}

		}

		return $tabs;

	}

}
?>
