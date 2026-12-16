<?php
namespace amap;

/**
 * Le bureau dispense un adhérent des permanences de la charte (lot manquantes-dispense-permanences).
 *
 * Ce qui s'y prouve :
 * 1. le bureau pose la dispense depuis la roue de la fiche et la retire au même endroit ; deux poses
 *    n'écrivent qu'une ligne, et la ligne porte l'AMAP de la fiche ;
 * 2. un dispensé ne doit rien à la charte : « Mes permanences » ne compte rien contre lui et le dit
 *    dispensé, même sans inscription, la tuile du tableau de bord ne lui propose aucun poste, la fiche
 *    du bureau le dit dispensé et compte ses permanences sans nombre exigé. Il garde ses inscriptions ;
 * 3. une AMAP qui ne tient pas les permanences n'en dispense personne : la fiche n'offre rien à
 *    poser, et la route refuse ; une fiche retirée ou absorbée non plus ;
 * 4. la fusion de deux fiches passe la dispense de la fiche absorbée à la fiche conservée, par la
 *    voie de fusion du produit (`selling\CustomerMergeLib::merge()`).
 *
 * Le bilan du bureau, qui sort les dispensés de son compte, s'éprouve dans `ReviewTest`.
 *
 * Décor : `SubscriptionFixtureTest`, Jeanne reliée au compte salarié du décor, sans contrat : une
 * permanence se tient sans souscrire.
 *
 * Lancement : dev/test package=amap file=DutyExemption
 */
class DutyExemptionTest extends SubscriptionFixtureTest {

	public function testTheOfficeExemptsAndWithdraws(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructure, , $eCustomer] = $this->exemptionScene();

		$this->assertEquals(FALSE, $this->sheet($eCustomer)['dutyExempt'], 'un adhérent naît dispensé');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/customer:doExemptDuties', ['id' => $eCustomer['id']]), 'le bureau ne dispense pas');
		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/customer:doExemptDuties', ['id' => $eCustomer['id']]), 'une seconde dispense lève');

		$cDutyExemption = DutyExemption::model()
			->select(['amap', 'customer'])
			->whereCustomer($eCustomer)
			->getCollection();

		$this->assertEquals(1, $cDutyExemption->count(), 'deux dispenses n\'écrivent pas une seule ligne');
		$this->assertTrue($cDutyExemption->first()['amap']->is($eStructure), 'la dispense ne porte pas l\'AMAP de la fiche');
		$this->assertEquals(TRUE, $this->sheet($eCustomer)['dutyExempt'], 'la fiche ne lit pas la dispense');

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/customer:doUnexemptDuties', ['id' => $eCustomer['id']]), 'le bureau ne retire pas la dispense');

