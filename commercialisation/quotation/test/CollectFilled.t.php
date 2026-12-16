<?php
namespace quotation;

/**
 * `CollectLib::getFilledByCommunity()` : les collectes d'un réseau garnies comme leur onglet les
 * montre, que le tableau de bord du groupe relit. Le test tient les deux lectures, celle de qui
 * administre (décompte et fermes à relancer) et celle d'un membre (les collectes qu'il voit, avec l'état de
 * ses fermes), autour d'une collecte ouverte dans la transaction.
 *
 * Le décor est celui de `structure\FixtureLib` : le réseau G3, dont F1 est membre.
 *
 * Lancement : dev/test package=quotation file=CollectFilled
 */
class CollectFilledTest extends \dev\TransactionTest {

	/** Administrateur de F1, membre de G3. */
	const MEMBER = 'decor.f1.admin@example.org';

	protected function getTransactionModel(): \ModuleModel {
		return Collect::model();
	}

	public function testManageAndMember(): void {

		$eStructureNetwork = \structure\StructureLib::getById(\structure\FixtureLib::G3);
		$eUser = \user\User::model()->select(\user\User::getSelection())->whereEmail(self::MEMBER)->get();

		if($this->assertDecorPresent($eStructureNetwork->notEmpty() and $eUser->notEmpty(), 'le réseau G3 et l\'administrateur de F1 du décor') === FALSE) {
			return;
		}

		// Construite sans `build()`, qui vérifierait le nom et la date de fin postés : le décor pose
		// des valeurs que le formulaire accepterait, et rien n'est posté ici.
		$eCollect = new Collect([
			'community' => $eStructureNetwork,
			'name' => 'zzTest tableau de bord',
			'endsAt' => date('Y-m-d', \Clock::shift('+10 days')),
		]);

		CollectLib::create($eCollect);

		$cCollectManage = CollectLib::getFilledByCommunity($eStructureNetwork, TRUE, $eUser);

		$this->assertTrue($cCollectManage->offsetExists($eCollect['id']), 'qui administre lit la collecte ouverte');

		$eCollectManage = $cCollectManage[$eCollect['id']];
		$reminders = CommunityLib::countRemindable($eStructureNetwork, CollectLib::getByCommunity($eStructureNetwork));

		$this->assertEquals($reminders[$eCollect['id']] ?? 0, $eCollectManage['remindable'], 'avec ses fermes à relancer');

		$cCollectDirect = CollectLib::getByCommunity($eStructureNetwork);
		CollectLib::fillAnswers($eStructureNetwork, $cCollectDirect);

		$this->assertEquals($cCollectDirect[$eCollect['id']]['answers'], $eCollectManage['answers'], 'et son décompte');
		$this->assertTrue(CollectLib::getOpens($cCollectManage)->offsetExists($eCollect['id']), 'le filtre des collectes en cours la garde, garnie');
		$this->assertEquals($eCollectManage['answers'], CollectLib::getOpens($cCollectManage)[$eCollect['id']]['answers'], 'avec le décompte posé avant lui');

		$cCollectMember = CollectLib::getFilledByCommunity($eStructureNetwork, FALSE, $eUser);

		$cCollectUser = CollectLib::getByCommunity($eStructureNetwork);
		CollectLib::fillAnswersUser($cCollectUser, CollectLib::getStructuresUser($eStructureNetwork, $eUser, $cCollectUser));

		$this->assertEquals(
			CollectLib::getVisibles($cCollectUser, FALSE)->getIds(),
			$cCollectMember->getIds(),
			'un membre lit les collectes qu\'il voit'
		);

		$this->assertTrue($cCollectMember->offsetExists($eCollect['id']), 'dont la collecte ouverte, que le réseau n\'a pas encore demandée à ses fermes');

		$eCollectMember = $cCollectMember[$eCollect['id']];

		$this->assertEquals(
			CollectLib::getStructuresUser($eStructureNetwork, $eUser)->getIds(),
			$eCollectMember['cStructureUser']->getIds(),
			'avec l\'état de ses fermes'
		);
		$this->assertFalse($eCollectMember->offsetExists('remindable'), 'sans le décompte des relances, qu\'il n\'a pas à lire');

	}

}
?>
