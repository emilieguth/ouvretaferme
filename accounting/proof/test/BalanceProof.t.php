<?php
namespace proof;

/**
 * La part d'écritures justifiées de la balance ne se calcule que sur demande, par le critère `proof` de
 * sa recherche :
 * - sans le critère, la page ne pose sur les lignes que ce que le menu d'un compte lit (le compte est-il
 *   contrôlé), sans non justifié ni seuil, et la recherche ne porte pas le critère ;
 * - avec lui, chaque ligne porte son non justifié, et le total de la page en est la somme.
 *
 * La route est exécutée pour de vrai (\Page::execute), sous l'auteur du décor.
 *
 * Lancement : dev/test package=proof file=BalanceProof
 */
class BalanceProofTest extends ProofFixtureTest {

	public function setUp(): void {

		parent::setUp();

		$this->connectAuthor();

	}

	public function testWithoutCriterionNothingIsComputed(): void {

		$this->createPurchaseGroup(61.0);

		$data = $this->getBalance([]);

		if($this->assertDecorPresent($data->hasProof, 'la structure du décor a les justificatifs') === FALSE) {
			return;
		}

		$this->assertFalse($data->showProof, 'sans critère, les justificatifs ne s\'affichent pas');
		$this->assertFalse(array_key_exists('proof', $data->filters), 'et la recherche ne porte pas le critère');
		$this->assertEquals(0.0, $data->nonJustified, 'aucun total non justifié');

		$line = $data->trialBalanceData[self::ACCOUNT_PURCHASE];

		$this->assertTrue($line['isControlled'], 'le menu du compte sait que le compte est contrôlé');
		$this->assertFalse(array_key_exists('nonJustified', $line), 'le non justifié n\'est pas calculé');
		$this->assertFalse(array_key_exists('isAboveThreshold', $line), 'ni le dépassement de seuil');

	}

	public function testCriterionComputesTheShare(): void {

		$this->createPurchaseGroup(62.0);

		$data = $this->getBalance(['proof' => '1']);

		if($this->assertDecorPresent($data->hasProof, 'la structure du décor a les justificatifs') === FALSE) {
			return;
		}

		$this->assertTrue($data->showProof, 'avec le critère, les justificatifs s\'affichent');
		$this->assertEquals('1', $data->filters['proof'] ?? NULL, 'et la recherche le porte en jeton');

		$line = $data->trialBalanceData[self::ACCOUNT_PURCHASE];

		$this->assertTrue($line['isControlled'], 'le compte d\'achat est contrôlé');
		$this->assertTrue($line['nonJustified'] >= 62.0, 'l\'achat sans justificatif est dans le non justifié du compte');
		$this->assertEquals(
			round(array_sum(array_column($data->trialBalanceData, 'nonJustified')), 2),
			$data->nonJustified,
			'le total de la page est la somme des comptes'
		);

	}

	/** Un critère qui ne vaut pas 1 n'en est pas un, comme pour la synthèse. */
	public function testOtherValueIsNoCriterion(): void {

		$data = $this->getBalance(['proof' => '0']);

		$this->assertFalse($data->showProof, 'proof=0 ne montre pas les justificatifs');
		$this->assertFalse(array_key_exists('proof', $data->filters), 'et ne pose pas de jeton');

	}

	private function getBalance(array $input): \stdClass {

		$action = $this->runPage('/@/journal/balance', 'GET', $input + ['financialYear' => (string)$this->getFinancialYear()['id']], 'journal/balance');

		$this->assertTrue($action instanceof \ViewAction, 'la balance s\'affiche');

		return \Closure::bind(fn() => $this->data, $action, \ViewAction::class)();

	}

}
?>
