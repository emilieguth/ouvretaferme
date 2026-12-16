<?php
namespace amap;

/**
 * Où mène l'archivage d'un contrat quand l'adresse qui l'a ouvert se ferme : la page entière et le
 * contrat déjà archivé.
 *
 * Ce qui s'y prouve :
 * 1. la page entière poste l'origine de la fiche qui a ouvert l'archivage, et `doArchive` mène à la
 *    fiche du contrat de ce côté avec le succès, en 302, au lieu de recharger une adresse que
 *    l'archivage vient de fermer ;
 * 2. une origine inconnue mène au côté producteur ;
 * 3. le panneau, qui ne poste pas d'origine, se recharge comme avant ;
 * 4. la lecture `archive` d'un contrat archivé mène à sa fiche, sans message, et ne pose l'origine
 *    qu'en page entière ;
 * 5. la lecture d'un contrat en brouillon garde son refus, l'archivage n'écrivant que l'archive.
 *
 * Les adresses attendues s'écrivent à la main, et non par les `ContractUi::url*()` que la page
 * appelle : un test qui reprend la fonction qu'il juge reste vert quand elle change.
 *
 * Décor : `SubscriptionFixtureTest`, contrat ouvert de la scène, joué au nom du producteur.
 *
 * Lancement : dev/test package=amap file=ContractArchiveClosed
 */
class ContractArchiveClosedTest extends SubscriptionFixtureTest {

	const FOUND = 'HTTP/1.1 302 Found';

	public function testTheArchiveLandsOnTheRecordItsOriginNames(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract] = $this->scene();

		$success = '?success='.urlencode('amap\Contract::archived');

		$this->assertEquals(
			[\RedirectAction::class, $this->urlProducer($eContract).$success, self::FOUND],
			$this->actionOutcome('amap/contract:doArchive', ['id' => $eContract['id'], 'origin' => 'producer']),
			'l\'archivage en page entière depuis la ferme ne mène pas à la fiche du contrat avec le succès'
		);

		$this->assertEquals(Contract::ARCHIVED, $this->status($eContract), 'l\'archivage en page entière n\'est pas écrit');

		$eContractAmap = $this->contractOpen($eContract);

		$this->assertEquals(
			[\RedirectAction::class, ProducerUi::urlSheet($eContractAmap['producer']).'/contrats/'.$eContractAmap['id'].$success, self::FOUND],
			$this->actionOutcome('amap/contract:doArchive', ['id' => $eContractAmap['id'], 'origin' => 'amap']),
			'l\'archivage en page entière depuis l\'AMAP ne mène pas à la fiche du contrat sous le producteur'
		);

		$eContractForged = $this->contractOpen($eContract);

		$this->assertEquals(
			[\RedirectAction::class, $this->urlProducer($eContractForged).$success, self::FOUND],
			$this->actionOutcome('amap/contract:doArchive', ['id' => $eContractForged['id'], 'origin' => 'zz']),
			'une origine inconnue ne mène pas au côté producteur'
		);

		$eContractPanel = $this->contractOpen($eContract);

		$this->assertEquals(
			[\ReloadAction::class, 'Contract::archived', NULL],
			$this->actionOutcome('amap/contract:doArchive', ['id' => $eContractPanel['id']]),
			'l\'archivage en panneau ne se recharge plus avec son succès'
		);

		$this->assertEquals(
			[Contract::ARCHIVED, Contract::ARCHIVED, Contract::ARCHIVED],
			[$this->status($eContractAmap), $this->status($eContractForged), $this->status($eContractPanel)],
			'un archivage n\'est pas écrit'
		);

	}

	public function testTheReopenedArchiveLandsOnTheRecord(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract] = $this->scene();

		$this->assertEquals('producer', $this->origin($eContract, [], 'http'), 'la page entière ne nomme pas le côté producteur par défaut');
		$this->assertEquals('amap', $this->origin($eContract, ['origin' => 'amap'], 'http'), 'la page entière ne garde pas l\'origine de son lien');
		$this->assertEquals('producer', $this->origin($eContract, ['origin' => 'zz'], 'http'), 'la page entière garde une origine inconnue');
		$this->assertEquals(NULL, $this->origin($eContract, ['origin' => 'amap'], 'ajax'), 'le panneau poste une origine');

		ContractLib::archive($eContract);

		$this->assertEquals(
			[\RedirectAction::class, $this->urlProducer($eContract), self::FOUND],
			$this->actionOutcome('amap/contract:archive', ['id' => $eContract['id']], 'GET'),
			'la lecture d\'un contrat archivé ne mène pas à sa fiche'
		);

		$this->assertEquals(
			[\RedirectAction::class, ProducerUi::urlSheet($eContract['producer']).'/contrats/'.$eContract['id'], self::FOUND],
			$this->actionOutcome('amap/contract:archive', ['id' => $eContract['id'], 'origin' => 'amap'], 'GET'),
			'la lecture d\'un contrat archivé depuis l\'AMAP ne mène pas à sa fiche sous le producteur'
		);

	}

	public function testADraftKeepsItsRefusal(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract] = $this->scene();

		$eContractDraft = $this->contract($eContract['producer'], $eContract['startAt'], $eContract['endAt']);

		$this->assertEquals(
			[\NotExpectedAction::class, 'acceptArchive', NULL],
			$this->actionOutcome('amap/contract:archive', ['id' => $eContractDraft['id'], 'origin' => 'producer'], 'GET'),
			'la lecture d\'un brouillon ne refuse plus l\'archivage'
		);

	}

	/** Un contrat ouvert de plus, sur la période du premier. */
	private function contractOpen(Contract $eContract): Contract {

		$eContractOpen = $this->contract($eContract['producer'], $eContract['startAt'], $eContract['endAt']);

		$this->open($eContractOpen);

		return ContractLib::getByProducerAndId($eContract['producer'], $eContractOpen['id']);

	}

	private function urlProducer(Contract $eContract): string {
		return '/ferme/'.$this->structureFirst.'/amap/'.$eContract['producer']['id'].'/contrats/'.$eContract['id'];
	}

	private function origin(Contract $eContract, array $get, string $requestedWith): ?string {
		return $this->readOrigin('amap/contract:archive', ['id' => $eContract['id']] + $get, $requestedWith, fn(\stdClass $data) => $data->e->offsetExists('origin') ? $data->e['origin'] : 'aucune propriété');
	}

	private function status(Contract $eContract): string {
		return Contract::model()->whereId($eContract['id'])->getValue('status');
	}

}
?>
