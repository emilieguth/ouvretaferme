<?php
namespace journal;

/**
 * Le mode de règlement d'une écriture se refuse comme un champ, et non par une action levée.
 *
 * L'étape `paymentMethod` d'`Operation` bornait le mode à la structure par `validateProperty()`, qui lève une
 * `NotExpectedAction`. `prepareOperations()` construit ses lignes dans la transaction que la page a ouverte
 * (`bank/cashflow:doAllocate`, le journal) : l'action en sortait sans l'annuler, et l'erreur qu'elle enregistre partait
 * dans cette transaction. Refusé comme un champ, le mode d'une autre structure passe par le `FailWatch`.
 *
 * Lancement : dev/test package=journal file=OperationMethodForeign
 */
class OperationMethodForeignTest extends \account\AccountingTest {

	private function createMethod(int $structure): \payment\Method {

		$eMethod = new \payment\Method([
			'structure' => new \structure\Structure(['id' => $structure]),
			'fqn' => NULL,
			'name' => 'Mode du test des écritures '.uniqid(),
			'online' => FALSE,
			'status' => \payment\Method::ACTIVE,
		]);

		\payment\MethodLib::create($eMethod);

		return $eMethod;

	}

	/** @return array{0: ?\Throwable, 1: \FailWatch} */
	private function buildMethod(\payment\Method $eMethod): array {

		$fw = new \FailWatch();

		try {
			new Operation()->buildIndex(['paymentMethod'], ['paymentMethod' => [0 => (string)$eMethod['id']]], 0);
			$thrown = NULL;
		} catch(\Throwable $e) {
			$thrown = $e;
		}

		return [$thrown, $fw];

	}

	public function testForeignMethodIsRefusedAsAField(): void {

		[$thrown, $fw] = $this->buildMethod($this->createMethod(\structure\FixtureLib::F2));

		$this->assertTrue($thrown === NULL, 'le mode de F2 lève au lieu d\'être refusé : '.($thrown === NULL ? '' : get_class($thrown).' '.$thrown->getMessage()));
		$this->assertEquals(['Operation::paymentMethod.check'], array_column($fw->get(), 1), 'le mode de F2 est refusé par son champ');

	}

	public function testOwnMethodIsAccepted(): void {

		[$thrown, $fw] = $this->buildMethod($this->createMethod(static::STRUCTURE));

		$this->assertTrue($thrown === NULL, 'le mode de F1 lève : '.($thrown === NULL ? '' : get_class($thrown).' '.$thrown->getMessage()));
		$this->assertTrue($fw->ok(), 'le mode de F1 est accepté');

	}

}
?>
