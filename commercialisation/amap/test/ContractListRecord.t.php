<?php
namespace amap;

/**
 * Chaque contrat de la liste est une fiche toujours ouverte, la même des deux côtés (décidé le 2026-12-05), et ce
 * que la liste rendait replié ou en bande se lit sur elle.
 *
 * Ce qui s'y prouve :
 * 1. côté producteur, chaque contrat mène à sa page, et chaque attente au geste qui y répond, sur le contrat
 *    qui l'attend : les cagnottes à recharger, les produits d'un brouillon qui n'en a aucun, la période d'un
 *    brouillon qui n'en a pas quand le producteur tient des dates ;
 * 2. sur la page Contrats du bureau, au-delà de trois contrats, chaque contrat mène encore à sa page, et aucun
 *    geste du producteur n'y figure : la route ne lit pas ses attentes, et la fiche ne les rendrait pas.
 *
 * Le rendu ne se lit que pour les adresses que portent ses liens : ce sont elles qui mènent aux écrans.
 *
 * Décor : celui de `SubscriptionFixtureTest`, dont l'AMAP a pour propriétaire `USER`, qui fait le bureau.
 *
 * Lancement : dev/test package=amap file=ContractListRecord
 */
class ContractListRecordTest extends SubscriptionFixtureTest {

	public function testTheProducerReadsEachGestureOnItsContract(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eContractDraft, $eContractUndated] = $this->listScene();

		$data = $this->readList($eContract['producer'], Contract::PRODUCER);
		$html = $this->renderList($data);

		if($this->sorted($data->cContract) !== [$eContract['id'], $eContractDraft['id'], $eContractUndated['id']]) {
			$this->assertFail('la liste ne porte pas le contrat publié et les deux brouillons');
			return;
		}

		foreach($data->cContract as $eContractRead) {
			$this->assertTrue(str_contains($html, '"'.ContractUi::urlContract($data->eStructure, $eContractRead).'"'), 'le contrat '.$eContractRead['id'].' ne mène pas à sa page');
		}

		$eContractRead = $data->cContract[$eContract['id']];
		$eContractDraftRead = $data->cContract[$eContractDraft['id']];
		$eContractUndatedRead = $data->cContract[$eContractUndated['id']];

		$this->assertEquals(1, $eContractRead['walletsDue'], 'le contrat en cagnotte n\'attend pas la cagnotte vide de son adhérent signé');
		$this->assertTrue(str_contains($html, SubscriptionPaymentUi::url($data->eStructure, $eContract['producer'], 'wallet')), 'la cagnotte à recharger ne mène pas aux cagnottes');

		$this->assertTrue($eContractDraftRead['productsMissing'], 'le brouillon sans produit n\'attend pas ses produits');
		$this->assertTrue(str_contains($html, '"'.ContractUi::urlContract($data->eStructure, $eContractDraftRead, 'produits').'"'), 'le brouillon sans produit ne mène pas à ses produits');

