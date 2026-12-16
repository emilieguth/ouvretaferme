<?php
namespace overview;

require_once __DIR__.'/../../../base/structure/test/AttackBenchFixture.php';

/**
 * Le banc d'attaque des états de synthèse (`structure\AttackBenchFixture`, qui dit ce que le banc joue et juge). Ce
 * paquet n'a aucune route posée par un geste d'écriture de `ModulePage` : ses pages sont des `Page` nues, et aucun
 * module n'y est rejoué. Le banc tient l'inventaire, pour qu'une route d'élément ou un `->post()` neufs ne passent pas
 * sans être déclarés, et rejoue les deux routes du dossier comptable par `POSTS`.
 *
 * Lancement : dev/test package=overview file=AttackBench
 */
class AttackBenchTest extends \account\AccountingTest {

	use \structure\AttackBenchFixture;

	const PAGES = ['accounting/overview/page'];

	const MODULES = [];

	const UNCOVERED = [];

	const ELEMENTS = [];

	/** Le poste du bilan dont le panneau s'ouvre : la trésorerie, que le banc remplit sur l'exercice du témoin. */
	const INPUTS = [
		'overview/balanceSheet:/@/etats-financiers/bilan:poste' => ['side' => BalanceSheetModelLib::ASSETS, 'post' => 'cash'],
	];

	/**
	 * Le dossier comptable se lit sur l'exercice ouvert de la structure postée (`StructureLib::loadAccounting()`) :
	 * aucun identifiant posté ne le désigne, la structure le désigne.
	 */
	const POSTS = [
		'overview/index:doAccountingFile' => [\structure\Structure::class, 'structure'],
		'overview/index:doDeleteAccountingFile' => ['structureWithAccountingFile', 'structure'],
	];

	const ATTACK_A_ONLY = [
		'overview/index:doAccountingFile' => 'le dossier se lit sur l\'exercice de la structure postée, que canManageAccounting borne',
		'overview/index:doDeleteAccountingFile' => 'le dossier se lit sur l\'exercice de la structure postée, que canManageAccounting borne',
		'overview/index:/@/etats-financiers/' => 'l\'exercice comparé se lit dans la base de la structure postée, où B lirait légitimement l\'exercice de même numéro de F2',
		'overview/index:/@/etats-financiers/{view}' => 'l\'exercice comparé se lit dans la base de la structure postée, où B lirait légitimement l\'exercice de même numéro de F2',
		'overview/analysis:/@/analyses/comptabilite' => 'l\'exercice comparé se lit dans la base de la structure postée, où B lirait légitimement l\'exercice de même numéro de F2',
		'overview/analysis:/@/analyses/comptabilite/{view}' => 'l\'exercice comparé se lit dans la base de la structure postée, où B lirait légitimement l\'exercice de même numéro de F2',
		'overview/balanceSheet:/@/etats-financiers/bilan:poste' => 'l\'exercice comparé se lit dans la base de la structure postée, où B lirait légitimement l\'exercice de même numéro de F2',
		'overview/firstMicro:/@/etats-financiers/exercice:creances' => 'la page ne désigne que la structure postée, les créances de l\'exercice ouvert de la structure, cherché parmi les siens (loadFinancialYear()), bornées par la garde du constructeur (canAnalyzeAccounting) : sous F2, B lirait la sienne, ce qu\'il a le droit de faire',
		'overview/threshold:/@/etats-financiers/exercice:seuils' => 'la page ne désigne que la structure postée, les seuils de l\'exercice ouvert de la structure, cherché parmi les siens (loadFinancialYear()), bornés par la garde du constructeur (canAnalyzeAccounting) : sous F2, B lirait la sienne, ce qu\'il a le droit de faire',
		'overview/index:downloadAccountingFile' => 'la page ne désigne que la structure postée, le dossier comptable de l\'exercice ouvert de la structure, cherché parmi les siens (loadFinancialYear()), borné par la garde du constructeur (canAnalyzeAccounting) : sous F2, B lirait la sienne, ce qu\'il a le droit de faire',
	];

	const EXCEPTIONS = [];

	const OUTSIDE = [];

	const BREACHES = [];

	const UNJUDGED = [
		'overview/firstMicro:/@/etats-financiers/exercice:creances' => 'le témoin y est refusé, F1 n\'a pas de premier exercice au micro-BA après un exercice au réel (TaxSystemChangeLib::getFirstMicroReceivables()), à fabriquer en L7e-2',
		'overview/index:downloadAccountingFile' => 'le témoin y est refusé, l\'exercice ouvert de F1 n\'a pas de dossier comptable généré (FileLib::getContent()), à fabriquer en L7e-2',
	];

	protected static function replaysReads(): bool {
		return TRUE;
	}

