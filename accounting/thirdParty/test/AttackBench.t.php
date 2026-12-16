<?php
namespace thirdParty;

require_once __DIR__.'/../../../base/structure/test/AttackBenchFixture.php';
require_once __DIR__.'/../../../base/structure/test/AttackBenchSecondFixture.php';

/**
 * Le banc d'attaque des tiers (`structure\AttackBenchFixture`, qui dit ce que le banc joue et juge) : chaque route
 * d'écriture ou de lecture de `thirdParty` qui désigne un élément, contre un élément de F1 joué par l'administrateur de
 * F2 et par un lecteur qui n'est pas membre de F1.
 *
 * Lancement : dev/test package=thirdParty file=AttackBench
 */
class AttackBenchTest extends \account\AccountingTest {

	use \structure\AttackBenchFixture;
	use \structure\AttackBenchSecondFixture;

	const PAGES = ['accounting/thirdParty/page'];

	const MODULES = [
		ThirdParty::class,
	];

	const UNCOVERED = [];

	/** Une adresse électronique ne s'ajoute qu'à un tiers dont on connaît le pays et le SIREN (`acceptAddAddress()`). */
	const ELEMENTS = [
		'thirdParty/index:doCreateAddress' => 'thirdPartyIdentified',
	];

	/** Une adresse au format refusé : le témoin passe les contrôles et l'action échoue avant d'interroger l'annuaire. */
	const INPUTS = [
		'thirdParty/index:doCreateAddress' => ['electronicAddress' => 'adresse-du-banc'],
	];

	/**
	 * Les routes `->post()` rejouées, route => [élément, champ qui le désigne] : la recherche de tiers ouverte depuis un
	 * justificatif, qui le lit puis valide `canRead`. Elle lit aussi `pattern` et `cashflowId`, sans garde, dans la base
	 * de la structure postée, celle de B en (b), où ceux de A ne sont pas. L'import de tiers depuis un fichier CSV, et la
	 * création des tiers qu'il a lus, se font dans la structure postée.
	 */
	const POSTS = [
		'thirdParty/index:query' => [\proof\Proof::class, 'proof'],
		'thirdParty/csv:doImportThirdParties' => [\structure\Structure::class, 'structure'],
		'thirdParty/csv:doCreateThirdParties' => [\structure\Structure::class, 'structure'],
	];

	/**
	 * Un tiers se crée dans la structure postée : avec `structure` à B, B crée chez lui.
	 * Des pages de lecture de la structure postée y figurent aussi : avec `structure` à B, B lirait la sienne.
	 */
	const ATTACK_A_ONLY = [
		'thirdParty/csv:doImportThirdParties' => 'l\'import se fait dans la structure postée, que la garde du constructeur borne (canManageAccounting)',
		'thirdParty/csv:doCreateThirdParties' => 'les tiers se créent dans la structure postée, que la garde du constructeur borne (canManageAccounting)',
		'thirdParty/index:doCreate' => 'le tiers se crée dans la structure postée, que canCreate borne',
		'thirdParty/index:index' => 'la page ne désigne que la structure postée, la liste des tiers de la structure ouverte, bornée par la garde du constructeur (canObserveAccounting) : sous F2, B lirait la sienne, ce qu\'il a le droit de faire',
		'thirdParty/csv:importThirdParties' => 'la page ne désigne que la structure postée, le fichier de tiers déposé par la structure ouverte, qu\'un reset dans l\'adresse efface, bornés à elle par la garde du constructeur (canManageAccounting) : sous F2, B lirait la sienne, ce qu\'il a le droit de faire',
	];

	const EXCEPTIONS = [];

	const OUTSIDE = [
		'Lecture servie en POST qui ne désigne aucun élément (recherche de tiers par leur nom, professions proposées pour un code NAF) : elle ne lit que les tiers de la structure postée, bornée par la garde du constructeur (canObserveAccounting)' => [
			'thirdParty/index:omnibox',
			'thirdParty/index:professionSuggestions',
		],
	];

	const BREACHES = [];

	const UNJUDGED = [];

	protected static function replaysReads(): bool {
		return TRUE;
	}

	/** Les routes `->get()` rejouées : les pages de la structure postée, sur F1 elle-même (`ATTACK_A_ONLY`). */
	protected static function getGetRoutes(): array {
		return [
			'thirdParty/index:index' => [\structure\Structure::class, 'structure'],
			'thirdParty/csv:importThirdParties' => [\structure\Structure::class, 'structure'],
		];
	}

