<?php
namespace financialYear;

/**
 * L'ouverture de l'exercice suivant par la première écriture qui en a besoin :
 * FinancialYearLib::createUntilDate(), et son appel depuis OperationLib::prepareOperations().
 *
 * Au livre des recettes, l'exercice suivant ne porte aucune décision : il enchaîne sur le précédent
 * et finit le 31 décembre de son année (CGI art. 64 bis), ce qui recale sur l'année civile un
 * exercice décalé posé avant la règle, comme celui que le décor fabrique. Le produit peut donc l'ouvrir au moment de la saisie, plutôt que de refuser
 * l'écriture et de renvoyer vers un écran de création d'exercice.
 *
 * Trois garde-fous, et ce sont eux que ce test protège : le mode (rien ne se crée en comptabilité
 * complète, où un exercice ouvre un bilan et reprend des soldes), la borne (la saisie courante est
 * intacte, la saisie lointaine s'arrête), et surtout le rattachement — l'écriture doit atterrir dans
 * l'exercice qu'elle vient d'ouvrir, pas rester dans le précédent avec une date hors de ses bornes.
 *
 * Le décor referme lui-même le dernier exercice de la structure, puis vérifie l'état qu'il a obtenu
 * au lieu de le supposer.
 *
 * Lancement : dev/test package=financialYear file=CreateUntilDate
 */
class CreateUntilDateTest extends \account\AccountingTest {

	/**
	 * La F2 du décor, au livre des recettes et qui ne porte qu'un exercice : le décor du test le
	 * referme lui-même avant aujourd'hui, qui est le cas que le lot traite.
	 *
	 * La structure de référence habituelle ne convient pas : elle porte plusieurs exercices, dont un
	 * courant, et le décor devrait décider lequel refermer.
	 */
	const STRUCTURE = \structure\FixtureLib::F2;

	public function setUp(): void {

		parent::setUp();

		// createdBy vaut l'utilisateur connecté, que la ligne de commande n'a pas.
		\user\ConnectionLib::setOnline(new \user\User(['id' => 1]));

	}

	/**
	 * Le dernier exercice de la structure, refermé avant aujourd'hui et dans le mode voulu.
	 *
	 * Le décor pose la date de fin au lieu de l'attendre de la donnée. Il l'attendait, et la donnée a
	 * changé : au 2026-09-08 la structure que le test empruntait alors ne portait plus qu'un exercice
	 * courant jusqu'au 31 décembre, si bien que le décor renonçait, rendait un élément vide, et les sept
	 * tests le déréférençaient — 21 clés absentes et pas une ligne de résultat. Une base de dev est une
	 * copie de production rechargée : ce qu'un test emprunte se périme, ce qu'il pose tient.
	 *
	 * Le mode et la date sont forcés par une écriture directe et non par le Lib : `update()` ferait
	 * tourner les contrôles croisés du régime, sans rapport avec ce qu'on éprouve ici. Le décor
	 * vérifie ensuite ce qu'il a obtenu, un décor qui ne s'applique pas faisant passer ces tests pour
	 * de mauvaises raisons.
	 */
	private function eFinancialYearDecor(string $accountingMode = FinancialYear::CASH_RECEIPTS): FinancialYear {

		$eFinancialYearLast = FinancialYearLib::getLastFinancialYear();

		if($eFinancialYearLast->empty()) {
			$this->assertFail('décor : la structure '.self::STRUCTURE.' doit porter au moins un exercice');
			return new FinancialYear();
		}

		// La fin du mois précédent, et non une date arbitraire : le produit refuse un exercice qui
		// commence ou se termine en cours de mois, et celui que le test fait ouvrir enchaîne sur cette
		// date-là.
		$endDate = date('Y-m-t', strtotime('first day of previous month'));

		if($eFinancialYearLast['startDate'] >= $endDate) {
			$this->assertFail('décor : l\'exercice de la structure '.self::STRUCTURE.' doit avoir commencé avant la fin du mois dernier');
			return new FinancialYear();
		}

		FinancialYear::model()->update($eFinancialYearLast, [
			'accountingMode' => $accountingMode,
			'endDate' => $endDate,
		]);

		FinancialYearLib::deleteCache($this->eStructure);

		$eFinancialYearLast = FinancialYearLib::getLastFinancialYear();

		$this->assertEquals($accountingMode, $eFinancialYearLast['accountingMode'], 'décor : dans le mode demandé');
		$this->assertEquals($endDate, $eFinancialYearLast['endDate'], 'décor : dernier exercice clos avant aujourd\'hui');

		return $eFinancialYearLast;

	}

