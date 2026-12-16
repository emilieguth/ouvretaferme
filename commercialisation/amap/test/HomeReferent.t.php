<?php
namespace amap;

/**
 * Les gestes du référent (G11-10, puis mon-espace-referent L1) : ils sont sur « Mes producteurs », une
 * ligne par producteur qu'il suit, et Mon espace ne porte plus de bloc « Référent de … ».
 *
 * Ce qui s'y prouve, sur la donnée que les pages préparent :
 * 1. Mon espace ne prépare plus rien du référent ;
 * 2. « Inscrire un adhérent » suit les places du contrat : absent d'un contrat complet, il mène à
 *    l'écran d'inscription du collectif dès qu'une place se libère, et le contrat dit ses places ;
 * 3. deux producteurs suivis portent chacun leurs contrats où inscrire ;
 * 4. un membre du bureau aussi référent lit la liste du bureau, sans « Inscrire un adhérent » : il
 *    inscrit par la fiche du contrat (arbitrage du 07/12) ;
 * 5. un adhérent qui ne suit aucun producteur n'ouvre pas « Mes producteurs » ;
 * 6. un adhérent lit sur la carte de chaque producteur le nom et la vignette de ses référents, jamais
 *    l'adresse de leur compte.
 *
 * La forme de la ligne, aux deux largeurs, se juge dans Chrome.
 *
 * Décor : `SubscriptionFixtureTest`, un contrat publié du premier producteur, tenu à toutes les dates
 * de la saison. Le référent est le salarié du décor, adhérent de l'AMAP avec son compte.
 *
 * Lancement : dev/test package=amap file=HomeReferent
 */
class HomeReferentTest extends SubscriptionFixtureTest {

	/** La fiche d'adhérent du référent, posée par `referentScene()`. */
	private \selling\Customer $eCustomerReferent;

	public function testMySpacePreparesNothingForTheReferent(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->referentScene();

		$this->forgetSeed();

		$data = $this->viewData('amap/'.$this->amap);

		$this->assertEquals(
			[FALSE, FALSE],
			[property_exists($data, 'cProducerFollowed'), $data->cProducer->contains(fn(Producer $eProducer) => $eProducer->offsetExists('cContractEnroll'))],
			'Mon espace prépare encore le bloc « Référent de »'
		);

	}

	public function testTheEnrollButtonFollowsThePlaces(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->referentScene();

		$this->tune($eContract, ['places' => 1]);

		$this->connect($this->userProducer);
		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Zzplace'.uniqid()), $eProduct, $ePoint, $cDistribution);

		$this->connect($this->userEmployee);

		[$data, $html] = $this->producers();

		$eProducer = $this->followed($data, $eContract['producer']);

		$this->assertTrue($eProducer['cContractEnroll']->empty(), 'un contrat complet offre encore « Inscrire un adhérent »');
		$this->assertFalse($this->enrolls($html, $eContract), 'la ligne d\'un contrat complet mène à l\'inscription');
		$this->assertEquals(0, $this->placesLeft($eProducer, $eContract), 'la ligne ne compte pas le contrat complet');

		$this->tune($eContract, ['places' => 2]);

		[$data, $html] = $this->producers();

		$eProducer = $this->followed($data, $eContract['producer']);

		$this->assertEquals([$eContract['id']], $eProducer['cContractEnroll']->getIds(), 'une place libre n\'ouvre pas « Inscrire un adhérent »');
		$this->assertTrue($this->enrolls($html, $eContract), '« Inscrire un adhérent » ne mène pas à l\'écran d\'inscription du collectif');
		$this->assertEquals(1, $this->placesLeft($eProducer, $eContract), 'la ligne ne compte pas la place qui reste');

		// L'écran où mène le bouton s'ouvre au référent.
		$this->assertEquals([\DynamicAction::class, NULL], $this->executePage(substr(SubscriptionUi::urlEnrollCollective($eContract), 1), [], 'GET'), 'l\'écran d\'inscription du collectif se ferme au référent');

	}

