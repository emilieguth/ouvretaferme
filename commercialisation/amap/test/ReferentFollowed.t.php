<?php
namespace amap;

/**
 * « Mes producteurs », la liste d'un référent hors du bureau (chantier AMAP, bureau-et-referents C).
 *
 * Ce qui s'y prouve, sur la donnée que la page prépare :
 * 1. chaque ligne porte les autres référents du producteur, sans le lecteur, et la désignation du
 *    lecteur, dont la date dit depuis quand il suit le producteur ;
 * 2. les contrats en cours et les brouillons, ceux-ci menant au brouillon seul, puis à la liste des
 *    contrats dès qu'il y en a deux ;
 * 3. « Ouvrir un contrat » ne se propose que chez le producteur qui tient une date à venir ;
 * 4. la liste du bureau et la lecture des contrats sans brouillons ne changent pas.
 *
 * La forme des lignes, aux deux largeurs, se juge dans Chrome.
 *
 * Décor : `SubscriptionFixtureTest`, un contrat publié du premier producteur, tenu à toutes les dates
 * de la saison. Le référent est le salarié du décor, adhérent de l'AMAP avec son compte ; la
 * co-référente est un compte fictif que ce fichier crée dans la transaction.
 *
 * Isolation : une transaction par méthode, annulée en tearDown().
 *
 * Lancement : dev/test package=amap file=ReferentFollowed
 */
class ReferentFollowedTest extends SubscriptionFixtureTest {

	const EMAIL_OTHER = 'zztest.referent.suivi@example.org';

	/** Une date de désignation que rien d'autre dans le décor ne porte, pour la distinguer de l'arrivée du producteur. */
	const DESIGNATED_AT = '2025-03-04 09:00:00';

	public function testTheListNamesTheOthersAndTheContracts(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, , , $cDistribution] = $this->scene();

		$this->connect(self::USER);

		$eProducer = $eContract['producer'];
		$eProducerSecond = $this->link($this->structureSecond);

		$eUserReader = $this->getUser($this->userEmployee);
		$this->customer($eStructureAmap, 'Référent', $eUserReader);

		$eUserOther = $this->createUser(self::EMAIL_OTHER);
		$this->customer($eStructureAmap, 'Co-référente', $eUserOther);

		$eReferentReader = $this->designate($eProducer, $eUserReader);
		$eReferentOther = $this->designate($eProducer, $eUserOther);
		$this->designate($eProducerSecond, $eUserReader);

		Referent::model()->update($eReferentReader, ['createdAt' => self::DESIGNATED_AT]);

