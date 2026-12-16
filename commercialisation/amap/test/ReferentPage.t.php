<?php
namespace amap;

/**
 * La page des référents du bureau (R4, lecture A retenue le 10/10) : les producteurs actifs que
 * personne ne suit, avec leurs contrats publiés et pas encore terminés, puis une ligne par personne
 * avec les producteurs qu'elle suit.
 *
 * Ce qui s'y prouve :
 * 1. les référents se regroupent par personne, triés par nom, chacun avec ses producteurs dans
 *    l'ordre de la liste des producteurs, et un producteur retiré de l'AMAP ne compte ni comme suivi
 *    ni comme producteur sans référent ; un producteur sans référent ni contrat publié à venir ou en
 *    cours reste sans référent ;
 * 2. la roue d'un référent retire chacune de ses désignations, comme sur la fiche, et désigner part
 *    du bouton de la tête, qui ouvre le panneau à plusieurs producteurs : un producteur sans référent
 *    n'a plus de roue ;
 * 2 bis. « Tous ses producteurs », à partir de deux : la roue poste les désignations actives de la
 *    personne, la route les retire et garde celle d'un producteur retiré, et refuse un lot qui mêle
 *    deux personnes ou deux AMAP, ou qu'envoie un compte qui n'est pas du bureau ;
 * 3. la page reste au bureau de l'AMAP : ni un référent qui n'en est pas, ni le bureau d'une autre
 *    AMAP n'y entrent ;
 * 4. une AMAP sans producteur rend un écran vide, dont l'invitation ramène à la page, et sans le
 *    bouton de la tête.
 *
 * Décor : celui de `SubscriptionFixtureTest`, dont les deux comptes fictifs (producteur et salarié)
 * deviennent adhérents puis référents dans la transaction de chaque méthode, plus une seconde AMAP
 * pour le bureau qui n'est pas celui de la page. Elle porte le nom de celle de `Producer.t.php` pour
 * ne semer qu'une structure dans la base de dev, et se retrouve par ce nom à chaque lancement.
 *
 * Lancement : dev/test package=amap file=ReferentPage
 */
class ReferentPageTest extends SubscriptionFixtureTest {

	const NAME_AMAP_SECOND = 'zzTest L\'AMAP des Coteaux 🌾';

	protected int $amapSecond;

	/** La raison du refus du semis propre à ce fichier, rendue par assertFixtures(). */
	private ?string $secondFailure = NULL;

	public function init(): void {

		parent::init();

		$eUserInitial = \user\ConnectionLib::getOnline();

		try {
			$this->amapSecond = $this->seedStructure(\structure\Structure::AMAP, self::NAME_AMAP_SECOND, $this->getUser(self::USER))['id'];
		} catch(\Throwable $e) {
			$this->secondFailure = $e->getMessage().' ('.$e->getFile().':'.$e->getLine().')';
		}

		$this->forgetSeed();

		\user\ConnectionLib::setOnline($eUserInitial);

	}

	protected function assertFixtures(): bool {

		if(parent::assertFixtures() === FALSE) {
			return FALSE;
		}

		if($this->secondFailure !== NULL) {
			$this->assertFail('semis de la seconde AMAP refusé : '.$this->secondFailure);
			return FALSE;
		}

		return TRUE;

	}

