<?php
namespace journal;

/**
 * La recherche du livre journal n'est offerte que sur un exercice qui porte des écritures (chantier
 * ds-compta, lot 13). Sur un exercice vide, elle ne trouverait rien et l'omnibox disparaît ; une
 * recherche posée qui ne trouve rien la garde, et « tous exercices confondus » aussi, la recherche
 * fouillant alors au-delà de l'exercice compté. La balance suit la même règle, par son titre, et
 * rend le bloc vide du livre journal sur une recherche sans résultat.
 *
 * La route est exécutée pour de vrai (\Page::execute), sur F1. L'exercice vide est créé par le test
 * après le dernier du décor : le test ne dépend pas de ce que le décor porte. Le modèle de
 * `executePage()` est `accounting/account/test/AncillaryRoute.t.php`.
 *
 * Lancement : dev/test package=journal file=SearchEmpty
 */
class SearchEmptyTest extends \account\AccountingTest {

	public function testEmptyFinancialYearHasNoSearch(): void {

		$eFinancialYear = $this->createFinancialYearNext();

		$dataView = new \stdClass();

		$this->assertEquals(\ViewAction::class, $this->executePage('@/journal/livre-journal', ['financialYear' => $eFinancialYear['id']], $dataView), 'le livre journal s\'affiche');
		$this->assertTrue($dataView->isFinancialYearEmpty, 'exercice sans écriture : pas de recherche');

	}

	public function testSearchWithoutResultKeepsTheSearch(): void {

		$eFinancialYear = $this->createFinancialYearNext();

		$this->createOperation($eFinancialYear);

		$dataView = new \stdClass();

		$this->assertEquals(\ViewAction::class, $this->executePage('@/journal/livre-journal', ['financialYear' => $eFinancialYear['id']], $dataView), 'le livre journal s\'affiche');
		$this->assertFalse($dataView->isFinancialYearEmpty, 'exercice avec une écriture : la recherche est offerte');

		$this->assertEquals(\ViewAction::class, $this->executePage('@/journal/livre-journal', ['financialYear' => $eFinancialYear['id'], 'description' => 'Aucune écriture ne porte ce libellé'], $dataView), 'le livre journal s\'affiche');
		$this->assertEquals(0, $dataView->nOperationSearch, 'la recherche ne trouve rien');
		$this->assertFalse($dataView->isFinancialYearEmpty, 'une recherche sans résultat garde sa recherche');

	}

	public function testAllFinancialYearsKeepTheSearch(): void {

		// Le plus récent des exercices, celui que la page retient sur « tous exercices confondus »
		$this->createFinancialYearNext();

		$dataView = new \stdClass();

		$this->assertEquals(\ViewAction::class, $this->executePage('@/journal/livre-journal', ['financialYear' => '0'], $dataView), 'le livre journal s\'affiche');
		$this->assertTrue($dataView->cOperation->empty(), 'aucune écriture sur l\'exercice retenu');
		$this->assertFalse($dataView->isFinancialYearEmpty, 'tous exercices confondus : la recherche est offerte');

	}

	/**
	 * Une balance qui a des écritures garde sa recherche, et une recherche qui n'en retient aucune rend
	 * le bloc vide du livre journal plutôt qu'un tableau de totaux à 0 €.
	 */
	public function testBalanceSearchWithoutResult(): void {

		$eFinancialYear = $this->createFinancialYearNext();

		$dataView = new \stdClass();

		$this->assertEquals(\ViewAction::class, $this->executePage('@/journal/balance', ['financialYear' => $eFinancialYear['id']], $dataView), 'la balance s\'affiche');
		$this->assertTrue($dataView->isBalanceEmpty, 'exercice sans écriture : la balance est vide');
		$this->assertFalse($dataView->isBalanceSearchEmpty, 'et ce n\'est pas une recherche sans résultat');

		$this->createOperation($eFinancialYear);

		$this->assertEquals(\ViewAction::class, $this->executePage('@/journal/balance', ['financialYear' => $eFinancialYear['id']], $dataView), 'la balance s\'affiche');
		$this->assertFalse($dataView->isBalanceEmpty, 'exercice avec une écriture : la balance a des lignes');
		$this->assertFalse($dataView->isBalanceSearchEmpty, 'sans recherche, rien à signaler');

		$this->assertEquals(\ViewAction::class, $this->executePage('@/journal/balance', ['financialYear' => $eFinancialYear['id'], 'accountLabel' => '999'], $dataView), 'la balance s\'affiche');
		$this->assertFalse($dataView->isBalanceEmpty, 'une recherche posée garde sa recherche');
		$this->assertTrue($dataView->isBalanceSearchEmpty, 'aucun compte en 999 : la recherche ne trouve rien');

		$this->assertDiffer('', new JournalUi()->getNoResult(), 'la recherche sans résultat rend le bloc vide du livre journal');

	}

