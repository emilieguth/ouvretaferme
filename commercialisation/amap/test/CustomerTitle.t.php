<?php
namespace amap;

/**
 * La tête de la fiche d'un adhérent, posée par `\main\DesignUi::getPageHeader()`.
 *
 * Le retour mène à la liste de son état. Un retiré n'a qu'un geste, « Réintégrer », qu'un actif ne
 * porte pas et que seul qui peut écrire se voit proposer.
 *
 * Le contrôle n'écrit rien, le titre ne lisant que le nom, l'état et la structure de l'adhérent, qui
 * se montent en mémoire. D'où l'absence de `build()`, qui n'aurait rien à valider ici.
 */
class CustomerTitleTest extends AmapFixtureTest {

	public function testTheMemberHeadGoesBackToItsListAndOffersRestoreToARetiredMember(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);

		$restore = 'data-ajax="/amap/customer:doRestore"';

		$eCustomerRetired = $this->customer($eStructure, \selling\Customer::INACTIVE);

		$head = new CustomerUi()->getOneTitle($eCustomerRetired, FALSE, FALSE);

		$this->assertTrue(str_contains($head, 'href="'.CustomerUi::urlListByStatus($eStructure, \selling\Customer::INACTIVE).'"'), 'le retour ne mène plus à la liste des retirés');
		$this->assertTrue(str_contains($head, $restore), '« Réintégrer » n\'est plus proposé à un retiré');

		$eCustomerActive = $this->customer($eStructure, \selling\Customer::ACTIVE);

		$headActive = new CustomerUi()->getOneTitle($eCustomerActive, FALSE, FALSE);

		$this->assertTrue(str_contains($headActive, 'href="'.CustomerUi::urlListByStatus($eStructure, \selling\Customer::ACTIVE).'"'), 'le retour d\'un actif ne mène plus à la liste de l\'AMAP');
		$this->assertFalse(str_contains($headActive, $restore), 'un actif porte le retour dans l\'AMAP');

		// Le salarié du décor n'est membre d'aucune structure, donc `assertUpdate()` lui refuse le retour.
		$this->connect($this->userEmployee);

		$eCustomerWithoutRight = $this->customer($this->getStructure($this->amap), \selling\Customer::INACTIVE);

		$headWithoutRight = new CustomerUi()->getOneTitle($eCustomerWithoutRight, FALSE, FALSE);

		$this->assertFalse(str_contains($headWithoutRight, 'doRestore'), 'le retour est proposé à qui ne peut pas écrire');

	}

	/**
	 * Un adhérent monté en mémoire, avec ce que le titre et sa roue pèsent et rien de plus : `structure`
	 * et `status`, que le titre lit lui-même ; `name`, qu'il encode ; `mergedTo`, que `acceptWrite()`
	 * attend ; `email`, `user` et `invite`, que `CustomerUi::isInvitable()` et `isResendable()` pèsent
	 * ensemble sur la branche active pour proposer l'invitation, la renvoyer ou ne rien proposer ; et un
	 * `id`, parce que les gestes en font leurs adresses. Rien ne le relit, la fiche n'étant jamais
	 * rechargée depuis la base.
	 */
	private function customer(\structure\Structure $eStructure, string $status): \selling\Customer {

		return new \selling\Customer([
			'id' => 1,
			'structure' => $eStructure,
			'name' => 'zzTest Anatole Vernier',
			'email' => NULL,
			'status' => $status,
			'user' => new \user\User(),
			'invite' => new \structure\Invite(),
			'mergedTo' => new \selling\Customer(),
			'cContractEnroll' => new \Collection()
		]);

	}

	/** La roue et le retour ne se rendent qu'à qui peut écrire, d'où l'administrateur de l'AMAP semée. */
	private function connect(int $user): void {

		\user\ConnectionLib::setOnline($this->getUser($user));
		$this->forgetSeed();

	}

}
