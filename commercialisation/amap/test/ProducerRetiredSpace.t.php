<?php
namespace amap;

/**
 * L'adresse de l'espace AMAP d'une ferme retirée de l'AMAP (`ProducerLib::validateSpace()`).
 *
 * Ce qui s'y prouve :
 * 1. une fois retiré, un rattachement qui ne sert plus n'est plus dans l'espace de sa ferme, et chaque
 *    adresse `/ferme/{id}/amap/{amap}/…` qui le nomme mène en 302 à la liste des AMAP de la ferme, où
 *    mène son départ, au lieu d'une page introuvable : l'accueil de l'AMAP, son retrait, ses
 *    règlements et une échéance, la feuille d'une date, la liste des contrats, la fiche d'un brouillon
 *    et d'un contrat publié, la marche de publication et l'inscription d'un adhérent ;
 * 2. un identifiant qui n'est pas un rattachement de la ferme rend toujours 404, un rattachement
 *    retiré d'une autre ferme du même compte compris ;
 * 3. un rattachement retiré qui sert encore, un panier restant dû, garde la fiche de son brouillon,
 *    avec le seul refus de publication du retrait ;
 * 4. un membre de la ferme sans le droit de vendre reçoit sur la feuille d'une date la même réponse
 *    pour un rattachement retiré et pour un identifiant inconnu : la porte ne lui dit rien.
 *
 * Décor : `SubscriptionFixtureTest`, une saison de 8 semaines et un contrat publié sans souscription,
 * puis un brouillon du même producteur, posé avant le retrait comme il l'aurait laissé. Le retrait
 * passe par la route du bureau, comme dans `ContractRetiredPaymentTest`.
 *
 * Lancement : dev/test package=amap file=ProducerRetiredSpace
 */
class ProducerRetiredSpaceTest extends SubscriptionFixtureTest {

	public function testTheAddressOfALeftProducerLeadsToTheList(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContract, , , $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$eContractDraft = $this->draft($eProducer, $cDistribution);

		$base = 'ferme/'.$eProducer['producer']['id'].'/amap/'.$eProducer['id'];

		$this->assertEquals([\DynamicAction::class, NULL, NULL], $this->actionOutcome($base.'/contrats/'.$eContractDraft['id'], [], 'GET'), 'témoin : la fiche du brouillon ne s\'ouvre pas chez un producteur actif');

		$this->retire($eProducer);

		$this->assertFalse(ProducerLib::getByProducer($eProducer['producer'])->offsetExists($eProducer['id']), 'témoin : le rattachement retiré sert encore');

		$this->connect($this->userProducer);

		$list = [\RedirectAction::class, ListUi::url($eProducer['producer']), 'HTTP/1.1 302 Found'];

		$paths = [
			'',
			'/retrait',
			'/reglements',
			'/reglements/echeances/'.$eContract['startAt'],
			'/distributions/'.$this->nth($cDistribution, 0)['id'].'/feuille',
			'/contrats',
			'/contrats/'.$eContractDraft['id'],
			'/contrats/'.$eContract['id'],
			'/contrats/'.$eContractDraft['id'].'/publier',
			'/contrats/'.$eContract['id'].'/inscrire'
		];

		foreach($paths as $path) {
			$this->assertEquals($list, $this->actionOutcome($base.$path, [], 'GET'), 'l\'adresse '.$base.$path.' ne mène pas à la liste des AMAP de la ferme');
		}

		$this->assertEquals(
			\NotExistsAction::class,
			$this->actionOutcome('ferme/'.$eProducer['producer']['id'].'/amap/'.($eProducer['id'] + 1000000).'/contrats/'.$eContractDraft['id'], [], 'GET')[0],
			'un identifiant qui n\'est pas un rattachement de la ferme ne rend plus 404'
		);

		// Le même rattachement retiré, sous l'adresse d'une autre ferme du même compte : il n'est pas à
		// elle, et la porte ne le mène pas à la liste de cette autre ferme.
		$this->assertEquals(
			\NotExistsAction::class,
			$this->actionOutcome('ferme/'.$this->structureSecond.'/amap/'.$eProducer['id'].'/contrats/'.$eContractDraft['id'], [], 'GET')[0],
			'le rattachement retiré d\'une ferme mène à la liste d\'une autre ferme du même compte'
		);

	}

