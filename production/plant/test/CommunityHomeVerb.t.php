<?php
namespace plant;

/**
 * L'accueil de la bibliothèque s'ouvre sur ce que les fermes récoltent, puis sur le dernier verbe que
 * la personne a choisi dans son menu, retenu sur sa ligne de membre et sur la sienne seulement.
 *
 * Le contrat est celui de l'adresse : le test joue la route et lit ce qu'elle remet à la vue, puis la
 * ligne de membre. Tout s'écrit dans la transaction de la méthode.
 *
 * Lancement : dev/test package=plant file=CommunityHomeVerb
 */
class CommunityHomeVerbTest extends \dev\TransactionTest {

	private const OTHER = 'decor.f1.planning@example.org';

	protected function getTransactionModel(): \ModuleModel {
		return \structure\Member::model();
	}

	public function setUp(): void {

		parent::setUp();

		// Le décor n'a aucune production, et la bibliothèque ne sert que le maraîchage et le légume de plein champ
		// (Structure::acceptIntelligenceCropPlan()). Posée dans la mémoïsation de Structure::productions() et non en
		// base, la production n'atteint pas le cache Redis des productions, qui survivrait à la transaction.
		new \ReflectionProperty(\structure\Structure::class, 'cProduction')->setValue(NULL, [\structure\FixtureLib::F1 => new \Collection([new \structure\Production(['fqn' => 'maraichage'])])]);

		// Le consentement s'écrit sans build() : il se donne par son propre formulaire, et c'est ce qu'il ouvre que le test éprouve.
		\structure\Structure::model()->update(new \structure\Structure(['id' => \structure\FixtureLib::F1]), ['consentData' => TRUE]);

		// Le verbe s'écrit sans build(), qui n'aurait vérifié que l'appartenance à l'enum, acquise pour la valeur par défaut du schéma : chaque membre de F1 en repart, quelle que soit la dernière recette jouée sous ce compte.
		\structure\Member::model()
			->whereStructure(\structure\FixtureLib::F1)
			->update(['viewCommunityHome' => new \structure\MemberModel()->getDefaultValue('viewCommunityHome')]);

	}

	public function tearDown(): void {

		new \ReflectionProperty(\structure\Structure::class, 'cProduction')->setValue(NULL, []);

		parent::tearDown();

	}

	private function playHome(array $get): \stdClass {
		return $this->play('GET', \Route::getCompatiblePages('ferme/'.\structure\FixtureLib::F1.'/bibliotheque', method: 'GET'), ['id' => (string)\structure\FixtureLib::F1] + $get);
	}

	/**
	 * Les suggestions de la recherche, qui reçoivent les filtres de l'accueil pour bâtir leurs liens.
	 */
	private function playQuery(array $post): \stdClass {
		return $this->play('POST', [['plant/community', 'query', [], NULL]], ['structure' => (string)\structure\FixtureLib::F1, 'query' => 'carotte'] + $post);
	}

	private function play(string $requestMethod, array $pages, array $input): \stdClass {

		$eUser = \user\User::model()
			->select(\user\User::getSelection())
			->whereEmail(\structure\FixtureLib::AUTHOR)
			->get();

		\user\ConnectionLib::setOnline($eUser);
		\structure\MemberLib::clearCache();

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$method = new \ReflectionProperty(\Route::class, 'requestMethod');
		$methodBefore = $method->getValue();
		$method->setValue(NULL, $requestMethod);

		$getBefore = $_GET;
		$postBefore = $_POST;
		$requestBefore = $_REQUEST;

		if($requestMethod === 'GET') {
			$_GET = $input;
		} else {
			$_POST = $input;
		}

		$_REQUEST = $input;

		$data = new \stdClass();
		$data->eUserOnline = $eUser;

		try {
			\Page::execute($pages, $data);
			$this->assertFail('la page n\'a levé aucune action');
		} catch(\ViewAction) {
		} finally {
			$_GET = $getBefore;
			$_POST = $postBefore;
			$_REQUEST = $requestBefore;
			$method->setValue(NULL, $methodBefore);
			\user\ConnectionLib::setOnline(new \user\User());
			\structure\MemberLib::clearCache();
		}

		return $data;

	}

