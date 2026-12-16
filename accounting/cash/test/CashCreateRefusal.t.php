<?php
namespace cash;

/**
 * Un refus de `CashLib::create()` lève sans fermer la transaction de l'appelant.
 *
 * `rollBack()` remet la pile à 0 quel que soit l'étage (`framework/core/Module.php`) : les trois
 * refus de `create()` (second solde initial, cahier sans solde initial ou clos à la date, cahier
 * alimenté par un partenaire sans transaction) annulaient donc tout ce que l'appelant avait écrit
 * avant de lever. Ils se jugent désormais avant l'ouverture de la transaction, rien n'étant écrit
 * avant eux.
 *
 * Lancement : dev/test package=cash file=CashCreateRefusal
 */
class CashCreateRefusalTest extends RegisterFixtureTest {

	protected function getMethod(): \payment\Method {
		return $this->once('method', fn() => $this->createMethod());
	}

	public function testASecondInitialBalanceIsRefusedWithoutClosingTheCallerTransaction(): void {

		// Le solde initial du cahier ouvert est sa première opération : un second est refusé.
		$eRegister = $this->createRegisterOpen(100.0);

		$states = \ModuleModel::getTransactionStates();

		$refused = FALSE;

		try {
			CashLib::create(new Cash([
				'register' => $eRegister,
				'type' => Cash::CREDIT,
				'source' => Cash::INITIAL,
				'date' => \Clock::date(),
			]));
		} catch(\Exception) {
			$refused = TRUE;
		}

		$this->assertTrue($refused, 'un cahier qui a déjà des opérations refuse un second solde initial');
		$this->assertEquals($states, \ModuleModel::getTransactionStates(), 'la transaction de l\'appelant est restée ouverte, au même étage');

	}

}
?>
