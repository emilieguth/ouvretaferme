<?php
namespace quotation;

/**
 * Une collecte terminée garde les fermes membres de sa fin (`CollectLib::arrest()`).
 *
 * Ce qui s'y prouve :
 * 1. la clôture arrête les fermes du périmètre qui transmettent leurs prix, avec leur confirmation ;
 * 2. une ferme retirée du groupe ensuite reste dans le décompte, dans la liste des fermes de la
 *    collecte, dans ce que le membre qui la gère lit de la collecte, et parmi celles dont l'arrêté
 *    de la date range les prix dans le groupe ;
 * 3. une ferme rattachée après la fin n'y entre pas ;
 * 4. une collecte finie à sa date est de celles que le gel de la nuit arrête, et la suppression
 *    d'une collecte efface ses fermes arrêtées.
 *
 * Décor : `CommunityDecorTest`, un réseau où le membre a rattaché trois fermes, dont une qui ne
 * transmet pas ses prix.
 *
 * Lancement : dev/test package=quotation file=CollectArrest
 */
class CollectArrestTest extends CommunityDecorTest {

	/**
	 * 1, 2 et 3. Une ferme retirée après la clôture, une ferme rattachée après.
	 */
	public function testRemovedAfterClose(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$first = $this->producers[self::NAME_PRODUCER_FIRST];
		$second = $this->producers[self::NAME_PRODUCER_SECOND];
		$silent = $this->producers[self::NAME_PRODUCER_SILENT];

		$eCollect = $this->seedCollect(date('Y-m-d', \Clock::shift('+10 days')), requested: TRUE, name: 'zzTest arrêt clôture');

		SubmissionLib::confirm($first, new \Collection());

		CollectLib::close($eCollect);

		$eCollect = CollectLib::getByIdForCommunity($this->eStructureNetwork, $eCollect['id']);

		$this->assertTrue($eCollect->isArrested(), 'la clôture arrête la collecte');
		$this->assertEquals($this->sorted([$first['id'], $second['id']]), $this->sorted(array_keys($eCollect['arrested'])), 'les deux fermes qui transmettent leurs prix, sans celle qui ne transmet pas');
		$this->assertEquals([\Clock::date(), NULL], [$eCollect['arrested'][$first['id']]['answeredAt'], $eCollect['arrested'][$second['id']]['answeredAt']], 'avec la confirmation de la première');

		$answersBefore = $this->readAnswers($eCollect);

		// Les fermes du décor partagent leur adresse : la seconde n'est pas attendue, sa boîte a répondu.
		$this->assertEquals([1, 1], [$answersBefore['answered'], $answersBefore['total']], 'une réponse à la clôture');

		\structure\AffiliationLib::deleteByStructures($first, $this->eStructureNetwork);
		\structure\AffiliationLib::setContribution($silent, $this->eStructureNetwork, TRUE);

		$this->assertFalse(CommunityLib::getMembers($this->eStructureNetwork)->offsetExists($first['id']), 'la première ferme a quitté le groupe');

		$this->assertEquals($answersBefore, $this->readAnswers($eCollect), 'le décompte ne bouge pas');

		$data = $this->callRoute($this->eUserAdmin, $this->getPath().'/collecte/'.$eCollect['id'].'/participants');

		$this->assertEquals($this->sorted([$first['id'], $second['id']]), $this->sorted($data->cMember->getIds()), 'la liste des fermes de la collecte garde la ferme sortie, sans celle qui transmet depuis');
		$this->assertEquals([TRUE, \Clock::date()], [$data->cMember[$first['id']]['answered'], substr($data->cMember[$first['id']]['answeredAt'], 0, 10)], 'avec sa réponse');

		[$cStructureMember, $cResponse] = CollectLib::getPopulations($this->eStructureNetwork, $eCollect);
		[$cStructure] = CollectLib::applyScope($eCollect, $cStructureMember, $cResponse, new \Collection());

		$this->assertTrue($cStructure->offsetExists($first['id']), 'ses prix restent parmi ceux que le gel de la collecte lit');

		$userAnswers = $this->callRoute($this->eUserMember, $this->getPath())->cCollectClosed[$eCollect['id']]['userAnswers'];

		$this->assertEquals([2, 1], [$userAnswers['concerned'], $userAnswers['answered']], 'le membre retrouve la ferme sortie et sa réponse sur la collecte');

		// La page d'une collecte montre au membre les prix de ses fermes : une ferme sortie ne se
		// rend qu'à qui la gère, comme sa propre page des prix, et une ferme encore rattachée reste
		// à qui l'a rattachée.
		$cCollect = new \Collection([$eCollect['id'] => $eCollect]);

		$this->seedMemberWithoutAdmin($this->eUserAdmin, $first);
		$this->seedMember($this->eUserAdmin, $second, 'admin');
		$this->forgetMemoization();

		$cStructureOther = CollectLib::getStructuresUser($this->eStructureNetwork, $this->eUserAdmin, $cCollect);

		$this->assertFalse($cStructureOther->offsetExists($first['id']), 'un membre de la ferme sortie qui ne la gère pas n\'en lit rien');
		$this->assertFalse($cStructureOther->offsetExists($second['id']), 'ni celui qui gère une ferme que le groupe tient encore par un autre compte');

		$this->seedMember($this->eUserAdmin, $first, 'admin');
		$this->forgetMemoization();

		$this->assertTrue(CollectLib::getStructuresUser($this->eStructureNetwork, $this->eUserAdmin, $cCollect)->offsetExists($first['id']), 'le témoin : qui gère la ferme sortie la retrouve');

		$communities = CollectStructureLib::getCommunitiesByDate($eCollect->getValuationDate(), [$this->eStructureNetwork['id']]);

		$this->assertEquals([$this->eStructureNetwork['id'] => $this->eStructureNetwork['id']], $communities[$first['id']], 'et l\'arrêté de la date range ses prix dans le groupe');
		$this->assertEquals([], CollectStructureLib::getCommunitiesByDate(date('Y-m-d', \Clock::shift('+1 day')), [$this->eStructureNetwork['id']]), 'à cette date seulement');

	}