	public function testARetiredProducerStillServingKeepsTheDraft(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);
		$eContractDraft = $this->draft($eProducer, $cDistribution);

		$eCustomer = $this->customer($eStructureAmap, 'Ondine', email: 'zzondine-espace-retire@example.org');
		$eSubscription = $this->engage($eStructureAmap, ContractLib::getById($eContract['id'], Contract::getSelection()), $eCustomer, $eProduct, $ePoint, $cDistribution);

		$this->retire($eProducer, [$eSubscription['id'] => CustomerLib::LEAVE_KEEP]);

		$this->assertTrue(ProducerLib::getByProducer($eProducer['producer'])->offsetExists($eProducer['id']), 'témoin : le rattachement retiré qui doit des paniers ne sert plus');

		$this->connect($this->userProducer);

		$action = $this->executePageAction('ferme/'.$eProducer['producer']['id'].'/amap/'.$eProducer['id'].'/contrats/'.$eContractDraft['id'], [], 'GET');

		$this->assertEquals(\DynamicAction::class, $action === NULL ? NULL : get_class($action), 'la fiche du brouillon d\'un rattachement retiré qui sert encore ne s\'ouvre plus');

		$data = new \ReflectionProperty(\DynamicAction::class, 'data')->getValue($action);

		$this->assertEquals([Contract::PUBLISH_REFUSED_PRODUCER], $data->eContract->getPublishRefusals(), 'la fiche du brouillon ne rend pas le seul refus du retrait');

	}

	public function testAMemberWithoutSellingLearnsNothing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContract, , , $cDistribution] = $this->scene();

		$eProducer = $this->producer($eContract);

		$this->retire($eProducer);

		$eStructureProducer = $eProducer['producer'];

		$eRole = \structure\RoleLib::getByStructure($eStructureProducer, withAdmin: FALSE)->find(fn(\structure\Role $eRole) => $eRole['selling'] === FALSE, limit: 1);

		$this->assertTrue($eRole->notEmpty(), 'témoin : la ferme n\'a aucun rôle sans vente');

		// Sans `build()`, qui ne vérifierait que l'appartenance du rôle à la structure, que
		// `getByStructure()` garantit : le décor veut un membre au rôle sans vente, pas l'invitation.
		// Le membre est une ligne de la structure qu'il rejoint, qui l'écrit
		$this->inStructure($eStructureProducer, fn() => \structure\MemberLib::create(new \structure\Member([
			'user' => $this->getUser($this->userEmployee),
			'structure' => $eStructureProducer,
			'role' => $eRole,
			'status' => \structure\Member::IN
		])));

		$this->connect($this->userEmployee);

		$this->assertTrue(\structure\StructureLib::getById($eStructureProducer['id'])->canRead(), 'témoin : le membre sans vente ne lit pas sa ferme');

		$base = 'ferme/'.$eStructureProducer['id'].'/amap/';
		$sheet = '/distributions/'.$this->nth($cDistribution, 0)['id'].'/feuille';

		$this->assertEquals(
			$this->actionOutcome($base.($eProducer['id'] + 1000000).$sheet, [], 'GET')[0],
			$this->actionOutcome($base.$eProducer['id'].$sheet, [], 'GET')[0],
			'un membre sans le droit de vendre distingue un rattachement retiré d\'un identifiant inconnu sur la feuille'
		);

	}

	/** Un brouillon du producteur sur la même saison. */
	private function draft(Producer $eProducer, \Collection $cDistribution): Contract {

		return $this->contract(
			$eProducer,
			$this->getDeliveryDate($this->nth($cDistribution, 0)),
			$this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1))
		);

	}

	/** Le retrait par le bureau, qui garde les souscriptions passées. */
	private function retire(Producer $eProducer, array $leave = []): void {

		$this->connect(self::USER);

		$action = $this->executePageAction('amap/producer:doArchive', ['id' => $eProducer['id'], 'origin' => 'producer', 'leave' => $leave]);

		$this->assertEquals(\RedirectAction::class, $action === NULL ? NULL : get_class($action), 'le retrait est refusé');

	}

}