		$eContractDraft = $this->contract($eProducer, $this->getDeliveryDate($this->nth($cDistribution, 0)), $this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1)));

		$this->connect($this->userEmployee);

		$data = $this->viewData('ferme/'.$this->amap.'/producteurs');

		if($this->assertDecorPresent($data->bureau === FALSE, 'le salarié du décor n\'est pas du bureau de l\'AMAP') === FALSE) {
			return;
		}

		$this->assertEquals([$eProducer['id'], $eProducerSecond['id']], $this->sortedIds($data->cProducer), 'la liste ne porte pas les deux producteurs suivis');

		$eProducerRead = $this->read($data, $eProducer);
		$eProducerSecondRead = $this->read($data, $eProducerSecond);

		$this->assertEquals([$eReferentOther['id']], $eProducerRead['cReferent']->getIds(), 'la ligne ne nomme pas la co-référente seule, sans le lecteur');
		$this->assertTrue($eProducerSecondRead['cReferent']->empty(), 'un producteur que le lecteur suit seul nomme quelqu\'un');

		$this->assertEquals([$eReferentReader['id'], self::DESIGNATED_AT], [$eProducerRead['eReferent']['id'], $eProducerRead['eReferent']['createdAt']], 'la ligne ne porte pas la désignation du lecteur et sa date');

		$this->assertEquals(
			[[$eContract['id']], [$eContractDraft['id']], []],
			[$eProducerRead['cContractUnfinished']->getIds(), $eProducerRead['cContractDraft']->getIds(), $eProducerSecondRead['cContractDraft']->getIds()],
			'les contrats en cours et les brouillons ne sont pas ceux de chaque producteur'
		);

		$this->assertEquals([TRUE, FALSE], [$eProducerRead['prepare'], $eProducerSecondRead['prepare']], '« Ouvrir un contrat » ne suit pas les dates tenues');

		$html = $this->render($data);

		$this->assertEquals(
			[TRUE, TRUE, FALSE],
			[
				str_contains($html, 'href="'.ContractUi::urlContract($eStructureAmap, $eContractDraft).'"'),
				str_contains($html, 'href="'.ContractUi::urlCreate($eStructureAmap, $eProducer).'"'),
				str_contains($html, 'href="'.ContractUi::urlCreate($eStructureAmap, $eProducerSecond).'"')
			],
			'le brouillon seul ne mène pas au brouillon, ou « Ouvrir un contrat » ne suit pas la donnée'
		);

		$this->connect(self::USER);

		$eContractDraftSecond = $this->contract($eProducer, $this->getDeliveryDate($this->nth($cDistribution, 0)), $this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1)));

		$this->connect($this->userEmployee);

		$data = $this->viewData('ferme/'.$this->amap.'/producteurs');

		$this->assertEquals([$eContractDraft['id'], $eContractDraftSecond['id']], $this->sortedIds($this->read($data, $eProducer)['cContractDraft']), 'les deux brouillons ne sont pas lus');

		$html = $this->render($data);

		$this->assertEquals(
			[TRUE, FALSE],
			[
				str_contains($html, 'href="'.ContractUi::url($eStructureAmap, $eProducer).'"'),
				str_contains($html, 'href="'.ContractUi::urlContract($eStructureAmap, $eContractDraft).'"')
			],
			'deux brouillons ne mènent pas à la liste des contrats'
		);

	}

	public function testTheBureauListAndTheOtherReadersStay(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		[$eStructureAmap, $eContract, , , $cDistribution] = $this->scene();

		$this->connect(self::USER);

		$eProducer = $eContract['producer'];

		$eUserReader = $this->getUser($this->userEmployee);
		$this->customer($eStructureAmap, 'Référent', $eUserReader);

		$eReferentReader = $this->designate($eProducer, $eUserReader);

		$this->contract($eProducer, $this->getDeliveryDate($this->nth($cDistribution, 0)), $this->getDeliveryDate($this->nth($cDistribution, $cDistribution->count() - 1)));

		$data = $this->viewData('ferme/'.$this->amap.'/producteurs');

		if($this->assertDecorPresent($data->bureau, 'le propriétaire de l\'AMAP n\'est pas du bureau') === FALSE) {
			return;
		}

		$eProducerRead = $this->read($data, $eProducer);

		$this->assertTrue(in_array($eReferentReader['id'], $eProducerRead['cReferent']->getIds()), 'la liste du bureau ne nomme plus chaque référent');
		$this->assertEquals([FALSE, FALSE, FALSE], [$eProducerRead->offsetExists('eReferent'), $eProducerRead->offsetExists('cContractDraft'), $eProducerRead->offsetExists('prepare')], 'la liste du bureau prépare ce que seule celle du référent lit');

		// La page « Référents » lit les contrats sans brouillons (`page/referent.p.php`).
		$cProducer = new \Collection([$eProducer['id'] => clone $eProducer]);

		ContractLib::fillUnfinishedByProducers($cProducer);

		$this->assertEquals([[$eContract['id']], FALSE], [$cProducer[$eProducer['id']]['cContractUnfinished']->getIds(), $cProducer[$eProducer['id']]->offsetExists('cContractDraft')], 'la lecture sans brouillons ne rend plus les seuls contrats publiés');

	}

	private function read(\stdClass $data, Producer $eProducer): Producer {
		return $data->cProducer->find(fn(Producer $eProducerRead) => $eProducerRead->is($eProducer), limit: 1, clone: FALSE);
	}

	private function sortedIds(\Collection $c): array {

		$ids = $c->getIds();
		sort($ids);

		return $ids;

	}

	/** La liste telle que la vue la rend (`view/producer.v.php`). */
	private function render(\stdClass $data): string {
		return new ProducerUi()->getList($data->eStructure, $data->cProducer, $data->eRoleProducer, $data->status, TRUE, $data->bureau);
	}

	/** Un compte fictif, construit à la main comme dans `ContractAmapListTest::createUser()`. */
	private function createUser(string $email): \user\User {

		$eUser = new \user\User([
			'firstName' => 'zzTest',
			'lastName' => 'Co-référente',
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
	private function designate(Producer $eProducer, \user\User $eUser): Referent {

		$eReferent = new Referent(['producer' => $eProducer]);

		ReferentLib::prepareCreate($eReferent);

		$fw = new \FailWatch();

		$eReferent->build(ReferentLib::getPropertiesCreate(), ['user' => $eUser['id']], new \PropertyList('create'));

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('désignation de '.$eUser['email'].' refusée : '.json_encode($fw->get())));

		ReferentLib::create($eReferent);

		return $eReferent;

	}

}
?>
