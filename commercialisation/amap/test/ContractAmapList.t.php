<?php
namespace amap;

/**
 * La page Contrats du bureau, sous le menu Producteurs : `/ferme/{amap}/producteurs/contrats`.
 *
 * Ce qui s'y prouve :
 * 1. l'adresse mène à la page du bureau, et non à la fiche d'un producteur qui s'appellerait
 *    « contrats » ;
 * 2. elle rend les contrats en cours et à venir de chaque producteur actif, sous son nom, dans
 *    l'ordre des producteurs, et les terminés de tous ensemble, chacun avec son producteur ;
 * 3. un terminé reste à reconduire tant que son propre producteur n'a pas de suite : le contrat
 *    d'un autre producteur, lu dans la même liste, ne compte pas ;
 * 4. le producteur retiré du collectif n'y paraît pas, ni ses contrats ;
 * 5. elle ne s'ouvre qu'au bureau : ni le référent d'un producteur, qui lirait ceux des autres, ni
 *    le producteur, ni l'adhérent ;
 * 6. le bureau archive d'un rang un terminé encore ouvert, sur cette page et sur la page Contrats
 *    d'un producteur ; le référent y lit le même rang sans le geste.
 *
 * Décor : celui de `SubscriptionFixtureTest`, dont l'AMAP a pour propriétaire `USER`, qui fait le
 * bureau.
 *
 * Lancement : dev/test package=amap file=ContractAmapList
 */
class ContractAmapListTest extends SubscriptionFixtureTest {