	private function getVerb(string $email): string {

		$eUser = \user\User::model()->select('id')->whereEmail($email)->get();

		return \structure\Member::model()
			->select(['viewCommunityHome'])
			->whereUser($eUser)
			->whereStructure(\structure\FixtureLib::F1)
			->get()['viewCommunityHome'];

	}

	public function testHarvestWithoutChoice(): void {

		$this->assertEquals(1, $this->playHome([])->filters['harvest']);
		$this->assertEquals(\structure\Member::HARVESTING, $this->getVerb(\structure\FixtureLib::AUTHOR), 'une visite sans choix n\'écrit rien');

	}

	public function testChoiceIsKeptForTheNextVisit(): void {

		$this->assertEquals(0, $this->playHome(['harvest' => '0'])->filters['harvest'], 'implantent, choisi dans le menu');
		$this->assertEquals(\structure\Member::PLANTING, $this->getVerb(\structure\FixtureLib::AUTHOR));

		$this->assertEquals(NULL, $this->playHome(['month' => '4'])->filters['harvest'], 'la visite suivante reprend implantent');

		$this->assertEquals(1, $this->playHome(['harvest' => '1'])->filters['harvest'], 'récoltent, choisi de nouveau');
		$this->assertEquals(\structure\Member::HARVESTING, $this->getVerb(\structure\FixtureLib::AUTHOR));
		$this->assertEquals(1, $this->playHome([])->filters['harvest']);

	}

	/**
	 * « implantent » choisi, puis « récoltent » dans un autre onglet : les liens de période de la première page
	 * gardent son verbe, au lieu de rouvrir sur celui que le membre a retenu entre-temps.
	 */
	public function testPeriodLinksKeepPlanting(): void {

		$filters = $this->playHome(['harvest' => '0'])->filters;

		$this->playHome(['harvest' => '1']);

		$eStructure = new \structure\Structure(['id' => \structure\FixtureLib::F1]);

		foreach([['month' => 4], ['month' => NULL]] as $period) {

			parse_str((string)parse_url(CommunityUi::urlHome($eStructure, $period + $filters), PHP_URL_QUERY), $query);

			$this->assertEquals(0, $this->playHome($query)->filters['harvest'], ($period['month'] === NULL) ? 'le lien de l\'année garde implantent' : 'le lien d\'un mois garde implantent');

		}

	}

	public function testSuggestionsKeepPlanting(): void {

		$this->assertEquals(0, $this->playQuery(['harvest' => '0'])->filters['harvest'], 'la recherche garde implantent');
		$this->assertEquals(1, $this->playQuery(['harvest' => '1'])->filters['harvest']);
		$this->assertEquals(NULL, $this->playQuery([])->filters['harvest']);

	}

	public function testChoiceStaysWithItsMember(): void {

		$this->playHome(['harvest' => '0']);

		$this->assertEquals(\structure\Member::PLANTING, $this->getVerb(\structure\FixtureLib::AUTHOR));
		$this->assertEquals(\structure\Member::HARVESTING, $this->getVerb(self::OTHER), 'l\'autre membre de la structure garde le défaut');

	}

	public function testSeriesCreationOpensOnPlanting(): void {

		$season = (int)\Clock::format('Y');

		$this->assertEquals(NULL, $this->playHome(['month' => '4', 'seasonCreate' => (string)$season])->filters['harvest'], 'la création d\'une série cherche ce qu\'on implante');
		$this->assertEquals(\structure\Member::HARVESTING, $this->getVerb(\structure\FixtureLib::AUTHOR), 'sans choix du menu, rien ne s\'écrit');

	}

	public function testUnknownValueIsNotAChoice(): void {

		$this->assertEquals(1, $this->playHome(['harvest' => '2'])->filters['harvest']);
		$this->assertEquals(\structure\Member::HARVESTING, $this->getVerb(\structure\FixtureLib::AUTHOR));

	}

}