	/**
	 * Les routes `->get()` rejouées : les états financiers et les analyses, comparés à un exercice que l'adresse désigne
	 * (`FinancialYearLib::getComparison()`), et le panneau d'un poste du bilan, comparé de même.
	 */
	protected static function getGetRoutes(): array {
		return [
			'overview/index:/@/etats-financiers/' => ['financialYearComparison', 'financialYearComparison'],
			'overview/index:/@/etats-financiers/{view}' => ['financialYearComparison', 'financialYearComparison'],
			'overview/analysis:/@/analyses/comptabilite' => ['financialYearComparison', 'financialYearComparison'],
			'overview/analysis:/@/analyses/comptabilite/{view}' => ['financialYearComparison', 'financialYearComparison'],
			'overview/balanceSheet:/@/etats-financiers/bilan:poste' => ['financialYearComparisonWithCash', 'financialYearComparison'],
			// Les pages de la structure postée, rejouées sur F1 elle-même (ATTACK_A_ONLY)
			'overview/firstMicro:/@/etats-financiers/exercice:creances' => [\structure\Structure::class, 'structure'],
			'overview/threshold:/@/etats-financiers/exercice:seuils' => [\structure\Structure::class, 'structure'],
			'overview/index:downloadAccountingFile' => [\structure\Structure::class, 'structure'],
		];
	}

	public function setUp(): void {

		parent::setUp();

		$this->setUpAttackers();

	}

	public function testInventory(): void {
		$this->assertInventory();
	}

	public function testPosts(): void {
		$this->attackPosts();
	}

	protected function createElement(string $element): \Element {

		return match($element) {
			\structure\Structure::class => $this->eStructure,
			'structureWithAccountingFile' => $this->createStructureWithAccountingFile(),
			'financialYearComparison' => $this->getFinancialYearComparison(),
			'financialYearComparisonWithCash' => $this->getFinancialYearComparisonWithCash(),
		};

	}

	/** Un exercice clos de F1, que la comparaison désigne par son identifiant. */
	private function getFinancialYearComparison(): \financialYear\FinancialYear {

		$this->connectStructure(\structure\FixtureLib::F1);

		return $this->findFinancialYearByYear('2025');

	}

	/**
	 * Un exercice clos de F1, quand celui que le témoin ouvre porte de la trésorerie : un poste vide les deux années ne
	 * s'affiche pas (`BalanceSheetModelLib::distribute()`), et son panneau ne s'ouvre pas. L'exercice ouvert est celui que
	 * `FinancialYearLib::loadFinancialYear()` rend au témoin, sans `financialYear` dans l'adresse.
	 */
	private function getFinancialYearComparisonWithCash(): \financialYear\FinancialYear {

		$eFinancialYearComparison = $this->getFinancialYearComparison();

		$eUserOnline = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline(\user\UserLib::getByEmail('decor.f1.admin@example.org'));

		try {
			$eFinancialYear = \financialYear\FinancialYearLib::loadFinancialYear(\structure\StructureLib::getById(\structure\FixtureLib::F1), FALSE);
		} finally {
			\user\ConnectionLib::setOnline($eUserOnline);
		}

		// Le bilan d'un exercice ouvert peut être son ouverture provisoire, lue sur l'exercice précédent
		// (`DocumentLib::resolveBilanType()`) : la trésorerie se pose sur les deux
		foreach([$eFinancialYear, \financialYear\FinancialYearLib::getPreviousFinancialYear($eFinancialYear)] as $eFinancialYearCash) {

			if($eFinancialYearCash->empty()) {
				continue;
			}

			$hash = \journal\OperationLib::generateHash(\journal\JournalSetting::HASH_LETTER_WRITE);

			foreach([['512', \journal\Operation::DEBIT], ['701', \journal\Operation::CREDIT]] as [$account, $type]) {

				\journal\OperationLib::createFromValues([
					'financialYear' => $eFinancialYearCash['id'],
					'date' => $eFinancialYearCash['startDate'],
					'accountNumber' => $account,
					'accountLabel' => \account\AccountLabelLib::pad($account),
					'journalCode' => \journal\JournalCodeLib::askByCode(\journal\JournalSetting::JOURNAL_CODE_OD)['id'],
					'hash' => $hash,
					'description' => 'Écriture du banc',
					'type' => $type,
					'amount' => 12.5,
				]);

			}

		}

		return $eFinancialYearComparison;

	}

	/**
	 * Un dossier comptable sur chaque exercice de F1 : la route supprime celui de l'exercice que la structure ouvre, qui
	 * dépend de la dernière vue du compte connecté.
	 */
	private function createStructureWithAccountingFile(): \structure\Structure {

		$this->connectStructure(\structure\FixtureLib::F1);

		foreach(\financialYear\FinancialYearLib::getAll() as $eFinancialYear) {
			\financialYear\FileLib::save($eFinancialYear, \financialYear\FileLib::TYPE_ACCOUNTING, 'dossier-du-banc.pdf', 'Dossier du banc');
		}

		return $this->eStructure;

	}

	/** Les dossiers comptables de F1, qu'aucun identifiant posté ne désigne et que la route dépose ou supprime. */
	protected function getTrace(\Element $eElement): array {

		$this->connectStructure(\structure\FixtureLib::F1);

		return [
			sha1(serialize(\financialYear\File::model()
				->select(\financialYear\File::model()->getProperties())
				->whereType(\financialYear\FileLib::TYPE_ACCOUNTING)
				->sort('id')
				->getCollection())),
		];

	}

}
?>
