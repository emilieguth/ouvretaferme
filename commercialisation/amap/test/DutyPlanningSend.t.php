<?php
namespace amap;

/**
 * La donnée du planning des permanences que le bureau envoie aux adhérents (`DutyLib::getToSend()`),
 * lue sur la sortie de `DutyLib::getPlanning()`.
 *
 * Ce qui s'y prouve :
 * 1. les dates retenues : ni passée, ni annulée, ni sans poste, et aucune ne compte dans la borne des
 *    `PLANNING_SENT_DATES` dates, dans l'ordre des jours, une date déplacée à son nouveau jour ;
 * 2. chaque date garde ce que le planning a posé, de quoi nommer les inscrits ou ne compter que les
 *    places : un poste vide avec toutes ses places libres, un poste à moitié pris avec son inscrit, un
 *    poste trop rempli avec tous ses inscrits et des places libres négatives ;
 * 3. une date de deux points range chaque poste sous son point (`cPointDuty`), que l'e-mail nomme ;
 * 4. une AMAP sans poste n'a rien à envoyer ;
 * 5. un adhérent retiré n'est plus inscrit nulle part, deux fiches fusionnées ne laissent qu'un inscrit ;
 * 6. la campagne que la page Permanences ouvre (`DutyUi::urlSendPlanning()`) écrit aux adhérents, et
 *    porte les mêmes dates que la page, sans la date annulée : chaque inscrit nommé et échappé sous son
 *    poste, ses places à pourvoir ou ses inscrits face à ses places, l'année dans l'objet quand une
 *    date tombe l'année suivante, la fin qui suit le mode d'inscription, une version texte qui garde
 *    ses lignes et l'adresse de son lien ;
 * 7. la campagne reste vide sur une autre famille, sans le paramètre ou sans permanences ;
 * 8. le bouton n'est sur la page que si une date à venir porte un poste, et ni la page ni la campagne
 *    ne s'ouvrent hors du bureau.
 *
 * Le premier cas est monté à la main, sans base, comme `DutyTest::testToStaffWatchesTheNextFourDates()` :
 * la méthode ne fait que trier ce que le planning a posé. Les autres passent par le décor des
 * permanences, une transaction par méthode.
 *
 * Lancement : dev/test package=amap file=DutyPlanningSend
 */
class DutyPlanningSendTest extends DutyFixtureTest {

	public function testSendKeepsTheNextDatesThatHoldAPost(): void {

		$this->setClock('2026-10-05 12:00:00');

		$distribution = fn(int $id, string $deliveryDate, string $status, int $duties) => new Distribution([
			'id' => $id,
			'status' => $status,
			'shopDate' => new \shop\Date(['deliveryDate' => $deliveryDate]),
			'cDuty' => new \Collection(array_map(fn(int $rank) => new Duty(['id' => $id * 10 + $rank]), ($duties > 0) ? range(1, $duties) : []))
		]);

		$cDistribution = new \Collection([
			1 => $distribution(1, '2026-10-01', Distribution::ACTIVE, 1),
			2 => $distribution(2, '2026-10-06', Distribution::CANCELED, 1),
			3 => $distribution(3, '2026-10-07', Distribution::ACTIVE, 0),
		]);

		foreach(range(4, 13) as $id) {
			$cDistribution[$id] = $distribution($id, sprintf('2026-10-%02d', $id + 4), Distribution::ACTIVE, 1);
		}

		$cDistributionSend = DutyLib::getToSend($cDistribution);

		$this->assertEquals([4, 5, 6, 7, 8, 9, 10, 11], $cDistributionSend->getIds(), 'les huit prochaines dates qui se tiennent et portent un poste, dans l\'ordre reçu, ni la passée, ni l\'annulée, ni celle sans poste');
		$this->assertTrue($cDistributionSend[4] === $cDistribution[4], 'les dates retenues sont celles du planning, avec tout ce qu\'il y a posé');

		$this->assertTrue(DutyLib::getToSend(new \Collection([
			3 => $distribution(3, '2026-10-07', Distribution::ACTIVE, 0)
		]))->empty(), 'aucun poste, rien à envoyer');

	}