		$this->assertTrue($eContractUndatedRead['periodReady'], 'le brouillon sans période n\'attend pas sa période alors que le producteur tient des dates');
		$this->assertFalse($eContractDraftRead['periodReady'] or $eContractRead['periodReady'], 'un contrat qui a sa période attend sa période');
		$this->assertTrue(str_contains($html, ContractUi::urlPeriod($data->eStructure, $eContractUndatedRead)), 'le brouillon sans période ne mène pas au choix de sa période');

	}

	public function testTheBureauReadsEveryContractWithoutTheProducerGestures(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eContract, $eContractDraft, $eContractUndated] = $this->listScene();

		// Un quatrième contrat : la page du bureau en repliait chacun au-delà de trois.
		$eContractNext = $this->contract($eContract['producer'], $this->day(400), $this->day(500));

		// Les mêmes contrats lus par le producteur, qui portent ses attentes.
		$cContractAwaited = $this->readList($eContract['producer'], Contract::PRODUCER)->cContract;

		$this->connect(self::USER);

		$data = $this->readAmap();
		$html = $this->renderAmap($data);

		// La collection des producteurs n'est pas indexée par leur identifiant : elle suit l'ordre de la page. Sans
		// copie, pour que la fiche rendue plus bas reçoive les contrats qu'on lui donne.
		$eProducer = $data->cProducer->find(fn($eProducer) => $eProducer->is($eContract['producer']), clone: FALSE)->first();

		if($eProducer === NULL) {
			$this->assertFail('la page du bureau ne porte pas le producteur');
			return;
		}

		if($this->sorted($eProducer['cContract']) !== [$eContract['id'], $eContractDraft['id'], $eContractUndated['id'], $eContractNext['id']]) {
			$this->assertFail('la page du bureau ne porte pas les quatre contrats du producteur');
			return;
		}

		foreach($eProducer['cContract'] as $eContractRead) {
			$this->assertTrue(str_contains($html, '"'.ContractUi::urlContract($data->eStructure, $eContractRead).'"'), 'au bureau, le contrat '.$eContractRead['id'].' ne mène pas à sa page');
		}

		foreach($eProducer['cContract'] as $eContractRead) {
			$this->assertFalse($eContractRead->offsetExists('periodReady'), 'au bureau, la route lit ce que le contrat '.$eContractRead['id'].' attend du producteur');
		}

		$this->assertNoProducerGesture($data, $eContract, $eContractDraft, $eContractUndated);

		// La fiche ne rend pas non plus les gestes du producteur quand elle en reçoit les attentes : la
		// page n'est pas seule à les écarter.
		$this->assertTrue($cContractAwaited[$eContractUndated['id']]['periodReady'], 'côté producteur, le brouillon sans période n\'attend pas sa période');

		$eProducer['cContract'] = $cContractAwaited;

		$this->assertNoProducerGesture($data, $eContract, $eContractDraft, $eContractUndated);

	}

	private function assertNoProducerGesture(\stdClass $data, Contract $eContract, Contract $eContractDraft, Contract $eContractUndated): void {

		$html = $this->renderAmap($data);

		$this->assertFalse(str_contains($html, SubscriptionPaymentUi::url($data->eStructure, $eContract['producer'], 'wallet')), 'le bureau a le lien des cagnottes du producteur');
		$this->assertFalse(str_contains($html, '"'.ContractUi::urlContract($data->eStructure, $eContractDraft, 'produits').'"'), 'le bureau a le geste des produits du producteur');
		$this->assertFalse(str_contains($html, ContractUi::urlPeriod($data->eStructure, $eContractUndated)), 'le bureau a le choix de la période du producteur');

	}

	/**
	 * Trois contrats du même producteur sur l'AMAP, chacun avec ce qu'il attend :
	 * - le contrat de la scène, publié, en cagnotte, une souscription signée dont la cagnotte est vide ;
	 * - un brouillon sans produit, qui a sa période ;
	 * - un brouillon sans période, le producteur tenant toutes les dates de la saison.
	 */
	private function listScene(): array {

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct, $ePoint, $cDistribution] = $this->scene();

		$eContract['paymentMode'] = Contract::WALLET;

		// Sans `build()`, qui ne vérifierait ici que l'appartenance de la valeur à son enum : la
		// constante y est, et le décor veut un état du contrat, pas le formulaire des réglages.
		ContractLib::update($eContract, ['paymentMode']);

		$this->engage($eStructureAmap, $eContract, $this->customer($eStructureAmap, 'Agathe'), $eProduct, $ePoint, $cDistribution);

		$eProducer = $eContract['producer'];

		$eContractDraft = $this->contract($eProducer, $this->day(200), $this->day(300));

		// `draftWithoutPeriod()` rend les dates du producteur : il les reprend, sans quoi sa période n'aurait
		// aucune date parmi lesquelles se choisir.
		$eContractUndated = $this->draftWithoutPeriod($eProducer, $cDistribution);

		$distributions = [];

		foreach($cDistribution as $eDistribution) {
			$distributions[] = $eDistribution;
		}

		$this->hold($eProducer, $cDistribution, ...$distributions);

		$this->connect($this->userProducer);

		return [$eContract, $eContractDraft, $eContractUndated];

	}

	/** Les identifiants d'une liste de contrats, dans l'ordre croissant : l'ordre des fiches n'est pas jugé ici. */
	private function sorted(\Collection $cContract): array {

		$ids = $cContract->getIds();
		sort($ids);

		return $ids;

	}

	/**
	 * La page telle que la route la prépare. Les rattachements sont mémoïsés par processus
	 * (`ProducerLib::getMemorizedByProducer()`) : la remise à zéro fait relire au rattachement ce que le décor
	 * vient d'écrire.
	 */
	private function readList(Producer $eProducer, string $side): \stdClass {

		new \ReflectionProperty(ProducerLib::class, 'cProducerByProducer')->setValue(NULL, []);

		$url = match($side) {
			Contract::PRODUCER => 'ferme/'.$this->structureFirst.'/amap/'.$eProducer['id'].'/contrats',
			Contract::AMAP => 'ferme/'.$this->amap.'/producteurs/'.$eProducer['id'].'/contrats'
		};

		$action = $this->executePageAction($url, [], 'GET');

		$this->assertTrue($action instanceof \ViewAction, 'la page Contrats ne s\'ouvre pas sur '.$url);

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/** La page Contrats du bureau, sous le compte connecté. */
	private function readAmap(): \stdClass {

		new \ReflectionProperty(ProducerLib::class, 'cProducerByProducer')->setValue(NULL, []);

		$action = $this->executePageAction('ferme/'.$this->amap.'/producteurs/contrats', [], 'GET');

		$this->assertTrue($action instanceof \AmapAction, 'la page Contrats du bureau ne s\'ouvre pas ('.($action === NULL ? 'aucune action' : get_class($action)).')');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	private function renderAmap(\stdClass $data): string {
		return new ContractUi()->getAmapList($data->eStructure, $data->cProducer, $data->cContractFinished, $data->finishedOlder, $data->finishedAll, $data->finishedPlaces);
	}

	private function renderList(\stdClass $data): string {
		return new ContractUi()->getList($data->eStructure, $data->eProducer, $data->cContract, $data->cContractFinished, $data->finishedOlder, $data->finishedAll, $data->finishedPlaces, $data->cDistributionHeld, $data->side, $data->create);
	}

}
?>