	public function testTwoFollowedProducersCarryTheirOwnContracts(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract, , , $cDistribution] = $this->referentScene();

		$this->connect(self::USER);

		$eProducerSecond = $this->link($this->structureSecond);
		$this->hold($eProducerSecond, $cDistribution, ...array_values(iterator_to_array($cDistribution)));

		$this->designate($eProducerSecond);

		$this->connect($this->userEmployee);

		[$data, $html] = $this->producers();

		$followed = $data->cProducer->getIds();
		sort($followed);

		$expected = [$eContract['producer']['id'], $eProducerSecond['id']];
		sort($expected);

		$this->assertEquals($expected, $followed, '« Mes producteurs » ne porte pas les deux producteurs suivis');

		$this->assertEquals([$eContract['id']], $this->followed($data, $eContract['producer'])['cContractEnroll']->getIds(), 'le premier producteur n\'offre pas son contrat');
		$this->assertTrue($this->followed($data, $eProducerSecond)['cContractPublished']->empty(), 'la ligne d\'un producteur sans contrat publié en compte un');
		$this->assertTrue($this->followed($data, $eProducerSecond)['cContractEnroll']->empty(), 'un producteur sans contrat publié offre « Inscrire un adhérent »');
		$this->assertTrue($this->enrolls($html, $eContract), 'la ligne du premier producteur ne mène pas à l\'inscription');

	}

	public function testABureauMemberWhoIsReferentHasNoEnrollButton(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract] = $this->referentScene(designate: FALSE);

		// Le propriétaire du décor, du bureau, désigné référent du producteur.
		$this->connect(self::USER);

		ReferentLib::create(new Referent([
			'producer' => $eContract['producer'],
			'user' => $this->getUser(self::USER)
		]));

		[$data, $html] = $this->producers();

		if($this->assertDecorPresent($data->bureau, 'le propriétaire de l\'AMAP n\'est pas du bureau') === FALSE) {
			return;
		}

		$this->assertFalse($data->cProducer->contains(fn(Producer $eProducer) => $eProducer->offsetExists('cContractEnroll')), 'la liste du bureau prépare « Inscrire un adhérent »');
		$this->assertFalse($this->enrolls($html, $eContract), 'la liste du bureau mène à l\'inscription du collectif');

	}

	public function testAMemberWhoFollowsNoProducerHasNoList(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->referentScene(designate: FALSE);

		$this->forgetSeed();

		$this->assertEquals([\NotAllowedAction::class, 'canAmapCollective'], $this->executePage('ferme/'.$this->amap.'/producteurs', [], 'GET'), '« Mes producteurs » s\'ouvre à un adhérent qui ne suit aucun producteur');

	}

	public function testAMemberReadsTheReferentsWithoutTheirAddress(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructureAmap, $eContract] = $this->referentScene();

		$this->connect(self::USER);

		$eProducerLinked = $this->link($this->structureSecond);
		$this->customer($eStructureAmap, 'Adhérent', $this->getUser($this->userProducer));

		$this->connect($this->userProducer);

		$this->forgetSeed();

		$data = $this->viewData(ltrim(HomeUi::urlSpace($eStructureAmap, 'discover'), '/'));

		$cProducerFirst = $data->cProducer->find(fn(Producer $eProducer) => $eProducer->is($eContract['producer']));
		$cProducerSecond = $data->cProducer->find(fn(Producer $eProducer) => $eProducer->is($eProducerLinked));

		if($this->assertDecorPresent($cProducerFirst->count() === 1 and $cProducerSecond->count() === 1, 'les deux producteurs du décor sur l\'accueil de l\'adhérent') === FALSE) {
			return;
		}

		$eProducerFirst = $cProducerFirst->first();
		$eProducerSecond = $cProducerSecond->first();

		$cReferent = $eProducerFirst['cReferent'];

		$this->assertEquals([$this->userEmployee], $cReferent->makeArray(fn(Referent $eReferent) => $eReferent['user']['id']), 'l\'adhérent ne lit pas le référent du producteur');

		$eUser = $cReferent->first()['user'];

		$this->assertTrue($eUser->offsetExists('firstName') and $eUser->offsetExists('lastName') and $eUser->offsetExists('vignette'), 'la carte n\'a ni le nom ni la vignette du référent');
		$this->assertFalse($eUser->offsetExists('email'), 'l\'accueil de l\'adhérent lit l\'adresse du compte d\'un référent');

		$this->assertTrue($eProducerSecond['cReferent']->empty(), 'un producteur sans référent en porte un sur l\'accueil');

	}

	/**
	 * Le décor de `scene()`, et le salarié du décor adhérent de l'AMAP avec son compte, désigné
	 * référent du premier producteur sauf `designate: FALSE`. Rend la main connecté au référent.
	 */
	private function referentScene(bool $designate = TRUE): array {

		$this->connect(self::USER);

		$scene = $this->scene();

		$this->connect(self::USER);

		$this->eCustomerReferent = $this->customer($scene[0], 'Référent', $this->getUser($this->userEmployee));

		if($designate) {
			$this->designate($scene[1]['producer']);
		}

		$this->connect($this->userEmployee);

		return $scene;

	}

	private function designate(Producer $eProducer): void {

		$eUserOnline = \user\ConnectionLib::getOnline();

		$this->connect(self::USER);

		// Sans `build()`, qui ne vérifierait ici que l'appartenance du compte à l'AMAP, posée par le
		// décor : le test veut une désignation, que `ReferentTest` éprouve par sa route.
		ReferentLib::create(new Referent([
			'producer' => $eProducer,
			'user' => $this->getUser($this->userEmployee)
		]));

		$this->connect($eUserOnline['id']);

	}

	/** « Mes producteurs », préparé par sa route et rendu comme sa vue le rend. */
	private function producers(): array {

		// `getMemorizedProducerIdsByAmap()` mémoïse pour tout le processus.
		$this->forgetSeed();

		$data = $this->viewData('ferme/'.$this->amap.'/producteurs');

		$html = new ProducerUi()->getList($data->eStructure, $data->cProducer, $data->eRoleProducer, $data->status, TRUE, $data->bureau);

		return [$data, $html];

	}

	/** La liste mène à l'inscription du collectif sur ce contrat : l'adresse du geste, que l'œil ne lit pas. */
	private function enrolls(string $html, Contract $eContract): bool {
		return str_contains($html, 'href="'.SubscriptionUi::urlEnrollCollective($eContract).'"');
	}

	/** Les places qui restent au contrat publié d'un producteur suivi, `NULL` s'il n'y est pas. */
	private function placesLeft(Producer $eProducer, Contract $eContract): ?int {

		$eContractPublished = $eProducer['cContractPublished']->find(fn(Contract $eContractPublished) => $eContractPublished->is($eContract), limit: 1);

		return $eContractPublished->notEmpty() ? $eContractPublished['placesLeft'] : NULL;

	}

	/** La ligne d'un producteur suivi, telle que « Mes producteurs » la prépare. */
	private function followed(\stdClass $data, Producer $eProducer): Producer {

		$eProducerFollowed = $data->cProducer->find(fn(Producer $eProducerFollowed) => $eProducerFollowed->is($eProducer), limit: 1);

		$this->assertTrue($eProducerFollowed->notEmpty(), '« Mes producteurs » ne prépare pas la ligne du producteur '.$eProducer['id']);

		return $eProducerFollowed->notEmpty() ? $eProducerFollowed : new Producer(['cContractEnroll' => new \Collection(), 'cContractPublished' => new \Collection()]);

	}

}
?>