		$this->assertEquals(0, DutyExemption::model()->whereCustomer($eCustomer)->count(), 'le retrait laisse la ligne');
		$this->assertEquals(FALSE, $this->sheet($eCustomer)['dutyExempt'], 'la fiche lit encore la dispense retirée');

	}

	public function testAnExemptMemberOwesNothing(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructure, $cDistribution, $eCustomer] = $this->exemptionScene();

		$this->dutiesRequired($eStructure, 2);

		$this->signup($this->duty($this->nth($cDistribution, 0)), $eCustomer);
		$this->duty($this->nth($cDistribution, 1));

		$data = $this->space($eStructure, '/permanences');

		$this->assertEquals([2, FALSE], [$data->dutiesRequired, $data->counts['exempt']], 'témoin : la charte ne demande pas deux permanences à Jeanne');
		$this->assertTrue($this->space($eStructure)->eDutyOpen->notEmpty(), 'témoin : la tuile ne propose aucun poste à Jeanne');

		DutyExemptionLib::exempt($eCustomer);

		$data = $this->space($eStructure, '/permanences');

		$this->assertEquals([NULL, TRUE, FALSE], [$data->dutiesRequired, $data->counts['exempt'], $data->counts['reached']], 'Mes permanences compte encore contre la charte, ou ne dit pas Jeanne dispensée');
		$this->assertEquals(1, $data->cVolunteer->count(), 'la dispense retire à Jeanne son inscription');

		$dataHome = $this->space($eStructure);

		$this->assertEquals([NULL, TRUE], [$dataHome->dutiesRequired, $dataHome->dutyCounts['exempt']], 'la tuile compte encore contre la charte');
		$this->assertTrue($dataHome->eDutyOpen->empty(), 'la tuile propose un poste à Jeanne dispensée');

		$eCustomerSheet = $this->sheet($eCustomer);

		$this->assertEquals([TRUE, NULL, 1], [$eCustomerSheet['dutyExempt'], $eCustomerSheet['dutiesRequired'], $eCustomerSheet['dutiesPast'] + $eCustomerSheet['dutiesUpcoming']], 'la fiche compte encore contre la charte, ou perd les permanences de Jeanne');

	}

	public function testWithoutDutiesNobodyIsExempted(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructure, , $eCustomer] = $this->exemptionScene(['membership']);

		$this->assertEquals(NULL, $this->sheet($eCustomer)['dutyExempt'], 'sans permanences, la roue offre une dispense');

		$this->assertEquals(\NotExpectedAction::class, $this->executePage('amap/customer:doExemptDuties', ['id' => $eCustomer['id']])[0], 'sans permanences, le bureau dispense');
		$this->assertEquals(0, DutyExemption::model()->whereCustomer($eCustomer)->count(), 'sans permanences, la dispense s\'écrit');

	}

	/**
	 * Sans inscription sur la période, aucun titre de période ne porte la pastille : « Mes permanences »
	 * prépare la dispense pour le bloc vide, qui la dit à la place de ce que la charte demande.
	 */
	public function testAnExemptMemberWithoutDutiesReadsTheExemption(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructure, , $eCustomer] = $this->exemptionScene();

		$this->dutiesRequired($eStructure, 2);

		$data = $this->space($eStructure, '/permanences');

		$this->assertEquals([FALSE, TRUE, 2], [$data->counts['exempt'], $data->cVolunteer->empty(), $data->dutiesRequired], 'témoin : Jeanne a une inscription, est dispensée, ou la charte ne lui demande pas deux permanences');

		DutyExemptionLib::exempt($eCustomer);

		$data = $this->space($eStructure, '/permanences');

		$this->assertEquals([TRUE, TRUE, NULL], [$data->counts['exempt'], $data->cVolunteer->empty(), $data->dutiesRequired], 'Mes permanences ne dit pas Jeanne dispensée sans inscription, ou compte encore contre la charte');

	}

	/**
	 * Une fiche retirée ou absorbée par une fusion est inactive : la route refuse la dispense. Une dispense
	 * qu'elle portait se retire encore.
	 */
	public function testAnInactiveCustomerIsNotExempted(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[, , $eCustomer] = $this->exemptionScene();

		$eCustomer['status'] = \selling\Customer::INACTIVE;
		\selling\CustomerLib::update($eCustomer, ['status']);

		$this->connect(self::USER);

		$this->assertEquals(\NotExpectedAction::class, $this->executePage('amap/customer:doExemptDuties', ['id' => $eCustomer['id']])[0], 'Jeanne retirée se dispense');
		$this->assertEquals(0, DutyExemption::model()->whereCustomer($eCustomer)->count(), 'la dispense de Jeanne retirée s\'écrit');

		DutyExemptionLib::exempt($eCustomer);

		$this->assertEquals([\ReloadAction::class, NULL], $this->executePage('amap/customer:doUnexemptDuties', ['id' => $eCustomer['id']]), 'la dispense de Jeanne retirée ne se retire plus');
		$this->assertEquals(0, DutyExemption::model()->whereCustomer($eCustomer)->count(), 'le retrait laisse la dispense de Jeanne retirée');

	}

	public function testAMergeKeepsTheExemption(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		[$eStructure] = $this->exemptionScene();

		$eCustomerKept = $this->customer($eStructure, 'Gaspard');
		$eCustomerMerged = $this->customer($eStructure, 'Gaspar');

		DutyExemption::model()->whereCustomer('IN', [$eCustomerKept, $eCustomerMerged])->delete();

		DutyExemptionLib::exempt($eCustomerMerged);

		$fw = new \FailWatch();

		\selling\CustomerMergeLib::merge(
			\selling\CustomerLib::getById($eCustomerKept['id'], \selling\CustomerMergeLib::getSelection()),
			\selling\CustomerLib::getById($eCustomerMerged['id'], \selling\CustomerMergeLib::getSelection())
		);

		$this->assertTrue($fw->ok(), 'la fusion est refusée : '.json_encode($fw->get()));

		$this->assertTrue(DutyExemptionLib::isExempt($eCustomerKept), 'la dispense de la fiche absorbée ne passe pas à la fiche conservée');
		$this->assertEquals(0, DutyExemption::model()->whereCustomer($eCustomerMerged)->count(), 'la fiche absorbée garde sa ligne de dispense');

	}

	/**
	 * L'AMAP en inscription libre, huit jeudis sans poste, et Jeanne reliée au compte salarié, sans adhésion,
	 * comme `VolunteerEngagementTest`. La charte reste allumée : c'est elle qui fixe les permanences demandées.
	 *
	 * @return array{0: \structure\Structure, 1: \Collection, 2: \selling\Customer}
	 */
	private function exemptionScene(array $features = ['duties']): array {

		$this->connect(self::USER);

		$eStructure = $this->getStructure($this->amap);

		$this->configure($eStructure);

		// Sans `build()` : il ne vérifierait que l'appartenance des valeurs à leur liste, et le décor
		// veut un état des réglages, pas leur formulaire, que `DutyTest` éprouve.
		$eConfiguration = ConfigurationLib::readByStructure($eStructure);
		$eConfiguration['features'] = [...$features, 'charter'];
		$eConfiguration['dutyMode'] = Configuration::FREE;
		$eConfiguration['dutySignupDays'] = NULL;
		$eConfiguration['dutiesRequired'] = NULL;

		ConfigurationLib::update($eConfiguration, ['features', 'dutyMode', 'dutySignupDays', 'dutiesRequired']);

		$this->forgetSeed();

		$cDistribution = $this->season($eStructure);

		foreach(DutyLib::getByDistributions($cDistribution) as $cDuty) {
			foreach($cDuty as $eDutyExisting) {
				DutyLib::delete($eDutyExisting, refuseIfTaken: FALSE);
			}
		}

		$eCustomer = $this->customer($eStructure, 'Jeanne', $this->getUser($this->userEmployee));

		Membership::model()->whereCustomer($eCustomer)->delete();
		DutyExemption::model()->whereCustomer($eCustomer)->delete();

		return [$eStructure, $cDistribution, $eCustomer];

	}

	/** L'engagement de la charte, posé hors formulaire, que `DutyTest` éprouve. */
	private function dutiesRequired(\structure\Structure $eStructure, int $dutiesRequired): void {

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);
		$eConfiguration['dutiesRequired'] = $dutiesRequired;

		ConfigurationLib::update($eConfiguration, ['dutiesRequired']);

		$this->forgetSeed();

	}

	/** Sans `build()` : le décor veut un poste tel quel, le formulaire du bureau n'est pas ce qui s'éprouve ici. */
	private function duty(Distribution $eDistribution): Duty {

		$eDuty = new Duty([
			'distribution' => $eDistribution,
			'name' => 'zzTest Accueil',
			'places' => 2
		]);

		DutyLib::create($eDuty);

		return DutyLib::getById($eDuty['id']);

	}

	/** L'inscription posée par le Lib : le test n'éprouve que ce que les écrans en comptent. */
	private function signup(Duty $eDuty, \selling\Customer $eCustomer): void {

		$eVolunteer = VolunteerLib::getNew($eDuty);
		$eVolunteer['customer'] = $eCustomer;

		VolunteerLib::create($eVolunteer);

	}

	/** La fiche de l'adhérent telle que le bureau l'ouvre. */
	private function sheet(\selling\Customer $eCustomer): \selling\Customer {

		$this->connect(self::USER);

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($this->executePageAction('adherent/'.$eCustomer['id'], [], 'GET'))->e;

	}

	/** Ce que l'espace de Jeanne prépare sous son compte, le tableau de bord ou un onglet. */
	private function space(\structure\Structure $eStructure, string $route = ''): \stdClass {

		$this->forgetSeed();

		$this->connect($this->userEmployee);

		$data = $this->viewData('amap/'.$eStructure['id'].$route);

		$this->connect(self::USER);

		return $data;

	}

}
?>