	public function testSendKeepsWhatThePlanningCounts(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();
		$this->solePoint($eStructure);

		[$eDistributionFirst, $eDistributionSecond, $eDistributionThird, $eDistributionCanceled] = $this->ranked($this->seasonNear($eStructure, [3, 10, 17, 24]));

		$eDutyEmpty = $this->duty($eDistributionFirst, 'zzTest Accueil', 2);
		$eDutyHalf = $this->duty($eDistributionFirst, 'zzTest Paniers', 2);
		$eDutyFull = $this->duty($eDistributionSecond, 'zzTest Rangement', 2);
		$this->duty($eDistributionCanceled, 'zzTest Caisse', 1);

		$eCustomerAnouk = $this->customer($eStructure, 'Anouk', 'zztest.anouk@example.org');
		$eCustomerBasile = $this->customer($eStructure, 'Basile', NULL);

		$this->signupCustomer($eDutyHalf, $eCustomerAnouk);
		$this->signupCustomer($eDutyFull, $eCustomerAnouk);
		$this->signupCustomer($eDutyFull, $eCustomerBasile);

		// Sans `build()`, qui refuse moins de places que d'inscrits : le poste trop rempli est celui dont
		// le bureau a baissé les places par la liste du collectif (`synchronize()`), qui ne désinscrit
		// personne.
		$eDutyFull['places'] = 1;
		DutyLib::update($eDutyFull, ['places']);

		DistributionLib::updateStatusCollection(new \Collection([$eDistributionCanceled['id'] => $eDistributionCanceled]), Distribution::CANCELED);

		// La première date part après la troisième : elle figure à son nouveau jour.
		$this->redate($eDistributionFirst, $this->inDays(20));

		$cDistributionSend = DutyLib::getToSend(DutyLib::getPlanning(DistributionLib::getByAmap($eStructure)));

		$this->assertEquals([$eDistributionSecond['id'], $eDistributionFirst['id']], $cDistributionSend->getIds(), 'les dates qui portent un poste, la déplacée à son nouveau jour, ni la troisième sans poste ni l\'annulée');

		$eDistributionFirstSend = $cDistributionSend[$eDistributionFirst['id']];

		$this->assertEquals([$eDutyEmpty['id'], $eDutyHalf['id']], $eDistributionFirstSend['cDuty']->getIds(), 'le poste vide reste listé, à côté du poste à moitié pris');
		$this->assertEquals([0, 2], [$eDistributionFirstSend['cDuty'][$eDutyEmpty['id']]['filled'], $eDistributionFirstSend['cDuty'][$eDutyEmpty['id']]['free']], 'le poste vide a toutes ses places libres');
		$this->assertEquals([1, 1], [$eDistributionFirstSend['cDuty'][$eDutyHalf['id']]['filled'], $eDistributionFirstSend['cDuty'][$eDutyHalf['id']]['free']], 'le poste à moitié pris compte son inscrit et sa place libre');
		$this->assertEquals([$eCustomerAnouk['id']], $this->customers($eDistributionFirstSend['cDuty'][$eDutyHalf['id']]), 'et nomme son inscrit');
		$this->assertEquals(['Anouk', 'zzTest F3'], [$eDistributionFirstSend['cDuty'][$eDutyHalf['id']]['cVolunteer']->first()['customer']['firstName'], $eDistributionFirstSend['cDuty'][$eDutyHalf['id']]['cVolunteer']->first()['customer']['lastName']], 'avec de quoi écrire son nom');

		$eDutyFullSend = $cDistributionSend[$eDistributionSecond['id']]['cDuty'][$eDutyFull['id']];

		$this->assertEquals([2, -1], [$eDutyFullSend['filled'], $eDutyFullSend['free']], 'le poste trop rempli compte tous ses inscrits, sans place libre');
		$this->assertEquals([$eCustomerAnouk['id'], $eCustomerBasile['id']], $this->customers($eDutyFullSend), 'et les nomme tous, celui sans adresse compris');

	}