	/** Une date postérieure au dernier exercice, et en deçà de la borne des trois mois. */
	private function dateAfterLastYear(): string {
		return date('Y-m-d');
	}

	/** Un compte du plan, pour que les écritures préparées aient de quoi s'imputer. */
	private function eAccountFirst(): \account\Account {

		$eAccount = \account\Account::model()
			->select(\account\Account::getSelection())
			->whereFinancialYear(FinancialYearLib::getAll()->first())
			->get();

		if($eAccount->empty()) {
			$this->assertFail('la structure '.self::STRUCTURE.' doit porter un plan de comptes');
		}

		return $eAccount;

	}

	public function testOpensTheFollowingYear(): void {

		$eFinancialYearLast = $this->eFinancialYearDecor();

		$eFinancialYear = FinancialYearLib::createUntilDate($this->dateAfterLastYear());

		$this->assertTrue($eFinancialYear->notEmpty(), 'un exercice est ouvert');
		$this->assertEquals(date('Y-m-d', strtotime($eFinancialYearLast['endDate'].' +1 day')), $eFinancialYear['startDate'], 'il enchaîne sans trou');
		$this->assertEquals(mb_substr($eFinancialYear['startDate'], 0, 4).'-12-31', $eFinancialYear['endDate'], 'au livre des recettes, il finit le 31 décembre de son année, même après un exercice décalé');
		$this->assertEquals(FinancialYear::CASH_RECEIPTS, $eFinancialYear['accountingMode'], 'même mode');
		$this->assertEquals($eFinancialYearLast['taxSystem'], $eFinancialYear['taxSystem'], 'même régime');
		$this->assertEquals($eFinancialYearLast['legalCategory'], $eFinancialYear['legalCategory'], 'même forme juridique');

	}

	/**
	 * L'import Enable Banking ouvre l'exercice suivant depuis le cron, sans utilisateur connecté :
	 * createdBy reste vide au lieu de lever, comme une écriture née d'un script.
	 */
	public function testOpensWithoutConnectedUser(): void {

		$this->eFinancialYearDecor();

		\user\ConnectionLib::setOnline(new \user\User());

		$eFinancialYear = FinancialYearLib::createUntilDate($this->dateAfterLastYear());

		$this->assertTrue($eFinancialYear->notEmpty(), 'l\'exercice s\'ouvre sans utilisateur connecté');
		$this->assertTrue(FinancialYearLib::getById($eFinancialYear['id'])['createdBy']->empty(), 'createdBy reste vide en base');

	}

	/**
	 * Le cœur du lot : l'écriture atterrit dans l'exercice qu'elle vient d'ouvrir.
	 *
	 * Sans cette garantie, le produit créait bien l'exercice mais le laissait vide et enregistrait
	 * l'écriture dans le précédent, avec une date hors de ses propres bornes. C'est pour cela que la
	 * résolution vit dans `prepareOperations()` et non dans le `date.prepare` d'Operation.
	 */
	public function testEntryLandsInTheNewYear(): void {

		$eFinancialYearLast = $this->eFinancialYearDecor();

		$eAccount = $this->eAccountFirst();

		if($eAccount->empty()) {
			return;
		}

		$cOperation = \journal\OperationLib::prepareOperations($this->eStructure, [
			'financialYear' => $eFinancialYearLast['id'],
			'date' => [$this->dateAfterLastYear()],
			'description' => ['Recette de test'],
			'amount' => [100],
			'type' => [\journal\Operation::CREDIT],
			'accountLabel' => [$eAccount['class']],
			'accountNumber' => [$eAccount['class']],
			'vatRate' => [0],
		]);

		$this->assertTrue($cOperation->notEmpty(), 'les écritures sont préparées');

		$eFinancialYearNew = FinancialYearLib::getByDate($this->dateAfterLastYear());

		$this->assertTrue($eFinancialYearNew->notEmpty(), 'l\'exercice suivant a été ouvert');
		$this->assertEquals($eFinancialYearNew['id'], $cOperation->first()['financialYear']['id'], 'l\'écriture y est rattachée');

	}