	public function testTheBureauReadsTheContractsOfEveryProducer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContract] = $this->scene();

		$this->connect(self::USER);

		$eProducer = $eContract['producer'];

		$eContractFinished = $this->contract($eProducer, $this->day(-200), $this->day(-100));
		$this->open($eContractFinished);

		$eProducerSecond = $this->link($this->structureSecond);
		$eContractSecond = $this->contract($eProducerSecond, $this->day(10), $this->day(40));

		$data = $this->read();

		$this->assertTrue(in_array($eProducer['id'], $data->cProducer->getIds()) and in_array($eProducerSecond['id'], $data->cProducer->getIds()), 'la page ne lit pas les deux producteurs actifs');
		$this->assertEquals([$eContract['id']], $this->readProducer($data, $eProducer)['cContract']->getIds(), 'le premier producteur n\'a pas son seul contrat du moment en fiche');
		$this->assertEquals([$eContractSecond['id']], $this->readProducer($data, $eProducerSecond)['cContract']->getIds(), 'le second producteur n\'a pas son brouillon en fiche');
		$this->assertTrue($data->cContractFinished->offsetExists($eContractFinished['id']), 'le terminé n\'est pas parmi les terminés');
		$this->assertFalse($data->cContractFinished->offsetExists($eContract['id']), 'un contrat en cours est parmi les terminés');

		$html = $this->render($data);

		// Chaque producteur qui a des fiches mène à sa fiche, à l'endroit où la page le nomme.
		$positions = [];

		foreach($data->cProducer as $eProducerRead) {
			if($eProducerRead['cContract']->notEmpty()) {
				$positions[] = strpos($html, 'href="'.ProducerUi::urlSheet($eProducerRead).'"');
			}
		}

		$this->assertTrue(count($positions) >= 2 and in_array(FALSE, $positions, TRUE) === FALSE, 'un producteur qui a des contrats ne mène pas à sa fiche');

		$sorted = $positions;
		sort($sorted);

		$this->assertEquals($sorted, $positions, 'les producteurs ne viennent pas dans l\'ordre de la liste');

		$this->assertTrue(str_contains($html, ContractUi::urlContract($data->eStructure, $eContractFinished)), 'la liste ne mène pas au contrat terminé, côté collectif');
		$this->assertEquals($eProducer['producer']['name'], $data->cContractFinished[$eContractFinished['id']]['producer']['producer']['name'], 'la liste ne porte pas le nom du producteur de chaque terminé');

	}

	public function testTheSequelIsSoughtAtTheSameProducer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[, $eContract, $eProduct] = $this->scene();

		$this->connect(self::USER);

		// La formule du premier producteur sur le terminé du second, qu'aucun geste n'écrit : posée pour
		// que seule la garde du producteur sépare les deux contrats (`ContractLib::fillRenewable()`).
		$eProducerSecond = $this->link($this->structureSecond);
		$eContractFinished = $this->contract($eProducerSecond, $this->day(-200), $this->day(-100));
		$this->line($eContractFinished, $eProduct, ContractProductLib::getByContract($eContract)->first()['catalog']);
		$this->open($eContractFinished);

		$data = $this->read();

		$this->assertTrue($eContract['startAt'] > $eContractFinished['endAt'], 'témoin : le contrat du premier producteur ne commence pas après le terminé du second');
		$this->assertTrue($data->cContractFinished[$eContractFinished['id']]['renewable'], 'le terminé du second producteur passe pour suivi par le contrat d\'un autre producteur');
		$this->assertEquals(Contract::FINISHED_RENEW, $data->cContractFinished[$eContractFinished['id']]['finishedAs'], 'le terminé du second producteur n\'est pas à reconduire');

	}

	public function testARemovedProducerIsNotRead(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eProducerSecond = $this->link($this->structureSecond);
		$eContractSecond = $this->contract($eProducerSecond, $this->day(10), $this->day(40));

		$this->assertTrue(in_array($eProducerSecond['id'], $this->read()->cProducer->getIds()), 'témoin : le producteur actif n\'est pas lu');

		ProducerLib::archive($eProducerSecond);

		$data = $this->read();

		$this->assertFalse(in_array($eProducerSecond['id'], $data->cProducer->getIds()), 'le producteur retiré est lu');
		$this->assertFalse(str_contains($this->render($data), ContractUi::urlContract($data->eStructure, $eContractSecond)), 'un contrat du producteur retiré est rendu');

	}

	public function testOnlyTheBureauOpensThePage(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eProducer = $this->link($this->structureFirst);

		$eStructureAmap = $this->getStructure($this->amap);

		$eUserReferent = $this->createUser('zztest.bureau.referent@example.org', 'Référent');
		$eUserAdherent = $this->createUser('zztest.bureau.adherent@example.org', 'Adhérent');

		$this->customer($eStructureAmap, 'zzReferent', $eUserReferent);
		$this->customer($eStructureAmap, 'zzAdherent', $eUserAdherent);

		$this->designate($eProducer, $eUserReferent);

		$path = 'ferme/'.$this->amap.'/producteurs/contrats';

		$expected = [
			'bureau' => [self::USER, [\AmapAction::class, NULL]],
			'référent' => [$eUserReferent['id'], [\NotAllowedAction::class, 'canManage']],
			'producteur' => [$this->userProducer, [\NotAllowedAction::class, 'canManage']],
			'adhérent' => [$eUserAdherent['id'], [\NotAllowedAction::class, 'canManage']]
		];

		foreach($expected as $actor => [$user, $result]) {

			$this->connect($user);

			$this->assertEquals($result, $this->executePage($path, [], 'GET'), $path.' pour le '.$actor);

		}

		// Témoin : le référent lit bien les contrats de son producteur sous sa fiche.
		$this->connect($eUserReferent['id']);

		$this->assertEquals([\DynamicAction::class, NULL], $this->executePage('ferme/'.$this->amap.'/producteurs/'.$eProducer['id'].'/contrats', [], 'GET'), 'témoin : le référent ne lit pas les contrats de son producteur');

	}

	/**
	 * Un terminé encore ouvert, déjà suivi : le bureau a « Archiver » sur son rang, sur sa page
	 * Contrats et sur celle du producteur ; le référent du producteur lit le rang sur la seconde,
	 * sans le geste, que l'action lui refuserait.
	 */
	public function testTheBureauArchivesFromTheRowAndTheReferentDoesNot(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, $eProduct] = $this->scene();

		$this->connect(self::USER);

		$eProducer = $eContract['producer'];

		// La formule du contrat de la scène, qui prend ainsi sa suite.
		$eContractFinished = $this->contract($eProducer, $this->day(-200), $this->day(-100));
		$this->line($eContractFinished, $eProduct, ContractProductLib::getByContract($eContract)->first()['catalog']);
		$this->open($eContractFinished);

		$eUserReferent = $this->createUser('zztest.bureau.archive.referent@example.org', 'Référent');
		$this->customer($eStructureAmap, 'zzReferent', $eUserReferent);
		$this->designate($eProducer, $eUserReferent);

		$data = $this->read();

		$this->assertEquals(Contract::FINISHED_ARCHIVE, $data->cContractFinished[$eContractFinished['id']]['finishedAs'], 'le terminé suivi n\'est pas à archiver');
		$this->assertTrue(str_contains($this->render($data), ContractUi::urlArchive($eContractFinished, Contract::AMAP)), 'le bureau n\'a pas l\'archivage du terminé sur sa page Contrats');
		$this->assertTrue(str_contains($this->renderProducerList($eProducer), ContractUi::urlArchive($eContractFinished, Contract::AMAP)), 'le bureau n\'a pas l\'archivage du terminé sur la page Contrats du producteur');

		$this->connect($eUserReferent['id']);

		$html = $this->renderProducerList($eProducer);

		$this->assertTrue(str_contains($html, ContractUi::urlContract($eStructureAmap, $eContractFinished)), 'témoin : le référent ne lit pas le rang du terminé');
		$this->assertFalse(str_contains($html, ContractUi::urlArchive($eContractFinished, Contract::AMAP)), 'le référent a l\'archivage d\'un terminé');

	}

	/** La page Contrats d'un producteur côté collectif, rendue sous le compte connecté. */
	private function renderProducerList(Producer $eProducer): string {

		new \ReflectionProperty(ProducerLib::class, 'cProducerByProducer')->setValue(NULL, []);

		$action = $this->executePageAction('ferme/'.$this->amap.'/producteurs/'.$eProducer['id'].'/contrats', [], 'GET');

		$this->assertTrue($action instanceof \ViewAction, 'la page Contrats du producteur ne s\'ouvre pas');

		$data = new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

		return new ContractUi()->getList($data->eStructure, $data->eProducer, $data->cContract, $data->cContractFinished, $data->finishedOlder, $data->finishedAll, $data->finishedPlaces, $data->cDistributionHeld, $data->side, $data->create);

	}

	/** La page telle que la route la prépare, sous le compte connecté. */
	private function read(): \stdClass {

		new \ReflectionProperty(ProducerLib::class, 'cProducerByProducer')->setValue(NULL, []);

		$action = $this->executePageAction('ferme/'.$this->amap.'/producteurs/contrats', [], 'GET');

		$this->assertTrue($action instanceof \AmapAction, 'la page Contrats du bureau ne s\'ouvre pas ('.($action === NULL ? 'aucune action' : get_class($action)).')');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/** Le producteur tel que la page l'a posé, ses fiches comprises. */
	private function readProducer(\stdClass $data, Producer $eProducer): Producer {
		return $data->cProducer->find(fn(Producer $eProducerRead) => $eProducerRead->is($eProducer))->first();
	}

	private function render(\stdClass $data): string {
		return new ContractUi()->getAmapList($data->eStructure, $data->cProducer, $data->cContractFinished, $data->finishedOlder, $data->finishedAll, $data->finishedPlaces);
	}

	private function createUser(string $email, string $lastName): \user\User {

		// Construit à la main comme dans `ReferentTest::createUser()` : l'inscription construit le
		// compte avec son mot de passe et sa confirmation, que ces comptes de décor n'ont pas, et
		// aucun ne se connecte autrement que par `connect()`.
		$eUser = new \user\User([
			'firstName' => 'zzTest',
			'lastName' => $lastName,
			'email' => $email,
			'visibility' => \user\User::PRIVATE,
			'roleCustomer' => TRUE,
			'roleProducer' => FALSE,
			'roleConsultant' => FALSE,
			'roleTeacher' => FALSE
		]);

		$fw = new \FailWatch();

		\user\UserLib::create($eUser);

		$this->assertTrue($fw->ok(), 'création du compte '.$email.' : '.json_encode($fw->get()));

		return $this->getUser($eUser['id']);

	}

	/** La désignation par le panneau du bureau, `build()` compris. */
	private function designate(Producer $eProducer, \user\User $eUser): void {

		$eReferent = new Referent(['producer' => $eProducer]);

		ReferentLib::prepareCreate($eReferent);

		$fw = new \FailWatch();

		$eReferent->build(ReferentLib::getPropertiesCreate(), ['user' => $eUser['id']], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('désignation de '.$eUser['email'].' refusée : '.json_encode($fw->get())));

		ReferentLib::create($eReferent);

	}

}
?>