	public function testSendStopsAtTheHorizon(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();
		$this->solePoint($eStructure);

		$distributions = array_slice($this->ranked($this->seasonNear($eStructure, [])), 0, DutyLib::PLANNING_SENT_DATES + 2);

		foreach($distributions as $eDistribution) {
			$this->duty($eDistribution, 'zzTest Paniers');
		}

		$this->assertEquals(
			array_map(fn(Distribution $eDistribution) => $eDistribution['id'], array_slice($distributions, 0, DutyLib::PLANNING_SENT_DATES)),
			DutyLib::getToSend(DutyLib::getPlanning(DistributionLib::getByAmap($eStructure)))->getIds(),
			'dix dates à poste, les huit premières dans l\'ordre des jours'
		);

	}

	public function testSendRanksPostsUnderTheirPoint(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();

		$ePoint = $this->solePoint($eStructure);
		$ePointHall = $this->hall($eStructure);

		$cDistribution = $this->seasonNear($eStructure, [3]);
		$this->carry($cDistribution, $ePoint, $ePointHall);

		$eDistribution = $this->ranked($cDistribution)[0];

		$eDutyHall = $this->dutyAt($eDistribution, 'zzTest Accueil', $ePointHall);
		$eDutyPoint = $this->dutyAt($eDistribution, 'zzTest Accueil', $ePoint);

		$cDistributionSend = DutyLib::getToSend(DutyLib::getPlanning(DistributionLib::getByAmap($eStructure)));
		$eDistributionSend = $cDistributionSend[$eDistribution['id']];
		$cPointDuty = $eDistributionSend['cPointDuty'];

		$this->assertEquals(2, $cPointDuty->count(), 'la date de deux points a un groupe par point');
		$this->assertEquals($eDistributionSend['cPoint']->getIds(), $cPointDuty->getIds(), 'dans l\'ordre des points de la date');
		$this->assertEquals([$eDutyPoint['id']], $cPointDuty[$ePoint['id']]['cDuty']->getIds(), 'chaque poste sous son point');
		$this->assertEquals([$eDutyHall['id']], $cPointDuty[$ePointHall['id']]['cDuty']->getIds(), 'le poste du même nom à l\'autre point sous le sien');

		// Les deux postes portent le même nom : seul le nom du point dit à l'adhérent où il se tient.
		$content = DutyUi::getCampaignContent($eStructure, ConfigurationLib::readByStructure($eStructure), $cDistributionSend);

		$this->assertTrue(str_contains($content, '>'.encode($ePoint['name']).'<') and str_contains($content, '>'.encode($ePointHall['name']).'<'), 'l\'e-mail ne nomme pas les points d\'une date de deux points');

	}

	public function testSendIsEmptyWithoutPost(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();
		$this->solePoint($eStructure);

		$cDistribution = $this->seasonNear($eStructure, [3]);

		$this->assertTrue(DutyLib::getPlanning($cDistribution)->notEmpty(), 'la saison a des dates à venir');
		$this->assertTrue(DutyLib::getToSend(DutyLib::getPlanning($cDistribution))->empty(), 'sans aucun poste, rien à envoyer');

	}

	public function testSendForgetsRetiredAndMergedCustomers(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();
		$this->solePoint($eStructure);

		$eDistribution = $this->ranked($this->seasonNear($eStructure, [3]))[0];

		$eDutyRetired = $this->duty($eDistribution, 'zzTest Accueil', 2);
		$eDutyMerged = $this->duty($eDistribution, 'zzTest Paniers', 2);

		$eCustomerRetired = $this->customer($eStructure, 'Côme', 'zztest.come@example.org');
		$eCustomerStaying = $this->customer($eStructure, 'Dalia', 'zztest.dalia@example.org');
		$eCustomerFrom = $this->customer($eStructure, 'Elio', 'zztest.elio@example.org');
		$eCustomerTo = $this->customer($eStructure, 'Elio', 'zztest.elio2@example.org');

		$this->signupCustomer($eDutyRetired, $eCustomerRetired);
		$this->signupCustomer($eDutyRetired, $eCustomerStaying);
		$this->signupCustomer($eDutyMerged, $eCustomerFrom);
		$this->signupCustomer($eDutyMerged, $eCustomerTo);

		CustomerLib::prepareRetire($eStructure, $eCustomerRetired);
		CustomerLib::retire($eStructure, $eCustomerRetired, [], FALSE);

		VolunteerLib::updateCustomer($eCustomerFrom, $eCustomerTo);

		$cDuty = DutyLib::getToSend(DutyLib::getPlanning(DistributionLib::getByAmap($eStructure)))[$eDistribution['id']]['cDuty'];

		$this->assertEquals([$eCustomerStaying['id']], $this->customers($cDuty[$eDutyRetired['id']]), 'l\'adhérent retiré n\'est plus inscrit');
		$this->assertEquals([$eCustomerTo['id']], $this->customers($cDuty[$eDutyMerged['id']]), 'les deux fiches fusionnées ne laissent qu\'un inscrit');

	}

