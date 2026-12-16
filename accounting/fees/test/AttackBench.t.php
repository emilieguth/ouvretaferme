<?php
namespace fees;

require_once __DIR__.'/../../../base/structure/test/AttackBenchFixture.php';

/**
 * Le banc d'attaque du relevé des honoraires (`structure\AttackBenchFixture`, qui dit ce que le banc joue et juge) : ses
 * gestes sont tous des routes `->post()`, sans geste de `ModulePage` à rejouer, chacune rejouée par `POSTS` contre un
 * élément de F1 par l'administrateur de F2 et par un lecteur qui n'est pas membre de F1.
 *
 * Chaque geste porte sur la déclaration d'une année (`year`) de la structure postée. Ceux qui désignent en plus un tiers
 * ou une écriture se rejouent sur un tiers ou une écriture de F1 ; ceux qui ne désignent que l'année se rejouent sur F1
 * elle-même, avec `structure` à F1 seulement. Leurs écritures vivent hors de la ligne de l'élément, dans les tables du
 * relevé, que l'empreinte relit (`getTrace()`).
 *
 * Lancement : dev/test package=fees file=AttackBench
 */
class AttackBenchTest extends \account\AccountingTest {

	use \structure\AttackBenchFixture;

	const PAGES = ['accounting/fees/page'];

	const MODULES = [];

	const UNCOVERED = [];

	const ELEMENTS = [];

	/** L'année du relevé, que chaque geste poste, et ce que le témoin poste de plus pour passer les contrôles. */
	const INPUTS = [
		'fees/fees:/fees/doUpdateDsn' => ['year' => self::YEAR, 'dsn' => '1'],
		'fees/fees:/fees/doUpdateAmount' => ['year' => self::YEAR, 'property' => 'nature', 'computedGroup' => Amount::H, 'nature' => Amount::H],
		'fees/fees:/fees/doAssign' => ['year' => self::YEAR, 'thirdParty' => \thirdParty\ThirdParty::class],
		'fees/fees:/fees/doUnassign' => ['year' => self::YEAR],
		'fees/fees:/fees/doDeclare' => ['year' => self::YEAR],
		'fees/fees:/fees/doReopen' => ['year' => self::YEAR],
		'fees/fees:/fees/doCompleteFromDirectory' => ['year' => self::YEAR],
		'fees/fees:/fees/assign' => ['year' => self::YEAR],
	];

	/** Les routes `->post()` rejouées, route => [élément, champ qui le désigne]. */
	const POSTS = [
		'fees/fees:/fees/doUpdateDsn' => [\thirdParty\ThirdParty::class, 'thirdParty'],
		'fees/fees:/fees/doUpdateAmount' => [\thirdParty\ThirdParty::class, 'thirdParty'],
		'fees/fees:/fees/doAssign' => ['operationAssignable', 'operation'],
		'fees/fees:/fees/doUnassign' => [\journal\Operation::class, 'operation'],
		'fees/fees:/fees/doDeclare' => [\structure\Structure::class, 'structure'],
		'fees/fees:/fees/doReopen' => ['structureDeclared', 'structure'],
		'fees/fees:/fees/doCompleteFromDirectory' => [\structure\Structure::class, 'structure'],
	];

	const ATTACK_A_ONLY = [
		'fees/fees:/fees/doDeclare' => 'La déclaration de l\'année se lit sur la structure postée, sans champ qui la désigne : sous F2, la route vise la déclaration de B',
		'fees/fees:/fees/doReopen' => 'La déclaration de l\'année se lit sur la structure postée, sans champ qui la désigne : sous F2, la route vise la déclaration de B',
		'fees/fees:/fees/doCompleteFromDirectory' => 'Les bénéficiaires de l\'année se lisent sur la structure postée, sans champ qui les désigne : sous F2, la route complète les tiers de B',
		'fees/fees:/declaration-des-honoraires' => 'la page ne désigne que la structure postée, le relevé d\'une année de la structure postée, borné par la garde du constructeur (canObserveAccounting) : sous F2, B lirait la sienne, ce qu\'il a le droit de faire',
	];

	const EXCEPTIONS = [];

	const OUTSIDE = [];

	const BREACHES = [];

	const UNJUDGED = [];

	/** Une année que le relevé couvre (`DeclarationLib::getYears()`). */
	const YEAR = 2025;

	protected static function replaysReads(): bool {
		return TRUE;
	}

	/** La route `->get()` rejouée : le panneau qui affecte une écriture sans bénéficiaire à un tiers. */
	protected static function getGetRoutes(): array {
		return [
			'fees/fees:/fees/assign' => ['operationAssignable', 'operation'],
			// Les pages de la structure postée, rejouées sur F1 elle-même (ATTACK_A_ONLY)
			'fees/fees:/declaration-des-honoraires' => [\structure\Structure::class, 'structure'],
		];
	}

	/** L'annuaire ne s'appelle pas pour de vrai : le témoin complèterait sinon des fiches par le service de l'État. */
	public function setUp(): void {

		parent::setUp();

		\thirdParty\ThirdPartyLib::$directoryOpen = fn() => FALSE;

		$this->setUpAttackers();

	}

	public function tearDown(): void {

		\thirdParty\ThirdPartyLib::$directoryOpen = NULL;

		parent::tearDown();

	}

	public function testInventory(): void {
		$this->assertInventory();
	}

