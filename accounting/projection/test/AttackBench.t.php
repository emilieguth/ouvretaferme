<?php
namespace projection;

require_once __DIR__.'/../../../base/structure/test/AttackBenchFixture.php';

/**
 * Le banc d'attaque du prévisionnel (`structure\AttackBenchFixture`, qui dit ce que le banc joue et juge) : chaque
 * route d'écriture ou de lecture de `projection` qui désigne un élément, contre un élément de F1 joué par
 * l'administrateur de F2 et par un lecteur qui n'est pas membre de F1.
 *
 * Les lignes et les hypothèses de TVA d'un prévisionnel se désignent par sa période (`start`) sur la structure postée,
 * sans identifiant : ces routes se rejouent par `POSTS` sur F1 elle-même, avec `structure` à F1 seulement, et
 * l'empreinte relit les prévisionnels de F1 et leurs lignes (`getTrace()`).
 *
 * Lancement : dev/test package=projection file=AttackBench
 */
class AttackBenchTest extends ProjectionFixtureTest {

	use \structure\AttackBenchFixture;

	const PAGES = ['accounting/projection/page'];

	const MODULES = [
		ProjectionInvestment::class,
	];

	const UNCOVERED = [];

	const ELEMENTS = [];

	/**
	 * Le panneau poste l'investissement entier, que `build()` relit. Les routes du prévisionnel désignent la période de
	 * 2026 (`START`) par son mois, `AAAA-MM` (`ProjectionLib::findPeriodStart()`).
	 */
	const INPUTS = [
		'projection/investment:doUpdate' => ['name' => 'Tracteur du banc', 'amount' => '1000', 'month' => '3', 'vatRate' => '20'],
		'projection/projection:doUpdateLine' => ['start' => '2026-01', 'line' => ProjectionLine::SALES, 'amount' => '1000', 'variationPercent' => '', 'comment' => ''],
		'projection/projection:doResetLine' => ['start' => '2026-01', 'line' => ProjectionLine::SALES],
		'projection/projection:doUpdateVat' => ['start' => '2026-01', 'panel' => 'system', 'vatSystem' => Projection::REEL_SIMPLIFIE, 'vatFrequency' => Projection::ANNUALLY],
		'projection/projection:doResetVat' => ['start' => '2026-01', 'panel' => 'system'],
	];

	/** Les routes `->post()` rejouées, route => [élément, champ qui le désigne]. */
	const POSTS = [
		'projection/projection:doUpdateLine' => [\structure\Structure::class, 'structure'],
		'projection/projection:doResetLine' => ['structureLineEntered', 'structure'],
		'projection/projection:doUpdateVat' => [\structure\Structure::class, 'structure'],
		'projection/projection:doResetVat' => [\structure\Structure::class, 'structure'],
	];

	const ATTACK_A_ONLY = [
		'projection/projection:doUpdateLine' => 'Le prévisionnel se lit par sa période sur la structure postée, sans identifiant : sous F2, la route vise celui de B',
		'projection/projection:doResetLine' => 'Le prévisionnel se lit par sa période sur la structure postée, sans identifiant : sous F2, la route vise celui de B',
		'projection/projection:doUpdateVat' => 'Le prévisionnel se lit par sa période sur la structure postée, sans identifiant : sous F2, la route vise celui de B',
		'projection/projection:doResetVat' => 'Le prévisionnel se lit par sa période sur la structure postée, sans identifiant : sous F2, la route vise celui de B',
		'projection/projection:/@/previsionnel-financier' => 'la page ne désigne que la structure postée, le prévisionnel d\'une période de la structure ouverte, cherché par sa date de début, borné dans la route (validate(\'canRead\') du prévisionnel) : sous F2, B lirait la sienne, ce qu\'il a le droit de faire',
	];

	const EXCEPTIONS = [];

	const OUTSIDE = [];

	const BREACHES = [];

	const UNJUDGED = [];

	protected static function replaysReads(): bool {
		return TRUE;
	}

	/** Les routes `->get()` rejouées : les pages de la structure postée, sur F1 elle-même (`ATTACK_A_ONLY`). */
	protected static function getGetRoutes(): array {
		return [
			'projection/projection:/@/previsionnel-financier' => [\structure\Structure::class, 'structure'],
		];
	}

	/** La période de 2026 est celle qui contient le jour figé : ses investissements s'écrivent. */
	public function setUp(): void {

		parent::setUp();

		$this->today();

		$this->setUpAttackers();

	}

	public function testInventory(): void {
		$this->assertInventory();
	}

	public function testProjectionInvestment(): void {
		$this->attackModule(ProjectionInvestment::class);
	}

	public function testPosts(): void {
		$this->attackPosts();
	}

	protected function createElement(string $element): \Element {

		return match($element) {
			ProjectionInvestment::class => $this->createProjectionInvestment(),
			\structure\Structure::class => $this->eStructure,
			'structureLineEntered' => $this->createLineEntered(),
		};

	}

	/** Les prévisionnels de F1 et leurs lignes, que les routes désignées par leur période écrivent. */
	protected function getTrace(\Element $eElement): array {

		if(($eElement instanceof \structure\Structure) === FALSE) {
			return [];
		}

		return [
			Projection::model()->select(Projection::model()->getProperties())->getCollection()->getArrayCopy(),
			ProjectionLine::model()->select(ProjectionLine::model()->getProperties())->getCollection()->getArrayCopy(),
		];

	}

	/** F1, dont la ligne des ventes de la période est saisie : l'état où `doResetLine` s'offre au témoin. */
	private function createLineEntered(): \structure\Structure {

		$eProjection = $this->prepare();
		$eProjectionLine = ProjectionLib::getProjectionLine($eProjection, ProjectionLine::SALES);

		$fw = new \FailWatch();
		$eProjectionLine->build(['amount', 'variationPercent', 'comment'], ['amount' => '2000', 'variationPercent' => '', 'comment' => '']);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		ProjectionLib::prepareLine($eProjection, $eProjectionLine, $eProjectionLine['sources']);
		ProjectionLineLib::save($eProjectionLine, ['amount', 'variationPercent', 'comment']);

		return $this->eStructure;

	}

	private function createProjectionInvestment(): ProjectionInvestment {

		$eProjectionInvestment = ProjectionInvestmentLib::getNew($this->prepare());

		$fw = new \FailWatch();
		$eProjectionInvestment->build(ProjectionInvestmentLib::getPropertiesCreate()($eProjectionInvestment), ['name' => 'Investissement du banc', 'amount' => '5000', 'month' => '2', 'vatRate' => '20']);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		ProjectionInvestmentLib::create($eProjectionInvestment);

		return $eProjectionInvestment;

	}

}
?>