	/** La création d'un tiers, dans la structure postée. */
	protected static function getCreateRoutes(): array {
		return [
			'thirdParty/index:doCreate' => [\structure\Structure::class, 'structure'],
		];
	}

	public function setUp(): void {

		parent::setUp();

		$this->setUpAttackers();

	}

	public function testInventory(): void {
		$this->assertInventory();
	}

	public function testThirdParty(): void {
		$this->attackModule(ThirdParty::class);
	}

	public function testPosts(): void {
		$this->attackPosts();
	}

	protected static function getSecondElements(): array {
		return [
			'thirdParty/index:doCreate' => ['user' => 'ThirdParty::user.member'],
			'thirdParty/index:doUpdate' => ['user' => 'ThirdParty::user.member'],
			'thirdParty/index:/@module/thirdParty/ThirdParty/doQuick' => ['user' => 'ThirdParty::user.member'],
		];
	}

	/**
	 * Le tiers se relie à un membre de l'équipe de la structure ouverte : l'administrateur de F2, ou une personne de F1
	 * que B ne compte pas dans son équipe, une par route : une personne que la borne aurait laissé relier chez B en
	 * refuserait une autre par l'étape `duplicate`, et la route suivante ne dirait plus rien de la sienne.
	 */
	protected function createSecondInput(string $key, string $field): array {

		$eUser = $this->getMemberUser(match($key) {
			'thirdParty/index:doCreate' => 'decor.f1.planning@example.org',
			'thirdParty/index:doUpdate' => 'decor.f1.comptable@example.org',
			'thirdParty/index:/@module/thirdParty/ThirdParty/doQuick' => 'decor.f1.observateur@example.org',
		});

		return match($key) {
			'thirdParty/index:doCreate' => ['name' => 'Tiers du banc '.uniqid(), 'user' => $eUser],
			'thirdParty/index:doUpdate' => ['id' => $this->createThirdParty(), 'name' => 'Tiers du banc '.uniqid(), 'user' => $eUser],
			'thirdParty/index:/@module/thirdParty/ThirdParty/doQuick' => ['id' => $this->createThirdParty(), 'property' => 'user', 'user' => $eUser],
		};

	}

	/** Les tiers de B reliés à la personne. */
	protected function getSecondTrace(string $key, string $field, \Element $eElement): array {
		return [ThirdParty::model()->whereUser($eElement)->count()];
	}

	/**
	 * Une personne ne se relie qu'à un tiers de la structure (étape `duplicate`) : celui de F2 que la base de dev aurait
	 * déjà relié à son administrateur le quitte, dans la transaction.
	 */
	private function getMemberUser(string $emailA): \user\User {

		if($this->eStructure['id'] === \structure\FixtureLib::F1) {
			return \user\UserLib::getByEmail($emailA);
		}

		$eUser = \user\UserLib::getByEmail('decor.f2.admin@example.org');

		ThirdParty::model()
			->whereUser($eUser)
			->update(['user' => NULL]);

		return $eUser;

	}

	protected function createElement(string $element): \Element {

		return match($element) {
			ThirdParty::class => $this->createThirdParty(),
			'thirdPartyIdentified' => $this->createThirdParty(['country' => \user\UserSetting::FR, 'siren' => '000000034']),
			\proof\Proof::class => $this->createProof(),
			\structure\Structure::class => \structure\StructureLib::getById(\structure\FixtureLib::F1),
		};

	}

	/** Un justificatif de F1 déposé par l'administrateur de F1 : un PDF se reconnaît à ses octets. */
	private function createProof(): \proof\Proof {

		$eUserOnline = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline(\user\UserLib::getByEmail('decor.f1.admin@example.org'));

		try {

			$fw = new \FailWatch();

			$eFile = new \proof\File();
			$eFile->build(['content'], ['content' => '%PDF-1.4'."\n".'% justificatif du banc '.bin2hex(random_bytes(16))."\n".'%%EOF']);

			$eProof = new \proof\Proof();
			$eProof->build(['fileName'], ['fileName' => 'banc.pdf']);

			$this->assertTrue($fw->ok(), json_encode($fw->get()));

			\proof\ProofLib::create($eProof, $eFile);

			return $eProof;

		} finally {
			\user\ConnectionLib::setOnline($eUserOnline);
		}

	}

	private function createThirdParty(array $input = []): ThirdParty {

		$eThirdParty = new ThirdParty();

		$fw = new \FailWatch();
		$eThirdParty->build(['name', ...array_keys($input)], ['name' => 'Tiers du banc '.uniqid()] + $input);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		ThirdPartyLib::create($eThirdParty);

		return $eThirdParty;

	}

}
?>