	/**
	 * 4. Une collecte finie à sa date, puis supprimée.
	 *
	 * `freeze()` n'est pas joué : il reprend toutes les collectes finies de la dev, et un échec sur
	 * l'une d'elles annulerait, par `rollBack()`, la transaction de la méthode avec la sienne. Ce
	 * qu'il fait d'une collecte non arrêtée tient en deux appels, joués ici.
	 */
	public function testArrestedByFreeze(): void {

		if($this->assertSeed() === FALSE) {
			return;
		}

		$eCollect = $this->seedCollect(date('Y-m-d', \Clock::shift('+1 day')), requested: TRUE, name: 'zzTest arrêt gel');

		$this->setClock(date('Y-m-d', \Clock::shift('+2 days')).' 00:05:00');

		$this->assertTrue(CollectLib::getFinishedUnfrozen()->offsetExists($eCollect['id']), 'la collecte est finie, pas gelée');

		$this->assertFalse(CollectLib::getFinishedUnfrozen()[$eCollect['id']]->isArrested(), 'et pas arrêtée');

		CollectLib::arrest($eCollect);

		$eCollect = CollectLib::getByIdForCommunity($this->eStructureNetwork, $eCollect['id']);

		$this->assertTrue($eCollect->isArrested(), 'l\'arrêt la fige sans attendre l\'arrêté de sa date');
		$this->assertEquals(2, count($eCollect['arrested']), 'avec les deux fermes qui transmettent leurs prix');

		CollectLib::delete($eCollect);

		$this->assertEquals(0, CollectStructure::model()->whereCollect($eCollect)->count(), 'la suppression efface ses fermes arrêtées');

	}

	/**
	 * Une adhésion sous le premier rôle de la ferme qui ne l'administre pas : ces rôles n'ont pas
	 * de nom fixe (`fqn` NULL), `seedMember()` ne peut donc pas les désigner.
	 */
	private function seedMemberWithoutAdmin(\user\User $eUser, \structure\Structure $eStructure): void {

		$fw = new \FailWatch();

		// Sans `build()`, qui vérifierait l'invitation postée : le test pose une adhésion que
		// l'invitation produirait une fois acceptée, et rien n'est posté ici.
		\structure\MemberLib::create(new \structure\Member([
			'user' => $eUser,
			'structure' => $eStructure,
			'role' => \structure\RoleLib::getByStructure($eStructure, withAdmin: FALSE)->first(),
			'status' => \structure\Member::IN
		]));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('adhésion de '.$eUser['email'].' refusée : '.json_encode($fw->get())));

	}

	private function readAnswers(Collect $eCollect): array {

		$data = $this->callRoute($this->eUserAdmin, $this->getPath());

		return $data->cCollect[$eCollect['id']]['answers'];

	}

}
?>