	private function createOperation(\financialYear\FinancialYear $eFinancialYear): void {

		OperationLib::createFromValues([
			'financialYear' => $eFinancialYear['id'],
			'date' => $eFinancialYear['startDate'],
			'accountNumber' => '512',
			'accountLabel' => \account\AccountLabelLib::pad('512'),
			'journalCode' => JournalCodeLib::askByCode(JournalSetting::JOURNAL_CODE_OD)['id'],
			'hash' => OperationLib::generateHash(JournalSetting::HASH_LETTER_WRITE),
			'description' => 'Écriture du décor de la recherche',
			'type' => Operation::CREDIT,
			'amount' => 10.0,
		]);

	}

	/**
	 * Un exercice vide, qui commence le lendemain du dernier du décor.
	 */
	private function createFinancialYearNext(): \financialYear\FinancialYear {

		$eFinancialYearLast = \financialYear\FinancialYearLib::getAll()->first();

		$startDate = date('Y-m-d', strtotime($eFinancialYearLast['endDate'].' + 1 DAY'));

		$eFinancialYear = new \financialYear\FinancialYear(
			[
				'startDate' => $startDate,
				'endDate' => date('Y-m-d', strtotime($startDate.' + 1 YEAR - 1 DAY')),
				'status' => \financialYear\FinancialYear::OPEN,
			]
			+ $eFinancialYearLast->extracts(['accountingType', 'accountingMode', 'taxSystem', 'plan', 'legalCategory'])
			+ ['createdBy' => \user\User::model()->select(['id'])->sort(['id' => SORT_ASC])->get()]
		);

		// Hors Lib et hors build() : FinancialYearLib::create() écrirait au journal de sécurité et sèmerait les trames, que le livre journal ne lit pas. build() refuserait un chevauchement, un début hors du 1er du mois, une fin hors d'une fin de mois et une durée hors de 1 à 24 mois : l'exercice commence le lendemain du dernier et dure un an, et son régime est recopié d'un exercice qui a déjà passé build(). La recopie du plan, elle, passe par le Lib.
		\financialYear\FinancialYear::model()->insert($eFinancialYear);
		\financialYear\FinancialYearLib::deleteCache($this->eStructure);

		\account\AccountLib::duplicateForFinancialYear($eFinancialYear);

		return $eFinancialYear;

	}

	/**
	 * Exécute la route comme le ferait le navigateur, sous l'administrateur du décor, et rend la classe de
	 * ce qu'elle lève ; sur une `ViewAction`, ce que la page passe à la vue est rendu dans `$dataView`.
	 */
	private function executePage(string $path, array $input, \stdClass &$dataView): string {

		if(defined('LIME_URL') === FALSE) {
			define('LIME_URL', \Lime::getUrl());
		}

		$eUserInitial = \user\ConnectionLib::getOnline();
		\user\ConnectionLib::setOnline(\user\User::model()->select(\user\User::getSelection())->whereEmail(\structure\FixtureLib::AUTHOR)->get());

		$requestMethod = new \ReflectionProperty(\Route::class, 'requestMethod');
		$requestMethodInitial = $requestMethod->getValue();
		$requestMethod->setValue(NULL, 'GET');

		// StructureLib::load() lit REQUEST('structure'), et la page lit GET()
		$request = array_map(strval(...), $input) + ['structure' => (string)static::STRUCTURE];

		[$getInitial, $postInitial, $requestInitial] = [$_GET, $_POST, $_REQUEST];
		[$_GET, $_POST, $_REQUEST] = [$request, [], $request];

		try {
			\Page::execute(new \ReflectionMethod(\Page::class, 'getPages')->invoke(NULL, $path), new \stdClass());
			return 'aucune action';
		} catch(\ViewAction $action) {
			$dataView = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);
			return \ViewAction::class;
		} catch(\Action $action) {
			return get_class($action);
		} catch(\Throwable $exception) {
			return get_class($exception).' '.$exception->getMessage();
		} finally {
			[$_GET, $_POST, $_REQUEST] = [$getInitial, $postInitial, $requestInitial];
			$requestMethod->setValue(NULL, $requestMethodInitial);
			\user\ConnectionLib::setOnline($eUserInitial);
		}

	}

}
?>