	public function testCampaignCarriesThePlanningOfThePage(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		// Les deux dates envoyées se tiennent l'une en 2026, l'autre en 2027.
		$this->setClock('2026-12-20 12:00:00');

		$eStructure = $this->amap();
		$this->solePoint($eStructure);
		$this->dutyMode($eStructure, Configuration::FREE);

		[$eDistributionFirst, $eDistributionCanceled, $eDistributionFull, $eDistributionEmpty] = $this->ranked($this->seasonNear($eStructure, [3, 10, 17, 24]));

		$eDutyHalf = $this->duty($eDistributionFirst, 'zzTest Accueil', 3);
		$eDutyCanceled = $this->duty($eDistributionCanceled, 'zzTest Caisse', 1);
		$eDutyFull = $this->duty($eDistributionFull, 'zzTest Rangement', 2);

		$eCustomerAnouk = $this->customer($eStructure, 'Anouk', 'zztest.anouk@example.org');
		$eCustomerBasile = $this->customer($eStructure, 'Basile', 'zztest.basile@example.org');
		$eCustomerMarked = $this->customer($eStructure, '<b>Zoé</b>', NULL);

		$this->signupCustomer($eDutyHalf, $eCustomerAnouk);
		$this->signupCustomer($eDutyHalf, $eCustomerMarked);
		$this->signupCustomer($eDutyCanceled, $eCustomerBasile);
		$this->signupCustomer($eDutyFull, $eCustomerAnouk);
		$this->signupCustomer($eDutyFull, $eCustomerMarked);

		// Sans `build()`, qui refuse moins de places que d'inscrits : le bureau les baisse par la liste du
		// collectif (`synchronize()`), qui ne désinscrit personne.
		$eDutyFull['places'] = 1;
		DutyLib::update($eDutyFull, ['places']);

		DistributionLib::updateStatusCollection(new \Collection([$eDistributionCanceled['id'] => $eDistributionCanceled]), Distribution::CANCELED);

		$eCampaign = $this->planningCampaign($eStructure, \selling\Campaign::AMAP_MEMBER);
		$content = (string)$eCampaign['content'];

		$this->assertEquals(\selling\Campaign::AMAP_MEMBER, $eCampaign['source'], 'la campagne n\'écrit pas aux adhérents');
		$this->assertTrue(in_array('zztest.anouk@example.org', $eCampaign['cContact']->getColumn('email')), 'la campagne n\'écrit pas à une adhérente inscrite');
		$this->assertTrue(str_contains($eCampaign['subject'], '2027') and str_contains($eCampaign['subject'], '2026') === FALSE, 'l\'objet ne date pas l\'année suivante, ou date l\'année en cours');

		// La page et l'e-mail parlent des mêmes dates : la page liste aussi l'annulée, que l'e-mail tait.
		$cDistributionPage = $this->view('ferme/'.$eStructure['id'].'/permanences')->cDistribution;

		$this->assertTrue($cDistributionPage->offsetExists($eDistributionCanceled['id']), 'la page ne liste plus la date annulée');

		$sent = $cDistributionPage
			->find(fn(Distribution $eDistribution) => str_contains($content, '>'.DistributionUi::getDistributionTitle($eDistribution).'<'))
			->getIds();

		$this->assertEquals([$eDistributionFirst['id'], $eDistributionFull['id']], $sent, 'l\'e-mail ne porte pas les dates de la page qui ont un poste, ou porte l\'annulée ou celle sans poste');

		$this->assertTrue(str_contains($content, 'Anouk zzTest F3'), 'l\'e-mail ne nomme pas l\'inscrite');
		$this->assertTrue(str_contains($content, '1 place à pourvoir'), 'l\'e-mail ne compte pas la place à pourvoir d\'un poste à moitié pris');
		$this->assertTrue(str_contains($content, '2 inscrits pour 1 place'), 'l\'e-mail ne compte pas les inscrits d\'un poste trop rempli face à sa place');
		$this->assertTrue(str_contains($content, 'zzTest Accueil') and str_contains($content, 'zzTest Rangement'), 'l\'e-mail ne nomme pas les postes');
		$this->assertFalse(str_contains($content, 'Basile zzTest F3'), 'l\'e-mail nomme l\'inscrit d\'une date annulée');
		$this->assertFalse(str_contains($content, 'zzTest Caisse'), 'l\'e-mail porte le poste d\'une date annulée');
		$this->assertEquals(2, substr_count($content, '&lt;b&gt;Zoé&lt;/b&gt;'), 'l\'e-mail ne nomme pas l\'inscrit au nom balisé, échappé, sous ses deux postes');
		$this->assertFalse(str_contains($content, '<b>Zoé'), 'l\'e-mail porte le balisage d\'un nom saisi');
		$this->assertTrue(str_contains($content, \Lime::getUrl().VolunteerUi::url($eStructure)), 'en inscription libre, l\'e-mail ne mène pas à « Mes permanences »');

		// La version texte, celle de l'envoi (`selling\CampaignLib::sendOne()`), garde chaque poste sur sa ligne.
		$text = \main\MailStructureUi::format($eStructure, $eCampaign['subject'], new \editor\ReadorFormatterUi()->getFromXml($eCampaign['content'], ['isEmail' => TRUE]))[1];

		$this->assertTrue(str_contains($text, "\nzzTest Accueil\nAnouk zzTest F3, "), 'la version texte colle le poste à sa date ou à ses inscrits');
		$this->assertTrue(str_contains($text, ' : '.\Lime::getUrl().VolunteerUi::url($eStructure)), 'la version texte perd l\'adresse du lien vers « Mes permanences »');

		$this->dutyMode($eStructure, Configuration::OFFICE);

		$content = (string)$this->planningCampaign($eStructure, \selling\Campaign::AMAP_MEMBER)['content'];

		$this->assertFalse(str_contains($content, VolunteerUi::url($eStructure)), 'quand le bureau inscrit seul, l\'e-mail mène à « Mes permanences »');
		$this->assertTrue(str_contains($content, $eStructure['name']), 'quand le bureau inscrit seul, l\'e-mail ne nomme pas l\'AMAP qui reçoit la réponse');

	}