	public function testGroupsReferentsByPerson(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureAmap = $this->getStructure($this->amap);

		$eProducerMain = $this->link($this->producer);
		$eProducerFirst = $this->link($this->structureFirst);
		$eProducerSecond = $this->link($this->structureSecond);

		$eContractRunning = $this->contract($eProducerMain, $this->day(-5), $this->day(30));
		$this->open($eContractRunning);

		$eContractFinished = $this->contract($eProducerMain, $this->day(-60), $this->day(-30));
		$this->open($eContractFinished);

		$eContractUpcoming = $this->contract($eProducerMain, $this->day(10), $this->day(50));
		$this->open($eContractUpcoming);

		$this->contract($eProducerMain, $this->day(5), $this->day(40));

		$eUserEmployee = $this->getUser($this->userEmployee);
		$eUserProducer = $this->getUser($this->userProducer);

		$eCustomerEmployee = $this->customer($eStructureAmap, 'Salarié', $eUserEmployee);
		$eCustomerProducer = $this->customer($eStructureAmap, 'Producteur', $eUserProducer);

		$eReferentEmployeeFirst = $this->designate($eProducerFirst, $eUserEmployee);
		$eReferentEmployeeSecond = $this->designate($eProducerSecond, $eUserEmployee);
		$eReferentProducerFirst = $this->designate($eProducerFirst, $eUserProducer);

		$this->connect(self::USER);

		$data = $this->viewData('ferme/'.$this->amap.'/referents');

		$this->assertEquals([$eUserProducer['id'], $eUserEmployee['id']], $this->ids($data->cUserReferent), 'une ligne par personne, triée par nom');

		$this->assertEquals(
			[
				[$eReferentProducerFirst['id']],
				[$eReferentEmployeeFirst['id'], $eReferentEmployeeSecond['id']]
			],
			[
				$this->ids($data->cUserReferent[$eUserProducer['id']]['cReferent']),
				$this->ids($data->cUserReferent[$eUserEmployee['id']]['cReferent'])
			],
			'chaque personne porte ses désignations, dans l\'ordre des producteurs'
		);

		$this->assertEquals([$eProducerMain['id']], $this->ids($data->cProducerOrphan), 'seul le producteur que personne ne suit est sans référent');

		$this->assertEquals(
			[$eContractRunning['id'], $eContractUpcoming['id']],
			$this->ids($data->cProducerOrphan->first()['cContractUnfinished']),
			'le producteur sans référent porte ses contrats publiés à venir ou en cours, ni le terminé ni le brouillon'
		);

		$html = $this->page();

		$this->assertEquals(
			[TRUE, TRUE, TRUE, TRUE],
			[
				str_contains($html, 'href="'.ProducerUi::urlSheet($eProducerFirst).'"'),
				str_contains($html, 'href="'.ProducerUi::urlSheet($eProducerSecond).'"'),
				str_contains($html, 'href="'.ProducerUi::urlSheet($eProducerMain).'"'),
				str_contains($html, 'href="'.CustomerUi::url($eCustomerEmployee).'"')
			],
			'chaque producteur mène à sa fiche, et le nom du référent à sa fiche d\'adhérent'
		);

		$this->assertEquals(
			[1, 1],
			[
				substr_count($html, 'href="'.CustomerUi::url($eCustomerEmployee).'"'),
				substr_count($html, 'href="'.CustomerUi::url($eCustomerProducer).'"')
			],
			'la fiche d\'un référent s\'ouvre par son nom seulement, la roue ne portant que les retraits'
		);

		$this->assertEquals(
			[3, 1, 1, 1, 1, 0, 0, 0],
			[
				substr_count($html, 'data-ajax="/amap/referent:doDelete"'),
				substr_count($html, 'post-id="'.$eReferentEmployeeFirst['id'].'"'),
				substr_count($html, 'post-id="'.$eReferentEmployeeSecond['id'].'"'),
				substr_count($html, 'post-id="'.$eReferentProducerFirst['id'].'"'),
				substr_count($html, 'href="'.ReferentUi::urlCreateCollection($eStructureAmap).'"'),
				substr_count($html, ReferentUi::urlCreate($eProducerMain)),
				substr_count($html, ReferentUi::urlCreate($eProducerFirst)),
				substr_count($html, ReferentUi::urlCreate($eProducerSecond))
			],
			'la roue d\'un référent retire chacune de ses désignations, et désigner ne part que du bouton de la tête'
		);

		$this->assertEquals(
			[1, [$eReferentEmployeeFirst['id'], $eReferentEmployeeSecond['id']]],
			[substr_count($html, 'data-ajax="/amap/referent:doDeleteCollection"'), $this->getDeleteCollectionIds($html)],
			'« Tous ses producteurs » ne vient qu\'à qui en suit deux, et porte ses deux désignations'
		);

		ProducerLib::archive($eProducerSecond);

		$data = $this->viewData('ferme/'.$this->amap.'/referents');

		$this->assertEquals(
			[[$eReferentEmployeeFirst['id']], [$eProducerMain['id']]],
			[
				$this->ids($data->cUserReferent[$eUserEmployee['id']]['cReferent']),
				$this->ids($data->cProducerOrphan)
			],
			'un producteur retiré n\'est ni suivi ni sans référent'
		);

	}