	/**
	 * Un groupe dont les lignes tombent dans deux exercices est refusé.
	 *
	 * Le groupe porte un exercice unique : sans ce refus, la ligne qui sort de ses bornes y serait
	 * enregistrée quand même, datée d'un exercice et rangée dans un autre. La levée de la borne haute
	 * du champ de date rend le cas atteignable au clavier.
	 */
	public function testRefusesSeveralFinancialYears(): void {

		$eFinancialYearLast = $this->eFinancialYearDecor();

		$eAccount = $this->eAccountFirst();

		if($eAccount->empty()) {
			return;
		}

		// Les deux ordres : l'exercice du groupe se déduit de la première ligne, donc c'est tantôt la
		// première qui déborde, tantôt la seconde. Un seul ordre laisserait passer l'autre.
		foreach([
			'la ligne débordante en premier' => [$this->dateAfterLastYear(), $eFinancialYearLast['endDate']],
			'la ligne débordante en second' => [$eFinancialYearLast['endDate'], $this->dateAfterLastYear()],
		] as $cas => $dates) {

			$fw = new \FailWatch();

			$cOperation = \journal\OperationLib::prepareOperations($this->eStructure, [
				'financialYear' => $eFinancialYearLast['id'],
				'date' => $dates,
				'description' => ['Première ligne', 'Seconde ligne'],
				'amount' => [100, 100],
				'type' => [\journal\Operation::CREDIT, \journal\Operation::DEBIT],
				'accountLabel' => [$eAccount['class'], $eAccount['class']],
				'accountNumber' => [$eAccount['class'], $eAccount['class']],
				'vatRate' => [0, 0],
			]);

			$this->assertTrue($cOperation->empty(), 'aucune écriture préparée, '.$cas);
			$this->assertEquals('journal\\Operation::date.severalFinancialYears', $fw->getLast(), 'le fail des exercices multiples est levé, '.$cas);

		}

	}

	/**
	 * Une écriture d'une seule ligne, hors de son exercice, reçoit le reproche qui la concerne.
	 *
	 * Elle n'a pas « plusieurs lignes datées d'exercices différents » : lui servir ce message-là
	 * désignerait un problème qu'elle n'a pas. C'est le cas courant depuis que la borne haute du champ
	 * de date est levée.
	 */
	public function testSingleLineGetsTheRightFail(): void {

		$eFinancialYearLast = $this->eFinancialYearDecor();

		$eAccount = $this->eAccountFirst();

		if($eAccount->empty()) {
			return;
		}

		$fw = new \FailWatch();

		// Au-delà de la borne des trois mois : aucun exercice ne s'ouvre, la date reste hors du sien.
		$cOperation = \journal\OperationLib::prepareOperations($this->eStructure, [
			'financialYear' => $eFinancialYearLast['id'],
			'date' => [date('Y-m-d', strtotime('+5 months'))],
			'description' => ['Ligne unique'],
			'amount' => [100],
			'type' => [\journal\Operation::CREDIT],
			'accountLabel' => [$eAccount['class']],
			'accountNumber' => [$eAccount['class']],
			'vatRate' => [0],
		]);

		$this->assertTrue($cOperation->empty(), 'aucune écriture préparée');
		$this->assertEquals('journal\\Operation::date.check', $fw->getLast(), 'le reproche porte sur la date, et non sur des exercices multiples');

	}

	/**
	 * Le garde-fou principal : en comptabilité complète, l'exercice suivant ouvre un bilan et reprend
	 * les soldes du précédent. Il ne se fabrique pas dans le dos de qui saisit.
	 */
	public function testRefusesFullAccounting(): void {

		$this->eFinancialYearDecor(FinancialYear::ACCOUNTING);

		$before = FinancialYear::model()->count();

		$this->assertTrue(FinancialYearLib::createUntilDate($this->dateAfterLastYear())->empty(), 'rien n\'est rendu');
		$this->assertEquals($before, FinancialYear::model()->count(), 'rien n\'est créé');

	}

	/**
	 * Rien à faire quand la date est déjà couverte : c'est le cas de toute saisie ordinaire, et il ne
	 * doit rien coûter ni rien créer.
	 */
	public function testDoesNothingWhenDateIsCovered(): void {

		$eFinancialYearLast = $this->eFinancialYearDecor();

		$before = FinancialYear::model()->count();

		$this->assertTrue(FinancialYearLib::createUntilDate($eFinancialYearLast['endDate'])->empty(), 'rien n\'est rendu');
		$this->assertEquals($before, FinancialYear::model()->count(), 'rien n\'est créé');

	}

	/**
	 * La borne. Elle vaut `max(fin du dernier exercice, aujourd'hui + 3 mois)` : le dernier exercice
	 * étant clos, c'est la date du jour qui commande, et quatre mois la dépassent.
	 */
	public function testStopsBeyondTheLimit(): void {

		$this->eFinancialYearDecor();

		$before = FinancialYear::model()->count();

		$this->assertTrue(FinancialYearLib::createUntilDate(date('Y-m-d', strtotime('+4 months')))->empty(), 'rien n\'est rendu');
		$this->assertEquals($before, FinancialYear::model()->count(), 'rien n\'est créé');

	}

}