	public function testCampaignStaysEmptyOutsideThePlanning(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();
		$this->solePoint($eStructure);

		$eDistribution = $this->ranked($this->seasonNear($eStructure, [3]))[0];
		$this->duty($eDistribution, 'zzTest Accueil');

		$this->assertTrue(($this->planningCampaign($eStructure, \selling\Campaign::AMAP_MEMBER)['content'] ?? NULL) !== NULL, 'témoin : la campagne du planning est vide');
		$this->assertEquals(NULL, $this->planningCampaign($eStructure, \selling\Campaign::AMAP_MEMBER, planning: FALSE)['content'] ?? NULL, 'la campagne aux adhérents est remplie sans qu\'on le demande');
		$this->assertEquals(NULL, $this->planningCampaign($eStructure, \selling\Campaign::AMAP_DISTRIBUTION, ['sourceDistribution' => $eDistribution['id']])['content'] ?? NULL, 'la campagne aux permanenciers d\'une date porte le planning');

		$this->features($eStructure, []);

		$this->assertEquals(NULL, $this->planningCampaign($eStructure, \selling\Campaign::AMAP_MEMBER)['content'] ?? NULL, 'une AMAP sans permanences envoie un planning');

	}

	public function testButtonOnlyForTheBureauWithAPost(): void {

		if($this->assertFixtures() === FALSE) {
			return;
		}

		$eStructure = $this->amap();
		$this->solePoint($eStructure);

		[$eDistributionCanceled, $eDistribution] = $this->ranked($this->seasonNear($eStructure, [3, 10]));

		$this->duty($eDistributionCanceled, 'zzTest Caisse');
		DistributionLib::updateStatusCollection(new \Collection([$eDistributionCanceled['id'] => $eDistributionCanceled]), Distribution::CANCELED);

		$button = fn() => str_contains($this->renderView('ferme/'.$eStructure['id'].'/permanences', 'amap/duty', '/ferme/{id}/permanences'), 'href="'.encode(DutyUi::urlSendPlanning($eStructure)).'"');

		$this->assertFalse($button(), 'le bouton paraît quand seule une date annulée porte un poste');

		$this->duty($eDistribution, 'zzTest Accueil');

		$this->assertTrue($button(), 'le bouton manque quand une date à venir porte un poste');

		$this->connect($this->userEmployee);

		$this->assertEquals(\NotAllowedAction::class, $this->executePage('ferme/'.$eStructure['id'].'/permanences', [], 'GET')[0], 'la page s\'ouvre hors du bureau');
		$this->assertEquals(\NotAllowedAction::class, $this->executePage('selling/campaign:create', ['structure' => $eStructure['id'], 'source' => \selling\Campaign::AMAP_MEMBER, 'planning' => 1], 'GET')[0], 'la campagne du planning s\'ouvre hors du bureau');

	}

