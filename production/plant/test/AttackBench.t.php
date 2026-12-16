<?php
namespace plant;

require_once __DIR__.'/../../../base/structure/test/AttackBenchFixture.php';

/**
 * Le banc d'attaque de `plant` (`structure\AttackBenchFixture`, qui dit ce que le banc joue et juge) : les routes
 * d'écriture d'une variété, celles de la notation comprises, contre une variété de F1 jouée par l'administrateur de F2
 * et par un lecteur qui n'est pas membre de F1. Les variétés vivent dans la base de la structure, que
 * `PlantFixtureTest` ouvre sur F1 et couvre de sa transaction.
 *
 * Le paquet entre au banc par la notation (chantier bibliotheque, L2) : les autres modules et les routes `->post()`
 * hors de la notation restent déclarés, jusqu'à l'entrée des paquets de production/ (L6 du chantier 15b).
 *
 * Lancement : dev/test package=plant file=AttackBench
 */
class AttackBenchTest extends PlantFixtureTest {

	use \structure\AttackBenchFixture;

	const PAGES = ['production/plant/page'];

	const MODULES = [
		Variety::class,
	];

	const UNCOVERED = [
		Plant::class => 'hors de la notation, que le banc juge seule : l\'espèce entre au banc avec les paquets de production/ en L6 du chantier 15b',
		Size::class => 'hors de la notation, que le banc juge seule : le calibre entre au banc avec les paquets de production/ en L6 du chantier 15b',
		Forecast::class => 'hors de la notation, que le banc juge seule : la prévision entre au banc avec les paquets de production/ en L6 du chantier 15b',
		\structure\Structure::class => 'les écrans de la structure lisent la structure désignée par l\'adresse, sans élément du paquet à fabriquer : ils entrent au banc avec les paquets de production/ en L6 du chantier 15b',
		\user\User::class => 'sa seule route, doUpdateSeedling, écrit une préférence de l\'utilisateur en ligne, sans élément d\'une structure à éprouver',
	];

	const ELEMENTS = [];

	const INPUTS = [];

	/** L'évaluation qui suit la clôture d'une série désigne ses variétés par `ids`. */
	const POSTS = [
		'plant/varietyRating:doRateCollection' => [Variety::class, 'ids'],
	];

	const ATTACK_A_ONLY = [];

	const EXCEPTIONS = [];

	const OUTSIDE = [
		'Routes `->post()` hors de la notation, rejouées par POSTS ou déclarées avec leur raison quand les paquets de production/ entreront au banc en L6 du chantier 15b' => [
			'plant/community:doUpdateSettings',
			'plant/community:query',
			'plant/forecast:doHide',
			'plant/forecast:doShow',
			'plant/forecast:doUpdateComposition',
			'plant/forecast:doUpdatePlant',
			'plant/forecast:doUpdatePrices',
			'plant/index:query',
			'plant/variety:query',
		],
	];

	const BREACHES = [];

	const UNJUDGED = [];

	/**
	 * F1 et F2 cultivent des légumes, que le décor ne leur donne pas : sans quoi la garde de la notation
	 * (`assertIntelligenceVegetable`) refuserait le témoin, et l'attaque (b) s'arrêterait avant la base de B, où
	 * l'identifiant de A ne désigne rien.
	 */
	public function setUp(): void {

		parent::setUp();

		$this->setUpAttackers();

		new \ReflectionProperty(\structure\Structure::class, 'cProduction')->setValue(NULL, [
			\structure\FixtureLib::F1 => new \Collection([new \structure\Production(['fqn' => 'maraichage'])]),
			\structure\FixtureLib::F2 => new \Collection([new \structure\Production(['fqn' => 'maraichage'])]),
		]);

	}

	public function tearDown(): void {

		new \ReflectionProperty(\structure\Structure::class, 'cProduction')->setValue(NULL, []);

		parent::tearDown();

	}

	public function testInventory(): void {
		$this->assertInventory();
	}

	public function testVariety(): void {
		$this->attackModule(Variety::class);
	}

	public function testPosts(): void {
		$this->attackPosts();
	}

	protected function createElement(string $element): \Element {

		return match($element) {
			Variety::class => $this->createVariety(),
		};

	}

}
?>
