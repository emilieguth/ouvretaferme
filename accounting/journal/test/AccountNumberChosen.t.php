<?php
namespace journal;

/**
 * Le refus d'une ligne de saisie sans compte (`OperationLib::checkAccountNumbers()`), que la saisie au journal et la
 * ventilation d'une opération bancaire posent avant d'écrire. Le champ du compte est une autocomplétion : un numéro tapé
 * sans choisir de ligne ne poste rien. Le refus se pose sous le champ de la ligne qui n'a pas de compte et dit son
 * rang, et non plus dans un bandeau qui ne paraissait que lorsque aucune ligne n'en avait.
 *
 * Le refus ne lit que le formulaire : ni le régime ni l'assujettissement n'y entrent.
 *
 * Lancement : dev/test package=journal file=AccountNumberChosen
 */
class AccountNumberChosenTest extends \Test {

	public function testLineWithoutAccountIsRefusedUnderItsField(): void {

		$fw = new \FailWatch();

		OperationLib::checkAccountNumbers([
			'accountNumber' => [0 => '6411', 2 => '512'],
			'accountLabel' => [0 => '64110000', 1 => '64500000', 2 => '51200000'],
			'amount' => [0 => '30', 1 => '5.70', 2 => '35.70'],
		]);

		$this->assertEquals([['journal', 'Operation::accountNumber.chosen', ['line' => 2], 'accountNumber[1]']], $fw->get(), 'seule la deuxième ligne, sans compte posté, est refusée sous son champ');

	}

	public function testEmptyAccountIsRefused(): void {

		$fw = new \FailWatch();

		OperationLib::checkAccountNumbers([
			'accountNumber' => [0 => ''],
			'amount' => [0 => '35.70'],
		]);

		$this->assertEquals([['journal', 'Operation::accountNumber.chosen', ['line' => 1], 'accountNumber[0]']], $fw->get(), 'un compte posté vide est refusé comme un compte absent');

	}

	/** Un envoi sans aucune ligne n'a rien à écrire : il s'arrête sur le refus, avant la transaction de l'enregistrement. */
	public function testNoLineIsRefused(): void {

		$fw = new \FailWatch();

		OperationLib::checkAccountNumbers([]);

		$this->assertEquals([['journal', 'Operation::accountNumber.chosen', ['line' => 1], 'accountNumber[0]']], $fw->get(), 'un envoi sans ligne est refusé');

	}

	/**
	 * La ligne payée par un associé ne poste pas son compte, `\proof\WritingLib::createAssociate()` le pose : elle passe,
	 * et une autre ligne de la même saisie tapée sans choisir reste refusée sous son champ.
	 */
	public function testLinePaidByAnAssociateIsLeftToItsAccount(): void {

		$fw = new \FailWatch();

		OperationLib::checkAccountNumbers([
			'accountNumber' => [0 => '6064'],
			'amount' => [0 => '30', 1 => '30', 2 => '5'],
		], [1]);

		$this->assertEquals([['journal', 'Operation::accountNumber.chosen', ['line' => 3], 'accountNumber[2]']], $fw->get(), 'la ligne de l\'associé passe, la troisième sans compte est refusée');

	}

	public function testEveryLineWithAnAccountPasses(): void {

		$fw = new \FailWatch();

		OperationLib::checkAccountNumbers([
			'accountNumber' => [0 => '6411', 1 => '645'],
			'amount' => [0 => '30', 1 => '5.70'],
		]);

		$this->assertTrue($fw->ok(), 'chaque ligne a son compte');

	}

}
?>