	/** La campagne que la page de création prépare, comme l'ouvre l'adresse du bouton quand `$planning` est posé. */
	private function planningCampaign(\structure\Structure $eStructure, string $source, array $input = [], bool $planning = TRUE): \selling\Campaign {

		$data = new \stdClass();
		$action = $this->executePageAction('selling/campaign:create', ['structure' => $eStructure['id'], 'source' => $source] + $input + ($planning ? ['planning' => 1] : []), 'GET', $data);

		$this->assertEquals(\DynamicAction::class, $action === NULL ? NULL : get_class($action), 'la page de création d\'une campagne ne s\'ouvre pas');

		return $data->e;

	}

	/** Ce que la page Permanences prépare. */
	private function view(string $path): \stdClass {

		$action = $this->executePageAction($path, [], 'GET');

		return new \ReflectionProperty(\ViewAction::class, 'data')->getValue($action);

	}

	/** Le mode d'inscription, posé hors formulaire : `DutyTest` éprouve le formulaire qui l'écrit. */
	private function dutyMode(\structure\Structure $eStructure, string $mode): void {

		$eConfiguration = ConfigurationLib::readByStructure($eStructure);
		$eConfiguration['dutyMode'] = $mode;

		ConfigurationLib::update($eConfiguration, ['dutyMode']);

		$this->forgetSeed();

	}

	/** Les fiches inscrites à un poste, dans l'ordre que le planning leur donne. */
	private function customers(Duty $eDuty): array {
		return array_values(array_map(fn(Volunteer $eVolunteer) => $eVolunteer['customer']['id'], iterator_to_array($eDuty['cVolunteer'])));
	}

	/** Un poste tenu à un point de sa date. */
	private function dutyAt(Distribution $eDistribution, string $name, \shop\Point $ePoint): Duty {

		$eDuty = new Duty([
			'distribution' => $eDistribution,
			'name' => $name,
			'places' => 1,
			'point' => $ePoint
		]);

		DutyLib::create($eDuty);

		return $eDuty;

	}

	/** Le second point, nommé à part à chaque lancement : la transaction défait la ligne, pas l'unique sur le nom. Forme de `DutyPointTest::hall()`. */
	private function hall(\structure\Structure $eStructure): \shop\Point {

		$ePoint = new \shop\Point([
			'structure' => $eStructure,
			'type' => \shop\Point::PLACE,
			'mode' => NULL,
			'slotStart' => NULL,
			'slotEnd' => NULL
		]);

		$fw = new \FailWatch();

		$ePoint->build(\shop\PointLib::getPropertiesCreate()($ePoint), [
			'name' => 'zzTest Halle '.uniqid(),
			'address' => 'Place du Marché',
			'place' => '69670 Vaugneray'
		]);

		$fw->validate(onKo: fn(\FailWatch $fw) => throw new \Exception('point refusé : '.json_encode($fw->get())));

		\shop\PointLib::create($ePoint);

		return $ePoint;

	}

}
?>