	public function testDeletesAllProducersOfAPerson(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eProducerMain = $this->link($this->producer);
		$eProducerFirst = $this->link($this->structureFirst);
		$eProducerSecond = $this->link($this->structureSecond);

		$eUserEmployee = $this->getUser($this->userEmployee);
		$eUserProducer = $this->getUser($this->userProducer);

		$this->customer($this->getStructure($this->amap), 'Salarié', $eUserEmployee);
		$this->customer($this->getStructure($this->amap), 'Producteur', $eUserProducer);

		$eReferentMain = $this->designate($eProducerMain, $eUserEmployee);
		$eReferentFirst = $this->designate($eProducerFirst, $eUserEmployee);
		$eReferentSecond = $this->designate($eProducerSecond, $eUserEmployee);
		$eReferentOther = $this->designate($eProducerFirst, $eUserProducer);

		ProducerLib::archive($eProducerMain);

		$ids = $this->getDeleteCollectionIds($this->page());

		$this->assertEquals([$eReferentFirst['id'], $eReferentSecond['id']], $ids, 'la roue ne poste que les désignations des producteurs actifs');

		$this->connect($this->userEmployee);

		$this->assertEquals(
			[\NotAllowedAction::class, 'canDelete'],
			$this->executePage('amap/referent:doDeleteCollection', ['ids' => $ids]),
			'un référent qui n\'est pas du bureau retire des désignations'
		);

		$this->connect(self::USER);

		$this->assertTrue(
			$this->isRefusedAsMixed($this->executePage('amap/referent:doDeleteCollection', ['ids' => [$eReferentFirst['id'], $eReferentOther['id']]])),
			'un lot qui mêle deux personnes passe'
		);

		$this->assertEquals(
			[\ReloadAction::class, 'Referent::deletedCollection', NULL],
			$this->actionOutcome('amap/referent:doDeleteCollection', ['ids' => $ids]),
			'« Tous ses producteurs » ne se joue pas'
		);

		$this->assertEquals(
			[$eReferentMain['id'], $eReferentOther['id']],
			$this->sortedIds(Referent::model()->select('id')->whereId('IN', [$eReferentMain['id'], $eReferentFirst['id'], $eReferentSecond['id'], $eReferentOther['id']])->getCollection()),
			'restent la désignation du producteur retiré et celle de l\'autre personne'
		);

	}

	public function testDeleteCollectionStaysInOneAmap(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eProducerFirst = $this->link($this->structureFirst);

		// Le même compte au bureau des deux AMAP (propriétaire de la seconde, `init()`), et la même
		// personne référente dans les deux : seule la borne d'AMAP refuse le lot.
		$eProducerElsewhere = new Producer([
			'amap' => $this->getStructure($this->amapSecond),
			'producer' => $this->getStructure($this->structureSecond),
			'user' => $this->getUser($this->userProducer)
		]);

		$this->createProducer($eProducerElsewhere, $this->getUser($this->userProducer));

		$eProducerElsewhere = Producer::model()
			->select(Producer::getSelection())
			->whereId($eProducerElsewhere['id'])
			->get();

		$eUserEmployee = $this->getUser($this->userEmployee);

		$eReferentHere = $this->designate($eProducerFirst, $eUserEmployee);
		$eReferentElsewhere = $this->designate($eProducerElsewhere, $eUserEmployee);

		$this->connect(self::USER);

		$this->assertTrue(
			$this->isRefusedAsMixed($this->executePage('amap/referent:doDeleteCollection', ['ids' => [$eReferentHere['id'], $eReferentElsewhere['id']]])),
			'un lot qui mêle deux AMAP passe, pour un compte du bureau des deux'
		);

		$this->assertEquals(
			2,
			Referent::model()->whereId('IN', [$eReferentHere['id'], $eReferentElsewhere['id']])->count(),
			'le lot refusé a retiré une désignation'
		);

	}

	public function testAnOrphanWithoutContractStaysOrphan(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eProducerFirst = $this->link($this->structureFirst);

		$data = $this->viewData('ferme/'.$this->amap.'/referents');

		if($this->assertDecorPresent($data->cProducerOrphan->find(fn(Producer $eProducer) => $eProducer['cContractUnfinished']->empty())->count() === $data->cProducerOrphan->count(), 'une AMAP du décor dont aucun producteur n\'a de contrat publié à venir ou en cours') === FALSE) {
			return;
		}

		$this->assertTrue(in_array($eProducerFirst['id'], $this->ids($data->cProducerOrphan), TRUE), 'le producteur que personne ne suit n\'est pas sans référent');

	}