	public function testPosts(): void {
		$this->attackPosts();
	}

	protected function createElement(string $element): \Element {

		return match($element) {
			\thirdParty\ThirdParty::class => $this->createThirdParty(),
			\journal\Operation::class => $this->createOperation(),
			'operationAssignable' => $this->createOperationAssignable(),
			\structure\Structure::class => $this->eStructure,
			'structureDeclared' => $this->createDeclared(),
		};

	}

	/** Le bénéficiaire que `doAssign` poste avec l'écriture : un tiers neuf de F1. */
	protected function getInput(string $name, mixed $value): mixed {

		if($value === \thirdParty\ThirdParty::class) {
			return $this->createThirdParty()['id'];
		}

		return $value;

	}

	/**
	 * Sous F2, `doAssign` relit l'écriture et le tiers dans la base de B (`Assignment::properties()`) : un identifiant de
	 * A y est inconnu, et le refus vient en échec de saisie plutôt qu'en `NotExistsAction`.
	 */
	protected function isRefusedResponse(\Throwable $thrown): bool {

		return (
			$thrown instanceof \FailAction and
			$thrown->getFailWatch()->has('Assignment::operation.unknown')
		);

	}

	/** Les tables du relevé de F1, que les gestes écrivent sans toucher au tiers ni à l'écriture désignés. */
	protected function getTrace(\Element $eElement): array {

		return [
			Declaration::model()->select(['id', 'year', 'status'])->getCollection()->getArrayCopy(),
			Beneficiary::model()->select(['id', 'thirdParty', 'dsn'])->getCollection()->getArrayCopy(),
			Amount::model()->select(['id', 'beneficiary', 'computedGroup', 'nature', 'amountDeclared'])->getCollection()->getArrayCopy(),
			Assignment::model()->select(['id', 'declaration', 'operation', 'thirdParty'])->getCollection()->getArrayCopy(),
			History::model()->count(),
		];

	}

	private function createThirdParty(): \thirdParty\ThirdParty {

		$eThirdParty = new \thirdParty\ThirdParty();

		$fw = new \FailWatch();
		$eThirdParty->build(['name'], ['name' => 'Tiers du banc '.uniqid()]);
		$this->assertTrue($fw->ok(), json_encode($fw->get()));

		\thirdParty\ThirdPartyLib::create($eThirdParty);

		return $eThirdParty;

	}

	private function createOperation(): \journal\Operation {

		return \journal\OperationLib::createFromValues([
			'financialYear' => $this->findFinancialYearByYear('2026')['id'],
			'date' => '2026-08-07',
			'accountNumber' => '6226',
			'accountLabel' => \account\AccountLabelLib::pad('6226'),
			'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
			'hash' => \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE),
			'description' => 'Honoraires du banc',
			'type' => \journal\Operation::DEBIT,
			'amount' => 120.0,
		]);

	}

	/**
	 * Une charge sans tiers de l'année du relevé, réglée par la banque dans la même pièce, dans l'exercice clos de F1 qui
	 * couvre l'année : le relevé la compte parmi les écritures sans bénéficiaire, qui ne se modifient plus, celles que
	 * `doAssign` affecte (`DeclarationLib::getAssignable()`). Hors `OperationLib` et hors `build()` : un exercice clos
	 * refuse toute écriture, et le relevé ne lit que le compte, la date, le montant et la pièce.
	 */
	private function createOperationAssignable(): \journal\Operation {

		$eFinancialYear = $this->findFinancialYearByYear((string)self::YEAR);
		$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);

		$eOperation = $this->insertLine($eFinancialYear, $hash, '6226', \journal\Operation::DEBIT);
		$this->insertLine($eFinancialYear, $hash, '512', \journal\Operation::CREDIT);

		return $eOperation;

	}

	private function insertLine(\financialYear\FinancialYear $eFinancialYear, string $hash, string $accountNumber, string $type): \journal\Operation {

		$eOperation = new \journal\Operation([
			'hash' => $hash,
			'financialYear' => $eFinancialYear,
			'accountNumber' => $accountNumber,
			'accountLabel' => \account\AccountLabelLib::pad($accountNumber),
			'thirdParty' => NULL,
			'date' => self::YEAR.'-08-07',
			'description' => 'Honoraires du banc',
			'amount' => 120.0,
			'type' => $type,
			'isOpening' => FALSE,
		]);

		$eOperation['occurredAt'] ??= $eOperation['date'];
		\journal\Operation::model()->insert($eOperation);

		return $eOperation;

	}

	/** F1, dont la déclaration de l'année est déposée : l'état où `doReopen` s'offre au témoin. */
	private function createDeclared(): \structure\Structure {

		// Le témoin d'une route jouée avant a pu ouvrir la déclaration de l'année, unique par année
		$eDeclaration = DeclarationLib::getByYear(self::YEAR);

		// Sans build() : une déclaration ne passe déposée que par DeclarationLib::declare(), qui exige un relevé complet
		// que le décor de F1 ne pose pas ; la réouverture ne relit que l'année et le statut
		if($eDeclaration->empty()) {
			DeclarationLib::create(new Declaration(['year' => self::YEAR, 'status' => Declaration::DECLARED]));
		} else {
			$eDeclaration['status'] = Declaration::DECLARED;
			DeclarationLib::update($eDeclaration, ['status']);
		}

		return $this->eStructure;

	}

}
?>
