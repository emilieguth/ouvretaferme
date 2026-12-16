<?php
namespace cash;

/**
 * La validation d'un cahier (`RegisterLib::close()`) ne journalise que ce qu'elle a validé. Une date que la clôture
 * couvre déjà n'écrit rien, ni la date ni le journal de sécurité : l'écran ne la propose jamais, mais un envoi forgé à
 * `register:doClose`, ou le second de deux envois concurrents, y mène.
 *
 * Lancement : dev/test package=cash file=RegisterCloseLog
 */
class RegisterCloseLogTest extends RegisterFixtureTest {

	protected function getMethod(): \payment\Method {

		return $this->once('method', fn() => $this->createMethod());

	}

	private function countCloseLogs(): int {

		return \securing\Log::model()
			->whereEvent(\securing\LogSetting::EVENT_CASH_REGISTER_CLOSE)
			->count();

	}

	public function testCloseIsLoggedOnce(): void {

		$this->setAdminOnline();

		$date = CashUi::getFirstDate();
		$dateBefore = date('Y-m-d', strtotime($date.' - 1 day'));

		$eRegister = $this->createRegisterOpen();

		// Le cahier tel qu'un second envoi l'a lu, avant que le premier valide
		$eRegisterRead = RegisterLib::getById($eRegister['id']);

		$this->assertFalse($eRegisterRead->isClosedByDate($date), 'le cahier est ouvert à la date');

		$logs = $this->countCloseLogs();

		RegisterLib::close(RegisterLib::getById($eRegister['id']), $date);

		$this->assertEquals($logs + 1, $this->countCloseLogs(), 'la validation est journalisée');
		$this->assertEquals($date, RegisterLib::getById($eRegister['id'])['closedAt'], 'le cahier est validé jusqu\'à la date');

		RegisterLib::close(RegisterLib::getById($eRegister['id']), $date);
		$this->assertEquals($logs + 1, $this->countCloseLogs(), 'la même date rejouée n\'est pas journalisée');

		RegisterLib::close(RegisterLib::getById($eRegister['id']), $dateBefore);
		$this->assertEquals($logs + 1, $this->countCloseLogs(), 'une date antérieure n\'est pas journalisée');
		$this->assertEquals($date, RegisterLib::getById($eRegister['id'])['closedAt'], 'ni ne recule la clôture');

		// Le second envoi, sur le cahier qu'il a lu avant le premier, n'avance plus la clôture
		$this->assertEquals(0, RegisterLib::close($eRegisterRead, $date), 'le second envoi ne valide rien');
		$this->assertEquals($logs + 1, $this->countCloseLogs(), 'ni ne journalise');

	}

}
?>