	public function testStaysWithBureau(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eProducerFirst = $this->link($this->structureFirst);
		$eUserEmployee = $this->getUser($this->userEmployee);

		$this->customer($this->getStructure($this->amap), 'Salarié', $eUserEmployee);
		$this->designate($eProducerFirst, $eUserEmployee);

		$this->connect($this->userEmployee);

		$this->assertEquals(
			[\NotAllowedAction::class, 'canManage'],
			$this->executePage('ferme/'.$this->amap.'/referents', [], 'GET'),
			'un référent qui n\'est pas du bureau n\'ouvre pas la page'
		);

	}

	public function testStaysWithItsOwnBureau(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		$eStructureSecond = $this->getStructure($this->amapSecond);

		// Le membre est une ligne de la structure qu'il rejoint, qui l'écrit
		$this->inStructure($eStructureSecond, fn() => \structure\MemberLib::create(new \structure\Member([
			'user' => $this->getUser($this->userEmployee),
			'structure' => $eStructureSecond,
			'role' => \structure\RoleLib::getOne($eStructureSecond, 'admin'),
			'status' => \structure\Member::IN
		])));

		$this->connect($this->userEmployee);

		$this->assertEquals(
			[
				[\NotAllowedAction::class, 'canManage'],
				$this->amapSecond
			],
			[
				$this->executePage('ferme/'.$this->amap.'/referents', [], 'GET'),
				$this->viewData('ferme/'.$this->amapSecond.'/referents')->eStructure['id']
			],
			'le bureau d\'une autre AMAP n\'ouvre pas la page, et ouvre celle de la sienne'
		);

	}

	public function testWithoutProducer(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$this->connect(self::USER);

		if($this->assertDecorPresent(ProducerLib::getByAmap($this->getStructure($this->amap))->empty(), 'une AMAP du décor sans producteur actif') === FALSE) {
			return;
		}

		$html = $this->page();

		$this->assertTrue(
			str_contains($html, 'href="'.ProducerUi::urlInvite($this->getStructure($this->amap), \structure\RoleLib::getOne($this->getStructure($this->amap), 'producer'), 'referent').'"'),
			'sans producteur, l\'invitation de l\'écran vide ne ramène pas à la page des référents'
		);

		$this->assertFalse(
			str_contains($html, ReferentUi::urlCreateCollection($this->getStructure($this->amap))),
			'sans producteur, la tête propose de désigner quelqu\'un que personne ne pourrait suivre'
		);

	}

	/**
	 * La page telle que la vue la rend, sur la donnée de la route. Les deux appels de `view/referent.v.php`
	 * et non la vue elle-même : les noms de vue sont globaux au processus (`View::__construct()`), et
	 * `create` est aussi celui d'autres fichiers que la suite charge avant celui-ci.
	 */
	private function page(): string {

		$data = $this->viewData('ferme/'.$this->amap.'/referents');

		$uiReferent = new ReferentUi();

		return $uiReferent->getPageTitle($data->eStructure, $data->cProducer->notEmpty()).$uiReferent->getPage($data->eStructure, $data->cProducer, $data->cUserReferent, $data->cProducerOrphan, $data->eRoleProducer);

	}

	private function designate(Producer $eProducer, \user\User $eUser): Referent {

		$eReferent = new Referent(['producer' => $eProducer, 'user' => $eUser]);

		// Sans `build()` : l'étape `designable` relit les adhérents qui ont un compte, que le décor vient
		// de poser lui-même, et ce fichier pèse la page qui lit les désignations, pas le panneau qui les écrit.
		ReferentLib::create($eReferent);

		return $eReferent;

	}

	private function ids(\Collection $c): array {
		return array_values($c->getIds());
	}

	private function sortedIds(\Collection $c): array {

		$ids = $this->ids($c);

		sort($ids);

		return $ids;

	}

	/** Le refus de `ReferentLib::validateCollection()`, et non une garde de droit passée avant elle. */
	private function isRefusedAsMixed(array $outcome): bool {

		return (
			$outcome[0] === \NotExpectedAction::class and
			str_contains((string)$outcome[1], 'Referents of more than one user or AMAP')
		);

	}

	/** Les désignations que poste « Tous ses producteurs », dans l'ordre de la roue. */
	private function getDeleteCollectionIds(string $html): array {

		if(preg_match('/data-ajax="\/amap\/referent:doDeleteCollection"((?: post-ids\[[0-9]+\]="[0-9]+")+)/', $html, $match) === 0) {
			return [];
		}

		preg_match_all('/post-ids\[[0-9]+\]="([0-9]+)"/', $match[1], $matches);

		return array_map(intval(...), $matches[1]);

	}

}
?>
