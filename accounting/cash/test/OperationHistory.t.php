<?php
namespace cash;

/**
 * La date et l'auteur d'une validation sur la page d'une opération (`\securing\LogLib::getByRegisterClosing()`,
 * lu par `CashLib::getEvents()`). Les traces de validation n'existent que depuis le 16/09/2026 : une opération
 * validée avant n'en a aucune, et la première trace qui la couvre peut dater d'une validation postérieure de
 * plusieurs mois. La page ne doit alors dire que « Validée », sans date ni auteur.
 *
 * Toutes les traces du cas sont écrites dans la même seconde : elles se rangent par leur ordre d'écriture.
 * L'opération née avant toute trace est datée de 2020, l'opération née après de demain.
 *
 * Lancement : dev/test package=cash file=OperationHistory
 */
class OperationHistoryTest extends RegisterFixtureTest {

	const STRUCTURE = \structure\FixtureLib::F5;

	const CREATED_BEFORE = '2020-01-01 00:00:00';

	protected function getMethod(): \payment\Method {
		return $this->once('method', fn() => $this->createMethod());
	}

	public function testAFirstTraceDoesNotDateAnOlderValidation(): void {

		$eRegister = $this->createRegisterOpen(100.0);

		$this->close($eRegister, '2025-06-30');

		$eLog = \securing\LogLib::getByRegisterClosing($eRegister, '2025-06-20', self::CREATED_BEFORE, TRUE);
		$this->assertTrue($eLog->empty(), 'la première trace du cahier ne date pas une opération née avant toute trace : elle a pu être validée avant, sans trace');

		$eLog = \securing\LogLib::getByRegisterClosing($eRegister, '2025-06-20', $this->getCreatedAfter(), TRUE);
		$this->assertEquals('2025-06-30', $eLog->empty() ? NULL : $eLog['data']['to'], 'une opération née après la première trace n\'a pu être validée que par une trace');

	}

	public function testAPreviousTraceDatesTheNextOne(): void {

		$eRegister = $this->createRegisterOpen(100.0);

		$this->close($eRegister, '2025-05-31');
		$this->close($eRegister, '2025-06-30');

		$eLog = \securing\LogLib::getByRegisterClosing($eRegister, '2025-06-20', self::CREATED_BEFORE, TRUE);
		$this->assertEquals('2025-06-30', $eLog->empty() ? NULL : $eLog['data']['to'], 'la trace du 31/05 ne couvrait pas l\'opération : celle du 30/06 l\'a validée');
		$this->assertTrue($eLog->offsetExists('doneBy'), 'l\'auteur se lit avec $withAuthor');

		$eLog = \securing\LogLib::getByRegisterClosing($eRegister, '2025-05-20', self::CREATED_BEFORE, TRUE);
		$this->assertTrue($eLog->empty(), 'l\'opération couverte par la première trace reste sans date');

		$eLog = \securing\LogLib::getByRegisterClosing($eRegister, '2025-06-20', self::CREATED_BEFORE, FALSE);
		$this->assertFalse($eLog->offsetExists('doneBy'), 'sans $withAuthor, l\'auteur n\'est pas lu');

	}

	public function testATraceOfAnotherRegisterIsNotAPreviousOne(): void {

		$eRegister = $this->createRegisterOpen(100.0);
		$eRegisterOther = $this->createRegisterOpen(50.0, $this->createMethod());

		$this->close($eRegisterOther, '2025-05-31');
		$this->close($eRegister, '2025-06-30');

		$eLog = \securing\LogLib::getByRegisterClosing($eRegister, '2025-06-20', self::CREATED_BEFORE, TRUE);
		$this->assertTrue($eLog->empty(), 'la trace d\'un autre cahier ne dit pas que celui-ci traçait déjà ses validations');

	}

	private function close(Register $eRegister, string $to): void {
		\securing\LogLib::createByValues(\securing\LogSetting::EVENT_CASH_REGISTER_CLOSE, ['register' => $eRegister, 'to' => $to]);
	}

	private function getCreatedAfter(): string {
		return date('Y-m-d H:i:s', strtotime(\Clock::date().' + 1 DAY'));
	}

}
?>
